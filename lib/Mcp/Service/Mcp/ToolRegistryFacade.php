<?php

/**
 * OpenRegister Tool Registry Facade
 *
 * PUBLIC API — stable cross-app contract (gate-27 / ADR-022).
 *
 * This class is OpenRegister's supported public surface for another
 * Conduction app's engine (e.g. Hermiq's ported agent ToolLoop) to read
 * and invoke the chat-side tool registry (ToolRegistry + McpProviderBridge)
 * without depending on OR's internal wiring directly. Removing or changing
 * the two public method signatures on this class is a breaking change to
 * consumers outside this repository and MUST go through an openspec change
 * that updates the `ai-mcp` capability spec (REQ-006) — this is the
 * contract `hydra-gate-no-phantom-cross-app-rpc` (gate-27) points external
 * callers at, so an `ObjectService->publish()`-style silent removal cannot
 * happen to this surface.
 *
 * The facade is a pure read/invoke wrapper: it changes no ToolRegistry
 * behavior, adds no registration path, and performs NO impersonation —
 * invocations run in the caller's ambient Nextcloud request/session context
 * only (hydra ADR-034 Decision 7).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Mcp;

use OCA\OpenRegister\Mcp\Service\ToolRegistry;
use OCA\OpenRegister\Mcp\Tool\McpToolErrorEnvelope;
use OCA\OpenRegister\Mcp\Tool\ToolInterface;
use Psr\Log\LoggerInterface;

/**
 * ToolRegistryFacade
 *
 * Small, additive public read/invoke surface over ToolRegistry. Exposes
 * exactly three methods:
 *
 * - listTools()  — every LLPhant-shaped function descriptor known to the
 *   registry (built-in tools AND MCP-bridged per-app tools), optionally
 *   narrowed by a whitelist of registry ids ({appId}.{toolName} — the
 *   hydra ADR-035 Decision 4 `Agent.toolWhitelist` semantics; empty means
 *   "all discovered tools allowed").
 * - describeTools() — the same tools described for a PERSON: app, tool and
 *   the operation (create/read/update/delete/special). Separate from
 *   listTools() because those descriptors go to the model verbatim.
 * - invokeTool() — resolve a function name (or dotted mcpId) back to its
 *   owning ToolInterface and delegate to executeFunction(), returning the
 *   same {result, isError} envelope as McpToolsService::invokeTool().
 *
 * Registration stays exclusively on the ToolRegistrationEvent +
 * ToolRegistrationListener path; this facade cannot mutate the registry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Mcp
 *
 * @psalm-suppress UnusedClass - Public API consumed by external apps (Hermiq), injected via DI
 */
class ToolRegistryFacade {
	/**
	 * The verbs a tool name may carry, and the CRUD right each one describes, read
	 * once from tool-verbs.json as the `verbs` table.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private static ?array $verbTables = null;

	/**
	 * Constructor
	 *
	 * Both dependencies are autowired by Nextcloud's DI container — no
	 * explicit Application.php registration is needed (mirrors ToolRegistry
	 * itself).
	 *
	 * @param ToolRegistry $toolRegistry The chat-side tool registry.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function __construct(
		private readonly ToolRegistry $toolRegistry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * List every callable function descriptor known to the tool registry.
	 *
	 * Flattens registry-id-level tools that expose multiple functions (the
	 * built-in RegisterTool alone exposes five) into one list of
	 * LLPhant-shaped descriptors (`name`, `description`, `parameters`, plus
	 * `mcpId` for MCP-bridged tools) — the exact shape a tool-loop hands an
	 * LLM provider. Mirrors what ToolManagementHandler does internally for
	 * the in-app chat path, as a public stable read.
	 *
	 * The whitelist is matched PER FUNCTION, the same dual-form way invokeTool()
	 * resolves a call: an entry may name a function's LLPhant-safe `name`
	 * (`list_schemas`), its dotted `mcpId` (`openbuild.upsertSchema`), or the
	 * registry id of the owning tool (`openregister.schema`, which admits all of
	 * that tool's functions).
	 *
	 * Matching per FUNCTION rather than per TOOL is deliberate and load-bearing.
	 * A registry id such as `openregister.schema` is ONE tool exposing five
	 * functions (list/get/create/update/delete_schema), and most built-in
	 * descriptors carry no `mcpId` at all — so intersecting the whitelist against
	 * registry ids made the two id spaces disagree in BOTH directions: an entry
	 * naming a real function (`list_schemas`) matched nothing and silently
	 * resolved to zero tools, while an entry naming a tool handed over every
	 * function it owns — `delete_schema` included — defeating a caller's
	 * read-only intent. Consumers store function-level ids (an ADR-035
	 * toolWhitelist, Hermiq's per-agent grants) and invokeTool() has always
	 * resolved them function-level; this is listTools() keeping the contract the
	 * rest of the class already documents.
	 *
	 * @param array<int,string> $toolWhitelist Optional whitelist of function names,
	 *                                         dotted mcpIds and/or registry ids
	 *                                         ({appId}.{toolName}). Empty = all
	 *                                         discovered tools allowed (ADR-035
	 *                                         Decision 4 default semantics).
	 *
	 * @return array<int,array<string,mixed>> Flattened LLPhant function descriptors.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function listTools(array $toolWhitelist = []): array {
		$descriptors = [];

		foreach ($this->resolveRegisteredTools() as $registryId => $tool) {
			foreach ($tool->getFunctions() as $function) {
				// An empty whitelist admits everything (ADR-035 Decision 4).
				if ($toolWhitelist !== []
					&& array_intersect($this->functionIds(function: $function, registryId: (string)$registryId), $toolWhitelist) === []
				) {
					continue;
				}

				$descriptors[] = $function;
			}
		}

		return $descriptors;
	}//end listTools()

	/**
	 * The same tools, described for a PERSON choosing between them.
	 *
	 * A separate method, deliberately. `listTools()`' descriptors are handed to
	 * the LLM as function definitions — `ToolLoop` passes them straight through
	 * — so adding keys there would put `app` and `right` into a tool-calling
	 * payload, which strict provider APIs reject outright. The agent form needs
	 * more than the LLM does; the LLM must keep getting exactly what it got.
	 *
	 * WHAT AN EDITOR COULD NOT KNOW
	 * -----------------------------
	 * A descriptor carries `name`, `description` and `parameters` and nothing
	 * else, so a picker rendering the catalogue could only show 98 raw ids like
	 * `cms_create_page`. Which APP contributed a tool is known only here — it
	 * is the first segment of the registry id — and a consumer guessing it from
	 * the name prefix would be inventing a mapping the registry already owns.
	 *
	 * `right` IS DERIVED, and says so. The verb is recovered from the function
	 * name, which is a naming convention this registry owns; anything the
	 * convention does not cover is `special` rather than guessed into a CRUD
	 * bucket it might not belong in. Measured over the 98 registered functions:
	 * 87 classify, 11 stay special — `delegateAgent`, `pipelineForecast`,
	 * `upsertSchema` and friends, which genuinely are neither create nor update
	 * alone.
	 *
	 * Returns one entry per callable function.
	 *
	 * @return array<int, array{name: string, description: string, app: string, tool: string, group: string, right: string}>
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function describeTools(): array {
		$described = [];

		foreach ($this->resolveRegisteredTools() as $registryId => $tool) {
			array_push($described, ...$this->describeTool(registryId: (string)$registryId, tool: $tool));
		}

		return $described;
	}//end describeTools()

	/**
	 * One entry per named function of one registered tool.
	 *
	 * @param string        $registryId The tool's registry id, `<app>.<group>`.
	 * @param ToolInterface $tool       The registered tool.
	 *
	 * @return list<array<string, string|null>>
	 */
	private function describeTool(string $registryId, ToolInterface $tool): array {
		$described = [];
		foreach ($tool->getFunctions() as $function) {
			$name = (string)($function['name'] ?? '');
			if ($name !== '') {
				$described[] = $this->describeFunction(function: $function, registryId: $registryId);
			}
		}

		return $described;
	}//end describeTool()

	/**
	 * The person-facing description of one named function.
	 *
	 * Prefer the STRUCTURE the producer declared over anything re-derived from
	 * the id. A tool that states its own app, subject and action needs no
	 * parsing; only tools that declare nothing fall back to the id split and
	 * the name heuristic, and those are exactly the ones a consumer cannot
	 * reliably guess about either.
	 *
	 * @param array<string, mixed> $function   The LLPhant function descriptor; its `name` is not empty.
	 * @param string               $registryId The owning tool's registry id, `<app>.<group>`.
	 *
	 * @return array<string, string|null>
	 */
	private function describeFunction(array $function, string $registryId): array {
		$name = (string)$function['name'];

		return [
			'name' => $name,
			'description' => (string)($function['description'] ?? ''),
			'app' => (self::declared(value: ($function['app'] ?? '')) ?? self::registrySegment(registryId: $registryId, index: 0)),
			'subject' => self::declared(value: ($function['subject'] ?? '')),
			'action' => self::declared(value: ($function['action'] ?? '')),
			// The FUNCTION, not its group. Grouping collapsed
			// `cms_create_page` and `cms_create_publication` into one
			// label — "opencatalogi | cms | create" twice over — and a
			// picker with two identical rows is one an author cannot
			// choose from. The group is still available as `group` for
			// anything that wants to bucket them.
			'tool' => $name,
			'group' => self::registrySegment(registryId: $registryId, index: 1),
			'right' => self::rightOf(name: $name),
		];
	}//end describeFunction()

	/**
	 * A declared facet, or null rather than a guess when the producer said nothing.
	 *
	 * A consumer can render "no declared subject" honestly, but it cannot tell
	 * an inferred subject from a real one.
	 *
	 * @param mixed $value The declared value, `''` when absent.
	 *
	 * @return string|null
	 */
	private static function declared(mixed $value): ?string {
		$declared = (string)$value;
		if ($declared === '') {
			return null;
		}

		return $declared;
	}//end declared()

	/**
	 * One segment of a `<app>.<group>` registry id — the app is authoritative here and nowhere else.
	 *
	 * @param string $registryId The registry id.
	 * @param int    $index      0 for the app, 1 for the group.
	 *
	 * @return string The segment, `''` when the id has none there.
	 */
	private static function registrySegment(string $registryId, int $index): string {
		$segments = explode('.', $registryId);
		return ($segments[$index] ?? '');
	}//end registrySegment()

	/**
	 * The operation a tool name describes: a CRUD verb, or `special`.
	 *
	 * The name is split on underscores, dots AND camelCase humps —
	 * `decidesk_listOpenActionItems` hides its verb inside one token, and a
	 * split that missed it mislabelled 36 of 98 tools as `special`.
	 *
	 * Unrecognised is `special`, never a guess. A tool filed under the wrong
	 * CRUD right is worse than one filed under none: it tells an administrator
	 * granting rights something confident and false.
	 *
	 * @param string $name The function name.
	 *
	 * @return string `create`, `read`, `update`, `delete` or `special`.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private static function rightOf(string $name): string {
		$spaced = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $name);
		$verbs  = self::verbTable(name: 'verbs');
		foreach (preg_split('/[_.\s]+/', (string)$spaced) as $part) {
			$verb = strtolower((string)$part);
			if (isset($verbs[$verb]) === true) {
				return $verbs[$verb];
			}
		}

		return 'special';
	}//end rightOf()

	/**
	 * The ids a whitelist entry may name one function descriptor by.
	 *
	 * An entry admits the function when it names the function's `name`, its
	 * dotted `mcpId`, or the registry id of the tool that owns it.
	 *
	 * @param array<string,mixed> $function   The LLPhant function descriptor.
	 * @param string              $registryId Registry id of the owning tool.
	 *
	 * @return array<int,string> The registry id, then the name and mcpId when set.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function functionIds(array $function, string $registryId): array {
		$candidates = [$registryId];

		$name = ($function['name'] ?? null);
		if (is_string($name) === true && $name !== '') {
			$candidates[] = $name;
		}

		$mcpId = ($function['mcpId'] ?? null);
		if (is_string($mcpId) === true && $mcpId !== '') {
			$candidates[] = $mcpId;
		}

		return $candidates;
	}//end functionIds()

	/**
	 * Invoke a tool function by its descriptor name or dotted mcpId.
	 *
	 * Resolves $toolId against the same flattened function index listTools()
	 * builds — matching either the LLPhant-safe function `name` (e.g.
	 * `decidesk_listMeetings`, the form an LLM tool-call echoes back) or the
	 * dotted `mcpId` (e.g. `decidesk.listMeetings`, the form an ADR-035
	 * toolWhitelist stores) — and delegates to the owning tool's
	 * executeFunction().
	 *
	 * NO impersonation: there is deliberately no $userId / acting-user /
	 * agent parameter. The call executes in the caller's ambient Nextcloud
	 * request/session context only; per-object IDOR boundaries remain each
	 * provider's own responsibility (IMcpToolProvider contract, hydra
	 * ADR-034 Decision 7).
	 *
	 * @param string $toolId Function name or dotted mcpId.
	 * @param array<string,mixed> $arguments Decoded arguments object.
	 *
	 * @return array{result: array<string,mixed>, isError: bool} Result envelope
	 *                                                           (same shape as McpToolsService::invokeTool()).
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function invokeTool(string $toolId, array $arguments): array {
		$tool = $this->findOwningTool(toolId: $toolId);

		if ($tool === null) {
			return self::errorEnvelope(message: 'Unknown tool: ' . $toolId);
		}

		try {
			$result = $tool->executeFunction($toolId, $arguments);

			// A tool that answers an MCP error envelope failed, though it did not throw.
			return [
				'result' => $result,
				'isError' => McpToolErrorEnvelope::isError(result: $result),
			];
		} catch (\Throwable $e) {
			// Catch \Throwable, not \Exception: a TypeError from a malformed
			// argument must not escape the facade as an uncaught 500 —
			// matching the \Throwable catches in McpProviderBridge and
			// McpToolsService.
			return $this->failedInvocation(toolId: $toolId, error: $e);
		}
	}//end invokeTool()

	/**
	 * Log a failed invocation and wrap its message in the error envelope.
	 *
	 * @param string     $toolId The function name or dotted mcpId invoked.
	 * @param \Throwable $error  The failure.
	 *
	 * @return array{result: array<string,mixed>, isError: bool}
	 */
	private function failedInvocation(string $toolId, \Throwable $error): array {
		$this->logger->error(
			message: '[ToolRegistryFacade] Tool invocation failed',
			context: ['tool' => $toolId, 'error' => $error->getMessage()]
		);

		return self::errorEnvelope(message: $error->getMessage());
	}//end failedInvocation()

	/**
	 * The result envelope of an invocation that failed or found no tool.
	 *
	 * @param string $message The error message.
	 *
	 * @return array{result: array<string,mixed>, isError: bool}
	 */
	private static function errorEnvelope(string $message): array {
		return [
			'result' => ['error' => $message],
			'isError' => true,
		];
	}//end errorEnvelope()

	/**
	 * Resolve every registered ToolInterface instance.
	 *
	 * @return array<string,ToolInterface> Map of registry id to tool instance.
	 */
	private function resolveRegisteredTools(): array {
		$registryIds = array_keys($this->toolRegistry->getAllTools());

		$tools = [];
		foreach ($registryIds as $registryId) {
			$tool = $this->toolRegistry->getTool($registryId);
			if ($tool === null) {
				continue;
			}

			$tools[$registryId] = $tool;
		}

		return $tools;
	}//end resolveRegisteredTools()

	/**
	 * Find the tool whose function descriptors match the given identifier.
	 *
	 * Matches a descriptor's `name` (LLPhant-safe form) or `mcpId` (dotted
	 * form) — the same dual-form resolution McpProviderBridge::resolveMcpId()
	 * already performs for bridged tools. First match in registry iteration
	 * order wins (built-ins first, per ToolRegistrationListener ordering),
	 * consistent with McpToolsService::findProviderForTool().
	 *
	 * @param string $toolId Function name or dotted mcpId.
	 *
	 * @return ToolInterface|null The owning tool, or null when no descriptor matches.
	 */
	private function findOwningTool(string $toolId): ToolInterface|null {
		foreach ($this->resolveRegisteredTools() as $tool) {
			foreach ($tool->getFunctions() as $function) {
				$matchesName = (($function['name'] ?? '') === $toolId);
				$matchesMcpId = (($function['mcpId'] ?? '') === $toolId);

				if ($matchesName === true || $matchesMcpId === true) {
					return $tool;
				}
			}
		}

		return null;
	}//end findOwningTool()

	/**
	 * One of the tables read from tool-verbs.json.
	 *
	 * @param string $name The table: verbs.
	 *
	 * @return array<string, string> The table.
	 *
	 * @spec exclude reader of tables moved out of this class into JSON, no capability of its own
	 */
	private static function verbTable(string $name): array {
		if (self::$verbTables === null) {
			$json = (string) file_get_contents(__DIR__.'/tool-verbs.json');
			self::$verbTables = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$verbTables[$name];
	}//end verbTable()
}//end class

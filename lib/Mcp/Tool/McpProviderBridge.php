<?php

/**
 * McpProviderBridge — wraps an IMcpToolProvider so the chat orchestrator's
 * ToolRegistry can expose its tools as LLphant function definitions.
 *
 * The chat orchestrator (ResponseGenerationHandler) feeds the LLM tool
 * definitions from ToolRegistry, not from McpToolsService. Per-app MCP tool
 * providers (DecideskToolProvider, PipelinqToolProvider, …) therefore
 * never reach the LLM via the chat path even though they are discoverable
 * via the MCP JSON-RPC endpoint.
 *
 * This adapter closes that gap. ToolRegistry registers one McpProviderBridge
 * per IMcpToolProvider; each provider's tool descriptors become individual
 * LLphant functions, and executeFunction() forwards the call back through
 * the provider's invokeTool().
 *
 * @category Tool
 * @package  OCA\OpenRegister\Tool
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Tool;

use OCA\OpenRegister\Mcp\IAgentAwareMcpToolProvider;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use Psr\Log\LoggerInterface;

/**
 * Adapter from IMcpToolProvider to ToolInterface.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-DERIVED-002 — Both serving surfaces are fed from one derivation)
 */
class McpProviderBridge implements ToolInterface {

	/**
	 * Non-boolean provider-descriptor annotations copied verbatim onto the
	 * LLphant function descriptor when present, alongside the boolean
	 * `McpAnnotationValidator::HINT_KEYS`.
	 *
	 * `scope` is the ADR-063 CRUD verb. `reach` is the orthogonal blast-radius
	 * axis (`self` < `user` < `instance` < `external`) that consuming apps gate
	 * on: it answers "who can observe or be affected by this call", which
	 * `scope` does not — a `read` tool that fetches a model-chosen URL leaves
	 * the instance, and a `delete` confined to an agent's own memory does not.
	 *
	 * Neither value is interpreted here. The bridge's job is to lose nothing;
	 * classification belongs to the consumer.
	 *
	 * @var array<int, string>
	 */
	/**
	 * Descriptor keys carried through to the LLphant descriptor untouched.
	 *
	 * `app`/`subject`/`action` are the id's three parts as FIELDS. A provider
	 * that composes `{app}.{subject}.{action}` knows all three; dropping them
	 * here forced every consumer to take the string apart again, and a grant UI
	 * doing that resorted to splitting camelCase and singularising English.
	 * Carrying them costs three keys and removes the guessing entirely.
	 *
	 * `annotations` is the free-form map a curated `#[McpTool]` declares
	 * (REQ-ATTR-007), such as hermiq's `citizenIntake` mark. Carried whole and
	 * never read here; the LLM never sees it, because the chat path builds its
	 * function payload from name, description and parameters only.
	 *
	 * `title` is the MCP tool's human-readable name, for a picker or a grant UI.
	 *
	 * @var array<int, string>
	 */
	private const PASSTHROUGH_KEYS = ['scope', 'reach', 'app', 'subject', 'action', 'annotations', 'title'];

	/**
	 * Optional agent context attached by the registry.
	 *
	 * @var \OCA\OpenRegister\Mcp\Db\Agent|null
	 */
	private ?\OCA\OpenRegister\Mcp\Db\Agent $agent = null;

	/**
	 * Optional whitelist — when set, getFunctions() returns ONLY the
	 * descriptor whose MCP id matches this name. Used by
	 * ToolRegistrationListener so each (provider, function) pair can be
	 * registered as a separate ToolRegistry entry under its full
	 * `appId.functionName` id (the registry enforces a two-part format
	 * and won't accept the bare appId).
	 *
	 * @var string|null
	 */
	private ?string $onlyMcpId = null;

	/**
	 * Build the bridge around an MCP provider.
	 *
	 * @param IMcpToolProvider $provider Per-app MCP tool provider.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function __construct(
		private readonly IMcpToolProvider $provider,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Restrict this bridge instance to one specific MCP function id.
	 *
	 * @param string $mcpId MCP function id to whitelist.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function setOnlyMcpId(string $mcpId): void {
		$this->onlyMcpId = $mcpId;
	}//end setOnlyMcpId()

	/**
	 * LLM-facing identifier for the tool group (the app id).
	 *
	 * @return string The provider's appId, used as the tool-group name.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	#[\Override]
	public function getName(): string {
		// ToolInterface getName is used as the LLM-facing identifier of the
		// tool group. Use the appId so all MCP tools under one app cluster.
		return $this->provider->getAppId();
	}//end getName()

	/**
	 * Short description shown in tool listings.
	 *
	 * @return string Human-readable description of the bridged tool group.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return 'MCP-bridged tools from the ' . $this->provider->getAppId() . ' app.';
	}//end getDescription()

	/**
	 * Each MCP descriptor becomes one LLphant function definition.
	 *
	 * Additively forwards the ADR-063 annotation hints
	 * (`readOnlyHint` / `destructiveHint` / `idempotentHint`) and the
	 * `PASSTHROUGH_KEYS` (`scope`, `reach`) onto the LLphant descriptor when the
	 * provider set them, so chat-surface consumers reached through
	 * {@see \OCA\OpenRegister\Mcp\Service\Mcp\ToolRegistryFacade::listTools()}
	 * see the same annotations the JSON-RPC `tools/list` surface already
	 * carries (previously dropped here — OR#369). A key is omitted entirely
	 * when the provider descriptor didn't set it; no defaults are invented.
	 * These hints are ADVISORY UX metadata only — OpenRegister's
	 * `ObjectService` RBAC enforcement remains the sole authoritative
	 * invoke-time gate, unaffected by this or any hint value (ADR-063).
	 *
	 * 🔴 A key this method does not copy is a key the consuming app cannot see,
	 * however carefully the provider declared it. That is not hypothetical:
	 * Hermiq annotated all fourteen of its native tools with a `reach` and its
	 * resolver fails closed on an absent one, so before `reach` was forwarded
	 * here every one of those tools would have arrived unannotated, resolved to
	 * `external`, and been stripped from every agent's catalogue — an app-wide
	 * outage produced entirely by a silent drop at this boundary. Anything added
	 * to a provider descriptor from now on belongs in `PASSTHROUGH_KEYS`.
	 *
	 * @return array<int,array<string,mixed>> LLphant-shaped function descriptors.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-002 — Both serving surfaces are fed from one derivation)
	 */
	#[\Override]
	public function getFunctions(): array {
		$functions = [];
		foreach ($this->provider->getTools() as $descriptor) {
			$rawId = (string)($descriptor['id'] ?? '');
			if ($this->isExposed(rawId: $rawId) === true) {
				$functions[] = $this->functionOf(descriptor: $descriptor, rawId: $rawId);
			}
		}

		return $functions;
	}//end getFunctions()

	/**
	 * Whether a tool id is exposed: it has one, and matches the pinned id when there is one.
	 *
	 * @param string $rawId The MCP tool id.
	 *
	 * @return bool
	 */
	private function isExposed(string $rawId): bool {
		if ($rawId === '') {
			return false;
		}

		return $this->onlyMcpId === null || $rawId === $this->onlyMcpId;
	}//end isExposed()

	/**
	 * The function definition of one MCP tool descriptor.
	 *
	 * @param array<string, mixed> $descriptor The provider's tool descriptor.
	 * @param string               $rawId      Its MCP id.
	 *
	 * @return array<string, mixed>
	 */
	private function functionOf(array $descriptor, string $rawId): array {
		// LLphant / OpenAI function names disallow dots in some models;
		// expose the raw MCP id as the function name AND rewrite a
		// safe alias (underscore) so both forms route back the same way.
		$inputSchema = $descriptor['inputSchema'] ?? ['type' => 'object', 'properties' => []];
		$function    = [
			'name' => $this->safeFunctionName(mcpId: $rawId),
			'mcpId' => $rawId,
			'description' => (string)($descriptor['description'] ?? $descriptor['name'] ?? $rawId),
			'parameters' => $this->sanitiseSchema(schema: $inputSchema),
		];

		$carried = array_merge(McpAnnotationValidator::HINT_KEYS, self::PASSTHROUGH_KEYS);
		return array_merge($function, self::presentKeys(descriptor: $descriptor, keys: $carried));
	}//end functionOf()

	/**
	 * The descriptor's values for those of the keys it carries, in key order.
	 *
	 * @param array<string, mixed> $descriptor The provider's tool descriptor.
	 * @param string[]             $keys       The keys to carry over.
	 *
	 * @return array<string, mixed>
	 */
	private static function presentKeys(array $descriptor, array $keys): array {
		$present = [];
		foreach ($keys as $key) {
			if (array_key_exists($key, $descriptor) === true) {
				$present[$key] = $descriptor[$key];
			}
		}

		return $present;
	}//end presentKeys()

	/**
	 * Coerce JSON-Schema-style nullable types (`['string','null']`) into
	 * single-string types — LLPhant's Parameter constructor only accepts a
	 * scalar string type, so otherwise function-info construction fails with
	 * a TypeError before the LLM ever sees the tool.
	 *
	 * @param array<string,mixed> $schema JSON-Schema-shaped parameter schema.
	 *
	 * @return array<string,mixed> Sanitised schema.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function sanitiseSchema(array $schema): array {
		$schema = $this->collapsed(node: $schema);
		if (is_array(($schema['properties'] ?? null)) === true) {
			foreach ($schema['properties'] as $name => $prop) {
				if (is_array($prop) === true) {
					$schema['properties'][$name] = $this->collapsed(node: $prop);
				}
			}
		}

		return $schema;
	}//end sanitiseSchema()

	/**
	 * A schema node with a nullable type list collapsed into one string type.
	 *
	 * @param array<string,mixed> $node The schema or one of its properties.
	 *
	 * @return array<string,mixed> The node, its `type` collapsed when it was a list.
	 */
	private function collapsed(array $node): array {
		if (isset($node['type']) === true && is_array($node['type']) === true) {
			$node['type'] = $this->collapseType(types: $node['type']);
		}

		return $node;
	}//end collapsed()

	/**
	 * Collapse a JSON-Schema nullable type array into a single string.
	 *
	 * @param array<int,mixed> $types JSON-Schema type-list.
	 *
	 * @return string The first non-null string type, or `string` as fallback.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function collapseType(array $types): string {
		foreach ($types as $t) {
			if (is_string($t) === true && $t !== 'null') {
				return $t;
			}
		}

		return 'string';
	}//end collapseType()

	/**
	 * Invoke an MCP tool by its (safe or raw) function name.
	 *
	 * @param string $functionName LLphant-side function name.
	 * @param array<string,mixed> $parameters Decoded MCP arguments object.
	 * @param string|null $userId Optional acting user id.
	 *
	 * @return array<string,mixed> MCP-shaped response or error envelope.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) ToolInterface::executeFunction() passes the user
	 *     id; this tool runs as the request user.
	 */
	#[\Override]
	public function executeFunction(string $functionName, array $parameters, ?string $userId = null): array {
		// Resolve the safe function name back to the original MCP id.
		$mcpId = $this->resolveMcpId(functionName: $functionName);
		if ($mcpId === null) {
			return $this->unknownFunction(functionName: $functionName);
		}

		return $this->forward(call: new ToolCall(functionName: $functionName, parameters: $parameters), mcpId: $mcpId);
	}//end executeFunction()

	/**
	 * The error envelope of a function no MCP tool of the provider answers to.
	 *
	 * @param string $functionName LLphant-side function name.
	 *
	 * @return array<string,mixed> The error envelope.
	 */
	private function unknownFunction(string $functionName): array {
		return McpToolErrorEnvelope::of(code: 'unknown_function', message: "No MCP tool registered for function: {$functionName}");
	}//end unknownFunction()

	/**
	 * Forward a call to the provider's MCP tool, turning a provider failure into an error envelope.
	 *
	 * @param ToolCall $call  The LLphant-side function name and the decoded MCP arguments object.
	 * @param string   $mcpId The provider's MCP tool id.
	 *
	 * @return array<string,mixed> MCP-shaped response or error envelope.
	 */
	private function forward(ToolCall $call, string $mcpId): array {
		$this->logForward(call: $call, mcpId: $mcpId);

		try {
			if ($this->provider instanceof IAgentAwareMcpToolProvider) {
				$this->provider->setAgent($this->agent);
			}

			return $this->provider->invokeTool($mcpId, $call->parameters);
		} catch (\Throwable $e) {
			$this->logger->error(
				'[McpProviderBridge] Provider invocation failed',
				['function' => $call->functionName, 'mcpId' => $mcpId, 'error' => $e->getMessage()]
			);
			return McpToolErrorEnvelope::of(code: 'internal_error', message: $e->getMessage());
		}
	}//end forward()

	/**
	 * Log a call being forwarded to the provider.
	 *
	 * @param ToolCall $call  The LLM's function call.
	 * @param string   $mcpId The MCP tool id it routes to.
	 *
	 * @return void
	 */
	private function logForward(ToolCall $call, string $mcpId): void {
		$this->logger->debug(
			'[McpProviderBridge] Forwarding LLM call to MCP provider',
			[
				'function' => $call->functionName,
				'mcpId' => $mcpId,
				'appId' => $this->provider->getAppId(),
				'agent' => $this->agent?->getId(),
			]
		);
	}//end logForward()

	/**
	 * Attach the active agent context.
	 *
	 * Handed to the provider before each call when it implements
	 * IAgentAwareMcpToolProvider, so provider tools get the agent context
	 * AbstractTool tools get.
	 *
	 * @param \OCA\OpenRegister\Mcp\Db\Agent|null $agent Acting agent or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	#[\Override]
	public function setAgent(?\OCA\OpenRegister\Mcp\Db\Agent $agent): void {
		$this->agent = $agent;
	}//end setAgent()

	/**
	 * LLPhant calls `$toolInstance->{$functionName}(...$args)` directly on
	 * the tool object when the LLM returns a tool_call (see ToolManagementHandler
	 * → new FunctionInfo($name, $toolInstance, ...) → LLPhant's call site).
	 * Our bridge doesn't have a real PHP method per MCP tool, so funnel every
	 * dynamic call through executeFunction(). Args may come in as an
	 * associative-args array (single param) or as positional values; either
	 * way we forward them as the MCP arguments object.
	 *
	 * @param string $functionName The function LLPhant resolved.
	 * @param array<int,mixed> $args Positional or single-array argument list.
	 *
	 * @return string executeFunction()'s result JSON-encoded (LLPhant requires a string
	 *                tool result — see OR#269).
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function __call(string $functionName, array $args): mixed {
		$parameters = [];
		if (count($args) === 1 && is_array($args[0]) === true) {
			$parameters = $args[0];
		} elseif (count($args) > 0) {
			// Fall back: positional → numbered keys. LLPhant typically calls
			// with a single assoc-array arg, so this branch is just defensive.
			$parameters = $args;
		}

		$result = $this->executeFunction(functionName: $functionName, parameters: $parameters);

		// LLPhant's tool-call handling requires the tool RESULT as a ?string, not an array
		// (OllamaChat::callFunction → new CalledFunction(..., $return) type-hints ?string,
		// and OpenAI tool messages are strings too). MCP tools return a structured array, so
		// encode it to a JSON string here — the LLM reads the tool output as text. This is
		// the fix for OR#269 (array given to CalledFunction $return → agent tool-calls 500).
		// executeFunction() still returns the array for direct callers (the MCP server).
		$encoded = json_encode($result);
		if ($encoded === false) {
			return (string)json_encode(McpToolErrorEnvelope::of(code: 'encode_failed', message: 'Tool result could not be encoded.'));
		}

		return $encoded;
	}//end __call()

	/**
	 * Convert `decidesk.createMeeting` → `decidesk_createMeeting` for OpenAI/
	 * Ollama function-name compatibility. Round-trippable via resolveMcpId().
	 *
	 * @param string $mcpId Raw MCP function id (dotted).
	 *
	 * @return string Safe function name with dots replaced by underscores.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function safeFunctionName(string $mcpId): string {
		return str_replace('.', '_', $mcpId);
	}//end safeFunctionName()

	/**
	 * Inverse of safeFunctionName: walk the provider's descriptors and find
	 * the one whose safe name matches. Accepts the raw mcpId too so callers
	 * who already namespace correctly aren't penalised.
	 *
	 * @param string $functionName LLphant-side function name (safe or raw).
	 *
	 * @return string|null Original MCP id, or null when no match is found.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function resolveMcpId(string $functionName): ?string {
		foreach ($this->provider->getTools() as $descriptor) {
			$rawId = (string)($descriptor['id'] ?? '');
			if ($rawId === $functionName || $this->safeFunctionName(mcpId: $rawId) === $functionName) {
				return $rawId;
			}
		}

		return null;
	}//end resolveMcpId()
}//end class

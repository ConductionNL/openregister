<?php

/**
 * Schema-derived MCP tool provider (ADR-063 chain 2/3).
 *
 * Reads every schema's validated `x-openregister-mcp` block (the
 * `or-mcp-schema-dialect` chain-1 dialect) and, for each `enabled:true`
 * schema, emits one coarse-CRUD MCP tool per declared verb — turning a
 * declarative opt-in into live tools on both MCP serving surfaces
 * (`McpToolsService` JSON-RPC + `ToolRegistry`/`McpProviderBridge` chat)
 * with zero hand-written leaf-app code.
 *
 * One instance is registered per OWNING app (not per OpenRegister) so every
 * emitted tool id `{appId}.{schema}.{verb}` satisfies the existing
 * IMcpToolProvider ABI's "id prefix == getAppId()" invariant unchanged —
 * see design.md "`{appId}` in the id vs `getAppId()`". Application.php
 * builds one `SchemaDerivedToolProvider` per app that has at least one
 * opted-in schema and appends it AFTER that app's hand-written provider(s),
 * passing the set of tool ids the hand-written provider(s) already claim so
 * this provider can self-suppress the colliding derived duplicate
 * (hand-written > derived precedence, REQ-DERIVED-003).
 *
 * Writes go through `ObjectService` in the caller's ambient Nextcloud
 * session — no impersonation, no system account, RBAC/IDOR unchanged from
 * the REST path (REQ-DERIVED-005). Every invocation — read, write, or
 * failed — writes exactly one immutable, hash-chained audit record via
 * `AuditTrailMapper::recordToolInvocation()` (REQ-DERIVED-006).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

use OCA\OpenRegister\Service\Capability\ToolGrantCodec;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use Psr\Log\LoggerInterface;

/**
 * SchemaDerivedToolProvider
 *
 * Built-in IMcpToolProvider that derives coarse-CRUD tools from the
 * `x-openregister-mcp` schema dialect. One instance per owning app.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @psalm-suppress UnusedClass - Instantiated by McpProviderDiscovery::register()
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) One IMcpToolProvider implementation: the ABI's id/verb contract, the
 *      two collision rules (hand-written > derived, first-definition > duplicate) and the JSON-Schema sanitiser are one
 *      story about what this app publishes. Splitting them would scatter the derived-tool contract across files.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
 */
class SchemaDerivedToolProvider implements IMcpToolProvider {

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Builds each tool's descriptor.
	 *
	 * @var DerivedToolDescriptors
	 */
	private readonly DerivedToolDescriptors $descriptors;

	/**
	 * Runs a call's verb inside its audit record.
	 *
	 * @var DerivedToolInvocation
	 */
	private readonly DerivedToolInvocation $invocation;

	/**
	 * Splits tool ids.
	 *
	 * @var ToolGrantCodec
	 */
	private readonly ToolGrantCodec $toolGrantCodec;

	/**
	 * Constructor.
	 *
	 * `$schemaEntries` is a `list<array{schema: Schema, register: Register|null}>`
	 * — that app's opted-in schemas, each paired with its owning register
	 * (when resolvable). `$suppressedIds` is a `list<string>` of tool ids
	 * already claimed by a hand-written provider for this app; the derived
	 * duplicates are self-suppressed (REQ-DERIVED-003).
	 *
	 * @param string                    $appId         The owning app id; `getAppId()` and every id prefix.
	 * @param array                     $schemaEntries The app's opted-in schema entries (see above).
	 * @param array                     $suppressedIds Hand-written tool ids to self-suppress (see above).
	 * @param SchemaDerivedToolServices $services      The object facade, audit-trail writer and logger.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly array $schemaEntries,
		private readonly array $suppressedIds,
		SchemaDerivedToolServices $services,
	) {
		$this->logger = $services->logger;
		$this->descriptors = new DerivedToolDescriptors(appId: $appId);
		$this->invocation = new DerivedToolInvocation(services: $services);
		$this->toolGrantCodec = new ToolGrantCodec();
	}//end __construct()

	/**
	 * Returns the owning app id.
	 *
	 * @return string The owning app id this instance was constructed for.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — one derived provider instance per owning app,
	 *   getAppId() returning that owning app id so every emitted tool id keeps the
	 *   IMcpToolProvider ABI's "id prefix == getAppId()" invariant)
	 */
	#[\Override]
	public function getAppId(): string {
		return $this->appId;
	}//end getAppId()

	/**
	 * Returns one tool descriptor per declared verb of every opted-in schema.
	 *
	 * Each descriptor additionally carries the verb's declared MCP annotation
	 * hints and `scope` when the dialect set them (omitted when it didn't —
	 * no defaults are invented). Both are ADVISORY metadata for the LLM/UX
	 * only; OpenRegister RBAC via `ObjectService` remains the authoritative
	 * invoke-time gate (REQ-DERIVED-005, ADR-063).
	 *
	 * @return list<array{id: string, name: string, description: string, inputSchema: array,
	 *         outputSchema?: array, readOnlyHint?: bool, destructiveHint?: bool,
	 *         idempotentHint?: bool, scope?: string, reach?: string}>
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
	 */
	#[\Override]
	public function getTools(): array {
		$descriptors = [];

		// Ids already emitted by THIS provider.
		//
		// ⚠️ A tool id is `{app}.{slug}.{verb}`, which carries no register — so
		// every duplicate definition of one schema slug collides on a single
		// id. Measured on the dev instance: 16 schema rows share the slug
		// `generatedDocument` and 11 share `correspondence`, 13 of each
		// MCP-enabled, so the catalogue served 207 rows for 159 distinct tools
		// and an agent saw the same tool thirteen times.
		//
		// The existing REQ-DERIVED-003 suppression only covers derived-vs-
		// HAND-WRITTEN collisions; this is derived-vs-derived and went
		// unguarded. First definition wins, matching that rule's precedence
		// direction, and the rest are logged rather than dropped silently —
		// duplicate schema rows are a data problem this provider can only
		// report, not fix.
		$emittedIds = [];

		foreach ($this->schemaEntries as $entry) {
			$descriptors = array_merge(
				$descriptors,
				$this->descriptorsForSchema(schema: $entry['schema'], emittedIds: $emittedIds)
			);
		}

		return $descriptors;
	}//end getTools()

	/**
	 * The descriptors one MCP-enabled schema contributes.
	 *
	 * @param Schema               $schema     The schema being derived.
	 * @param array<string, mixed> $emittedIds Ids already emitted, mapped to their schema id (updated).
	 *
	 * @return list<array<string, mixed>> The schema's descriptors; none when MCP is not enabled.
	 */
	private function descriptorsForSchema(Schema $schema, array &$emittedIds): array {
		$annotation = $this->mcpAnnotation(schema: $schema);
		if (($annotation['enabled'] ?? false) !== true) {
			return [];
		}

		$descriptors = [];
		foreach ($this->toolDefinitions(schema: $schema, toolsConfig: $annotation['tools'] ?? null) as $tool) {
			if ($this->claimToolId(tool: $tool, emittedIds: $emittedIds) === true) {
				$descriptors[] = $this->descriptors->descriptor(tool: $tool);
			}
		}

		return $descriptors;
	}//end descriptorsForSchema()

	/**
	 * One tool definition per verb an MCP-enabled schema exposes, in canonical verb order.
	 *
	 * @param Schema $schema      The schema being derived.
	 * @param mixed  $toolsConfig The annotation's `tools` block.
	 *
	 * @return list<DerivedToolDefinition> The definitions.
	 */
	private function toolDefinitions(Schema $schema, mixed $toolsConfig): array {
		$slug = $this->schemaSlug(schema: $schema);

		return array_map(
			fn (string $verb): DerivedToolDefinition => new DerivedToolDefinition(
				schema: $schema,
				slug: $slug,
				verb: $verb,
				verbConfig: $this->verbConfig(toolsConfig: $toolsConfig, verb: $verb)
			),
			$this->enabledVerbs(toolsConfig: $toolsConfig)
		);
	}//end toolDefinitions()

	/**
	 * The verbs a schema exposes: all of them, or those its `tools` block names.
	 *
	 * @param mixed $toolsConfig The annotation's `tools` block.
	 *
	 * @return list<string> The verbs, in canonical order.
	 */
	private function enabledVerbs(mixed $toolsConfig): array {
		if (is_array($toolsConfig) === true) {
			return array_values(array_intersect(McpAnnotationValidator::VERBS, array_keys($toolsConfig)));
		}

		return McpAnnotationValidator::VERBS;
	}//end enabledVerbs()

	/**
	 * One verb's dialect config, or an empty array when it declares none.
	 *
	 * @param mixed  $toolsConfig The annotation's `tools` block.
	 * @param string $verb        The verb.
	 *
	 * @return array<string, mixed> The verb config.
	 */
	private function verbConfig(mixed $toolsConfig, string $verb): array {
		if (is_array($toolsConfig) === true && is_array($toolsConfig[$verb] ?? null) === true) {
			return $toolsConfig[$verb];
		}

		return [];
	}//end verbConfig()

	/**
	 * The fully-namespaced id of a derived tool: `{appId}.{slug}.{verb}`.
	 *
	 * @param DerivedToolDefinition $tool The tool being described.
	 *
	 * @return string The tool id.
	 */
	private function toolId(DerivedToolDefinition $tool): string {
		return $this->appId . '.' . $tool->slug . '.' . $tool->verb;
	}//end toolId()

	/**
	 * Claim a tool id for a schema, refusing suppressed and already-emitted ids.
	 *
	 * @param DerivedToolDefinition $tool       The tool whose id the schema claims.
	 * @param array<string, mixed>  $emittedIds Ids already emitted, mapped to their schema id (updated).
	 *
	 * @return bool Whether the id may be emitted for this schema.
	 */
	private function claimToolId(DerivedToolDefinition $tool, array &$emittedIds): bool {
		$id = $this->toolId(tool: $tool);
		$schema = $tool->schema;

		// Self-suppression (REQ-DERIVED-003): a hand-written per-app
		// provider already claims this id — omit the derived
		// duplicate entirely rather than merely shadowing it.
		if (in_array($id, $this->suppressedIds, true) === true) {
			return false;
		}

		// A second schema row claiming the same id — see getTools().
		if (array_key_exists($id, $emittedIds) === true) {
			$this->warnDuplicateToolId(tool: $tool, keptSchemaId: $emittedIds[$id]);
			return false;
		}

		$emittedIds[$id] = $schema->getId();

		return true;
	}//end claimToolId()

	/**
	 * Log that a second schema row claimed an id already emitted, so its tool is dropped.
	 *
	 * @param DerivedToolDefinition $tool         The dropped tool.
	 * @param mixed                 $keptSchemaId The id of the schema that kept the tool id.
	 *
	 * @return void
	 */
	private function warnDuplicateToolId(DerivedToolDefinition $tool, mixed $keptSchemaId): void {
		$this->logger->warning(
			message: '[SchemaDerivedToolProvider] duplicate tool id suppressed — two schema rows share one slug',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'toolId' => $this->toolId(tool: $tool),
				'keptSchemaId' => $keptSchemaId,
				'droppedSchemaId' => $tool->schema->getId(),
			]
		);
	}//end warnDuplicateToolId()

	/**
	 * Dispatch a tool invocation by its parsed `{appId}.{schema}.{verb}` id.
	 *
	 * Writes exactly one immutable audit record per invocation — success or
	 * failure — before returning (or rethrowing).
	 *
	 * @param string $toolId Namespaced tool id, e.g. "pipelinq.lead.search".
	 * @param array<string, mixed> $arguments JSON-decoded tool arguments.
	 *
	 * @return array<string, mixed> JSON-encodable result.
	 *
	 * @throws InvalidArgumentException If the tool id is unknown or required params are missing.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-005 — Writes go through ObjectService with RBAC intact)
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
	 */
	#[\Override]
	public function invokeTool(string $toolId, array $arguments): array {
		$resolved = $this->resolveEntry(toolId: $toolId);
		if ($resolved === null) {
			throw new InvalidArgumentException('Unknown tool: ' . $toolId);
		}

		return $this->invocation->run(
			toolId: $toolId,
			call: new DerivedToolCall(
				schema: $resolved['schema'],
				register: $resolved['register'],
				arguments: $arguments,
				verb: $resolved['verb']
			)
		);
	}//end invokeTool()

	/**
	 * Resolve the validated `x-openregister-mcp` block, or an empty array
	 * when absent/malformed.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array<string, mixed> The `x-openregister-mcp` block.
	 */
	private function mcpAnnotation(Schema $schema): array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-mcp'] ?? []);
		if (is_array($annotation) === false) {
			return [];
		}

		return $annotation;
	}//end mcpAnnotation()

	/**
	 * A schema's slug, falling back to its numeric id when unset.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The slug (id-tail used in every derived tool id).
	 */
	private function schemaSlug(Schema $schema): string {
		$slug = $schema->getSlug();
		if (is_string($slug) === true && $slug !== '') {
			return $slug;
		}

		return (string)$schema->getId();
	}//end schemaSlug()

	/**
	 * Resolve a namespaced tool id back to its schema/register/verb.
	 *
	 * @param string $toolId Namespaced tool id, e.g. "pipelinq.lead.search".
	 *
	 * @return array{schema: Schema, register: Register|null, verb: string}|null
	 */
	private function resolveEntry(string $toolId): ?array {
		$parsed = $this->parseToolId(toolId: $toolId);
		if ($parsed === null) {
			return null;
		}

		$entry = $this->entryForSlug(slug: $parsed['slug']);
		if ($entry === null) {
			return null;
		}

		return [
			'schema' => $entry['schema'],
			'register' => $entry['register'],
			'verb' => $parsed['verb'],
		];
	}//end resolveEntry()

	/**
	 * Split a tool id of this app into its slug and a known verb.
	 *
	 * @param string $toolId Namespaced tool id.
	 *
	 * @return array{slug: string, verb: string}|null Null for another app's id or an unknown verb.
	 */
	private function parseToolId(string $toolId): ?array {
		$parts = $this->toolGrantCodec->segmentsOf(id: $toolId);
		if (count($parts) < 3) {
			return null;
		}

		$verb = array_pop($parts);
		$slug = array_pop($parts);
		$appId = implode('.', $parts);

		if ($appId !== $this->appId || in_array($verb, McpAnnotationValidator::VERBS, true) === false) {
			return null;
		}

		return ['slug' => $slug, 'verb' => $verb];
	}//end parseToolId()

	/**
	 * The first schema entry whose slug matches.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array{schema: Schema, register: Register|null}|null The entry, or null.
	 */
	private function entryForSlug(string $slug): ?array {
		foreach ($this->schemaEntries as $entry) {
			if ($this->schemaSlug(schema: $entry['schema']) === $slug) {
				return $entry;
			}
		}

		return null;
	}//end entryForSlug()

}//end class

<?php

/**
 * Builds the MCP tool descriptors of schema-derived tools.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use OCA\OpenRegister\Service\Capability\ToolReachLevels;
use stdClass;

/**
 * Turns one derived tool definition into its descriptor: id, description, input and output schema.
 *
 * Split out of {@see SchemaDerivedToolProvider}, which keeps the invocation side.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class DerivedToolDescriptors {

	/**
	 * Default `search` page size when the caller omits `pageSize`.
	 */
	public const DEFAULT_PAGE_SIZE = 20;

	/**
	 * Hard maximum `search` page size, a larger `pageSize` is clamped.
	 */
	public const MAX_PAGE_SIZE = 100;

	/**
	 * The `id` input property of the verbs that address one object.
	 *
	 * @var array<string, string>
	 */
	private const ID_INPUT_PROPERTY = ['type' => 'string', 'description' => 'Object id or uuid.'];

	/**
	 * The input schema of a verb that takes only an object id (`get`, `delete`).
	 *
	 * @var array<string, mixed>
	 */
	private const ID_INPUT_SCHEMA = [
		'type' => 'object',
		'properties' => ['id' => self::ID_INPUT_PROPERTY],
		'required' => ['id'],
	];

	/**
	 * The `fields` input property of the `search` verb.
	 *
	 * @var array<string, mixed>
	 */
	private const FIELDS_INPUT_PROPERTY = [
		'type' => 'array',
		'items' => ['type' => 'string'],
		'description' => 'Optional field projection.',
	];

	/**
	 * JSON Schema keywords a published property may carry (an allow-list, see jsonSchemaSafe())
	 *
	 * @var list<string>
	 */
	private const JSON_SCHEMA_KEYWORDS = [
		'type',
		'title',
		'description',
		'enum',
		'const',
		'default',
		'format',
		'pattern',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
		'minLength',
		'maxLength',
		'minItems',
		'maxItems',
		'uniqueItems',
	];

	/**
	 * Constructor.
	 *
	 * @param string $appId The owning app id every tool id is prefixed with.
	 */
	public function __construct(
		private readonly string $appId,
	) {
	}//end __construct()

	/**
	 * Build one tool descriptor for a schema+verb pair.
	 *
	 * @param DerivedToolDefinition $tool The schema, slug, verb and verb config.
	 *
	 * @return array{id: string, name: string, description: string, inputSchema: array,
	 *         app: string, subject: string, action: string,
	 *         outputSchema?: array, readOnlyHint?: bool, destructiveHint?: bool,
	 *         idempotentHint?: bool, scope?: string, reach?: string}
	 */
	public function descriptor(DerivedToolDefinition $tool): array {
		$slug = $tool->slug;
		$verb = $tool->verb;
		$descriptor = [
			'id' => $this->appId . '.' . $tool->slug . '.' . $tool->verb,
			'name' => $slug . '_' . $verb,
			'description' => $this->description(tool: $tool, override: $tool->verbConfig['description'] ?? null),
			'inputSchema' => $this->buildInputSchema(tool: $tool),

			// The id's three parts, carried as FIELDS rather than only joined
			// into a string.
			//
			// ⚠️ This provider composes `{app}.{slug}.{verb}` from values it
			// already holds, and previously published only the joined result —
			// so every consumer had to take the structure apart again. A grant
			// UI doing that ended up splitting camelCase and singularising
			// English ("courses" → "cours", `webFetch` → subject "fetch"),
			// which is guesswork standing in for data that was never lost, only
			// discarded. A consumer must never have to parse an identifier to
			// recover something the producer knew.
			'app' => $this->appId,
			'subject' => $slug,
			'action' => $verb,
		];

		return $descriptor + $this->optionalDescriptorFields(tool: $tool);
	}//end descriptor()

	/**
	 * The descriptor fields a verb carries only when present: its output schema, then the
	 * annotation hints, `scope` and `reach` it declares.
	 *
	 * MCP 2025-11-25 annotation hints are untrusted UX metadata only, per design.md; they
	 * inform the LLM and never gate execution. The dialect's per-verb `scope` (REQ-DIALECT-001,
	 * validated against McpAnnotationValidator::SCOPES at save time) is emitted additively and
	 * omitted entirely when the verb didn't declare one — no default is invented, because an
	 * invented `read` would be a claim the dialect never made. The verb's declared `reach`
	 * (validated against ToolReachLevels::ORDER at save time) is carried under the key
	 * ToolReachResolver reads, so a declared reach replaces the one inferred from the verb.
	 * Like the hints, `scope` and `reach` are ADVISORY metadata only: ObjectService RBAC remains
	 * the authoritative invoke-time gate (REQ-DERIVED-005), and nothing in this class reads them back.
	 *
	 * @param DerivedToolDefinition $tool The verb and its config.
	 *
	 * @return array<string, mixed> The optional fields, in descriptor order.
	 */
	private function optionalDescriptorFields(DerivedToolDefinition $tool): array {
		$fields = [];
		$outputSchema = $this->buildOutputSchema(verb: $tool->verb);
		if ($outputSchema !== null) {
			$fields['outputSchema'] = $outputSchema;
		}

		foreach ([...McpAnnotationValidator::HINT_KEYS, 'scope', ToolReachLevels::REACH_KEY] as $key) {
			if (isset($tool->verbConfig[$key]) === true) {
				$fields[$key] = $tool->verbConfig[$key];
			}
		}

		return $fields;
	}//end optionalDescriptorFields()

	/**
	 * Resolve a verb's description: the declared override, else a generated
	 * default naming the schema and owning app.
	 *
	 * @param DerivedToolDefinition $tool     The tool: its schema slug and verb name.
	 * @param string|null           $override Declared description override, or null.
	 *
	 * @return string The resolved description.
	 */
	private function description(DerivedToolDefinition $tool, ?string $override): string {
		if (is_string($override) === true && $override !== '') {
			return $override;
		}

		$slug = $tool->slug;
		$verbName = $tool->verb;

		return match ($verbName) {
			'search' => sprintf('Search %s objects in %s.', $slug, $this->appId),
			'get' => sprintf('Get a single %s object by id in %s.', $slug, $this->appId),
			'create' => sprintf('Create a %s object in %s.', $slug, $this->appId),
			'update' => sprintf('Update a %s object in %s.', $slug, $this->appId),
			'delete' => sprintf('Delete a %s object in %s.', $slug, $this->appId),
			default => sprintf('%s %s objects in %s.', ucfirst($verbName), $slug, $this->appId),
		};
	}//end description()

	/**
	 * Build the `inputSchema` for a verb, reusing the schema JSON per
	 * design.md's derivation table.
	 *
	 * @param DerivedToolDefinition $tool The schema being derived, the verb and that verb's dialect config.
	 *
	 * @return array<string, mixed> JSON-Schema-shaped input schema.
	 */
	private function buildInputSchema(DerivedToolDefinition $tool): array {
		return match ($tool->verb) {
			'search' => $this->searchInputSchema(tool: $tool),
			'get' => self::ID_INPUT_SCHEMA,
			'create' => $this->createInputSchema(tool: $tool),
			'update' => $this->updateInputSchema(tool: $tool),
			'delete' => self::ID_INPUT_SCHEMA,
			default => ['type' => 'object', 'properties' => new stdClass()],
		};
	}//end buildInputSchema()

	/**
	 * The `search` input schema: the declared filters, the page window and a field projection.
	 *
	 * @param DerivedToolDefinition $tool The schema being derived and the `search` verb's dialect config.
	 *
	 * @return array<string, mixed>
	 */
	private function searchInputSchema(DerivedToolDefinition $tool): array {
		$filters = [
			'type' => 'object',
			'properties' => $this->propertyMap(
				properties: $this->filterProperties(properties: $tool->schema->getProperties(), verbConfig: $tool->verbConfig)
			),
			'additionalProperties' => false,
		];

		return [
			'type' => 'object',
			'properties' => array_merge(['filters' => $filters], $this->pagingInputProperties()),
		];
	}//end searchInputSchema()

	/**
	 * A JSON Schema `properties` map that serialises as a JSON object even when empty.
	 *
	 * PHP's json_encode turns an empty array into `[]`, and strict MCP clients
	 * reject a whole `tools/list` when any `properties` is an array (#4479).
	 *
	 * @param array<string, mixed> $properties The property map.
	 *
	 * @return array<string, mixed>|stdClass The map, or an empty object when it has no entries.
	 */
	private function propertyMap(array $properties): array|stdClass {
		if ($properties === []) {
			return new stdClass();
		}

		return $properties;
	}//end propertyMap()

	/**
	 * The `page`, `pageSize` and `fields` input properties of the `search` verb.
	 *
	 * @return array<string, mixed>
	 */
	private function pagingInputProperties(): array {
		return [
			'page' => ['type' => 'integer', 'description' => 'Page number (default 1).'],
			'pageSize' => [
				'type' => 'integer',
				'description' => sprintf(
					'Results per page (default %d, max %d).',
					self::DEFAULT_PAGE_SIZE,
					self::MAX_PAGE_SIZE
				),
			],
			'fields' => self::FIELDS_INPUT_PROPERTY,
		];
	}//end pagingInputProperties()

	/**
	 * The `create` input schema: every published property, with the schema's required list.
	 *
	 * @param DerivedToolDefinition $tool The schema being derived.
	 *
	 * @return array<string, mixed>
	 */
	private function createInputSchema(DerivedToolDefinition $tool): array {
		return [
			'type' => 'object',
			'properties' => $this->propertyMap(properties: $this->jsonSchemaSafeMap(properties: $tool->schema->getProperties())),
			'required' => ($tool->schema->getRequired()),
		];
	}//end createInputSchema()

	/**
	 * The `update` input schema: the object id followed by every published property.
	 *
	 * @param DerivedToolDefinition $tool The schema being derived.
	 *
	 * @return array<string, mixed>
	 */
	private function updateInputSchema(DerivedToolDefinition $tool): array {
		return [
			'type' => 'object',
			'properties' => array_merge(
				['id' => self::ID_INPUT_PROPERTY],
				$this->jsonSchemaSafeMap(properties: $tool->schema->getProperties())
			),
			'required' => ['id'],
		];
	}//end updateInputSchema()

	/**
	 * Build the `outputSchema` for read verbs (MCP 2025-06-18
	 * `structuredContent`), null for write verbs.
	 *
	 * Takes no Schema: it deliberately does not depend on the schema's properties
	 * any more, and keeping the parameter would suggest otherwise to the next
	 * reader — which is how it would get re-inlined.
	 *
	 * @param string $verb One of {@see McpAnnotationValidator::VERBS}.
	 *
	 * @return array<string, mixed>|null The output schema, or null when not applicable.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
	 */
	private function buildOutputSchema(string $verb): ?array {
		// THE ENVELOPE, NOT THE ITEM.
		//
		// This used to inline `$schema->getProperties()` in full, for both verbs.
		// Measured 2026-08-16 across the 122 tools registered on the development
		// instance, that made `outputSchema` **79.7% of the entire tools/list
		// payload** -- 335,580 of 433,198 bytes, ~84,000 of ~108,000 tokens, on a
		// payload re-sent to the model every single turn. Tool definitions alone
		// were consuming 54% of a 200K context window before the user said
		// anything.
		//
		// The worst case was `shillinq.ARInvoice.search`: 36,293 B of outputSchema
		// against 1,915 B of inputSchema -- 94% of that tool, and more tokens by
		// itself than hermiq's entire 22-tool set.
		//
		// Note the asymmetry this corrects. buildInputSchema() already narrows a
		// `search` verb to its DECLARED FILTERS via filterProperties()
		// (REQ-DERIVED-004). The input path was economical and the output path was
		// not, and nothing made the difference visible.
		//
		// The item's properties are redundant here: the model reads the actual
		// result when the tool returns. The ENVELOPE is not redundant -- it tells
		// the model that a `search` yields {results, total, hasMore} rather than a
		// bare array, which is what stops it guessing at the response shape.
		// Keeping it costs 6,688 bytes across the whole registry (1.5%) against
		// dropping `outputSchema` altogether.
		return match ($verb) {
			'search' => [
				'type' => 'object',
				'properties' => [
					'results' => ['type' => 'array', 'items' => ['type' => 'object']],
					'total' => ['type' => 'integer'],
					'hasMore' => ['type' => 'boolean'],
				],
			],
			'get' => ['type' => 'object'],
			default => null,
		};
	}//end buildOutputSchema()

	/**
	 * Narrow a schema's properties down to the ones a `search` verb declared
	 * as filters (REQ-DERIVED-004: only declared filters are honoured).
	 *
	 * @param array<string, mixed> $properties The schema's declared properties.
	 * @param array<string, mixed> $verbConfig The `search` verb's dialect config.
	 *
	 * @return array<string, mixed> The filter-eligible property subset.
	 */
	private function filterProperties(array $properties, array $verbConfig): array {
		$declared = ($verbConfig['filters'] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		$result = [];
		foreach ($declared as $name) {
			if (is_string($name) === true && array_key_exists($name, $properties) === true) {
				$result[$name] = $this->jsonSchemaSafe(property: $properties[$name]);
			}
		}

		return $result;
	}//end filterProperties()

	/**
	 * Reduce a schema property to keywords that are valid JSON Schema.
	 *
	 * 🔴 A tool's `inputSchema` leaves this instance and is validated by the
	 * vendor as strict JSON Schema draft 2020-12. OpenRegister's property
	 * definitions are NOT that: they carry dialect of our own, and one of those
	 * keywords is fatal.
	 *
	 * `$ref` is the one that bites. It is OpenRegister's RELATION marker —
	 * `{"type":"string","format":"uuid","$ref":"client"}` means "this uuid
	 * points at the client schema" — but to a JSON Schema validator `$ref` is a
	 * URI reference, and `"client"` resolves to nothing. Measured 2026-08-17
	 * against Anthropic:
	 *
	 *   400 tools.2.custom.input_schema: JSON schema is invalid.
	 *       It must match JSON Schema draft 2020-12
	 *
	 * `pipelinq.lead.search` declares `client` as a filter and was therefore
	 * UNCALLABLE BY ANY AGENT, no matter who granted it — while its sibling
	 * `pipelinq.client.search`, whose filters carry no `$ref`, worked. Twenty
	 * properties across that one app use the relation dialect, so this is a
	 * whole class of tools rather than one bad line.
	 *
	 * Fixed HERE rather than in the app registers: the dialect is correct where
	 * it is written and OpenRegister depends on it. What was wrong is emitting
	 * it into a document that promises to be JSON Schema.
	 *
	 * An allow-list, not a deny-list of `$ref`: the next dialect keyword added
	 * to a register would otherwise silently break every derived tool that used
	 * it, which is exactly how this arrived.
	 *
	 * @param mixed $property The declared property.
	 *
	 * @return array<string, mixed> The property, safe to publish.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
	 */
	private function jsonSchemaSafe(mixed $property): array {
		if (is_array($property) === false) {
			return ['type' => 'string'];
		}

		$safe = $this->allowedKeywords(property: $property);

		$safe = $this->jsonSchemaSafeNested(property: $property, safe: $safe);

		// A property with no usable type still has to be describable.
		if (isset($safe['type']) === false && isset($safe['enum']) === false) {
			$safe['type'] = 'string';
		}

		return $safe;
	}//end jsonSchemaSafe()

	/**
	 * The allow-listed JSON Schema keywords of a property, in allow-list order.
	 *
	 * @param array<string, mixed> $property The declared property.
	 *
	 * @return array<string, mixed> The accepted keywords.
	 */
	private function allowedKeywords(array $property): array {
		$safe = [];
		foreach (self::JSON_SCHEMA_KEYWORDS as $keyword) {
			if (array_key_exists($keyword, $property) === true) {
				$safe[$keyword] = $property[$keyword];
			}
		}

		return $safe;
	}//end allowedKeywords()

	/**
	 * Sanitise the nested shapes of a property.
	 *
	 * Split out of {@see jsonSchemaSafe()} to keep that method under the
	 * complexity threshold. The recursion is the point: without it the dialect
	 * simply reappears one level down, inside `items` or `properties`, and the
	 * published document is still not JSON Schema.
	 *
	 * @param array<string, mixed> $property The declared property.
	 * @param array<string, mixed> $safe     The keywords accepted so far.
	 *
	 * @return array<string, mixed> The accepted keywords plus sanitised nested shapes.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
	 */
	private function jsonSchemaSafeNested(array $property, array $safe): array {
		if (isset($property['items']) === true) {
			$safe['items'] = $this->jsonSchemaSafe(property: $property['items']);
		}

		if (isset($property['properties']) === true && is_array($property['properties']) === true) {
			$nested = [];
			foreach ($property['properties'] as $key => $value) {
				$nested[$key] = $this->jsonSchemaSafe(property: $value);
			}

			$safe['properties'] = $nested;
		}

		return $safe;
	}//end jsonSchemaSafeNested()

	/**
	 * Sanitise a whole property map for publication in a tool schema.
	 *
	 * @param array<string, mixed> $properties The declared properties.
	 *
	 * @return array<string, mixed> The sanitised map.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools)
	 */
	private function jsonSchemaSafeMap(array $properties): array {
		$safe = [];
		foreach ($properties as $name => $property) {
			$safe[$name] = $this->jsonSchemaSafe(property: $property);
		}

		return $safe;
	}//end jsonSchemaSafeMap()

}//end class

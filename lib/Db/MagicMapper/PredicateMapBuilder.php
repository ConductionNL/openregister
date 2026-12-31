<?php

/**
 * OpenRegister predicate map builder
 *
 * Builds a schema's predicate map from its JSON-LD context, so a SPARQL
 * predicate is the same IRI as the property's JSON-LD term, and narrows it to
 * what the calling user may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextServiceInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdRouteSlug;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\SchemaProperty;

/**
 * `PredicateMap::forSchema()`: the predicate map of a schema, for the current caller.
 *
 * A property maps to its vocabulary IRI when `configuration.jsonld.properties`
 * names one, else to its fragment term in the schema context; `rdf:type` maps
 * to the schema's `@type`. Metadata is limited to an allowlist; the owner,
 * groups and authorization columns never get a predicate. Encrypted,
 * write-only and `x-openregister-sparql: false` properties get none either.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
 */
class PredicateMapBuilder {
	use MagicColumnNameTrait;

	/**
	 * The metadata predicates and the metadata column each stands for (design decision 11).
	 *
	 * `or:urn` is computed from the uuid, so it stands for the uuid column.
	 *
	 * @var array<string, string>
	 */
	public const METADATA = [
		'register' => '_register',
		'schema' => '_schema',
		'urn' => '_uuid',
		'version' => '_version',
		'created' => '_created',
		'updated' => '_updated',
		'name' => '_name',
		'description' => '_description',
	];

	/**
	 * The unfiltered map of each schema built in this request, keyed like the context cache.
	 *
	 * @var array<string, PredicateMap>
	 */
	private array $cache = [];

	/**
	 * Constructor.
	 *
	 * @param JsonLdContextServiceInterface $contexts The JSON-LD context service (the single source of the IRIs).
	 * @param PropertyRbacHandlerInterface $access   Property-level read rights of the current user.
	 */
	public function __construct(
		private readonly JsonLdContextServiceInterface $contexts,
		private readonly PropertyRbacHandlerInterface $access,
	) {
	}//end __construct()

	/**
	 * The predicate map of a schema, narrowed to the properties the current user could read.
	 *
	 * A property whose read rule depends on the row's values is hidden for the
	 * whole schema: without a row it cannot be granted (fail closed).
	 *
	 * @param Register $register The register the schema is served under (its context URL).
	 * @param Schema   $schema   The schema.
	 *
	 * @return PredicateMap The caller's predicate map.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function forSchema(Register $register, Schema $schema): PredicateMap {
		$hidden = [];
		foreach (array_keys($this->namedProperties(schema: $schema)) as $name) {
			if ($this->callerMayRead(schema: $schema, property: (string)$name) === false) {
				$hidden[] = $this->sanitizeColumnName(name: (string)$name);
			}
		}

		return $this->unfiltered(register: $register, schema: $schema)->without(columns: $hidden);
	}//end forSchema()

	/**
	 * The schema's map before the caller's rights, built once per request and schema version.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return PredicateMap The unfiltered map.
	 */
	private function unfiltered(Register $register, Schema $schema): PredicateMap {
		$key = $register->getId() . ':' . $schema->getId() . ':' . ($schema->getUpdated()?->format('U') ?? '0');
		if (isset($this->cache[$key]) === false) {
			$context = $this->contexts->buildSchemaContext($register, $schema);
			$this->cache[$key] = new PredicateMap(
				typeIri: $this->expand(value: JsonLdRouteSlug::of(entity: $schema), context: $context),
				columns: $this->propertyPredicates(schema: $schema, context: $context) + $this->metadataPredicates(context: $context)
			);
		}

		return $this->cache[$key];
	}//end unfiltered()

	/**
	 * Column by predicate IRI for every property that may have a predicate.
	 *
	 * @param Schema               $schema  The schema.
	 * @param array<string, mixed> $context The schema's JSON-LD context.
	 *
	 * @return array<string, string> Column by predicate IRI.
	 */
	private function propertyPredicates(Schema $schema, array $context): array {
		$columns = [];
		foreach ($this->namedProperties(schema: $schema) as $name => $definition) {
			$column = $this->sanitizeColumnName(name: $name);
			if ($this->hasPredicate(definition: $definition, column: $column) === false) {
				continue;
			}

			$iri = $this->termIri(term: ($context[$name] ?? null), context: $context);
			if ($iri !== null && isset($columns[$iri]) === false) {
				$columns[$iri] = $column;
			}
		}

		return $columns;
	}//end propertyPredicates()

	/**
	 * Column by predicate IRI for the metadata allowlist.
	 *
	 * The `or:` prefix comes from the schema's own context, which always defines it.
	 *
	 * @param array<string, mixed> $context The schema's JSON-LD context.
	 *
	 * @return array<string, string> Column by predicate IRI.
	 */
	private function metadataPredicates(array $context): array {
		$namespace = (string) ($context['or'] ?? '');
		$columns   = [];
		foreach (self::METADATA as $term => $column) {
			$columns[$namespace . $term] = $column;
		}

		return $columns;
	}//end metadataPredicates()

	/**
	 * The schema's properties with a non-empty string name, definitions as arrays.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, array<mixed>> Definition by property name.
	 */
	private function namedProperties(Schema $schema): array {
		$properties = [];
		foreach ($schema->getProperties() as $name => $definition) {
			if (is_string($name) === true && $name !== '') {
				$properties[$name] = $this->definitionArray(definition: $definition);
			}
		}

		return $properties;
	}//end namedProperties()

	/**
	 * A property definition as an array; anything else counts as an empty definition.
	 *
	 * @param mixed $definition The definition.
	 *
	 * @return array<mixed> The definition, or [].
	 */
	private function definitionArray(mixed $definition): array {
		if (is_array($definition) === false) {
			return [];
		}

		return $definition;
	}//end definitionArray()

	/**
	 * Whether a property may have a predicate at all: not encrypted, not
	 * write-only, not opted out, and not named like a metadata column.
	 *
	 * @param array<mixed> $definition The property definition.
	 * @param string       $column     The property's column.
	 *
	 * @return bool True when it may have a predicate.
	 */
	private function hasPredicate(array $definition, string $column): bool {
		return ($definition['x-openregister-encrypted'] ?? null) !== true
			&& ($definition['writeOnly'] ?? null) !== true
			&& ($definition['x-openregister-sparql'] ?? null) !== false
			&& str_starts_with($column, '_') === false;
	}//end hasPredicate()

	/**
	 * Whether the current user may read a property on every row the map is used for.
	 *
	 * @param Schema $schema   The schema.
	 * @param string $property The property name.
	 *
	 * @return bool False when a rule hides it, or when its rule depends on row values.
	 */
	private function callerMayRead(Schema $schema, string $property): bool {
		return $this->access->couldReadProperty(schema: $schema, property: $property) === true
			&& $this->access->canReadProperty(
				property: new SchemaProperty(schema: $schema, name: $property),
				request: new PropertyAccessRequest(object: [])
			) === true;
	}//end callerMayRead()

	/**
	 * The absolute IRI of a context term definition (a string or `{"@id": ...}`).
	 *
	 * @param mixed                $term    The term definition.
	 * @param array<string, mixed> $context The context it lives in.
	 *
	 * @return string|null The IRI, or null when the term has none.
	 */
	private function termIri(mixed $term, array $context): ?string {
		if (is_array($term) === true) {
			$term = ($term['@id'] ?? null);
		}

		if (is_string($term) === false || $term === '') {
			return null;
		}

		return $this->expand(value: $term, context: $context);
	}//end termIri()

	/**
	 * Expand a term, a compact IRI (`prefix:local`) or a vocabulary-relative
	 * name against a context; an absolute IRI is returned as it is.
	 *
	 * @param string               $value   The value.
	 * @param array<string, mixed> $context The context.
	 *
	 * @return string The expanded IRI.
	 */
	private function expand(string $value, array $context): string {
		$definition = ($context[$value] ?? null);
		if (is_string($definition) === true && $definition !== $value) {
			$value = $definition;
		}

		if (str_contains($value, ':') === true) {
			return $this->expandCompact(value: $value, context: $context);
		}

		$vocab = ($context['@vocab'] ?? null);
		if (is_string($vocab) === true) {
			return $vocab . $value;
		}

		return $value;
	}//end expand()

	/**
	 * Expand a compact IRI (`prefix:local`) whose prefix the context defines;
	 * an absolute IRI (`scheme://...`) or an unknown prefix is returned as it is.
	 *
	 * @param string               $value   A value that contains a colon.
	 * @param array<string, mixed> $context The context.
	 *
	 * @return string The expanded IRI.
	 */
	private function expandCompact(string $value, array $context): string {
		[$prefix, $local] = explode(':', $value, 2);
		$namespace = ($context[$prefix] ?? null);
		if (is_string($namespace) === true && str_starts_with($local, '//') === false) {
			return $namespace . $local;
		}

		return $value;
	}//end expandCompact()
}//end class

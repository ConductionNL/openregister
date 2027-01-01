<?php

/**
 * OpenRegister magic index declarations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectHandling;
use OCA\OpenRegister\Db\Schema;

/**
 * Reads which indexes a schema asks for: its defined properties, the default
 * equality index of a required property, the composite indexes it declares,
 * and the property kinds and flags that decide the other column indexes.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class MagicIndexDeclarations {
	/**
	 * The property types a required property gets an equality index for.
	 */
	private const EQUALITY_TYPES = ['string', 'integer', 'number', 'boolean'];

	/**
	 * A schema's property definitions; an entry that is not a definition has no column and is left out.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<array-key, array> The definitions by property name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function definedProperties(Schema $schema): array {
		return array_filter($schema->getProperties(), static fn (mixed $config): bool => is_array($config) === true);
	}//end definedProperties()

	/**
	 * Whether a property gets the default equality index: it is required, scalar,
	 * and no other index on its column serves an equality filter already.
	 *
	 * Required properties are what a client looks an object up by (`?name=...`),
	 * and without an index each such filter reads the whole table. A property
	 * opts out with `indexed: false`.
	 *
	 * @param Schema                     $schema   The schema.
	 * @param array{0: string, 1: array} $property Pair of property name and property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function wantsEqualityIndex(Schema $schema, array $property): bool {
		[$propertyName, $propertyConfig] = $property;
		if (in_array($propertyName, $schema->getRequired(), true) === false
			&& ($propertyConfig['required'] ?? false) !== true
		) {
			return false;
		}

		if (self::hasEqualityType(propertyConfig: $propertyConfig) === false) {
			return false;
		}

		return array_key_exists('indexed', $propertyConfig) === false
			&& ($propertyConfig['facetable'] ?? false) !== true;
	}//end wantsEqualityIndex()

	/**
	 * Whether a property's type takes an equality index. An untyped property's JSON
	 * column takes no btree index on PostgreSQL, so it never does.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property.
	 */
	private static function hasEqualityType(array $propertyConfig): bool {
		return UntypedProperty::applies(config: $propertyConfig) === false
			&& in_array(($propertyConfig['type'] ?? 'string'), self::EQUALITY_TYPES, true) === true;
	}//end hasEqualityType()

	/**
	 * The property lists of the composite indexes a schema declares, each naming at least two defined properties.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<list<string>> The property names of each index, in order.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public function compositeIndexColumns(Schema $schema): array {
		$declared   = (($schema->getConfiguration() ?? [])[Schema::INDEXES_ANNOTATION] ?? []);
		$properties = $schema->getProperties();
		if (is_array($declared) === false) {
			return [];
		}

		$indexes = [];
		foreach ($declared as $entry) {
			$names = $this->compositeEntryNames(entry: $entry, properties: $properties);
			if ($names !== null) {
				$indexes[] = $names;
			}
		}

		return $indexes;
	}//end compositeIndexColumns()

	/**
	 * The property names of one declared composite index; null unless it names at least two
	 * properties, each defined and none twice.
	 *
	 * @param mixed                $entry      One entry of `x-openregister-indexes`.
	 * @param array<array-key, mixed> $properties The schema's properties.
	 *
	 * @return list<string>|null The names, in order.
	 */
	private function compositeEntryNames(mixed $entry, array $properties): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$defined = fn (mixed $name): bool => $this->isDefinedProperty(name: $name, properties: $properties);
		$names   = array_values(array_unique(array_filter($entry, $defined)));
		if (count($names) < 2 || count($names) !== count($entry)) {
			return null;
		}

		return $names;
	}//end compositeEntryNames()

	/**
	 * Whether a composite index entry names a property the schema defines and a btree index can hold.
	 *
	 * An untyped property is stored in a JSON column, which takes no btree index on PostgreSQL, so an
	 * entry that names one declares no index.
	 *
	 * @param mixed                   $name       One name in the entry.
	 * @param array<array-key, mixed> $properties The schema's properties.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property.
	 */
	private function isDefinedProperty(mixed $name, array $properties): bool {
		return is_string($name) === true
			&& is_array($properties[$name] ?? null) === true
			&& UntypedProperty::applies(config: $properties[$name]) === false;
	}//end isDefinedProperty()

	/**
	 * Whether a property is a text property: a `string` that is not a date.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function isTextProperty(array $propertyConfig): bool {
		return ($propertyConfig['type'] ?? 'string') === 'string'
			&& in_array($propertyConfig['format'] ?? null, ['date', 'date-time'], true) === false;
	}//end isTextProperty()

	/**
	 * Whether a property is a single object reference that relates objects.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectHandling::relates() is a pure enum-style helper
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function isSingleRelation(array $propertyConfig): bool {
		$handling = ($propertyConfig['objectConfiguration'] ?? [])['handling'] ?? null;

		return ($propertyConfig['type'] ?? 'string') === 'object'
			&& isset($propertyConfig['$ref']) === true
			&& ObjectHandling::relates($handling) === true;
	}//end isSingleRelation()

	/**
	 * Whether a property asks for the `indexed` btree index of its own: it is
	 * indexed and not a facet, whose index already serves it.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property: its JSON column takes no btree index.
	 */
	public function wantsSortIndex(array $propertyConfig): bool {
		return UntypedProperty::applies(config: $propertyConfig) === false
			&& ($propertyConfig['indexed'] ?? false) === true
			&& ($propertyConfig['facetable'] ?? false) !== true;
	}//end wantsSortIndex()

	/**
	 * The flag a `lower()` index serves: the first of facetable, indexed and searchable the property sets.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return string|null The flag, or null when none is set any more.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function lowerIndexFlag(array $propertyConfig): ?string {
		foreach (['facetable', 'indexed', 'searchable'] as $flag) {
			if (($propertyConfig[$flag] ?? false) === true) {
				return $flag;
			}
		}

		return null;
	}//end lowerIndexFlag()
}//end class

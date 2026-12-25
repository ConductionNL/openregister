<?php

/**
 * MagicIndexDescriber: names the indexes a table carries and the property flag behind each.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;

/**
 * Describes the indexes on a magic table by the convention-named index each property flag asks for.
 */
class MagicIndexDescriber
{
	use MagicColumnNameTrait;

	/**
	 * The property flag each convention-named index kind serves, and its kind.
	 *
	 * @var array<string, array{kind: string, flag: string|null}>
	 */
	private const DESCRIBED_SUFFIXES = [
		'rel_idx' => ['kind' => 'btree', 'flag' => 'relation'],
		'arr_gin_idx' => ['kind' => 'gin', 'flag' => 'relation'],
		'facet_idx' => ['kind' => 'btree', 'flag' => 'facetable'],
		MagicTableIndexer::SORT_SUFFIX => ['kind' => 'btree', 'flag' => 'indexed'],
		'lower_idx' => ['kind' => 'btree', 'flag' => null],
		'trgm_idx' => ['kind' => 'trigram', 'flag' => 'searchable'],
		MagicTableIndexer::FOLDED_TRIGRAM_SUFFIX => ['kind' => 'trigram', 'flag' => 'searchable'],
		MagicTableIndexer::EQUALITY_SUFFIX => ['kind' => 'equality', 'flag' => 'required'],
	];

	/**
	 * Reads which indexes a schema and its property definitions ask for.
	 *
	 * @var MagicIndexDeclarations
	 */
	private readonly MagicIndexDeclarations $declarations;

	/**
	 * Build the describer.
	 */
	public function __construct() {
		$this->declarations = new MagicIndexDeclarations();
	}//end __construct()

	/**
	 * Every index on the table, with the property and flag that asked for it
	 * (modelling-property-index-switch D-4).
	 *
	 * A convention-named index on a column of this schema names its property,
	 * column, kind and flag. Any other index (a base index, a hand-made one, or
	 * one on a column the schema no longer has) is listed with kind `other`
	 * and no property or flag, so the list shows everything the table carries.
	 *
	 * @param MagicTableIndexRun $run      The pass, on the table.
	 * @param Schema             $schema   The schema whose properties ask for indexes.
	 * @param array<int, string> $existing The index names on the table.
	 *
	 * @return array<int, array{name: string, property: string|null, column: string|null, kind: string, flag: string|null}> By name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-property-can-ask-for-an-index-without-being-a-facet
	 */
	public function describe(MagicTableIndexRun $run, Schema $schema, array $existing): array {
		$known   = $this->knownIndexes(run: $run, schema: $schema);
		$indexes = [];
		foreach (array_values(array_unique($existing)) as $name) {
			$indexes[] = ['name' => $name] + ($known[$name] ?? ['property' => null, 'column' => null, 'kind' => 'other', 'flag' => null]);
		}

		usort($indexes, static fn (array $one, array $two): int => strcmp($one['name'], $two['name']));

		return $indexes;
	}//end describe()

	/**
	 * Every convention-named index the schema's properties could carry, described by name.
	 *
	 * @param MagicTableIndexRun $run    The pass, on the table.
	 * @param Schema             $schema The schema.
	 *
	 * @return array<string, array{property: string, column: string, kind: string, flag: string|null}>
	 */
	private function knownIndexes(MagicTableIndexRun $run, Schema $schema): array {
		$known = [];
		foreach ($this->declarations->definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$lowerFlag   = $this->declarations->lowerIndexFlag(propertyConfig: $propertyConfig);
			$owner       = ['property' => (string)$propertyName, 'column' => $run->column, 'lowerFlag' => $lowerFlag];
			foreach (self::DESCRIBED_SUFFIXES as $suffix => $described) {
				$known[$run->columnIndexName(suffix: $suffix)] = self::describedIndex(owner: $owner, described: $described);
			}
		}

		return $known;
	}//end knownIndexes()

	/**
	 * The description of one convention-named index of a property.
	 *
	 * @param array{property: string, column: string, lowerFlag: string|null} $owner     The property and its column.
	 * @param array{kind: string, flag: string|null}                          $described The index kind and the flag it serves.
	 *
	 * @return array{property: string, column: string, kind: string, flag: string|null}
	 */
	private static function describedIndex(array $owner, array $described): array {
		return [
			'property' => $owner['property'],
			'column' => $owner['column'],
			'kind' => $described['kind'],
			'flag' => ($described['flag'] ?? $owner['lowerFlag']),
		];
	}//end describedIndex()
}//end class

<?php

/**
 * BaseSet: a whole base read from another product, as a neutral set of tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;

/**
 * A base as one set of tables, the shape both an uploaded export archive and
 * a source adapter hand to the schema proposer.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseSet {

	/**
	 * The tables by name.
	 *
	 * @var array<string, BaseTable>
	 */
	public readonly array $tables;

	/**
	 * Constructor.
	 *
	 * @param string                $name   The base's name in the source product.
	 * @param string                $source The product it was read from (e.g. baserow).
	 * @param array<int, BaseTable> $tables The tables.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When two tables share a name or a link names no table in the set.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $source,
		array $tables,
	) {
		$byName = [];
		foreach ($tables as $table) {
			if (isset($byName[$table->name]) === true) {
				throw new InvalidArgumentException('The base holds two tables named "'.$table->name.'".');
			}

			$byName[$table->name] = $table;
		}

		self::refuseDanglingLinks(tables: $tables, byName: $byName);

		$this->tables = $byName;
	}//end __construct()

	/**
	 * Refuse a link column whose table is not in the set.
	 *
	 * @param array<int, BaseTable>    $tables The tables.
	 * @param array<string, BaseTable> $byName The same tables by name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a link names no table in the set.
	 */
	private static function refuseDanglingLinks(array $tables, array $byName): void {
		foreach ($tables as $table) {
			foreach ($table->columns as $column) {
				if ($column->isLink() === true && isset($byName[$column->linkTable]) === false) {
					throw new InvalidArgumentException(
						'Column "'.$table->name.'.'.$column->name.'" links to table "'.$column->linkTable.'", which is not in the base.'
					);
				}
			}
		}
	}//end refuseDanglingLinks()

	/**
	 * A table by name, or null when the set has none by that name.
	 *
	 * @param string $name The table name.
	 *
	 * @return BaseTable|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function table(string $name): ?BaseTable {
		return ($this->tables[$name] ?? null);
	}//end table()

	/**
	 * The same base with at most the first rows of each table, for a trial import.
	 *
	 * @param int $limit How many rows per table at most.
	 *
	 * @return BaseSet The trimmed base; links into rows left out are named as dangling by the proposer.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function firstRows(int $limit): BaseSet {
		$tables = [];
		foreach ($this->tables as $table) {
			$tables[] = new BaseTable(
				name: $table->name,
				columns: $table->columns,
				rows: array_slice($table->rows, 0, max(0, $limit), true),
				views: $table->views
			);
		}

		return new BaseSet(name: $this->name, source: $this->source, tables: $tables);
	}//end firstRows()
}//end class

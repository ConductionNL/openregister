<?php

/**
 * PlanClauses: the select list, ORDER BY and LIMIT a composed plan statement ends with.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;

/**
 * Renders the clauses of a plan's Project, Sort and Slice for one database platform.
 *
 * Every identifier it writes is checked to be a plain identifier and quoted for the
 * platform; LIMIT and OFFSET are integer literals. Nothing a plan names reaches the
 * SQL unchecked.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanClauses {

	/**
	 * A column name that can be written into SQL without escaping.
	 */
	private const COLUMN = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Constructor.
	 *
	 * @param ScanTable $dialect Quotes identifiers for the database platform.
	 */
	public function __construct(
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * A column reference, quoted for the platform.
	 *
	 * @param ColumnRef $ref The column.
	 *
	 * @return string The quoted `alias.column`.
	 *
	 * @throws InvalidPlan When the alias or the column is not a plain identifier.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function column(ColumnRef $ref): string {
		if (preg_match(self::COLUMN, $ref->alias) !== 1 || preg_match(self::COLUMN, $ref->column) !== 1) {
			throw new InvalidPlan(message: 'A column reference must name plain identifiers: '.$ref->name());
		}

		return $this->dialect->quoted(column: $ref->alias).'.'.$this->dialect->quoted(column: $ref->column);
	}//end column()

	/**
	 * The select list: the projected columns, or every column without a projection.
	 *
	 * @param Project|null $project The projection, or null.
	 *
	 * @return string The select list.
	 *
	 * @throws InvalidPlan When a projected column is not a plain identifier.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function columns(?Project $project): string {
		if ($project === null || $project->columns === []) {
			return '*';
		}

		return implode(', ', array_map(fn (ColumnRef $column): string => $this->column(ref: $column), $project->columns));
	}//end columns()

	/**
	 * The ORDER BY clause of a Sort, or an empty string without one.
	 *
	 * @param Sort|null $sort The sort.
	 *
	 * @return string The clause with its leading space.
	 *
	 * @throws InvalidPlan When a sort column is not a plain identifier.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function orderBy(?Sort $sort): string {
		if ($sort === null || $sort->keys === []) {
			return '';
		}

		$keys = [];
		foreach ($sort->keys as [$column, $descending]) {
			$keys[] = $this->column(ref: $column).self::direction(descending: $descending);
		}

		return ' ORDER BY '.implode(', ', $keys);
	}//end orderBy()

	/**
	 * Refuse a DISTINCT projection sorted by a column it does not select.
	 *
	 * Distinct rows have no single value of a column left out of the projection, so
	 * PostgreSQL refuses that ORDER BY and the other platforms pick one arbitrarily.
	 *
	 * @param PlanLayers $layers The plan's wrapping nodes.
	 *
	 * @return void
	 *
	 * @throws InvalidPlan When a sort column is not projected under Distinct.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function assertSortable(PlanLayers $layers): void {
		$selected = self::distinctlySelected(layers: $layers);
		if ($selected === null || $layers->sort === null) {
			return;
		}

		foreach ($layers->sort->keys as [$column]) {
			if (in_array($column->name(), $selected, true) === false) {
				throw new InvalidPlan(message: 'A distinct projection cannot be sorted by a column it does not select: '.$column->name());
			}
		}
	}//end assertSortable()

	/**
	 * The column names a distinct projection selects, or null when the plan is not distinct
	 * or selects every column.
	 *
	 * @param PlanLayers $layers The plan's wrapping nodes.
	 *
	 * @return array<int, string>|null
	 */
	private static function distinctlySelected(PlanLayers $layers): ?array {
		if ($layers->distinct === false || $layers->project === null || $layers->project->columns === []) {
			return null;
		}

		return array_map(static fn (ColumnRef $column): string => $column->name(), $layers->project->columns);
	}//end distinctlySelected()

	/**
	 * The LIMIT and OFFSET of a Slice, as integer literals, or an empty string without one.
	 *
	 * @param Slice|null $slice The slice.
	 *
	 * @return string The clause with its leading space.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function limit(?Slice $slice): string {
		if (self::slicesNothing(slice: $slice) === true) {
			return '';
		}

		// SQLite and MySQL need a LIMIT before an OFFSET; the largest signed 64-bit integer means none.
		$sql = ' LIMIT '.($slice->limit ?? PHP_INT_MAX);
		if ($slice->offset > 0) {
			$sql .= ' OFFSET '.$slice->offset;
		}

		return $sql;
	}//end limit()

	/**
	 * The sort direction keyword.
	 *
	 * @param bool $descending True for descending.
	 *
	 * @return string The keyword with its leading space.
	 */
	private static function direction(bool $descending): string {
		if ($descending === true) {
			return ' DESC';
		}

		return ' ASC';
	}//end direction()

	/**
	 * Whether a slice is absent or neither limits nor skips any row.
	 *
	 * @param Slice|null $slice The slice.
	 *
	 * @return bool True when there is nothing to add.
	 *
	 * @psalm-assert-if-false Slice $slice
	 */
	private static function slicesNothing(?Slice $slice): bool {
		return $slice === null || ($slice->limit === null && $slice->offset === 0);
	}//end slicesNothing()
}//end class

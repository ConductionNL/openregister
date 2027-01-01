<?php

/**
 * PlanGroupClauses: the select list and GROUP BY clause of a Group node.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\Aggregate;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;

/**
 * Compiles a plan's `Group` layer: its keys and aggregates as the select list, its keys as the
 * GROUP BY clause. SAMPLE is MIN, which returns one of the group's values; GROUP_CONCAT is
 * STRING_AGG on PostgreSQL and joins with a space, as SPARQL does.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
 */
final class PlanGroupClauses {

	/**
	 * An output name: a plain identifier, so it can be quoted without escaping.
	 */
	private const NAME = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the group clauses.
	 *
	 * @param PlanClauses $clauses The plan's column quoting.
	 * @param ScanTable   $dialect The database dialect.
	 */
	public function __construct(
		private readonly PlanClauses $clauses,
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * The select list of the plan: the group's keys and aggregates when it groups, else its projection.
	 *
	 * @param PlanLayers $layers The plan's layers.
	 *
	 * @return string
	 *
	 * @throws InvalidPlan When a projection sits over the group.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
	 */
	public function selectList(PlanLayers $layers): string {
		if ($layers->group === null) {
			return $this->clauses->columns(project: $layers->project);
		}

		if ($layers->project !== null) {
			throw new InvalidPlan(message: 'The plan composer does not compose a projection over a group yet; the group selects its keys and aggregates');
		}

		$parts = array_map(fn (ColumnRef $key): string => $this->clauses->column(ref: $key), $layers->group->keys);
		foreach ($layers->group->aggregates as $aggregate) {
			$parts[] = $this->aggregate(aggregate: $aggregate).' AS '.$this->name(name: $aggregate->name);
		}

		return implode(', ', $parts);
	}//end selectList()

	/**
	 * The GROUP BY clause, or nothing when the plan does not group by a key.
	 *
	 * @param PlanLayers $layers The plan's layers.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
	 */
	public function groupBy(PlanLayers $layers): string {
		if ($layers->group === null || $layers->group->keys === []) {
			return '';
		}

		return ' GROUP BY '.implode(', ', array_map(fn (ColumnRef $key): string => $this->clauses->column(ref: $key), $layers->group->keys));
	}//end groupBy()

	/**
	 * One aggregate in the dialect's SQL.
	 *
	 * @param Aggregate $aggregate The aggregate.
	 *
	 * @return string
	 */
	private function aggregate(Aggregate $aggregate): string {
		return match ($aggregate->function) {
			'SAMPLE' => 'MIN('.$this->argument(aggregate: $aggregate).')',
			'GROUP_CONCAT' => $this->concat(aggregate: $aggregate),
			default => $aggregate->function.'('.$this->argument(aggregate: $aggregate).')',
		};
	}//end aggregate()

	/**
	 * The aggregate's argument: its column, DISTINCT when asked, or every row.
	 *
	 * @param Aggregate $aggregate The aggregate.
	 *
	 * @return string
	 */
	private function argument(Aggregate $aggregate): string {
		if ($aggregate->column === null) {
			return '*';
		}

		return self::distinct(aggregate: $aggregate).$this->clauses->column(ref: $aggregate->column);
	}//end argument()

	/**
	 * GROUP_CONCAT in the dialect, joining the values with a space.
	 *
	 * @param Aggregate $aggregate The aggregate.
	 *
	 * @return string
	 *
	 * @throws InvalidPlan When a distinct GROUP_CONCAT is asked of SQLite, which takes no separator with DISTINCT.
	 */
	private function concat(Aggregate $aggregate): string {
		$column = $this->clauses->column(ref: $aggregate->column ?? throw new InvalidPlan(message: 'GROUP_CONCAT needs a column'));
		if ($this->dialect->isPostgres() === true) {
			return 'STRING_AGG('.self::distinct(aggregate: $aggregate).'CAST('.$column.' AS TEXT), \' \')';
		}

		if ($this->dialect->platform === 'mysql') {
			return 'GROUP_CONCAT('.self::distinct(aggregate: $aggregate).$column.' SEPARATOR \' \')';
		}

		if ($aggregate->isDistinct() === true) {
			throw new InvalidPlan(message: 'SQLite cannot join distinct values with a space: GROUP_CONCAT takes no separator with DISTINCT');
		}

		return 'GROUP_CONCAT('.$column.', \' \')';
	}//end concat()

	/**
	 * DISTINCT and a space when the aggregate asks for it.
	 *
	 * @param Aggregate $aggregate The aggregate.
	 *
	 * @return string
	 */
	private static function distinct(Aggregate $aggregate): string {
		if ($aggregate->isDistinct() === true) {
			return 'DISTINCT ';
		}

		return '';
	}//end distinct()

	/**
	 * An output name, quoted.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 *
	 * @throws InvalidPlan When it is not a plain identifier.
	 */
	private function name(string $name): string {
		if (preg_match(self::NAME, $name) !== 1) {
			throw new InvalidPlan(message: 'An aggregate must be named a plain identifier: '.$name);
		}

		return $this->dialect->quoted(column: $name);
	}//end name()
}//end class

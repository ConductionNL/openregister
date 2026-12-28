<?php

/**
 * Aggregate: one aggregate a Group node computes per group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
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

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * One aggregate of a `Group`: COUNT, SUM, MIN, MAX, AVG, SAMPLE or GROUP_CONCAT over a column,
 * or COUNT over the rows when no column is named.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
 */
final class Aggregate {

	/**
	 * The aggregate functions a group computes.
	 */
	public const FUNCTIONS = ['COUNT', 'SUM', 'MIN', 'MAX', 'AVG', 'SAMPLE', 'GROUP_CONCAT'];

	/**
	 * Whether only distinct values are aggregated.
	 *
	 * @var boolean
	 */
	private bool $distinct = false;

	/**
	 * Build an aggregate.
	 *
	 * @param string         $function One of FUNCTIONS.
	 * @param string         $name     The output column the aggregate is selected as.
	 * @param ColumnRef|null $column   The column aggregated, or null for COUNT over the rows.
	 *
	 * @throws InvalidPlan When the function is unknown, or only COUNT may go without a column.
	 */
	public function __construct(
		public readonly string $function,
		public readonly string $name,
		public readonly ?ColumnRef $column = null,
	) {
		if (in_array($function, self::FUNCTIONS, true) === false) {
			throw new InvalidPlan('Unknown aggregate '.$function);
		}

		if ($column === null && $function !== 'COUNT') {
			throw new InvalidPlan('Only COUNT aggregates without a column');
		}
	}//end __construct()

	/**
	 * Build an aggregate over the distinct values of a column, such as COUNT(DISTINCT ?x).
	 *
	 * @param string    $function One of FUNCTIONS.
	 * @param string    $name     The output column the aggregate is selected as.
	 * @param ColumnRef $column   The column aggregated.
	 *
	 * @return self
	 *
	 * @throws InvalidPlan When the function is unknown.
	 */
	public static function ofDistinct(string $function, string $name, ColumnRef $column): self {
		$aggregate           = new self(function: $function, name: $name, column: $column);
		$aggregate->distinct = true;

		return $aggregate;
	}//end ofDistinct()

	/**
	 * Whether only distinct values are aggregated.
	 *
	 * @return boolean
	 */
	public function isDistinct(): bool {
		return $this->distinct;
	}//end isDistinct()
}//end class

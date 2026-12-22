<?php

/**
 * OpenRegister aggregate having filter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\Aggregation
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

namespace OCA\OpenRegister\Search\Service\Aggregation;

use InvalidArgumentException;

/**
 * Parses and applies the `having` filter of an aggregation report.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */
final class AggregateHaving {

	/**
	 * The `having` operators.
	 *
	 * @var array<int, string>
	 */
	public const OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte'];

	/**
	 * Per `having` operator, the outcomes of `figure <=> operand` it holds for.
	 *
	 * @var array<string, list<int>>
	 */
	private const HOLDING_ORDERS = [
		'eq' => [0],
		'ne' => [-1, 1],
		'gt' => [1],
		'gte' => [0, 1],
		'lt' => [-1],
		'lte' => [-1, 0],
	];

	/**
	 * Parse the `having` param: `having[count][gt]=10`, or `having[count]=10`
	 * for equality.
	 *
	 * @param mixed              $raw     The raw `having` param.
	 * @param array<int, string> $columns The metric columns the rows carry.
	 *
	 * @return array<string, array<string, float>> Column => operator => operand.
	 *
	 * @throws InvalidArgumentException When it names an unknown column or operator, or an operand is not a number.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function parse(mixed $raw, array $columns): array {
		if (self::isBlank(raw: $raw) === true) {
			return [];
		}

		if (is_array($raw) === false) {
			throw new InvalidArgumentException('`having` MUST name a metric, e.g. having[count][gt]=10');
		}

		$having = [];
		foreach ($raw as $column => $condition) {
			self::assertMetricColumn(column: (string)$column, columns: $columns);
			$having[(string)$column] = self::parseCondition(column: (string)$column, condition: $condition);
		}

		return $having;
	}//end parse()

	/**
	 * Whether the raw `having` param is absent: null, an empty string or an empty array.
	 *
	 * @param mixed $raw The raw `having` param.
	 *
	 * @return bool
	 */
	private static function isBlank(mixed $raw): bool {
		return $raw === null || $raw === '' || $raw === [];
	}//end isBlank()

	/**
	 * Refuse a `having` column that is not one of the metric columns.
	 *
	 * @param string             $column  The named column.
	 * @param array<int, string> $columns The metric columns the rows carry.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the column is not a metric column.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private static function assertMetricColumn(string $column, array $columns): void {
		if (in_array($column, $columns, true) === false) {
			throw new InvalidArgumentException(
				sprintf('`having` names "%s", which is not one of the metrics (%s)', $column, implode(', ', $columns))
			);
		}
	}//end assertMetricColumn()

	/**
	 * One metric's `having` condition: an operator map, or a bare number for equality.
	 *
	 * @param string $column    The metric column.
	 * @param mixed  $condition The raw condition.
	 *
	 * @return array<string, float> Operator => operand.
	 *
	 * @throws InvalidArgumentException When an operator is unknown or an operand is not a number.
	 */
	private static function parseCondition(string $column, mixed $condition): array {
		if (is_array($condition) === false) {
			$condition = ['eq' => $condition];
		}

		$parsed = [];
		foreach ($condition as $operator => $operand) {
			self::assertOperator(operator: (string)$operator);
			if (is_numeric($operand) === false) {
				throw new InvalidArgumentException(sprintf('`having[%s][%s]` MUST be a number', $column, (string)$operator));
			}

			$parsed[(string)$operator] = (float)$operand;
		}

		return $parsed;
	}//end parseCondition()

	/**
	 * Refuse a `having` operator this envelope does not know.
	 *
	 * @param string $operator The operator.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the operator is unknown.
	 */
	private static function assertOperator(string $operator): void {
		if (in_array($operator, self::OPERATORS, true) === false) {
			throw new InvalidArgumentException(
				sprintf('`having` operator "%s" MUST be one of %s', $operator, implode(', ', self::OPERATORS))
			);
		}
	}//end assertOperator()

	/**
	 * The rows every `having` condition holds for; a null figure holds for none.
	 *
	 * @param array<int, array<string, mixed>>    $rows   The rows.
	 * @param array<string, array<string, float>> $having The parsed conditions.
	 *
	 * @return array<int, array<string, mixed>> The kept rows, in order.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function apply(array $rows, array $having): array {
		if ($having === []) {
			return $rows;
		}

		$kept = [];
		foreach ($rows as $row) {
			if (self::holds(row: $row, having: $having) === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end apply()

	/**
	 * Whether every condition holds for one row.
	 *
	 * @param array<string, mixed>                $row    The row.
	 * @param array<string, array<string, float>> $having The conditions.
	 *
	 * @return bool
	 */
	private static function holds(array $row, array $having): bool {
		foreach ($having as $column => $conditions) {
			$figure = ($row[$column] ?? null);
			if (is_numeric($figure) === false) {
				return false;
			}

			if (self::figureHolds(figure: (float)$figure, conditions: $conditions) === false) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * Whether every operator/operand condition holds for one figure.
	 *
	 * @param float                $figure     The row's figure.
	 * @param array<string, float> $conditions Operator => operand.
	 *
	 * @return bool
	 */
	private static function figureHolds(float $figure, array $conditions): bool {
		foreach ($conditions as $operator => $operand) {
			$orders = (self::HOLDING_ORDERS[$operator] ?? self::HOLDING_ORDERS['lte']);
			if (in_array(($figure <=> $operand), $orders, true) === false) {
				return false;
			}
		}

		return true;
	}//end figureHolds()
}//end class

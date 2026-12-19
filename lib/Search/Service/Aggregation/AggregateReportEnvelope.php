<?php

/**
 * AggregateReportEnvelope — the reporting shape of an aggregation result.
 *
 * Turns the runner's `{groups: [{key|keys, value|values}]}` envelope into
 * the reporting API's `{results: [{<groupField>: ..., <metric>: ...}], total}`
 * rows, fills empty time buckets with zero, and applies the `having`
 * post-aggregation filter. It holds no state and reads nothing: the runner
 * has already applied the caller's access rules to the figures it gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Aggregation;

use InvalidArgumentException;
use OCA\OpenRegister\Support\NumericValue;

/**
 * Reshapes, gap-fills and post-filters an aggregation result for reporting.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */
final class AggregateReportEnvelope {

	/**
	 * The `having` operators and what each compares.
	 *
	 * @var array<int, string>
	 */
	public const HAVING_OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte'];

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
	 * The report's metadata group fields and the column each reads.
	 *
	 * @var array<string, string>
	 */
	public const SELF_FIELDS = [
		'@self.created' => '_created',
		'@self.updated' => '_updated',
	];

	/**
	 * The column a report's group field reads: `@self.created` is `_created`.
	 *
	 * @param string $field The group field as the caller wrote it.
	 *
	 * @return string The column the runner groups on.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function column(string $field): string {
		return (self::SELF_FIELDS[$field] ?? $field);
	}//end column()

	/**
	 * The runner's groups as report rows, one column per group field and
	 * one per metric.
	 *
	 * A metric column is named by its metric (`sum`) when only one entry
	 * uses that metric, else by the runner's own key (`sum_bedrag`).
	 *
	 * @param array<int, array<string, mixed>>                 $groups      The runner's groups.
	 * @param array<int, string>                               $groupFields The group fields, as the caller wrote them.
	 * @param array<int, array{metric: string, field: mixed}> $metrics     The metric entries, primary first.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function rows(array $groups, array $groupFields, array $metrics): array {
		$names = self::metricNames(metrics: $metrics);
		$rows = [];
		foreach ($groups as $group) {
			$metricColumns = self::metricColumns(values: self::groupValues(group: $group, names: $names), names: $names);
			$rows[]        = array_replace(self::keyColumns(group: $group, groupFields: $groupFields), $metricColumns);
		}

		return $rows;
	}//end rows()

	/**
	 * A group's metric values by runner key: its `values`, else its single `value` under the first metric.
	 *
	 * @param array<string, mixed>  $group The runner's group.
	 * @param array<string, string> $names Runner key => column name.
	 *
	 * @return array<int|string, mixed> Runner key => value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private static function groupValues(array $group, array $names): array {
		if (isset($group['values']) === true && is_array($group['values']) === true) {
			return $group['values'];
		}

		return [(string)reset($names) => ($group['value'] ?? null)];
	}//end groupValues()

	/**
	 * Metric values keyed by their column name; a key without a known name keeps the runner's key.
	 *
	 * @param array<int|string, mixed> $values Runner key => value.
	 * @param array<string, string>    $names  Runner key => column name.
	 *
	 * @return array<string, mixed> Column => value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private static function metricColumns(array $values, array $names): array {
		$columns = [];
		foreach ($values as $runnerKey => $value) {
			$columns[($names[$runnerKey] ?? (string)$runnerKey)] = $value;
		}

		return $columns;
	}//end metricColumns()

	/**
	 * The report's total: the sum of the count column when count is one of
	 * the metrics, else the number of rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows, before `having`.
	 *
	 * @return int|float The total.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function total(array $rows): int|float {
		$total = 0;
		$hasCount = false;
		foreach ($rows as $row) {
			$count = self::countOf(row: $row);
			if ($count !== null) {
				$hasCount = true;
				$total    = NumericValue::add(left: $total, right: $count);
			}
		}

		if ($hasCount === false) {
			return count($rows);
		}

		return $total;
	}//end total()

	/**
	 * A row's count figure: null when it has no count column, 0 when the figure is not a number.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return int|float|null The count.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private static function countOf(array $row): int|float|null {
		if (array_key_exists(AggregationQuery::METRIC_COUNT, $row) === false) {
			return null;
		}

		if (is_numeric($row[AggregationQuery::METRIC_COUNT]) === false) {
			return 0;
		}

		return NumericValue::of(value: $row[AggregationQuery::METRIC_COUNT]);
	}//end countOf()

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
	public static function parseHaving(mixed $raw, array $columns): array {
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
	}//end parseHaving()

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
		if (in_array($operator, self::HAVING_OPERATORS, true) === false) {
			throw new InvalidArgumentException(
				sprintf('`having` operator "%s" MUST be one of %s', $operator, implode(', ', self::HAVING_OPERATORS))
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
	public static function applyHaving(array $rows, array $having): array {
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
	}//end applyHaving()

	/**
	 * The metric column names, keyed by the runner's key for each entry.
	 *
	 * @param array<int, array{metric: string, field: mixed}> $metrics The metric entries.
	 *
	 * @return array<string, string> Runner key => column name.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The runner's own key rule, read rather than copied.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function metricNames(array $metrics): array {
		$uses = array_count_values(array_map(static fn (array $entry): string => $entry['metric'], $metrics));
		$names = [];
		foreach ($metrics as $entry) {
			$runnerKey = AggregationQuery::metricResponseKey(metric: $entry['metric'], field: self::fieldOf(entry: $entry));
			$names[$runnerKey] = $runnerKey;
			if ($uses[$entry['metric']] === 1) {
				$names[$runnerKey] = $entry['metric'];
			}
		}

		return $names;
	}//end metricNames()

	/**
	 * A metric entry's field when it is a string, else null.
	 *
	 * @param array{metric: string, field: mixed} $entry The metric entry.
	 *
	 * @return string|null The field.
	 */
	private static function fieldOf(array $entry): ?string {
		if (is_string($entry['field'] ?? null) === true) {
			return $entry['field'];
		}

		return null;
	}//end fieldOf()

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

	/**
	 * A group's key as report columns, named by the group fields.
	 *
	 * @param array<string, mixed> $group       The runner's group.
	 * @param array<int, string>   $groupFields The group fields as the caller wrote them.
	 *
	 * @return array<string, mixed>
	 */
	private static function keyColumns(array $group, array $groupFields): array {
		if (isset($group['keys']) === true && is_array($group['keys']) === true) {
			$columns = [];
			foreach ($groupFields as $field) {
				$columns[$field] = ($group['keys'][self::column(field: $field)] ?? ($group['keys'][$field] ?? null));
			}

			return $columns;
		}

		return [($groupFields[0] ?? 'key') => ($group['key'] ?? null)];
	}//end keyColumns()
}//end class

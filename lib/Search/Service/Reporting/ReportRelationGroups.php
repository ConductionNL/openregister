<?php

/**
 * OpenRegister ReportRelationGroups
 *
 * Counts a grouped section per value of a related object's field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section whose `groupBy` is a relation path, counted over the rows.
 *
 * The related objects are read once per section (ReportRelationPaths). An
 * object without a readable related value counts under `unknown`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationGroups {

	/**
	 * The group an object without a readable related value counts under.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * The metrics that read a field of the source objects.
	 *
	 * @var list<string>
	 */
	private const FIELD_METRICS = [
		AggregationQuery::METRIC_SUM,
		AggregationQuery::METRIC_AVG,
		AggregationQuery::METRIC_MIN,
		AggregationQuery::METRIC_MAX,
	];

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader     $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths $paths  Fills the relation path on those objects.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ReportRelationPaths $paths,
	) {
	}//end __construct()

	/**
	 * Whether a section's `groupBy` is a relation path this class counts.
	 *
	 * @param string $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function groupsBy(string $groupBy): bool {
		return ReportRelationPaths::split(field: $groupBy) !== null;
	}//end groupsBy()

	/**
	 * The metric per value of the section's relation path, as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * A count counts the objects; `sum`, `avg`, `min` and `max` read a plain field of the source objects. A group
	 * without a single numeric value of that field has the value `null` for `avg`, `min` and `max`, and `0` for `sum`.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter}`: the section, whose `groupBy` is a relation path,
	 *                                     and the source filter narrowed to the period.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 *
	 * @throws InvalidArgumentException When the section asks for a metric other than count, sum, avg, min or max,
	 *                                  or names no plain field for it.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	public function groups(ReportSectionSource $source, array $call): array {
		$metric = (string)($call['section']['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = self::metricField(metric: $metric, section: (array)$call['section']);
		$path = (string)$call['section']['groupBy'];
		$values = [];
		$read = ['paths' => [$path], 'field' => $field, 'filter' => $call['filter']] + self::relationFilter(call: $call);
		$rows = $this->filledRows(source: $source, read: $read);
		foreach ($rows as $row) {
			$key = self::groupKey(value: ($row[$path] ?? ReportRowFields::valueOf(row: $row, field: $path)));
			$values[$key] = array_merge(($values[$key] ?? []), self::valueOf(row: $row, field: $field));
		}

		return self::sorted(counts: self::aggregated(metric: $metric, values: $values));
	}//end groups()

	/**
	 * The metric over all of a section's objects that meet its relation-path filter and date: a total section's one value.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`: the section, the database filter, the
	 *                                     ReportRelationRowFilter and the period.
	 *
	 * @return int|float|null The count, or the field's sum, average, minimum or maximum.
	 *
	 * @throws InvalidArgumentException When the metric is not count, sum, avg, min or max, or names no plain field for it.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function total(ReportSectionSource $source, array $call): int|float|null {
		$metric = (string)($call['section']['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = self::metricField(metric: $metric, section: (array)$call['section']);
		$values = [];
		$read = ['paths' => [], 'field' => $field, 'filter' => $call['filter']] + self::relationFilter(call: $call);
		foreach ($this->filledRows(source: $source, read: $read) as $row) {
			$values = array_merge($values, self::valueOf(row: $row, field: $field));
		}

		return self::aggregate(metric: $metric, values: $values);
	}//end total()

	/**
	 * A calculated metric's value over the objects its relation-path filter and date keep.
	 *
	 * The expression is evaluated twice: once to learn the fields and conditions it reads, then, after one read of
	 * the kept rows, to answer each COUNT, SUM, AVG, MIN and MAX (with its own condition) from those rows.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`.
	 *
	 * @return float|null The value, or null when an aggregation has none or it divides by zero.
	 *
	 * @throws InvalidArgumentException When the expression uses another call than COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function metricValue(ReportSectionSource $source, array $call): ?float {
		$expression = new ReportMetricExpression(expression: (string)($call['section']['expression'] ?? ''));
		$fields = [];
		$expression->evaluate(
			aggregate: static function (string $metric, ?string $field, array $extra) use (&$fields): int {
				$fields = array_merge($fields, self::callFields(metric: $metric, field: $field, extra: $extra));
				return 1;
			}
		);
		$read = ['paths' => array_values(array_unique($fields)), 'field' => null, 'filter' => $call['filter']] + self::relationFilter(call: $call);
		$rows = $this->filledRows(source: $source, read: $read);

		return $expression->evaluate(
			aggregate: static function (string $metric, ?string $field, array $extra) use ($rows): int|float|null {
				$values = [];
				foreach ($rows as $row) {
					if (ReportRelationRowFilter::meetsFilter(row: $row, filter: $extra) === true) {
						$values = array_merge($values, self::valueOf(row: $row, field: $field));
					}
				}

				if ($metric !== AggregationQuery::METRIC_COUNT && $metric !== AggregationQuery::METRIC_SUM && $values === []) {
					return null;
				}

				return self::aggregate(metric: $metric, values: $values);
			}
		);
	}//end metricValue()

	/**
	 * A calculated metric per group over the objects its relation-path filter and date keep, as `[{key, value}]`.
	 *
	 * The expression's grouped evaluation (ReportMetricExpression::groupedValues) runs twice: once to learn the
	 * fields and conditions it reads, then, after one read of the kept rows, with each grouped aggregation answered
	 * from those rows. `groupBy` may be a plain field or a relation path.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`.
	 *
	 * @return array<int, array<string, mixed>> The groups, as a grouped metric section gives them.
	 *
	 * @throws InvalidArgumentException When the expression uses another call than COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function metricGroups(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		$fields = [(string)($section['groupBy'] ?? '')];
		$expression->groupedValues(
			run: static function (string $metric, ?string $field, array $extra) use (&$fields): array {
				$fields = array_merge($fields, self::callFields(metric: $metric, field: $field, extra: $extra));
				return [];
			},
			section: $section
		);
		$read = ['paths' => array_values(array_unique($fields)), 'field' => null, 'filter' => $call['filter']] + self::relationFilter(call: $call);
		$rows = $this->filledRows(source: $source, read: $read);

		return $expression->groupedValues(
			run: static function (string $metric, ?string $field, array $extra, string $groupBy) use ($rows): array {
				$values = [];
				foreach ($rows as $row) {
					if (ReportRelationRowFilter::meetsFilter(row: $row, filter: $extra) === true) {
						$key = self::groupKey(value: ($row[$groupBy] ?? ReportRowFields::valueOf(row: $row, field: $groupBy)));
						$values[$key] = array_merge(($values[$key] ?? []), self::valueOf(row: $row, field: $field));
					}
				}

				return self::sorted(counts: self::aggregated(metric: $metric, values: $values));
			},
			section: $section
		);
	}//end metricGroups()

	/**
	 * The fields one aggregation of a calculated metric reads: its own field and the fields of its condition.
	 *
	 * @param string               $metric The aggregation.
	 * @param string|null          $field  Its field, or null for a count.
	 * @param array<string, mixed> $extra  Its condition, as a filter.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When the aggregation is not COUNT, SUM, AVG, MIN or MAX.
	 */
	private static function callFields(string $metric, ?string $field, array $extra): array {
		if (in_array($metric, [AggregationQuery::METRIC_COUNT, ...self::FIELD_METRICS], true) === false) {
			throw new InvalidArgumentException('A metric section filtered through a relation path supports COUNT, SUM, AVG, MIN and MAX, not '.$metric);
		}

		return array_values(array_merge(array_filter([$field], 'is_string'), array_map('strval', array_keys($extra))));
	}//end callFields()

	/**
	 * How many objects fall in each bucket of a series, by the bucket's label, when the series filters or dates through a relation.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, rows, period, dateField, gap}`: the database filter, the
	 *                                     ReportRelationRowFilter, the period, the date field and the interval.
	 *
	 * @return array<string, int> The count per bucket label (`2026-03` for a month); buckets without an object are absent.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods::label() and ReportRelationPaths::split() are pure.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function seriesCounts(ReportSectionSource $source, array $call): array {
		$dateField = (string)$call['dateField'];
		$plainDate = null;
		if (ReportRelationPaths::split(field: $dateField) === null) {
			$plainDate = $dateField;
		}

		$read = ['paths' => [], 'field' => $plainDate, 'filter' => $call['filter']] + self::relationFilter(call: $call);
		$counts = [];
		foreach ($this->filledRows(source: $source, read: $read) as $row) {
			$date = ($row[$dateField] ?? null);
			if (is_string($date) === false || $date === '') {
				continue;
			}

			$label = AggregateReportPeriods::label(key: $date, gap: (string)$call['gap']);
			$counts[$label] = (($counts[$label] ?? 0) + 1);
		}

		return $counts;
	}//end seriesCounts()

	/**
	 * A relation-path section split by `columnBy`: the pivot of ReportPivotSection, with row and column totals.
	 *
	 * The row totals keep the section's listed `rows`; a cell holds the metric over the objects of one row and column
	 * value. `columnBy` may be a plain field or a relation path of its own.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter}`: the section, with a relation path `groupBy` and a `columnBy`,
	 *                                     and the source filter narrowed to the period.
	 *
	 * @return array{rows: list<string>, columns: list<string>, cells: list<array<string, mixed>>,
	 *               rowTotals: list<array<string, mixed>>, columnTotals: list<array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the section's metric or field is refused (see groups()).
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	public function pivot(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$values = $this->pivotValues(source: $source, call: $call + ['field' => self::metricField(metric: $metric, section: $section)]);
		$rowGroups = self::sorted(counts: self::aggregated(metric: $metric, values: $values['rows']));
		$rowTotals = (new ReportSectionRows())->withListedRows(groups: $rowGroups, rows: ($section['rows'] ?? []));
		$columnTotals = self::sorted(counts: self::aggregated(metric: $metric, values: $values['columns']));

		return [
			'rows' => array_column($rowTotals, 'key'),
			'columns' => array_column($columnTotals, 'key'),
			'cells' => self::cells(metric: $metric, values: $values['cells']),
			'rowTotals' => $rowTotals,
			'columnTotals' => $columnTotals,
		];
	}//end pivot()

	/**
	 * The pivot's cells: the metric per row and column value.
	 *
	 * @param string                                           $metric The metric.
	 * @param array<string, array<string, list<int|float>>> $values The values per row and column key.
	 *
	 * @return list<array{row: string, column: string, value: int|float|null}>
	 */
	private static function cells(string $metric, array $values): array {
		$cells = [];
		foreach ($values as $rowKey => $byColumn) {
			foreach (self::aggregated(metric: $metric, values: $byColumn) as $columnKey => $value) {
				$cells[] = ['row' => (string)$rowKey, 'column' => (string)$columnKey, 'value' => $value];
			}
		}

		return $cells;
	}//end cells()

	/**
	 * The values of a relation-path pivot per row, per column and per cell.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, field}`: the section, the filter and the metric's field.
	 *
	 * @return array{rows: array<string, list<int|float>>, columns: array<string, list<int|float>>,
	 *               cells: array<string, array<string, list<int|float>>>}
	 */
	private function pivotValues(ReportSectionSource $source, array $call): array {
		$fields = ['row' => (string)$call['section']['groupBy'], 'column' => (string)$call['section']['columnBy']];
		$values = ['rows' => [], 'columns' => [], 'cells' => []];
		$read = ['paths' => array_values($fields), 'field' => $call['field'], 'filter' => $call['filter']] + self::relationFilter(call: $call);
		foreach ($this->filledRows(source: $source, read: $read) as $row) {
			$rowKey = self::groupKey(value: ($row[$fields['row']] ?? null));
			$columnKey = self::groupKey(value: ($row[$fields['column']] ?? null));
			$own = self::valueOf(row: $row, field: $call['field']);
			$values['rows'][$rowKey] = array_merge(($values['rows'][$rowKey] ?? []), $own);
			$values['columns'][$columnKey] = array_merge(($values['columns'][$columnKey] ?? []), $own);
			$values['cells'][$rowKey][$columnKey] = array_merge(($values['cells'][$rowKey][$columnKey] ?? []), $own);
		}

		return $values;
	}//end pivotValues()

	/**
	 * What one object adds to its group: `1` for a count, its field's number, or nothing when the field holds none.
	 *
	 * @param array<string, mixed> $row   The object, with its relation paths filled.
	 * @param string|null          $field The metric's field, or null for a count.
	 *
	 * @return list<int|float>
	 */
	private static function valueOf(array $row, ?string $field): array {
		if ($field === null) {
			return [1];
		}

		$value = ($row[$field] ?? null);
		if (is_int($value) === true || is_float($value) === true) {
			return [$value];
		}

		return [];
	}//end valueOf()

	/**
	 * The metric of every group over its values.
	 *
	 * @param string                                $metric The metric.
	 * @param array<int|string, list<int|float>>    $values The values per group key.
	 *
	 * @return array<int|string, int|float|null>
	 */
	private static function aggregated(string $metric, array $values): array {
		return array_map(static fn (array $list): int|float|null => self::aggregate(metric: $metric, values: $list), $values);
	}//end aggregated()

	/**
	 * The plain field a relation-path section's metric reads, or null for a count.
	 *
	 * @param string               $metric  The section's metric.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the metric is not supported or names no plain field.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function metricField(string $metric, array $section): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT) {
			return null;
		}

		if (in_array($metric, self::FIELD_METRICS, true) === false) {
			throw new InvalidArgumentException('A section grouped by a relation path supports the metrics count, sum, avg, min and max, not "'.$metric.'"');
		}

		$field = ($section['field'] ?? null);
		if (self::isPlainField(field: $field) === false) {
			throw new InvalidArgumentException('A section grouped by a relation path with metric "'.$metric.'" needs a plain "field" of its own objects');
		}

		return $field;
	}//end metricField()

	/**
	 * Whether a section's `field` names a plain, non-empty field of its own objects.
	 *
	 * @param mixed $field The section's `field`.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true non-empty-string $field
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 */
	private static function isPlainField(mixed $field): bool {
		return is_string($field) === true && $field !== '' && ReportRelationPaths::split(field: $field) === null;
	}//end isPlainField()

	/**
	 * One group's metric over its values: the counted ones (count) or the field's numbers.
	 *
	 * @param string           $metric The metric.
	 * @param list<int|float>  $values The values of the group.
	 *
	 * @return int|float|null
	 */
	private static function aggregate(string $metric, array $values): int|float|null {
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			return array_sum($values);
		}

		if ($values === []) {
			return null;
		}

		return match ($metric) {
			AggregationQuery::METRIC_AVG => ((float)array_sum($values) / (float)count($values)),
			AggregationQuery::METRIC_MIN => min($values),
			AggregationQuery::METRIC_MAX => max($values),
			default => throw new InvalidArgumentException('A section grouped by a relation path does not support the metric "'.$metric.'"'),
		};
	}//end aggregate()

	/**
	 * The section's objects with the relation path filled in.
	 *
	 * @param ReportSectionSource                                              $source Where the section counts.
	 * @param array<string, mixed> $read The grouped fields (`paths`), the metric's own `field` and the `filter`; with
	 *                                   `rows` (ReportRelationRowFilter) and `period`, the rows are also filtered and
	 *                                   dated through their relation paths.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function filledRows(ReportSectionSource $source, array $read): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$filterPaths = [];
		if (isset($read['rows']) === true) {
			$filterPaths = $read['rows']->readPaths();
		}

		$paths = array_values(array_unique([...$read['paths'], ...$filterPaths]));
		$fields = $this->paths->sourceFields(fields: array_values(array_filter([...$paths, $read['field']], 'is_string')));
		$rows = iterator_to_array($this->reader->rows(register: $register, schema: $schema, filter: $read['filter'], fields: $fields), false);
		$filled = $this->paths->fill(source: (new ReportRelationSource(register: $register, schema: $schema))->reading(fields: $paths), rows: $rows);
		if (isset($read['rows'], $read['period']) === false) {
			return $filled;
		}

		return $read['rows']->kept(rows: $filled, period: $read['period']);
	}//end filledRows()

	/**
	 * The relation-path filter and period of a call, when the section filters or dates through a relation.
	 *
	 * @param array<string, mixed> $call The section call.
	 *
	 * @return array{rows?: ReportRelationRowFilter, period?: ReportPeriod}
	 */
	private static function relationFilter(array $call): array {
		if (($call['rows'] ?? null) instanceof ReportRelationRowFilter && ($call['period'] ?? null) instanceof ReportPeriod) {
			return ['rows' => $call['rows'], 'period' => $call['period']];
		}

		return [];
	}//end relationFilter()

	/**
	 * The values as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param array<string|int, int|float|null> $counts The value per key.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 */
	private static function sorted(array $counts): array {
		$hasUnknown = array_key_exists(self::UNKNOWN, $counts);
		$unknown = ($counts[self::UNKNOWN] ?? null);
		unset($counts[self::UNKNOWN]);
		ksort($counts, SORT_STRING);
		if ($hasUnknown === true) {
			$counts[self::UNKNOWN] = $unknown;
		}

		return array_map(
			static fn (int|string $key, int|float|null $count): array => ['key' => (string)$key, 'value' => $count],
			array_keys($counts),
			array_values($counts)
		);
	}//end sorted()

	/**
	 * The group a related value counts under; empty and non-scalar values are `unknown`.
	 *
	 * @param mixed $value The related value.
	 *
	 * @return string
	 */
	private static function groupKey(mixed $value): string {
		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (is_scalar($value) === false || (string)$value === '') {
			return self::UNKNOWN;
		}

		return (string)$value;
	}//end groupKey()
}//end class

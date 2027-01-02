<?php

/**
 * OpenRegister ReportRelationRowMetrics
 *
 * Totals, series counts and calculated metrics over the rows a relation-path filter and date keep.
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
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Answers a total, a series and a calculated metric from the rows ReportRelationGroups reads, fills and keeps.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The shared row helpers of ReportRelationGroups and ReportRelationRowFilter are pure.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */
final class ReportRelationRowMetrics {

	/**
	 * Constructor.
	 *
	 * @param ReportRelationGroups $groups Reads, fills and keeps the rows.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function __construct(
		private readonly ReportRelationGroups $groups,
	) {
	}//end __construct()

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
		$field = ReportRelationAggregates::metricField(metric: $metric, section: (array)$call['section']);
		$values = [];
		$read = ['paths' => [], 'field' => $field, 'filter' => $call['filter']] + ReportRelationAggregates::relationFilter(call: $call);
		foreach ($this->groups->filledRows(source: $source, read: $read) as $row) {
			$values = array_merge($values, ReportRelationAggregates::valueOf(row: $row, field: $field));
		}

		return ReportRelationAggregates::aggregate(metric: $metric, values: $values);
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
		$rows = $this->keptRows(source: $source, call: $call + ['fields' => self::valueFields(expression: $expression)]);

		return $expression->evaluate(
			aggregate: static fn (string $metric, ?string $field, array $extra): int|float|null => self::answer(
				metric: $metric,
				values: self::keptValues(rows: $rows, call: ['field' => $field, 'extra' => $extra])
			)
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
		$rows = $this->keptRows(source: $source, call: $call + ['fields' => self::groupedFields(expression: $expression, section: $section)]);

		return $expression->groupedValues(
			run: static fn (string $metric, ?string $field, array $extra, string $groupBy): array => ReportRelationAggregates::sorted(
				counts: ReportRelationAggregates::aggregated(
					metric: $metric,
					values: self::keptValuesByGroup(rows: $rows, call: ['field' => $field, 'extra' => $extra, 'groupBy' => $groupBy])
				)
			),
			section: $section
		);
	}//end metricGroups()

	/**
	 * The fields and conditions a calculated metric's expression reads, learned by evaluating it once.
	 *
	 * @param ReportMetricExpression $expression The expression.
	 *
	 * @return array<int, string>
	 *
	 * @throws InvalidArgumentException When the expression uses another call than COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function valueFields(ReportMetricExpression $expression): array {
		$fields = [];
		$expression->evaluate(
			aggregate: static function (string $metric, ?string $field, array $extra) use (&$fields): int {
				$fields = array_merge($fields, self::callFields(metric: $metric, call: ['field' => $field, 'extra' => $extra]));
				return 1;
			}
		);

		return $fields;
	}//end valueFields()

	/**
	 * The fields, conditions and group field a grouped calculated metric reads, learned by evaluating it once.
	 *
	 * @param ReportMetricExpression $expression The expression.
	 * @param array<string, mixed>   $section    The section, whose `groupBy` is read.
	 *
	 * @return array<int, string>
	 *
	 * @throws InvalidArgumentException When the expression uses another call than COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function groupedFields(ReportMetricExpression $expression, array $section): array {
		$fields = [(string)($section['groupBy'] ?? '')];
		$expression->groupedValues(
			run: static function (string $metric, ?string $field, array $extra) use (&$fields): array {
				$fields = array_merge($fields, self::callFields(metric: $metric, call: ['field' => $field, 'extra' => $extra]));
				return [];
			},
			section: $section
		);

		return $fields;
	}//end groupedFields()

	/**
	 * One aggregation of a calculated metric over its values; null when SUM-less aggregations have no value.
	 *
	 * @param string            $metric The aggregation.
	 * @param array<int, mixed> $values The values.
	 *
	 * @return int|float|null
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function answer(string $metric, array $values): int|float|null {
		if ($metric !== AggregationQuery::METRIC_COUNT && $metric !== AggregationQuery::METRIC_SUM && $values === []) {
			return null;
		}

		return ReportRelationAggregates::aggregate(metric: $metric, values: $values);
	}//end answer()

	/**
	 * The rows a calculated metric reads, after one read of the kept rows with the paths the metric names.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period, fields}`: `fields` are the fields and conditions the expression reads.
	 *
	 * @return array<int, array<string, mixed>> The filled, kept rows.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function keptRows(ReportSectionSource $source, array $call): array {
		$read = ['paths' => array_values(array_unique((array)$call['fields'])), 'field' => null, 'filter' => $call['filter']];
		$read += ReportRelationAggregates::relationFilter(call: $call);

		return $this->groups->filledRows(source: $source, read: $read);
	}//end keptRows()

	/**
	 * The values of a field in the rows that meet an aggregation's own condition.
	 *
	 * @param array<int, array<string, mixed>> $rows  The filled, kept rows.
	 * @param array<string, mixed>             $call `{field, extra}`: the aggregation's field (null for a count) and its condition, as a filter.
	 *
	 * @return array<int, mixed> The values.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function keptValues(array $rows, array $call): array {
		$values = [];
		foreach ($rows as $row) {
			if (ReportRelationRowFilter::meetsFilter(row: $row, filter: (array)$call['extra']) === true) {
				$values = array_merge($values, ReportRelationAggregates::valueOf(row: $row, field: $call['field']));
			}
		}

		return $values;
	}//end keptValues()

	/**
	 * The values of a field per group in the rows that meet an aggregation's own condition.
	 *
	 * @param array<int, array<string, mixed>> $rows The filled, kept rows.
	 * @param array<string, mixed>             $call `{field, extra, groupBy}`: the field, the condition and the group field.
	 *
	 * @return array<string, array<int, mixed>> The values, by group key.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function keptValuesByGroup(array $rows, array $call): array {
		$groupBy = (string)$call['groupBy'];
		$values = [];
		foreach ($rows as $row) {
			if (ReportRelationRowFilter::meetsFilter(row: $row, filter: (array)$call['extra']) === true) {
				$key = ReportRelationAggregates::groupKey(value: ($row[$groupBy] ?? ReportRowFields::valueOf(row: $row, field: $groupBy)));
				$values[$key] = array_merge(($values[$key] ?? []), ReportRelationAggregates::valueOf(row: $row, field: $call['field']));
			}
		}

		return $values;
	}//end keptValuesByGroup()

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

		$read = ['paths' => [], 'field' => $plainDate, 'filter' => $call['filter']] + ReportRelationAggregates::relationFilter(call: $call);

		$rows = $this->groups->filledRows(source: $source, read: $read);

		return self::bucketCounts(rows: $rows, call: ['dateField' => $dateField, 'gap' => (string)$call['gap']]);
	}//end seriesCounts()

	/**
	 * A series' metric per bucket label, and per column value when the section splits by `columnBy`.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, rows, period, dateField, gap, metric, field, columnBy}`: as seriesCounts()
	 *                                     takes it, plus the metric, its plain field (null for a count) and the column field or path (or null).
	 *
	 * @return array{
	 *     totals: array<string, int|float|null>,
	 *     cells: list<array{row: string, column: string, value: int|float|null}>,
	 *     columns: array<string, int|float|null>
	 * }
	 *         The metric over every row of a bucket, and its metric per bucket and column value.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods::label() and ReportRelationPaths::split() are pure.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	public function seriesMetric(ReportSectionSource $source, array $call): array {
		$rows = $this->groups->filledRows(source: $source, read: self::metricRead(call: $call));

		return self::answered(call: $call, values: self::bucketValues(rows: $rows, call: $call));
	}//end seriesMetric()

	/**
	 * What a series metric reads: the column and metric fields, the plain date field and the filter.
	 *
	 * @param array<string, mixed> $call As seriesMetric() takes it.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is pure.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function metricRead(array $call): array {
		$plainDate = null;
		if (ReportRelationPaths::split(field: (string)$call['dateField']) === null) {
			$plainDate = (string)$call['dateField'];
		}

		$paths = array_values(array_filter([($call['columnBy'] ?? null), ($call['field'] ?? null)], 'is_string'));

		return ['paths' => $paths, 'field' => $plainDate, 'filter' => $call['filter']] + ReportRelationAggregates::relationFilter(call: $call);
	}//end metricRead()

	/**
	 * The metric over each bucket's values, and over each bucket and column's values.
	 *
	 * @param array<string, mixed> $call   As seriesMetric() takes it.
	 * @param array<string, mixed> $values `{totals, cells, columns}` as bucketValues() gives them.
	 *
	 * @return array{totals: array<string, int|float|null>, cells: list<array<string, mixed>>, columns: array<string, int|float|null>}
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function answered(array $call, array $values): array {
		$metric = (string)$call['metric'];
		$flat = [];
		foreach ($values['cells'] as $label => $byColumn) {
			foreach (ReportRelationAggregates::aggregated(metric: $metric, values: $byColumn) as $column => $value) {
				$flat[] = ['row' => (string)$label, 'column' => (string)$column, 'value' => $value];
			}
		}

		return [
			'totals' => ReportRelationAggregates::aggregated(metric: $metric, values: $values['totals']),
			'cells' => $flat,
			'columns' => ReportRelationAggregates::aggregated(metric: $metric, values: $values['columns']),
		];
	}//end answered()

	/**
	 * The metric's values per bucket label, and per bucket and column value, rows without a date left out.
	 *
	 * @param array<int, array<string, mixed>> $rows The filled, kept rows.
	 * @param array<string, mixed>             $call As seriesMetric() takes it.
	 *
	 * @return array{totals: array<string, list<int|float>>, cells: array<string, array<string, list<int|float>>>, columns: array<string, array>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods::label() is pure.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function bucketValues(array $rows, array $call): array {
		$values = ['totals' => [], 'cells' => [], 'columns' => []];
		foreach ($rows as $row) {
			$date = ($row[(string)$call['dateField']] ?? null);
			if (is_string($date) === true && $date !== '') {
				$label = AggregateReportPeriods::label(key: $date, gap: (string)$call['gap']);
				$values = self::added(values: $values, entry: ['label' => $label, 'row' => $row, 'call' => $call]);
			}
		}

		return $values;
	}//end bucketValues()

	/**
	 * One row's values added to its bucket, and to its column of the bucket.
	 *
	 * @param array<string, mixed> $values `{totals, cells, columns}` so far.
	 * @param array<string, mixed> $entry  `{label, row, call}`: the bucket label, the row and the series call.
	 *
	 * @return array<string, mixed> The values with the row added.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The shared row helpers of ReportRelationAggregates are pure.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function added(array $values, array $entry): array {
		$label = (string)$entry['label'];
		$own = ReportRelationAggregates::valueOf(row: $entry['row'], field: ($entry['call']['field'] ?? null));
		$values['totals'][$label] = array_merge(($values['totals'][$label] ?? []), $own);
		$columnBy = ($entry['call']['columnBy'] ?? null);
		if ($columnBy !== null) {
			$column = ReportRelationAggregates::groupKey(value: ($entry['row'][$columnBy] ?? null));
			$values['cells'][$label][$column] = array_merge(($values['cells'][$label][$column] ?? []), $own);
			$values['columns'][$column] = array_merge(($values['columns'][$column] ?? []), $own);
		}

		return $values;
	}//end added()

	/**
	 * The rows counted per bucket label of their date, rows without a date left out.
	 *
	 * @param array<int, array<string, mixed>> $rows      The filled, kept rows.
	 * @param array<string, string>            $call      `{dateField, gap}`: the date field or relation path and the interval.
	 *
	 * @return array<string, int> The count per bucket label.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods::label() is pure.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function bucketCounts(array $rows, array $call): array {
		$dateField = (string)$call['dateField'];
		$counts = [];
		foreach ($rows as $row) {
			$date = ($row[$dateField] ?? null);
			if (is_string($date) === true && $date !== '') {
				$label = AggregateReportPeriods::label(key: $date, gap: (string)$call['gap']);
				$counts[$label] = (($counts[$label] ?? 0) + 1);
			}
		}

		return $counts;
	}//end bucketCounts()

	/**
	 * The fields one aggregation of a calculated metric reads: its own field and the fields of its condition.
	 *
	 * @param string               $metric The aggregation.
	 * @param array<string, mixed> $call   `{field, extra}`: its field (null for a count) and its condition, as a filter.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When the aggregation is not COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function callFields(string $metric, array $call): array {
		if (in_array($metric, [AggregationQuery::METRIC_COUNT, ...ReportRelationAggregates::FIELD_METRICS], true) === false) {
			throw new InvalidArgumentException('A metric section filtered through a relation path supports COUNT, SUM, AVG, MIN and MAX, not '.$metric);
		}

		return array_values(array_merge(array_filter([$call['field']], 'is_string'), array_map('strval', array_keys((array)$call['extra']))));
	}//end callFields()
}//end class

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
		$fields = [];
		$expression->evaluate(
			aggregate: static function (string $metric, ?string $field, array $extra) use (&$fields): int {
				$fields = array_merge($fields, self::callFields(metric: $metric, field: $field, extra: $extra));
				return 1;
			}
		);
		$read = ['paths' => array_values(array_unique($fields)), 'field' => null, 'filter' => $call['filter']];
		$read += ReportRelationAggregates::relationFilter(call: $call);
		$rows = $this->groups->filledRows(source: $source, read: $read);

		return $expression->evaluate(
			aggregate: static function (string $metric, ?string $field, array $extra) use ($rows): int|float|null {
				$values = [];
				foreach ($rows as $row) {
					if (ReportRelationRowFilter::meetsFilter(row: $row, filter: $extra) === true) {
						$values = array_merge($values, ReportRelationAggregates::valueOf(row: $row, field: $field));
					}
				}

				if ($metric !== AggregationQuery::METRIC_COUNT && $metric !== AggregationQuery::METRIC_SUM && $values === []) {
					return null;
				}

				return ReportRelationAggregates::aggregate(metric: $metric, values: $values);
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
		$read = ['paths' => array_values(array_unique($fields)), 'field' => null, 'filter' => $call['filter']];
		$read += ReportRelationAggregates::relationFilter(call: $call);
		$rows = $this->groups->filledRows(source: $source, read: $read);

		return $expression->groupedValues(
			run: static function (string $metric, ?string $field, array $extra, string $groupBy) use ($rows): array {
				$values = [];
				foreach ($rows as $row) {
					if (ReportRelationRowFilter::meetsFilter(row: $row, filter: $extra) === true) {
						$key = ReportRelationAggregates::groupKey(value: ($row[$groupBy] ?? ReportRowFields::valueOf(row: $row, field: $groupBy)));
						$values[$key] = array_merge(($values[$key] ?? []), ReportRelationAggregates::valueOf(row: $row, field: $field));
					}
				}

				return ReportRelationAggregates::sorted(counts: ReportRelationAggregates::aggregated(metric: $metric, values: $values));
			},
			section: $section
		);
	}//end metricGroups()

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
		$counts = [];
		foreach ($this->groups->filledRows(source: $source, read: $read) as $row) {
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
		if (in_array($metric, [AggregationQuery::METRIC_COUNT, ...ReportRelationAggregates::FIELD_METRICS], true) === false) {
			throw new InvalidArgumentException('A metric section filtered through a relation path supports COUNT, SUM, AVG, MIN and MAX, not '.$metric);
		}

		return array_values(array_merge(array_filter([$field], 'is_string'), array_map('strval', array_keys($extra))));
	}//end callFields()
}//end class

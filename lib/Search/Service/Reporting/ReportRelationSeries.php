<?php

/**
 * OpenRegister ReportRelationSeries
 *
 * A series section whose filter or date reads a relation path: counted, or a metric per bucket, split by a column.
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
 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Answers a relation-dated series: every bucket of the period, counted or with a metric, and split by `columnBy`.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationAggregates and AggregationQuery hold pure helpers.
 *
 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
 */
final class ReportRelationSeries {

	/**
	 * Constructor.
	 *
	 * @param ReportRelationGroups $groups Reads, fills and keeps the rows, and counts them.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(
		private readonly ReportRelationGroups $groups,
	) {
	}//end __construct()

	/**
	 * The series' data: one `{key, value}` per bucket in `groups`, none missing, and for `columnBy` its pivot and table.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, period}`.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When the metric is not count, sum, avg, min or max, or names no plain field.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	public function data(ReportSectionSource $source, array $call): array {
		$read = self::readOf(source: $source, call: $call);
		if ($read['metric'] === AggregationQuery::METRIC_COUNT && $read['columnBy'] === null) {
			$counts = $this->groups->seriesCounts(source: $source, call: $read);
			return ['groups' => self::filled(read: $read, values: $counts)];
		}

		$answer = $this->groups->seriesMetric(source: $source, call: $read);
		$series = self::filled(read: $read, values: $answer['totals']);
		if ($read['columnBy'] === null) {
			return ['groups' => $series];
		}

		return self::split(read: $read, parts: ['series' => $series, 'cells' => $answer['cells'], 'columnValues' => $answer['columns']]);
	}//end data()

	/**
	 * What the series reads and answers with: the filter, date, interval, metric, field and column.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, period}`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function readOf(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$filter = $call['rows']->databaseFilter(period: $call['period'], dateField: $source->dateField);
		$own = ['filter' => $filter, 'dateField' => $source->dateField, 'rows' => $call['rows'], 'period' => $call['period'], 'section' => $section];

		return ($own + self::metricOf(section: $section));
	}//end readOf()

	/**
	 * What the section asks for: the interval, metric, its plain field, the column and what an empty bucket holds.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function metricOf(array $section): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);

		return [
			'gap' => strtolower((string)($section['interval'] ?? 'month')),
			'metric' => $metric,
			'field' => ReportRelationAggregates::metricField(metric: $metric, section: $section),
			'columnBy' => self::columnBy(section: $section),
			'empty' => self::emptyValue(metric: $metric),
		];
	}//end metricOf()

	/**
	 * The section's `columnBy`, or null when it has none.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function columnBy(array $section): ?string {
		if (is_string($section['columnBy'] ?? null) === true) {
			return $section['columnBy'];
		}

		return null;
	}//end columnBy()

	/**
	 * What a bucket without rows holds: 0 for a count or a sum, nothing for the other metrics.
	 *
	 * @param string $metric The metric.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function emptyValue(string $metric): ?int {
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			return 0;
		}

		return null;
	}//end emptyValue()

	/**
	 * The period's buckets, each with its value from the answer.
	 *
	 * @param array<string, mixed> $read   The series read.
	 * @param array<string, mixed> $values The value per bucket label.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function filled(array $read, array $values): array {
		$series = $read['period']->labelledSeries(groups: [], gap: (string)$read['gap']);
		foreach ($series as $index => $bucket) {
			$series[$index]['value'] = ($values[(string)$bucket['key']] ?? $read['empty']);
		}

		return $series;
	}//end filled()

	/**
	 * A series split by `columnBy`: the buckets with their total, and the pivot and table of the split.
	 *
	 * @param array<string, mixed> $read  The series read.
	 * @param array<string, mixed> $parts `{series, cells, columnValues}`: the buckets with their total, the metric per bucket and column,
	 *                                    and the metric per column over all its rows.
	 *
	 * @return array<string, mixed> The section's data: its `groups`, `pivot` and `table`.
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function split(array $read, array $parts): array {
		$columns = array_values(array_unique(array_column($parts['cells'], 'column')));
		sort($columns);
		$pivot = [
			'rows' => array_column($parts['series'], 'key'),
			'columns' => $columns,
			'cells' => $parts['cells'],
			'rowTotals' => $parts['series'],
			'columnTotals' => self::columnTotals(read: $read, parts: ($parts + ['columns' => $columns])),
		];
		$section = ($read['section'] + ['groupBy' => (string)($read['section']['title'] ?? 'Period')]);

		return ['groups' => $parts['series'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
	}//end split()

	/**
	 * The metric of each column over all its rows, as the answer worked it out from the raw values.
	 *
	 * An average of the per-bucket averages would weight a bucket of one row like a bucket of nine.
	 *
	 * @param array<string, mixed> $read  The series read.
	 * @param array<string, mixed> $parts `{columnValues, columns}`.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function columnTotals(array $read, array $parts): array {
		$totals = [];
		foreach ($parts['columns'] as $column) {
			$value = ReportRelationAggregates::aggregate(metric: (string)$read['metric'], values: []);
			if (array_key_exists($column, $parts['columnValues']) === true) {
				$value = $parts['columnValues'][$column];
			}

			$totals[] = ['key' => $column, 'value' => $value];
		}

		return $totals;
	}//end columnTotals()
}//end class

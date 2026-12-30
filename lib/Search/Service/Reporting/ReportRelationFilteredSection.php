<?php

/**
 * OpenRegister ReportRelationFilteredSection
 *
 * Renders a section whose filter or date field reads a relation path.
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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A series, total, grouped, pivot or metric section counted from the rows a relation-path filter and date keep.
 *
 * The database cannot filter or date a row by its related object, so these sections are answered by the
 * relation reader (ReportRelationGroups) from the rows it reads, fills and keeps.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationAggregates holds pure helpers.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */
final class ReportRelationFilteredSection {

	/**
	 * Constructor.
	 *
	 * @param ReportRelationGroups $groups Reads, fills and keeps the rows, and counts them.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function __construct(
		private readonly ReportRelationGroups $groups,
	) {
	}//end __construct()

	/**
	 * The section's data, as ReportSectionQuery::data() answers it for a section without relation-path filters.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, period}`: the section, the ReportRelationRowFilter and the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section type, a metric call or a relation path is not supported.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function data(ReportSectionSource $source, array $call): array {
		if ((string)($call['section']['type'] ?? 'grouped') === 'series') {
			return $this->relationSeries(source: $source, call: $call);
		}

		$period = $call['period'];
		$call['filter'] = $call['rows']->databaseFilter(period: $period, dateField: $source->dateField);

		return $this->relationFilteredGroups(source: $source->inPeriod(period: $period), call: $call);
	}//end data()

	/**
	 * A series whose filter or date reads a relation path: every bucket of the period, counted or summed from the rows.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, period}`.
	 *
	 * @return array<string, mixed> The section's data: one `{key, value}` per bucket in `groups`, none missing, and for `columnBy` its pivot and table.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationSeries(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$period = $call['period'];
		$filter = $call['rows']->databaseFilter(period: $period, dateField: $source->dateField);
		$read = ['filter' => $filter, 'dateField' => $source->dateField, 'gap' => $gap];
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$columnBy = null;
		if (is_string($section['columnBy'] ?? null) === true) {
			$columnBy = $section['columnBy'];
		}

		if ($metric === AggregationQuery::METRIC_COUNT && $columnBy === null) {
			$counts = $this->groups->seriesCounts(source: $source, call: $read + ['rows' => $call['rows'], 'period' => $period]);
			return ['groups' => $this->filledSeries(period: $period, gap: $gap, values: $counts)];
		}

		$field = ReportRelationAggregates::metricField(metric: $metric, section: $section);
		$answer = $this->groups->seriesMetric(
			source: $source,
			call: $read + ['rows' => $call['rows'], 'period' => $period, 'metric' => $metric, 'field' => $field, 'columnBy' => $columnBy]
		);
		$empty = null;
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			$empty = 0;
		}

		$series = $this->filledSeries(period: $period, gap: $gap, values: $answer['totals'], empty: $empty);
		if ($columnBy === null) {
			return ['groups' => $series];
		}

		return $this->splitSeries(section: $section, series: $series, cells: $answer['cells']);
	}//end relationSeries()

	/**
	 * The period's buckets, each with its value from the answer.
	 *
	 * @param ReportPeriod         $period The period.
	 * @param string               $gap    The interval.
	 * @param array<string, mixed> $values The value per bucket label.
	 * @param int|float|null       $empty  The value of a bucket without rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function filledSeries(ReportPeriod $period, string $gap, array $values, int|float|null $empty = 0): array {
		$series = $period->labelledSeries(groups: [], gap: $gap);
		foreach ($series as $index => $bucket) {
			$series[$index]['value'] = ($values[(string)$bucket['key']] ?? $empty);
		}

		return $series;
	}//end filledSeries()

	/**
	 * A series split by `columnBy`: the buckets with their total, and the pivot and table of the split.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $series  The buckets with their total.
	 * @param array<int, array<string, mixed>> $cells   The metric per bucket and column value.
	 *
	 * @return array<string, mixed> The section's data: its `groups`, `pivot` and `table`.
	 */
	private function splitSeries(array $section, array $series, array $cells): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$columns = array_values(array_unique(array_column($cells, 'column')));
		sort($columns);
		$pivot = [
			'rows' => array_column($series, 'key'),
			'columns' => $columns,
			'cells' => $cells,
			'rowTotals' => $series,
			'columnTotals' => [],
		];
		foreach ($columns as $column) {
			$values = array_column(array_filter($cells, static fn (array $cell): bool => $cell['column'] === $column), 'value');
			$total = ReportRelationAggregates::aggregate(metric: $metric, values: array_values(array_filter($values, 'is_numeric')));
			$pivot['columnTotals'][] = ['key' => $column, 'value' => $total];
		}

		$section += ['groupBy' => (string)($section['title'] ?? 'Period')];

		return ['groups' => $series, 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
	}//end splitSeries()

	/**
	 * A calculated metric over the relation-kept rows, shaped as a metric section answers: one rounded value, or one per group.
	 *
	 * @param array<string, mixed> $call `{section, source, filter, rows, period}` for the relation reader.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationMetric(array $call): array {
		$section = (array)$call['section'];
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if (is_string($section['groupBy'] ?? null) === true) {
			$block = (new ReportSectionRows())->metricBlock(section: $section, value: null, decimals: $decimals);
			return ['groups' => $this->groups->metricGroups(source: $call['source'], call: $call), 'metric' => $block];
		}

		$value = $this->groups->metricValue(source: $call['source'], call: $call);
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = (new ReportSectionRows())->metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end relationMetric()

	/**
	 * A section whose filter or date reads a relation path, answered by its type through the relation reader.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, filter, period}`: the section, the relation filter, the
	 *                                     database filter and the period.
	 *
	 * @return array<string, mixed> The section's data: its groups, and for `columnBy` its pivot and table.
	 *
	 * @throws InvalidArgumentException When the section is not a total, grouped or metric section.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationFilteredGroups(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'metric') {
			return $this->relationMetric(call: $call + ['source' => $source]);
		}

		if ($type === 'total') {
			return ['groups' => [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->groups->total(source: $source, call: $call)]]];
		}

		return $this->relationGrouped(source: $source, call: $call);
	}//end relationFilteredGroups()

	/**
	 * A grouped section (and its pivot, for `columnBy`) whose filter or date reads a relation path.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, rows, filter, period}`.
	 *
	 * @return array<string, mixed> The section's data: its groups, and for `columnBy` its pivot and table.
	 *
	 * @throws InvalidArgumentException When the section is not a grouped section with a group field.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationGrouped(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$groupBy = $section['groupBy'] ?? null;
		if ((string)($section['type'] ?? 'grouped') !== 'grouped' || is_string($groupBy) === false || $groupBy === '') {
			throw new InvalidArgumentException(
				'A filter or dateField through a relation path is supported in a series, a total, a grouped and a metric section'
			);
		}

		if (is_string($section['columnBy'] ?? null) === true) {
			$pivot = $this->groups->pivot(source: $source, call: $call);
			return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
		}

		return ['groups' => (new ReportSectionRows())->shaped(groups: $this->groups->groups(source: $source, call: $call), section: $section)];
	}//end relationGrouped()
}//end class

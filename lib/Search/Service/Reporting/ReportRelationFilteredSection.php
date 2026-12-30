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

/**
 * A series, total, grouped, pivot or metric section counted from the rows a relation-path filter and date keep.
 *
 * The database cannot filter or date a row by its related object, so these sections are answered by the
 * relation reader (ReportRelationGroups) from the rows it reads, fills and keeps.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */
final class ReportRelationFilteredSection {

	/**
	 * Constructor.
	 *
	 * @param ReportRelationGroups $groups Reads, fills and keeps the rows, and counts them.
	 */
	public function __construct(
		private readonly ReportRelationGroups $groups,
	) {
	}//end __construct()

	/**
	 * The section's data, as ReportSectionQuery::data() answers it for a section without relation-path filters.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array{rows: ReportRelationRowFilter, period: ReportPeriod} $read The relation filter and the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section type, a metric call or a relation path is not supported.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function data(ReportSectionSource $source, array $section, array $read): array {
		if ((string)($section['type'] ?? 'grouped') === 'series') {
			return ['groups' => $this->relationSeries(source: $source, section: $section, read: $read)];
		}

		$period = $read['period'];
		$filter = $read['rows']->databaseFilter(period: $period, dateField: $source->dateField);
		$filtered = ['rows' => $read['rows'], 'filter' => $filter, 'period' => $period];

		return $this->relationFilteredGroups(source: $source->inPeriod(period: $period), section: $section, read: $filtered);
	}//end data()

	/**
	 * A count series whose filter or date reads a relation path: every bucket of the period, counted from the rows.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array{rows: ReportRelationRowFilter, period: ReportPeriod} $read The relation filter and the period.
	 *
	 * @return array<int, array<string, mixed>> One `{key, value}` per bucket, keyed by its label, none missing.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationSeries(ReportSectionSource $source, array $section, array $read): array {
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$period = $read['period'];
		$call = [
			'filter' => $read['rows']->databaseFilter(period: $period, dateField: $source->dateField),
			'rows' => $read['rows'],
			'period' => $period,
			'dateField' => $source->dateField,
			'gap' => $gap,
		];
		$counts = $this->groups->seriesCounts(source: $source, call: $call);
		$series = $period->labelledSeries(groups: [], gap: $gap);
		foreach ($series as $index => $bucket) {
			$series[$index]['value'] = ($counts[(string)$bucket['key']] ?? 0);
		}

		return $series;
	}//end relationSeries()

	/**
	 * A calculated metric over the relation-kept rows, shaped as a metric section answers: one rounded value, or one per group.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $call    `{section, filter, rows, period}` for the relation reader.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationMetric(array $section, array $call): array {
		$groups = $this->groups;
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if (is_string($section['groupBy'] ?? null) === true) {
			$block = (new ReportSectionRows())->metricBlock(section: $section, value: null, decimals: $decimals);
			return ['groups' => $groups->metricGroups(source: $call['source'], call: $call), 'metric' => $block];
		}

		$value = $groups->metricValue(source: $call['source'], call: $call);
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = (new ReportSectionRows())->metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end relationMetric()

	/**
	 * A total or grouped section whose filter or date reads a relation path, through the relation reader.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array{rows: ReportRelationRowFilter, filter: array<string, mixed>, period: ReportPeriod} $read The relation filter,
	 *                                      the database filter and the period.
	 *
	 * @return array<string, mixed> The section's data: its groups, and for `columnBy` its pivot and table.
	 *
	 * @throws InvalidArgumentException When the section is not a total or grouped section, or no relation reader is wired.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function relationFilteredGroups(ReportSectionSource $source, array $section, array $read): array {
		$groupBy = $section['groupBy'] ?? null;
		$type = (string)($section['type'] ?? 'grouped');
		$call = ['section' => $section, 'filter' => $read['filter'], 'rows' => $read['rows'], 'period' => $read['period']];
		if ($type === 'metric') {
			return $this->relationMetric(section: $section, call: $call + ['source' => $source]);
		}

		if ($type === 'total') {
			return ['groups' => [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->groups->total(source: $source, call: $call)]]];
		}


		if ($type !== 'grouped' || is_string($groupBy) === false || $groupBy === '') {
			throw new InvalidArgumentException(
				'A filter or dateField through a relation path is supported in a series, a total, a grouped and a metric section'
			);
		}

		if (is_string($section['columnBy'] ?? null) === true) {
			$pivot = $this->groups->pivot(source: $source, call: $call);
			return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
		}

		return ['groups' => (new ReportSectionRows())->shaped(groups: $this->groups->groups(source: $source, call: $call), section: $section)];
	}//end relationFilteredGroups()
}//end class

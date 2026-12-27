<?php

/**
 * One section of a report template, counted over a period.
 *
 * `total` is one number, `grouped` a metric per value of `groupBy` with every
 * listed row present (0 included), `series` a count per bucket of the date
 * property with every bucket present. Each runs with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Runs one template section with the caller's rights and shapes its groups.
 */
class ReportSectionQuery {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner (the caller's rights) and the series validator.
	 * @param ReportComputedSections        $computed Answers calculated metric and status history sections.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ReportComputedSections $computed = new ReportComputedSections(),
	) {
	}//end __construct()

	/**
	 * A section's data by its type, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections a calculated metric may name with WITHIN and GROUPS, by key.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the section's schema.
	 * @throws \RuntimeException When the section's register or schema does not exist.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period, array $sets=[]): array {
		if ($source->statusField !== null) {
			return ['groups' => $this->computed->statusHistoryGroups(section: $section, span: new ReportSectionSpan(source: $source, period: $period))];
		}

		if ((string)($section['type'] ?? 'grouped') === 'series') {
			return ['groups' => $this->seriesGroups(section: $section, span: new ReportSectionSpan(source: $source, period: $period))];
		}

		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);

		return $this->periodData(source: $source, section: $section, filter: $filter, sets: $sets);
	}//end data()

	/**
	 * A metric, pivot, total or grouped section over the period-narrowed filter.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return array<string, mixed>
	 */
	private function periodData(ReportSectionSource $source, array $section, array $filter, array $sets): array {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'metric') {
			return $this->computed->metricData(
				section: $section,
				scope: new ReportSectionScope(source: $source, filter: $filter, sets: $sets),
				measure: fn (array $measure): int|float => $this->scalar(result: $this->run(source: $source, query: $this->query(measure: $measure)))
			);
		}

		if ($type === 'grouped' && is_string($section['columnBy'] ?? null) === true) {
			return (new ReportSectionRows())->pivot(request: ['source' => $source, 'run' => $this->run(...), 'section' => $section, 'filter' => $filter]);
		}

		return ['groups' => $this->aggregateGroups(section: $section, scope: new ReportSectionScope(source: $source, filter: $filter))];
	}//end periodData()

	/**
	 * A total or grouped section: one total row, or a row per group with the listed rows kept.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportSectionScope   $scope   Where it counts, its filter narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 */
	private function aggregateGroups(array $section, ReportSectionScope $scope): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$measure = ['metric' => $metric, 'field' => $this->metricField(section: $section, metric: $metric), 'filter' => $scope->filter];
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			$result = $this->run(source: $scope->source, query: $this->query(measure: $measure));
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->scalar(result: $result)]];
		}

		$layout = new AggregationLayout(groupBy: ['field' => (string)$section['groupBy']]);
		$groups = ($this->run(source: $scope->source, query: $this->query(measure: $measure, layout: $layout))['groups'] ?? []);

		return (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []));
	}//end aggregateGroups()

	/**
	 * A series section: one labelled bucket per interval of the period, none missing.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportSectionSpan    $span    Where the section counts and the period.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seriesGroups(array $section, ReportSectionSpan $span): array {
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$query = $this->seriesQuery(span: $span, gap: $gap);

		return $span->period->labelledSeries(groups: ($this->run(source: $span->source, query: $query)['groups'] ?? []), gap: $gap);
	}//end seriesGroups()

	/**
	 * The validated count-per-interval query of a series section.
	 *
	 * @param ReportSectionSpan $span Where the section counts and the period, its end exclusive.
	 * @param string            $gap  The interval.
	 *
	 * @return AggregationQuery The query.
	 */
	private function seriesQuery(ReportSectionSpan $span, string $gap): AggregationQuery {
		$source = $span->source;

		return $this->services->validator->validate(
			input: self::seriesInput(span: $span, gap: $gap),
			schema: $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)
		);
	}//end seriesQuery()

	/**
	 * The raw count-per-interval request of a series section, before validation.
	 *
	 * @param ReportSectionSpan $span Where the section counts and the period, its end exclusive.
	 * @param string            $gap  The interval.
	 *
	 * @return array<string, mixed> The aggregation input.
	 */
	private static function seriesInput(ReportSectionSpan $span, string $gap): array {
		return [
			'field' => $span->source->dateField,
			'interval' => $gap,
			'from' => $span->period->from,
			'to' => $span->period->exclusiveEnd(),
			'metric' => AggregationQuery::METRIC_COUNT,
			'metricField' => null,
			'filter' => $span->source->filter,
			'cumulative' => false,
		];
	}//end seriesInput()

	/**
	 * The validated query of a total or grouped section.
	 *
	 * @param array{metric: string, field: string|null, filter: array<string, mixed>} $measure The metric, its field
	 *                                                                                  (null for count) and the filter.
	 * @param AggregationLayout|null                                                   $layout  The grouping, null for one number.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is the engine's fail-fast static
	 *   factory (mirrors AggregationRunner's own usage); no instance alternative exists.
	 */
	private function query(array $measure, ?AggregationLayout $layout=null): AggregationQuery {
		return AggregationQuery::create(metric: $measure['metric'], field: $measure['field'], filter: $measure['filter'], layout: $layout);
	}//end query()

	/**
	 * The field a metric reads; count reads none.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $metric  The metric.
	 *
	 * @return string|null
	 */
	private function metricField(array $section, string $metric): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT || is_string($section['field'] ?? null) === false) {
			return null;
		}

		return $section['field'];
	}//end metricField()

	/**
	 * Run a section's query with the caller's rights.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 * @param AggregationQuery    $query  The query.
	 *
	 * @return array<string, mixed> The runner's envelope.
	 */
	private function run(ReportSectionSource $source, AggregationQuery $query): array {
		return $this->services->runner->runAdhocByRef(registerRef: $source->register, schemaRef: $source->schema, query: $query);
	}//end run()

	/**
	 * The single value of an ungrouped run.
	 *
	 * @param array<string, mixed> $result The runner's envelope.
	 *
	 * @return int|float
	 */
	private function scalar(array $result): int|float {
		$value = ($result['value'] ?? $result['count'] ?? 0);
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end scalar()
}//end class

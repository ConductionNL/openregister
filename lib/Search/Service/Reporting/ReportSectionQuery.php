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
use InvalidArgumentException;

/**
 * Runs one template section with the caller's rights and shapes its groups.
 */
class ReportSectionQuery {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner (the caller's rights) and the series validator.
	 * @param ReportObjectMetrics|null      $objects  DATEDIFF, SUMPRODUCT and nested sums; without it they are refused.
	 * @param ReportStatusHistory|null      $history  Answers a section over a status history; without it such a section is refused.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ?ReportObjectMetrics $objects = null,
		private readonly ?ReportStatusHistory $history = null,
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
			return ['groups' => $this->statusHistoryGroups(source: $source, section: $section, period: $period)];
		}

		if ((string)($section['type'] ?? 'grouped') === 'series') {
			return ['groups' => $this->seriesGroups(source: $source, section: $section, period: $period)];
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
			return $this->metricData(source: $source, section: $section, filter: $filter, sets: $sets);
		}

		if ($type === 'grouped' && is_string($section['columnBy'] ?? null) === true) {
			return (new ReportSectionRows())->pivot(request: ['source' => $source, 'run' => $this->run(...), 'section' => $section, 'filter' => $filter]);
		}

		return ['groups' => $this->aggregateGroups(source: $source, section: $section, filter: $filter)];
	}//end periodData()

	/**
	 * A section over a status history: transitions and the time spent before each.
	 *
	 * @param ReportSectionSource  $source  Where the section counts, with its status field.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period, which narrows the objects on the date field.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When no status history reader is wired or the section cannot be answered.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function statusHistoryGroups(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		if ($this->history === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->history->groups(source: $source, section: $section, filter: $period->narrow(filter: $source->filter, field: $source->dateField));
	}//end statusHistoryGroups()

	/**
	 * Refuse a grouped section without `groupBy`, or with ordering options it cannot take, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an option has a value it cannot take.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertGrouped(array $section, int|string $index): void {
		if (is_string($section['groupBy'] ?? null) === false && is_string($section['entries'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Grouped section %s MUST name `groupBy`', (string)$index));
		}

		(new ReportSectionRows())->assertRanking(section: $section, index: $index);
	}//end assertGrouped()

	/**
	 * A total or grouped section: one total row, or a row per group with the listed rows kept,
	 * then ordered and cut after `limit` as the section asks.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 */
	private function aggregateGroups(ReportSectionSource $source, array $section, array $filter): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = $this->metricField(section: $section, metric: $metric);
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			$result = $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: $filter, layout: null));
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->scalar(result: $result)]];
		}

		$groups = $this->groupedRows(source: $source, section: $section, query: ['metric' => $metric, 'field' => $field, 'filter' => $filter]);

		$rows = new ReportSectionRows();

		return $rows->ranked(groups: $rows->withListedRows(groups: $groups, rows: ($section['rows'] ?? [])), section: $section);
	}//end aggregateGroups()

	/**
	 * The groups of a grouped section: from the aggregation runner, or summed over nested items or entries.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $query   `{metric, field, filter}`: the metric, its field and the period-narrowed filter.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When the section sums nested items and no reader for them is wired.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	private function groupedRows(ReportSectionSource $source, array $section, array $query): array {
		if (array_intersect_key($section, ['items' => true, 'entries' => true]) !== []) {
			if ($this->objects === null) {
				throw new InvalidArgumentException('A section over `items` or `entries` is not available here');
			}

			return $this->objects->nestedGroups(source: $source, section: $section, filter: $query['filter']);
		}

		$layout = new AggregationLayout(groupBy: ['field' => (string)$section['groupBy']]);
		$aggregation = $this->query(metric: $query['metric'], field: $query['field'], filter: $query['filter'], layout: $layout);

		return ($this->run(source: $source, query: $aggregation)['groups'] ?? []);
	}//end groupedRows()

	/**
	 * A calculated metric: the expression's value over the period, rounded, with its level.
	 *
	 * Every aggregation in the expression runs with the caller's rights over the
	 * section's source and period, narrowed further by its own condition.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricData(ReportSectionSource $source, array $section, array $filter, array $sets=[]): array {
		$value = $this->metricValue(source: $source, section: $section, filter: $filter, sets: $sets);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = self::metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * The unrounded value of a calculated metric's expression.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, for its expression.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return float|null The value, or null when the expression has none.
	 */
	private function metricValue(ReportSectionSource $source, array $section, array $filter, array $sets=[]): ?float {
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		return $expression->evaluate(
			aggregate: function (string $metric, ?string $field, array $extra, array $dates) use ($source, $filter, $sets): int|float|null {
				if ($metric === ReportMetricExpression::WITHIN || $metric === ReportMetricExpression::GROUPS) {
					return ($sets[(string)$field][$metric] ?? null);
				}

				if ($metric === ReportMetricExpression::DATEDIFF || $metric === ReportMetricExpression::SUMPRODUCT) {
					return $this->objectMetric(source: $source, call: ['metric' => $metric, 'filter' => $filter, 'args' => $dates]);
				}

				return $this->scalar(
					result: $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: array_merge($filter, $extra), layout: null))
				);
			}
		);
	}//end metricValue()

	/**
	 * The metric block of a calculated metric: value, decimals, unit, level and thresholds.
	 *
	 * @param array<string, mixed> $section  The section, for its unit and thresholds.
	 * @param int|float|null       $value    The rounded value.
	 * @param int                  $decimals The decimals it was rounded to.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function metricBlock(array $section, int|float|null $value, int $decimals): array {
		$thresholds = ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		return [
			'value' => $value,
			'decimals' => $decimals,
			'unit' => (string)($section['unit'] ?? ''),
			'level' => ReportMetricLevel::levelOf(value: $value, thresholds: $thresholds),
			'thresholds' => $thresholds,
		];
	}//end metricBlock()

	/**
	 * The DATEDIFF or SUMPRODUCT of a calculated metric, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{metric, filter, args}`: the call, the source filter narrowed to the period, and its arguments.
	 *
	 * @return float|null
	 *
	 * @throws \InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function objectMetric(ReportSectionSource $source, array $call): ?float {
		if ($this->objects === null) {
			throw new InvalidArgumentException(strtoupper($call['metric']).' is not available here');
		}

		return $this->objects->answer(source: $source, call: $call);
	}//end objectMetric()

	/**
	 * A series section: one labelled bucket per interval of the period, none missing.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seriesGroups(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$range = ['from' => $period->from, 'to' => $period->exclusiveEnd()];
		$query = $this->seriesQuery(source: $source, gap: $gap, range: $range);

		return $period->labelledSeries(groups: ($this->run(source: $source, query: $query)['groups'] ?? []), gap: $gap);
	}//end seriesGroups()

	/**
	 * The validated count-per-interval query of a series section.
	 *
	 * @param ReportSectionSource               $source Where the section counts.
	 * @param string                            $gap    The interval.
	 * @param array{from: mixed, to: mixed}     $range  The period, its end exclusive.
	 *
	 * @return AggregationQuery The query.
	 */
	private function seriesQuery(ReportSectionSource $source, string $gap, array $range): AggregationQuery {
		return $this->services->validator->validate(
			input: [
				'field' => $source->dateField,
				'interval' => $gap,
				'from' => $range['from'],
				'to' => $range['to'],
				'metric' => AggregationQuery::METRIC_COUNT,
				'metricField' => null,
				'filter' => $source->filter,
				'cumulative' => false,
			],
			schema: $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)
		);
	}//end seriesQuery()

	/**
	 * The validated query of a total or grouped section.
	 *
	 * @param string                 $metric The metric.
	 * @param string|null            $field  The field it reads, null for count.
	 * @param array<string, mixed>   $filter The filter map.
	 * @param AggregationLayout|null $layout The grouping, null for one number.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is the engine's fail-fast static
	 *   factory (mirrors AggregationRunner's own usage); no instance alternative exists.
	 */
	private function query(string $metric, ?string $field, array $filter, ?AggregationLayout $layout): AggregationQuery {
		return AggregationQuery::create(metric: $metric, field: $field, filter: $filter, layout: $layout);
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

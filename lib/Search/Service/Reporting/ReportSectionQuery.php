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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use InvalidArgumentException;

/**
 * Runs one template section with the caller's rights and shapes its groups.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The dispatcher over every section type; each type brings
 *   its own collaborator (dates, current-value match, relation groups) and its work lives in that class.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportSectionQuery {
	/**
	 * The calculated-metric calls answered per object rather than by the aggregation runner.
	 *
	 * @var array<int, string>
	 */
	private const OBJECT_METRICS = [
		ReportMetricExpression::DATEDIFF,
		ReportMetricExpression::SUMPRODUCT,
		ReportMetricExpression::SUMEXPR,
		ReportMetricExpression::PERCENTILE,
	];

	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner (the caller's rights) and the series validator.
	 * @param ReportObjectMetrics|null      $objects  Answers DATEDIFF, SUMPRODUCT, SUMEXPR and status history sections; without it they are refused.
	 * @param ReportSectionReaders|null     $readers  Counts through a related object (`currentValue`, a relation path) or across
	 *                                                the whole instance (`scope: instance`); a reader left out refuses its sections.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ?ReportObjectMetrics $objects = null,
		private readonly ?ReportSectionReaders $readers = null,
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
		(new ReportInstanceRoute())->runner(instance: $this->readers?->instance, source: $source)?->assertCountable(source: $source, section: $section);
		if ($source->statusField !== null) {
			return ['groups' => $this->statusHistoryGroups(source: $source, section: $section, period: $period)];
		}

		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);
		if ((string)($section['type'] ?? 'grouped') === 'series') {
			if ($rows->readsRelations() === true) {
				return ['groups' => $this->relationSeries(source: $source, section: $section, read: ['rows' => $rows, 'period' => $period])];
			}

			return ['groups' => $this->seriesGroups(source: $source, section: $section, period: $period)];
		}

		$filter = $rows->databaseFilter(period: $period, dateField: $source->dateField);
		if ($rows->readsRelations() === true) {
			$read = ['rows' => $rows, 'filter' => $filter, 'period' => $period];
			return $this->relationFilteredGroups(source: $source->inPeriod(period: $period), section: $section, read: $read);
		}

		$source = $source->inPeriod(period: $period);
		if (($section['metric'] ?? null) === ReportMetricExpression::SUMEXPR) {
			return $this->objectSection(request: ['source' => $source, 'section' => $section, 'filter' => $filter]);
		}

		return $this->periodData(source: $source, section: $section, filter: $filter, sets: $sets);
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
		$counts = ($this->readers ?? new ReportSectionReaders())->related()->groups()->seriesCounts(source: $source, call: $call);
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
		$groups = ($this->readers ?? new ReportSectionReaders())->related()->groups();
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
		$related = ($this->readers ?? new ReportSectionReaders())->related();
		$call = ['section' => $section, 'filter' => $read['filter'], 'rows' => $read['rows'], 'period' => $read['period']];
		if ($type === 'metric') {
			return $this->relationMetric(section: $section, call: $call + ['source' => $source]);
		}

		if ($type === 'total') {
			return ['groups' => [['key' => (string)($section['title'] ?? 'Total'), 'value' => $related->groups()->total(source: $source, call: $call)]]];
		}


		if ($type !== 'grouped' || is_string($groupBy) === false || $groupBy === '') {
			throw new InvalidArgumentException(
				'A filter or dateField through a relation path is supported in a series, a total, a grouped and a metric section'
			);
		}

		if (is_string($section['columnBy'] ?? null) === true) {
			$pivot = $related->groups()->pivot(source: $source, call: $call);
			return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
		}

		return ['groups' => (new ReportSectionRows())->shaped(groups: $related->groups()->groups(source: $source, call: $call), section: $section)];
	}//end relationFilteredGroups()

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
			return $this->pivotData(request: ['source' => $source, 'section' => $section, 'filter' => $filter]);
		}

		$grouped = new ReportGroupedSection(
			run: fn (AggregationQuery $query): array => $this->run(source: $source, query: $query),
			products: $this->groupedProducts(source: $source)
		);
		if ($grouped->applies(section: $section) === true) {
			return $grouped->data(section: $section, filter: $filter);
		}

		return ['groups' => $this->aggregateGroups(source: $source, section: $section, filter: $filter)];
	}//end periodData()

	/**
	 * A pivot section: through the relation reader when its rows group by a relation path, else through the runner.
	 *
	 * @param array<string, mixed> $request `{source, section, filter}`: where it counts, the section with a `columnBy`,
	 *                                      and the filter.
	 *
	 * @return array<string, mixed> `{groups, pivot, table}`, as ReportPivotSection gives it.
	 *
	 * @throws InvalidArgumentException When no relation reader is wired or the section's metric is refused.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationGroups::groupsBy() is a pure parse of the field name.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	private function pivotData(array $request): array {
		$section = $request['section'];
		if (ReportRelationGroups::groupsBy(groupBy: (string)($section['groupBy'] ?? '')) === false) {
			return (new ReportSectionRows())->pivot(request: $request + ['run' => $this->run(...)]);
		}

		$related = ($this->readers ?? new ReportSectionReaders())->related();
		$pivot = $related->groups()->pivot(source: $request['source'], call: ['section' => $section, 'filter' => $request['filter']]);

		return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
	}//end pivotData()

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
		if ($this->objects === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->objects->statusHistory(span: new ReportSectionSpan(source: $source, period: $period), section: $section);
	}//end statusHistoryGroups()

	/**
	 * Refuse a grouped section whose grouping, metric list or ordering options are malformed, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the grouping, the metrics or an ordering option is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertGrouped(array $section, int|string $index): void {
		$grouped = new ReportGroupedSection(run: static fn (): array => []);
		if ($grouped->applies(section: $section) === true) {
			$grouped->assertValid(section: $section);
		}

		(new ReportSectionRows())->assertRanking(section: $section, index: $index);
	}//end assertGrouped()

	/**
	 * A total, grouped or histogram section: one total row, a row per group with the listed rows kept
	 * and then ordered and cut after `limit` as the section asks, or a row per bucket.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 */
	private function aggregateGroups(ReportSectionSource $source, array $section, array $filter): array {
		if ((string)($section['type'] ?? 'grouped') === 'histogram') {
			return $this->rowReader()->histogram(source: $source, read: ['filter' => $filter, 'value' => $section]);
		}

		if (isset($section['currentValue']) === true) {
			$rule = new ReportCurrentValueRule(declaration: $section['currentValue'], context: ['section' => $section, 'filter' => $filter]);
			return $this->currentValueGroups(source: $source, rule: $rule);
		}

		return $this->runnerGroups(source: $source, read: ['section' => $section, 'filter' => $filter]);
	}//end aggregateGroups()

	/**
	 * A total or grouped section from the aggregation runner: one total row, or a row per group with the listed rows kept,
	 * then ordered and cut after `limit` as the section asks.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{section, filter}`: the section, and the source filter narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 */
	private function runnerGroups(ReportSectionSource $source, array $read): array {
		$section = (array)($read['section'] ?? []);
		$filter = (array)($read['filter'] ?? []);
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = $this->metricField(section: $section, metric: $metric);
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			$result = $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: $filter, groupBy: null));
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->scalar(result: $result)]];
		}

		$groups = $this->groupedBy(source: $source, call: ['section' => $section, 'metric' => $metric, 'field' => $field, 'filter' => $filter]);

		return (new ReportSectionRows())->shaped(groups: $groups, section: $section);
	}//end runnerGroups()

	/**
	 * The groups of a grouped section: per value of its field, or of its relation path.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, metric, field, filter}`, the filter narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When the section groups by a relation path and no relation reader is wired.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationGroups::groupsBy() is a pure parse of the field name.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function groupedBy(ReportSectionSource $source, array $call): array {
		$groupBy = (string)$call['section']['groupBy'];
		if (ReportRelationGroups::groupsBy(groupBy: $groupBy) === true) {
			$related = ($this->readers ?? new ReportSectionReaders())->related();
			return $related->groups()->groups(source: $source, call: ['section' => $call['section'], 'filter' => $call['filter']]);
		}

		$query = $this->query(metric: $call['metric'], field: $call['field'], filter: $call['filter'], groupBy: ['field' => $groupBy]);

		return ($this->run(source: $source, query: $query)['groups'] ?? []);
	}//end groupedBy()

	/**
	 * A total or grouped count over the rows that meet a related object's current value.
	 *
	 * Always a count of rows: a `metric` or `field` on the section is not read.
	 *
	 * @param ReportSectionSource    $source Where the section counts.
	 * @param ReportCurrentValueRule $rule   The section's `currentValue`, with the section and its filter.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When no reader is wired.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private function currentValueGroups(ReportSectionSource $source, ReportCurrentValueRule $rule): array {
		$related = ($this->readers ?? new ReportSectionReaders())->related();
		$rows = $related->current()->rows(source: $source, rule: $rule);
		$section = $rule->section();
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => count($rows)]];
		}

		$groups = self::counted(rows: $rows, groupBy: (string)$section['groupBy']);

		// The groups are counts whatever metric the section names, so the rest row sums them.
		return (new ReportSectionRows())->shaped(groups: $groups, section: ['metric' => AggregationQuery::METRIC_COUNT] + $section);
	}//end currentValueGroups()

	/**
	 * The rows counted per value of the group field, as groups.
	 *
	 * @param list<array<string, mixed>> $rows    The rows that count.
	 * @param string                     $groupBy The group field.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function counted(array $rows, string $groupBy): array {
		$counts = [];
		foreach ($rows as $row) {
			$key = (string)ReportRowFields::valueOf(row: $row, field: $groupBy);
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		$groups = [];
		foreach ($counts as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return $groups;
	}//end counted()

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
		if (is_string($section['groupBy'] ?? null) === true) {
			return $this->metricGroups(source: $source, read: ['filter' => $filter, 'section' => $section]);
		}

		$value = $this->metricValue(source: $source, section: $section, filter: $filter, sets: $sets);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = (new ReportSectionRows())->metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * The SUMPRODUCT per group of a grouped section's calculated columns, read with the caller's rights.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 *
	 * @return \Closure|null `fn(array $factors, array $filter, string $groupBy): array<string, float>`; null when no per-object reader is wired.
	 */
	private function groupedProducts(ReportSectionSource $source): ?\Closure {
		$objects = $this->objects;
		if ($objects === null) {
			return null;
		}

		return static fn (array $factors, array $filter, string $groupBy): array => $objects->productsByGroup(
			source: $source,
			call: ['filter' => $filter, 'args' => ['factors' => $factors]],
			groupBy: $groupBy
		);
	}//end groupedProducts()

	/**
	 * A calculated metric per value of `groupBy`, each aggregation run once, grouped, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, section}`: the filter narrowed to the period, and the section.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricGroups(ReportSectionSource $source, array $read): array {
		$section = (array)($read['section'] ?? []);
		$run = fn (string $metric, ?string $field, array $extra, string $groupBy): array => (array)($this->run(
			source: $source,
			query: $this->query(
				metric: $metric,
				field: $field,
				filter: array_merge((array)($read['filter'] ?? []), $extra),
				groupBy: ['field' => $groupBy]
			)
		)['groups'] ?? []);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		$groups = (new ReportMetricExpression(expression: (string)($section['expression'] ?? '')))->groupedValues(run: $run, section: $section);

		return ['groups' => $groups, 'metric' => (new ReportSectionRows())->metricBlock(section: $section, value: null, decimals: $decimals)];
	}//end metricGroups()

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
			aggregate: function (string $metric, ?string $field, array $extra, array $dates, ?int $rank = null) use ($source, $filter, $sets): int|float|null {
				$value = ['field' => $field, 'dates' => $dates];
				$call = ['metric' => $metric, 'filter' => $filter, 'args' => $dates, 'value' => $value, 'rank' => $rank, 'period' => $source->period];
				return match (true) {
					in_array($metric, [ReportMetricExpression::WITHIN, ReportMetricExpression::GROUPS], true) => ($sets[(string)$field][$metric] ?? null),
					in_array($metric, self::OBJECT_METRICS, true) => $this->objectMetric(source: $source, call: $call),
					default => $this->scalar(
						result: $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: array_merge($filter, $extra), groupBy: null))
					),
				};
			}
		);
	}//end metricValue()

	/**
	 * The per-object reader for histograms.
	 *
	 * @return ReportObjectMetrics
	 *
	 * @throws InvalidArgumentException When no per-object reader is wired.
	 */
	private function rowReader(): ReportObjectMetrics {
		if ($this->objects === null) {
			throw new InvalidArgumentException('Per-object values are not available here');
		}

		return $this->objects;
	}//end rowReader()

	/**
	 * The DATEDIFF, SUMPRODUCT or SUMEXPR of a calculated metric, with the caller's rights.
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
	 * A total, grouped or pivot section whose metric is SUMEXPR, with the caller's rights.
	 *
	 * @param array<string, mixed> $request `{source, section, filter}`: the source in its period, the section and the period filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function objectSection(array $request): array {
		if ($this->objects === null) {
			throw new InvalidArgumentException('SUMEXPR is not available here');
		}

		return $this->objects->section(request: $request);
	}//end objectSection()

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
	 * @param array<string, mixed>|null $groupBy The grouping, null for one number.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::grouped() is the engine's fail-fast static
	 *   factory (mirrors AggregationRunner's own usage); no instance alternative exists.
	 */
	private function query(string $metric, ?string $field, array $filter, ?array $groupBy): AggregationQuery {
		return AggregationQuery::grouped(metric: $metric, field: $field, filter: $filter, groupBy: $groupBy);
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
		$instance = (new ReportInstanceRoute())->runner(instance: $this->readers?->instance, source: $source);

		return $instance?->run(query: $query)
			?? $this->services->runner->runAdhocByRef(registerRef: $source->register, schemaRef: $source->schema, query: $query);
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

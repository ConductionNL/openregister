<?php

/**
 * Runs a grouped report section that lists several metrics per group, and
 * answers its groups and its table.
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

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A multi-metric section: the queries it sends and the table it answers with.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportGroupedTable and AggregationQuery::create() are stateless static helpers.
 */
final class ReportGroupedSection {
	/**
	 * Constructor.
	 *
	 * @param Closure      $run      Runs an AggregationQuery with the caller's rights and answers the runner's envelope.
	 * @param Closure|null $products `fn(array $factors, array $filter, string $groupBy): array<string, float>`, the SUMPRODUCT per group
	 *                               with the caller's rights; null leaves SUMPRODUCT out of calculated columns.
	 * @param Closure|null $lookups  `fn(array $lookup, array $filter, string $groupBy): array<string, float>`, the keyed sum of one
	 *                               declared lookup per group with the caller's rights; null leaves LOOKUP out of calculated columns.
	 */
	public function __construct(
		private readonly Closure $run,
		private readonly ?Closure $products = null,
		private readonly ?Closure $lookups = null,
	) {
	}//end __construct()

	/**
	 * Whether the section is a grouped one that lists metrics and so needs a table.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function applies(array $section): bool {
		return in_array(($section['type'] ?? 'grouped'), ['grouped', 'total'], true) === true && ReportGroupedTable::applies(section: $section);
	}//end applies()

	/**
	 * Refuse a malformed metric list before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertValid(array $section): void {
		if (($section['type'] ?? 'grouped') === 'total') {
			$this->assertTotalMetrics(metrics: ReportGroupedTable::metrics(section: $section));
			return;
		}

		ReportGroupedColumns::assertValid(section: $section, metrics: ReportGroupedTable::metrics(section: $section));
	}//end assertValid()

	/**
	 * The section's groups and table.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>, groupCount: int}
	 *
	 * @throws \InvalidArgumentException When the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(array $section, array $filter): array {
		$metrics = ReportGroupedTable::metrics(section: $section);
		if (($section['type'] ?? 'grouped') === 'total') {
			return $this->totalData(section: $section, filter: $filter);
		}

		$ranked  = ReportGroupedColumns::ranked(
			groups: $this->groupsOf(request: ['section' => $section, 'filter' => $filter], metrics: $metrics),
			section: $section
		);

		return [
			'groups'     => $this->firstValueGroups(groups: $ranked['groups'], metric: $metrics[0]),
			'table'      => ReportGroupedTable::metricsTable(section: $section, groups: $ranked['groups']),
			'groupCount' => $ranked['total'],
		];
	}//end data()

	/**
	 * A total section's one row: each listed metric answered by its own ungrouped query, the row headed by the section title.
	 *
	 * @param array<string, mixed> $section The total section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>, groupCount: int}
	 *
	 * @throws \InvalidArgumentException When a metric is calculated, which a total section cannot evaluate.
	 */
	private function totalData(array $section, array $filter): array {
		$metrics = ReportGroupedTable::metrics(section: $section);
		$this->assertTotalMetrics(metrics: $metrics);
		$values = [];
		foreach ($metrics as $metric) {
			$answer = ($this->run)(AggregationQuery::create(metric: $metric['metric'], field: $metric['field'], filter: $filter));
			$values[$metric['as']] = ($answer['value'] ?? $answer['count'] ?? 0);
		}

		$group = ['key' => (string)($section['title'] ?? 'Total'), 'values' => $values];

		return [
			'groups'     => [['key' => $group['key'], 'value' => $values[$metrics[0]['as']]]],
			'table'      => ReportGroupedTable::metricsTable(section: $section, groups: [$group]),
			'groupCount' => 1,
		];
	}//end totalData()

	/**
	 * Refuse a calculated column on a total section: its expression is evaluated over grouped aggregations.
	 *
	 * @param array<int, array<string, mixed>> $metrics The section's checked metrics.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When a metric is calculated.
	 */
	private function assertTotalMetrics(array $metrics): void {
		foreach ($metrics as $metric) {
			if ($metric['metric'] === ReportGroupedTable::EXPRESSION) {
				$message = 'The calculated column `%s` needs a grouped section; a total section lists plain metrics only.';
				throw new InvalidArgumentException(sprintf($message, $metric['as']));
			}
		}
	}//end assertTotalMetrics()

	/**
	 * The runner's groups for the section, with the calculated columns added when it has any.
	 *
	 * @param array{section: array<string, mixed>, filter: array<string, mixed>} $request The section and the period-narrowed source filter.
	 * @param array<int, array<string, mixed>>                                   $metrics The section's checked metrics.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function groupsOf(array $request, array $metrics): array {
		$queried = self::plain(metrics: $metrics);
		$groups  = (($this->run)(self::query(request: $request, queried: $queried))['groups'] ?? []);
		$request['plain']      = $queried;
		$request['calculated'] = array_values(
			array_filter($metrics, static fn (array $entry): bool => $entry['metric'] === ReportGroupedTable::EXPRESSION)
		);
		if ($request['calculated'] === []) {
			return $groups;
		}

		return $this->withCalculated(request: $request, groups: $groups);
	}//end groupsOf()

	/**
	 * The aggregation query for the metrics the runner answers itself.
	 *
	 * @param array{section: array<string, mixed>, filter: array<string, mixed>} $request The section and the period-narrowed source filter.
	 * @param array<int, array<string, mixed>>                                   $queried The plain metrics, a count when there is none.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is the query's named constructor.
	 */
	private static function query(array $request, array $queried): AggregationQuery {
		return AggregationQuery::create(
			metric: $queried[0]['metric'],
			field: $queried[0]['field'],
			filter: $request['filter'],
			layout: self::layout(section: $request['section'], metrics: $queried)
		);
	}//end query()

	/**
	 * The metrics the aggregation runner answers itself: every one but the calculated columns, or a count when there is none.
	 *
	 * @param array<int, array<string, mixed>> $metrics The checked metrics.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function plain(array $metrics): array {
		$plain = array_values(array_filter($metrics, static fn (array $entry): bool => $entry['metric'] !== ReportGroupedTable::EXPRESSION));
		if ($plain === []) {
			return [['metric' => AggregationQuery::METRIC_COUNT, 'field' => null, 'as' => 'count', 'label' => 'count']];
		}

		return $plain;
	}//end plain()

	/**
	 * Every group's row with the calculated columns added under their keys; a column with no value for a group reads 0.
	 *
	 * @param array<string, mixed>             $request `{section, filter, plain, calculated}`: the section, the period-narrowed source
	 *                                                  filter, the metrics the runner answered and the calculated ones.
	 * @param array<int, array<string, mixed>> $groups  The runner's groups for the plain metrics.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function withCalculated(array $request, array $groups): array {
		$byKey    = $this->calculatedByKey(request: $request);
		$firstKey = (string)$request['plain'][0]['as'];

		return array_map(
			static fn (array $group): array => self::calculatedRow(group: $group, calculated: ['byKey' => $byKey, 'firstKey' => $firstKey]),
			$groups
		);
	}//end withCalculated()

	/**
	 * One group's row with its values by column key, the calculated columns included.
	 *
	 * @param array<string, mixed>                                                $group      The runner's group.
	 * @param array{byKey: array<string, array<string, mixed>>, firstKey: string} $calculated The calculated values per column and
	 *                                                                                        group key, and the first plain column's key.
	 *
	 * @return array<string, mixed>
	 */
	private static function calculatedRow(array $group, array $calculated): array {
		$values = self::valuesOf(group: $group, firstKey: $calculated['firstKey']);
		foreach ($calculated['byKey'] as $column => $byGroup) {
			$values[$column] = ($byGroup[(string)($group['key'] ?? '')] ?? 0.0);
		}

		unset($group['value']);
		$group['values'] = $values;
		return $group;
	}//end calculatedRow()

	/**
	 * Each calculated column's values by group key, evaluated over grouped aggregations.
	 *
	 * @param array<string, mixed> $request `{section, filter, calculated}`: the section, the period-narrowed source filter and the
	 *                                      calculated columns.
	 *
	 * @return array<string, array<string, mixed>> The values per column key, then per group key.
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function calculatedByKey(array $request): array {
		$byKey = [];
		foreach ($request['calculated'] as $column) {
			$evaluator = $this->evaluator(request: $request);
			$byKey[$column['as']] = [];
			foreach ($evaluator->values(expression: new ReportMetricExpression(expression: $column['expression']), decimals: $column['decimals']) as $entry) {
				$byKey[$column['as']][$entry['key']] = ($entry['value'] ?? 0.0);
			}
		}

		return $byKey;
	}//end calculatedByKey()

	/**
	 * The evaluator of a calculated column's grouped aggregations, over the period-narrowed source filter.
	 *
	 * @param array<string, mixed> $request `{section, filter}`: the section and the period-narrowed source filter.
	 *
	 * @return ReportMetricGroups
	 */
	private function evaluator(array $request): ReportMetricGroups {
		return new ReportMetricGroups(
			run: $this->groupedRun(filter: $request['filter']),
			groupBy: (string)($request['section']['groupBy'] ?? ''),
			products: $this->groupedProducts(filter: $request['filter']),
			lookups: $this->groupedLookups(request: $request)
		);
	}//end evaluator()

	/**
	 * A group's values by column key: those of a multi-metric answer, or its one value under the first column's key.
	 *
	 * @param array<string, mixed> $group    The runner's group.
	 * @param string               $firstKey The first plain column's key.
	 *
	 * @return array<string, mixed>
	 */
	private static function valuesOf(array $group, string $firstKey): array {
		if (is_array($group['values'] ?? null) === true) {
			return $group['values'];
		}

		return [$firstKey => ($group['value'] ?? null)];
	}//end valuesOf()

	/**
	 * The grouped run an expression's aggregations go through: the source filter narrowed by the aggregation's own condition.
	 *
	 * @param array<string, mixed> $filter The period-narrowed source filter.
	 *
	 * @return Closure `fn(string $metric, ?string $field, array $extra, string $groupBy): array`, the run's groups.
	 */
	private function groupedRun(array $filter): Closure {
		return fn (string $metric, ?string $field, array $extra, string $groupBy): array => (array)((($this->run)(
			AggregationQuery::grouped(metric: $metric, field: $field, filter: array_merge($filter, $extra), groupBy: ['field' => $groupBy])
		))['groups'] ?? []);
	}//end groupedRun()

	/**
	 * The SUMPRODUCT per group, narrowed like the other aggregations; null when no per-object reader is wired.
	 *
	 * @param array<string, mixed> $filter The period-narrowed source filter.
	 *
	 * @return Closure|null `fn(array $factors, array $extra, string $groupBy): array<string, float>`
	 */
	private function groupedProducts(array $filter): ?Closure {
		if ($this->products === null) {
			return null;
		}

		$products = $this->products;

		return static fn (array $factors, array $extra, string $groupBy): array => $products($factors, array_merge($filter, $extra), $groupBy);
	}//end groupedProducts()

	/**
	 * The keyed sum of a lookup the section declares under `lookups`, per group; null when no reader is wired.
	 *
	 * The section's filter narrows the counted objects; the lookup's own `filters` narrows the objects it sums.
	 *
	 * @param array<string, mixed> $request `{section, filter}`: the section and the period-narrowed source filter.
	 *
	 * @return Closure|null `fn(string $name, array $extra, string $groupBy): array<string, float>`
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function groupedLookups(array $request): ?Closure {
		if ($this->lookups === null) {
			return null;
		}

		$lookups  = $this->lookups;
		$declared = (array) ($request['section']['lookups'] ?? []);
		$filter   = $request['filter'];

		return static fn (string $name, array $extra, string $groupBy): array => $lookups(
			(array) ($declared[$name] ?? throw new InvalidArgumentException(sprintf('LOOKUP(%s) names no lookup of this section', $name))),
			array_merge($filter, $extra),
			$groupBy
		);
	}//end groupedLookups()

	/**
	 * The query layout: grouped by the section's field, with every metric when there is more than one.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $metrics The checked metrics.
	 *
	 * @return AggregationLayout
	 */
	private static function layout(array $section, array $metrics): AggregationLayout {
		$entries = null;
		if (count($metrics) > 1) {
			$entries = array_map(
				static fn (array $entry): array => ['metric' => $entry['metric'], 'field' => $entry['field'], 'as' => $entry['as']],
				$metrics
			);
		}

		return new AggregationLayout(groupBy: ['field' => (string)($section['groupBy'] ?? '')], metrics: $entries);
	}//end layout()

	/**
	 * The groups as `{key, value}` of the first metric, for the writers that read groups.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's groups.
	 * @param array<string, mixed>             $metric The first metric.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function firstValueGroups(array $groups, array $metric): array {
		$out = [];
		foreach ($groups as $group) {
			$value = ($group['value'] ?? ($group['values'][$metric['as']] ?? null));
			$out[] = ['key' => ($group['key'] ?? ''), 'value' => $value];
		}

		return $out;
	}//end firstValueGroups()
}//end class

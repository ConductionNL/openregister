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
	 */
	public function __construct(
		private readonly Closure $run,
		private readonly ?Closure $products = null,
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
		return ($section['type'] ?? 'grouped') === 'grouped' && ReportGroupedTable::applies(section: $section);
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
		$ranked  = ReportGroupedColumns::ranked(groups: $this->groups(section: $section, filter: $filter, metrics: $metrics), section: $section);

		return [
			'groups'     => $this->firstValueGroups(groups: $ranked['groups'], metric: $metrics[0]),
			'table'      => ReportGroupedTable::metricsTable(section: $section, groups: $ranked['groups']),
			'groupCount' => $ranked['total'],
		];
	}//end data()

	/**
	 * Every group's row: the runner's answer for the plain metrics, with the calculated columns added when there are any.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<string, mixed>             $filter  The source filter, narrowed to the period.
	 * @param array<int, array<string, mixed>> $metrics The checked metrics.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function groups(array $section, array $filter, array $metrics): array {
		$queried    = self::plain(metrics: $metrics);
		$groups     = $this->plainGroups(section: $section, filter: $filter, queried: $queried);
		$calculated = array_values(array_filter($metrics, static fn (array $entry): bool => $entry['metric'] === ReportGroupedTable::EXPRESSION));
		if ($calculated === []) {
			return $groups;
		}

		$columns = ['plain' => $queried, 'calculated' => $calculated];
		return $this->withCalculated(request: ['section' => $section, 'filter' => $filter], groups: $groups, columns: $columns);
	}//end groups()

	/**
	 * The runner's groups for the metrics it answers itself.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<string, mixed>             $filter  The source filter, narrowed to the period.
	 * @param array<int, array<string, mixed>> $queried The plain metrics, the first one leading the query.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function plainGroups(array $section, array $filter, array $queried): array {
		$query = AggregationQuery::create(
			metric: $queried[0]['metric'],
			field: $queried[0]['field'],
			filter: $filter,
			layout: self::layout(section: $section, metrics: $queried)
		);

		return (($this->run)($query)['groups'] ?? []);
	}//end plainGroups()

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
	 * @param array<string, mixed>             $request `{section, filter}`: the section and the period-narrowed source filter.
	 * @param array<int, array<string, mixed>> $groups  The runner's groups for the plain metrics.
	 * @param array<string, mixed>             $columns `{plain, calculated}`: the metrics the runner answered and the calculated ones.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function withCalculated(array $request, array $groups, array $columns): array {
		$byKey = $this->calculatedByKey(request: $request, calculated: $columns['calculated']);
		$out   = [];
		foreach ($groups as $group) {
			$key    = (string)($group['key'] ?? '');
			$values = self::valuesOf(group: $group, firstKey: $columns['plain'][0]['as']);
			foreach ($columns['calculated'] as $column) {
				$values[$column['as']] = ($byKey[$column['as']][$key] ?? 0.0);
			}

			unset($group['value']);
			$group['values'] = $values;
			$out[]           = $group;
		}

		return $out;
	}//end withCalculated()

	/**
	 * Every calculated column's value per group key.
	 *
	 * @param array<string, mixed>             $request    `{section, filter}`: the section and the period-narrowed source filter.
	 * @param array<int, array<string, mixed>> $calculated The calculated columns.
	 *
	 * @return array<string, array<string, mixed>> Column key to group key to value.
	 *
	 * @throws \InvalidArgumentException When an expression cannot be grouped.
	 */
	private function calculatedByKey(array $request, array $calculated): array {
		$byKey = [];
		foreach ($calculated as $column) {
			$byKey[$column['as']] = array_replace(($byKey[$column['as']] ?? []), $this->columnByKey(request: $request, column: $column));
		}

		return $byKey;
	}//end calculatedByKey()

	/**
	 * One calculated column's value per group key.
	 *
	 * @param array<string, mixed> $request `{section, filter}`: the section and the period-narrowed source filter.
	 * @param array<string, mixed> $column  The calculated column: its expression and decimals.
	 *
	 * @return array<string, mixed> Group key to value.
	 *
	 * @throws \InvalidArgumentException When the expression cannot be grouped.
	 */
	private function columnByKey(array $request, array $column): array {
		$evaluator = new ReportMetricGroups(
			run: $this->groupedRun(filter: $request['filter']),
			groupBy: (string)($request['section']['groupBy'] ?? ''),
			products: $this->groupedProducts(filter: $request['filter'])
		);
		$values    = [];
		foreach ($evaluator->values(expression: new ReportMetricExpression(expression: $column['expression']), decimals: $column['decimals']) as $entry) {
			$values[$entry['key']] = ($entry['value'] ?? 0.0);
		}

		return $values;
	}//end columnByKey()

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

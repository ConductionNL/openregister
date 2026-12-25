<?php

/**
 * Runs a grouped report section that groups by two fields (a pivot) or lists
 * several metrics per group, and answers its groups and its table.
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
 * A pivot or multi-metric section: the queries it sends and the table it answers with.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportGroupedTable and AggregationQuery::create() are stateless static helpers.
 */
final class ReportGroupedSection {
	/**
	 * Constructor.
	 *
	 * @param Closure $run Runs an AggregationQuery with the caller's rights and answers the runner's envelope.
	 */
	public function __construct(
		private readonly Closure $run,
	) {
	}//end __construct()

	/**
	 * Whether the section needs a table: two grouping fields or a list of metrics.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @throws \InvalidArgumentException When the grouping is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function applies(array $section): bool {
		return ReportGroupedTable::applies(section: $section);
	}//end applies()

	/**
	 * Refuse a malformed grouping or metric list before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the grouping or the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertValid(array $section): void {
		ReportGroupedTable::fields(section: $section);
		ReportGroupedTable::metrics(section: $section);
	}//end assertValid()

	/**
	 * The section's groups and table.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>}
	 *
	 * @throws \InvalidArgumentException When the grouping or the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(array $section, array $filter): array {
		$fields  = ReportGroupedTable::fields(section: $section);
		$metrics = ReportGroupedTable::metrics(section: $section);

		if (count($fields) === 2) {
			return $this->pivot(section: $section, metric: $metrics[0], filter: $filter);
		}

		$entries = null;
		if (count($metrics) > 1) {
			$entries = array_map(
				static fn (array $entry): array => ['metric' => $entry['metric'], 'field' => $entry['field'], 'as' => $entry['as']],
				$metrics
			);
		}

		$groups = $this->groups(
			metric: $metrics[0],
			filter: $filter,
			layout: new AggregationLayout(groupBy: ['field' => $fields[0]], metrics: $entries)
		);

		return [
			'groups' => $this->firstValueGroups(groups: $groups, metric: $metrics[0]),
			'table'  => ReportGroupedTable::metricsTable(section: $section, metrics: $metrics, groups: $groups),
		];
	}//end data()

	/**
	 * A pivot: one metric by two fields, with the totals of every row and column.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $metric  The metric.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>}
	 */
	private function pivot(array $section, array $metric, array $filter): array {
		[$rowField, $columnField] = ReportGroupedTable::fields(section: $section);

		$pair   = new AggregationLayout(groupBy: ['fields' => [$rowField, $columnField]]);
		$cells  = $this->groups(metric: $metric, filter: $filter, layout: $pair);
		$totals = [
			'rows'    => $this->groups(metric: $metric, filter: $filter, layout: new AggregationLayout(groupBy: ['field' => $rowField])),
			'columns' => $this->groups(metric: $metric, filter: $filter, layout: new AggregationLayout(groupBy: ['field' => $columnField])),
			'all'     => $this->whole(metric: $metric, filter: $filter),
		];

		$groups = [];
		foreach ($cells as $cell) {
			$names    = array_map('strval', array_values((array)($cell['keys'] ?? [])));
			$groups[] = ['key' => implode(' / ', $names), 'value' => ($cell['value'] ?? null)];
		}

		return [
			'groups' => $groups,
			'table'  => ReportGroupedTable::pivotTable(section: $section, metric: $metric['metric'], cells: $cells, totals: $totals),
		];
	}//end pivot()

	/**
	 * The groups of one grouped query.
	 *
	 * @param array<string, mixed> $metric The metric.
	 * @param array<string, mixed> $filter The source filter.
	 * @param AggregationLayout    $layout The grouping.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(array $metric, array $filter, AggregationLayout $layout): array {
		$query = AggregationQuery::create(metric: $metric['metric'], field: $metric['field'], filter: $filter, layout: $layout);

		return (($this->run)($query)['groups'] ?? []);
	}//end groups()

	/**
	 * The metric over everything the filter lets through.
	 *
	 * @param array<string, mixed> $metric The metric.
	 * @param array<string, mixed> $filter The source filter.
	 *
	 * @return int|float
	 */
	private function whole(array $metric, array $filter): int|float {
		$query  = AggregationQuery::create(metric: $metric['metric'], field: $metric['field'], filter: $filter, layout: null);
		$result = ($this->run)($query);
		$value  = ($result['value'] ?? $result['count'] ?? 0);

		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end whole()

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

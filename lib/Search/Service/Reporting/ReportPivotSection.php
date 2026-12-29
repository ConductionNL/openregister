<?php

/**
 * A grouped report section with two grouping fields, laid out as a cross table.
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
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A cell per (row, column) pair, a total per row and a total per column.
 *
 * The totals are their own grouped queries, so they are right for every metric, not only count and sum.
 * `groups` keeps one entry per row (its total), so a writer that knows no pivot still renders.
 * `table` lays the pivot out with named columns, which every writer renders as the cross table.
 */
final class ReportPivotSection {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 * @param Closure             $run     Runs a query with the caller's rights: `fn (ReportSectionSource, AggregationQuery): array`.
	 */
	public function __construct(
		private readonly ReportSectionSource $source,
		private readonly Closure $run,
	) {
	}//end __construct()

	/**
	 * The section's data: `groups` (one per row) and the `pivot`.
	 *
	 * @param array<string, mixed> $section The section, with `groupBy` and `columnBy`.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, pivot: array<string, mixed>, table: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(array $section, array $filter): array {
		$groupsBy = fn (array $groupBy): array => $this->groups(section: $section, request: ['filter' => $filter, 'groupBy' => $groupBy]);
		$pivot = $this->pivot(section: $section, groupsBy: $groupsBy);

		return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
	}//end data()

	/**
	 * The pivot: rows, columns, cells and both totals.
	 *
	 * @param array<string, mixed> $section  The section, with `groupBy` and `columnBy`.
	 * @param Closure              $groupsBy Runs the section grouped by the given `groupBy` spec.
	 *
	 * @return array<string, mixed>
	 */
	private function pivot(array $section, Closure $groupsBy): array {
		$row = (string)$section['groupBy'];
		$column = (string)$section['columnBy'];
		$metric = (string)($section['metric'] ?? '');
		$rowTotals = (new ReportSectionRows())->withListedRows(groups: $groupsBy(['field' => $row]), rows: ($section['rows'] ?? []), metric: $metric);
		$columnTotals = $groupsBy(['field' => $column]);

		return [
			'rows' => array_column($rowTotals, 'key'),
			'columns' => array_column($columnTotals, 'key'),
			'cells' => $this->cells(groups: $groupsBy(['fields' => [$row, $column]]), fields: [$row, $column]),
			'rowTotals' => $rowTotals,
			'columnTotals' => $columnTotals,
		];
	}//end pivot()

	/**
	 * The groups of one grouped run.
	 *
	 * @param array<string, mixed> $section The section, for its metric.
	 * @param array<string, mixed> $request The `filter` and the `groupBy` of this run.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(array $section, array $request): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = null;
		if ($metric !== AggregationQuery::METRIC_COUNT && is_string($section['field'] ?? null) === true) {
			$field = $section['field'];
		}

		$layout = new AggregationLayout(groupBy: $request['groupBy']);
		$query = AggregationQuery::create(metric: $metric, field: $field, filter: $request['filter'], layout: $layout);
		$groups = (($this->run)($this->source, $query)['groups'] ?? []);

		return array_values(array_filter((array)$groups, 'is_array'));
	}//end groups()

	/**
	 * The cells of a two-field run, each as its row, its column and its value.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's groups (`keys`, `value`).
	 * @param array<int, string>               $fields The row field and the column field.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function cells(array $groups, array $fields): array {
		$cells = [];
		foreach ($groups as $group) {
			$keys = (array)($group['keys'] ?? []);
			$cells[] = [
				'row'    => self::keyOf(keys: $keys, field: $fields[0]),
				'column' => self::keyOf(keys: $keys, field: $fields[1]),
				'value'  => ($group['value'] ?? 0),
			];
		}

		return $cells;
	}//end cells()

	/**
	 * A group's key for one field, read the way AggregateReportEnvelope reads it.
	 *
	 * A multi-field run keys a metadata field under its column alias
	 * (`@self.created` under `_created`), a plain field under its own name.
	 *
	 * @param array<string, mixed> $keys  The group's keys.
	 * @param string               $field The field as the section names it.
	 *
	 * @return string The key, or '' when the group carries none.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private static function keyOf(array $keys, string $field): string {
		return (string)($keys[AggregateReportEnvelope::column(field: $field)] ?? ($keys[$field] ?? ''));
	}//end keyOf()
}//end class

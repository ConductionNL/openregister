<?php

/**
 * A pivot laid out as a table with named columns, the shape every report writer renders.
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

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Turns a pivot (rows, columns, cells, row and column totals) into `{columns, rows}`.
 *
 * The header is the row field, one column per column value and `Total`. Each row is its key, its
 * cells in column order and its row total. The last row holds the column totals. A pair without
 * a cell is 0 for count and sum, and empty for the other metrics, where no value is not zero.
 * The corner cell stays empty: the engine has no grand total that is right for every metric.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportPivotTable {
	/**
	 * The label of the total column and the total row.
	 */
	public const TOTAL = 'Total';

	/**
	 * The pivot as a table.
	 *
	 * @param array<string, mixed> $section The section, for its `groupBy` field and its metric.
	 * @param array<string, mixed> $pivot The pivot: `rows`, `columns`, `cells`, `rowTotals`, `columnTotals`.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function table(array $section, array $pivot): array {
		$columns = array_map(static fn (mixed $column): string => (string)$column, self::listOf(pivot: $pivot, key: 'columns'));
		$empty = $this->emptyCell(section: $section);
		$cells = $this->cellValues(cells: self::listOf(pivot: $pivot, key: 'cells'));
		$rows = [];
		foreach ($this->groups(groups: self::listOf(pivot: $pivot, key: 'rowTotals')) as $total) {
			$byColumn = ($cells[$total['key']] ?? []);
			$label = (string)($total['label'] ?? $total['key']);
			$rows[] = array_merge(self::line(label: $label, byColumn: $byColumn, columns: $columns, empty: $empty), [($total['value'] ?? $empty)]);
		}

		$columnTotals = array_column($this->groups(groups: self::listOf(pivot: $pivot, key: 'columnTotals')), 'value', 'key');
		$rows[] = array_merge(self::line(label: self::TOTAL, byColumn: $columnTotals, columns: $columns, empty: $empty), [null]);

		return ['columns' => array_merge([(string)($section['groupBy'] ?? '')], $columns, [self::TOTAL]), 'rows' => $rows];
	}//end table()

	/**
	 * One of the pivot's lists, or an empty one when it is missing.
	 *
	 * @param array<string, mixed> $pivot The pivot.
	 * @param string               $key   `columns`, `cells`, `rowTotals` or `columnTotals`.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function listOf(array $pivot, string $key): array {
		return (array)($pivot[$key] ?? []);
	}//end listOf()

	/**
	 * One table line: the label, then each column's value or the empty cell.
	 *
	 * @param string               $label    The line's label.
	 * @param array<string, mixed> $byColumn The line's values by column key.
	 * @param array<int, string>   $columns  The column keys, in order.
	 * @param mixed                $empty    The value of a column without one.
	 *
	 * @return array<int, mixed>
	 */
	private static function line(string $label, array $byColumn, array $columns, mixed $empty): array {
		$line = [$label];
		foreach ($columns as $column) {
			$line[] = ($byColumn[$column] ?? $empty);
		}

		return $line;
	}//end line()

	/**
	 * The cells by row key and column key.
	 *
	 * @param array<int, mixed> $cells The pivot's cells (`row`, `column`, `value`).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function cellValues(array $cells): array {
		$values = [];
		foreach ($cells as $cell) {
			if (is_array($cell) === true) {
				$values[(string)($cell['row'] ?? '')][(string)($cell['column'] ?? '')] = ($cell['value'] ?? null);
			}
		}

		return $values;
	}//end cellValues()

	/**
	 * The well-formed groups of a total list, each with its key as a string.
	 *
	 * @param array<int, mixed> $groups A total list (`key`, `value`, an optional `label`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(array $groups): array {
		$result = [];
		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$result[] = array_merge($group, ['key' => (string)($group['key'] ?? '')]);
			}
		}

		return $result;
	}//end groups()

	/**
	 * The value of a pair without a cell: 0 for count and sum, empty otherwise.
	 *
	 * @param array<string, mixed> $section The section, for its metric.
	 *
	 * @return int|null
	 */
	private function emptyCell(array $section): ?int {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			return 0;
		}

		return null;
	}//end emptyCell()
}//end class

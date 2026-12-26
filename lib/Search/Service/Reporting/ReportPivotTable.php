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
		$columns = array_map(static fn (mixed $column): string => (string)$column, (array)($pivot['columns'] ?? []));
		$empty = $this->emptyCell(section: $section);
		$values = $this->cellValues(cells: (array)($pivot['cells'] ?? []));
		$rows = [];
		foreach ((array)($pivot['rowTotals'] ?? []) as $total) {
			$key = (string)($total['key'] ?? '');
			$line = [(string)($total['label'] ?? $key)];
			foreach ($columns as $column) {
				$line[] = ($values[$key][$column] ?? $empty);
			}

			$line[] = ($total['value'] ?? $empty);
			$rows[] = $line;
		}

		$rows[] = $this->totalRow(columns: $columns, columnTotals: (array)($pivot['columnTotals'] ?? []), empty: $empty);

		return ['columns' => array_merge([(string)($section['groupBy'] ?? '')], $columns, [self::TOTAL]), 'rows' => $rows];
	}//end table()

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
	 * The last row: `Total`, the column totals in column order, and an empty corner.
	 *
	 * @param array<int, string> $columns The column keys, in order.
	 * @param array<int, mixed> $columnTotals The pivot's column totals (`key`, `value`).
	 * @param int|null $empty The value of a column without a total.
	 *
	 * @return array<int, mixed>
	 */
	private function totalRow(array $columns, array $columnTotals, ?int $empty): array {
		$byKey = [];
		foreach ($columnTotals as $total) {
			if (is_array($total) === true) {
				$byKey[(string)($total['key'] ?? '')] = ($total['value'] ?? null);
			}
		}

		$line = [self::TOTAL];
		foreach ($columns as $column) {
			$line[] = ($byKey[$column] ?? $empty);
		}

		$line[] = null;

		return $line;
	}//end totalRow()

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

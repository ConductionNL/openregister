<?php

/**
 * The table of a grouped report section as the tabular writers show it: a level column after each levelled column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Widens a grouped table with a `<column> level` column after each column that declares thresholds.
 *
 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
 */
class ReportLevelColumns {

	/**
	 * The table as the tabular writers show it: a level column after each levelled column.
	 *
	 * The level column is headed `<column> level` and holds the row's level, empty when the value has none.
	 * A table without levelled columns is returned as it is.
	 *
	 * @param array<string, mixed> $table A table from `ReportGroupedTable::metricsTable()`.
	 *
	 * @return array<string, mixed> The table with `columns` and `rows` widened.
	 *
	 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
	 */
	public function widen(array $table): array {
		$positions = ($table['levelColumns'] ?? []);
		if (is_array($positions) === false || $positions === []) {
			return $table;
		}

		arsort($positions);
		$columns = array_values((array) ($table['columns'] ?? []));
		$rows    = array_values((array) ($table['rows'] ?? []));
		foreach ($positions as $key => $position) {
			array_splice($columns, ($position + 1), 0, [sprintf('%s level', (string) ($columns[$position] ?? $key))]);
			$levels = array_map(static fn (mixed $row): string => (string) (((array) $row)[$key] ?? ''), (array) ($table['levels'] ?? []));
			$rows   = $this->rowsWithLevel(rows: $rows, column: ['position' => $position, 'levels' => array_values($levels)]);
		}

		$table['columns'] = $columns;
		$table['rows']    = $rows;

		return $table;
	}//end widen()

	/**
	 * The rows with one column's level inserted after its value.
	 *
	 * @param array<int, mixed>                                $rows   The rows.
	 * @param array{position: int, levels: array<int, string>} $column The column's position in a row and its level per row.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function rowsWithLevel(array $rows, array $column): array {
		foreach ($rows as $index => $row) {
			$row = array_values((array) $row);
			array_splice($row, ($column['position'] + 1), 0, [($column['levels'][$index] ?? '')]);
			$rows[$index] = $row;
		}

		return $rows;
	}//end rowsWithLevel()
}//end class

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
		foreach ($positions as $key => $position) {
			$table = $this->withLevel(table: $table, column: ['key' => (string) $key, 'position' => (int) $position]);
		}

		return $table;
	}//end widen()

	/**
	 * The table with one column's level inserted after its value, in the header and in every row.
	 *
	 * @param array<string, mixed>                $table  The table.
	 * @param array{key: string, position: int} $column The column's key and its position in a row.
	 *
	 * @return array<string, mixed>
	 */
	private function withLevel(array $table, array $column): array {
		$columns = array_values((array) ($table['columns'] ?? []));
		$at      = ($column['position'] + 1);
		array_splice($columns, $at, 0, [sprintf('%s level', (string) ($columns[$column['position']] ?? $column['key']))]);

		$levels = array_values((array) ($table['levels'] ?? []));
		$rows   = array_values((array) ($table['rows'] ?? []));
		foreach ($rows as $index => $row) {
			$row = array_values((array) $row);
			array_splice($row, $at, 0, [(string) (((array) ($levels[$index] ?? []))[$column['key']] ?? '')]);
			$rows[$index] = $row;
		}

		return array_merge($table, ['columns' => $columns, 'rows' => $rows]);
	}//end withLevel()
}//end class

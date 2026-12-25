<?php

/**
 * The rows of a grouped report section.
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

/**
 * Puts every row a section lists in its groups, 0 included, so a report
 * cannot suggest a listed key does not apply because nothing matched it.
 */
final class ReportSectionRows {
	/**
	 * The groups with every listed row present, in the listed order; keys
	 * the data has but the list does not follow after it.
	 *
	 * @param array<int, mixed> $groups The runner's groups (`key`, `value`).
	 * @param mixed             $rows   The section's listed row keys.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function withListedRows(array $groups, mixed $rows): array {
		$byKey = [];
		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$byKey[(string)($group['key'] ?? '')] = $group;
			}
		}

		$listed = [];
		if (is_array($rows) === true) {
			$listed = array_values(array_unique(array_map(static fn (mixed $row): string => (string)$row, $rows)));
		}

		$result = [];
		foreach ($listed as $key) {
			$result[] = ($byKey[$key] ?? ['key' => $key, 'value' => 0]);
			unset($byKey[$key]);
		}

		return array_merge($result, array_values($byKey));
	}//end withListedRows()

	/**
	 * The pivot of a section.
	 *
	 * @param array<int, mixed> $cells        The runner's groups for both fields (`keys`, `value`).
	 * @param string            $rowField     The row field.
	 * @param string            $columnField  The column field.
	 * @param array<int, mixed> $rowTotals    The runner's groups for the row field alone.
	 * @param array<int, mixed> $columnTotals The runner's groups for the column field alone.
	 * @param mixed             $rows         The section's listed row keys, kept first and present even when empty.
	 *
	 * @return array{rows: array<int, string>, columns: array<int, string>, cells: array<int, array<string, mixed>>,
 *   rowTotals: array<int, array<string, mixed>>, columnTotals: array<int, array<string, mixed>>}
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) One input per query the pivot is made of.
	 */
	public function pivot(array $cells, string $rowField, string $columnField, array $rowTotals, array $columnTotals, mixed $rows): array {
		$pairs = [];
		foreach ($cells as $cell) {
			if (is_array($cell) === false || is_array($cell['keys'] ?? null) === false) {
				continue;
			}

			$pairs[] = [
				'row' => (string)($cell['keys'][$rowField] ?? ''),
				'column' => (string)($cell['keys'][$columnField] ?? ''),
				'value' => ($cell['value'] ?? 0),
			];
		}

		$rowTotalGroups = $this->withListedRows(groups: $rowTotals, rows: $rows);
		$columnTotalGroups = $this->keyed(groups: $columnTotals);

		return [
			'rows' => array_map(static fn (array $group): string => (string)$group['key'], $rowTotalGroups),
			'columns' => array_map(static fn (array $group): string => (string)$group['key'], $columnTotalGroups),
			'cells' => $pairs,
			'rowTotals' => $rowTotalGroups,
			'columnTotals' => $columnTotalGroups,
		];
	}//end pivot()

	/**
	 * Groups with a string key, in the order given.
	 *
	 * @param array<int, mixed> $groups The runner's groups.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function keyed(array $groups): array {
		$result = [];
		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$result[] = ['key' => (string)($group['key'] ?? ''), 'value' => ($group['value'] ?? 0)];
			}
		}

		return $result;
	}//end keyed()
}//end class

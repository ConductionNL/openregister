<?php

/**
 * ReportCarriedFigures — a figure carried from period to period, and flags
 * that compare two figures of a row.
 *
 * A grouped section with `years` renders one block per period, oldest first.
 * With `carry: {into, from, start}` each group's `into` metric in a block is
 * set to its `from` metric in the block before; in the first block it is the
 * group's `start` metric, or zero. With `flags: [{name, left, op, right}]`
 * every row of every block gets one more column per flag, true or false,
 * and false when either figure is absent. Figures are the section's
 * `metrics` by their `as`: a field of the group enters as a metric over it
 * (`{"metric": "max", "field": "floor", "as": "floor"}`).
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
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Carries a figure across a section's period blocks and adds its flag columns.
 *
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportGroupedTable::metrics() is a stateless reader of the section's metric list.
 */
final class ReportCarriedFigures {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $section The grouped section.
	 */
	public function __construct(
		private readonly array $section,
	) {
	}//end __construct()

	/**
	 * Refuse a malformed `carry` or `flags`, or one naming a figure the section does not count, before anything is read.
	 *
	 * @param int|string $index The section's position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `carry` or `flags` is malformed.
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	public function assertValid(int|string $index): void {
		if (array_key_exists('carry', $this->section) === false && array_key_exists('flags', $this->section) === false) {
			// A section without these options is not read as a metrics table, so any section type passes as before.
			return;
		}

		(new ReportCarriedFiguresCheck(section: $this->section, index: $index))->assert(columns: $this->columns());
	}//end assertValid()

	/**
	 * The section's blocks with the carry applied over the chained periods and the flags added to every block.
	 *
	 * @param array<int, array{widget: array<string, mixed>, data: array<string, mixed>}> $blocks  The blocks, chained ones first.
	 * @param int                                                                         $chained The leading blocks in the chain.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	public function apply(array $blocks, int $chained): array {
		return $this->flaggedBlocks(blocks: $this->carriedBlocks(blocks: $blocks, chained: $chained));
	}//end apply()

	/**
	 * The blocks with each chained block opening on the one before it.
	 *
	 * @param array<int, array{widget: array<string, mixed>, data: array<string, mixed>}> $blocks  The blocks, chained ones first.
	 * @param int                                                                         $chained The leading blocks in the chain.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function carriedBlocks(array $blocks, int $chained): array {
		if (is_array($this->section['carry'] ?? null) === false) {
			return $blocks;
		}

		$previous = null;
		foreach (array_slice(array_keys($blocks), 0, $chained) as $position) {
			$blocks[$position]['data'] = $this->carried(data: $blocks[$position]['data'], previous: $previous);
			$previous = $blocks[$position]['data'];
		}

		return $blocks;
	}//end carriedBlocks()

	/**
	 * One block with each group's `into` set to its `from` in the block before, or to its `start` (or zero) in the first.
	 *
	 * @param array<string, mixed>      $data     The block's data, with its `table`.
	 * @param array<string, mixed>|null $previous The block before, carried already; null for the first.
	 *
	 * @return array<string, mixed>
	 */
	private function carried(array $data, ?array $previous): array {
		$into = $this->columns()[$this->section['carry']['into']];
		$closing = $this->closingByKey(previous: $previous);
		$rows = ($data['table']['rows'] ?? []);
		foreach ($rows as $position => $row) {
			$rows[$position][$into] = $this->opening(row: $row, closing: $closing);
		}

		$data['table']['rows'] = $rows;
		if ($into === 1) {
			$data['groups'] = $this->groupsFromTable(groups: ($data['groups'] ?? []), rows: $rows);
		}

		return $data;
	}//end carried()

	/**
	 * Each group's closing figure in the block before, by group key; null for the first block.
	 *
	 * @param array<string, mixed>|null $previous The block before.
	 *
	 * @return array<string, mixed>|null
	 */
	private function closingByKey(?array $previous): ?array {
		if ($previous === null) {
			return null;
		}

		$from = $this->columns()[$this->section['carry']['from']];
		$closing = [];
		foreach (($previous['table']['rows'] ?? []) as $row) {
			$closing[(string) $row[0]] = ($row[$from] ?? null);
		}

		return $closing;
	}//end closingByKey()

	/**
	 * A row's opening figure: its closing figure before, or in the first block its `start` figure, else zero.
	 *
	 * @param array<int, mixed>         $row     The row.
	 * @param array<string, mixed>|null $closing The closing figures before, by key; null in the first block.
	 *
	 * @return mixed
	 */
	private function opening(array $row, ?array $closing): mixed {
		if ($closing !== null) {
			return ($closing[(string) $row[0]] ?? 0);
		}

		$start = ($this->section['carry']['start'] ?? null);
		if (is_string($start) === false) {
			return 0;
		}

		return ($row[$this->columns()[$start]] ?? 0);
	}//end opening()

	/**
	 * The `groups` brought in line with the table's first metric, which they show.
	 *
	 * @param array<int, array<string, mixed>> $groups The block's groups.
	 * @param array<int, array<int, mixed>>    $rows   The table rows, carried.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groupsFromTable(array $groups, array $rows): array {
		$byKey = array_column($rows, 1, 0);
		foreach ($groups as $position => $group) {
			$key = (string) ($group['key'] ?? '');
			if (array_key_exists($key, $byKey) === true) {
				$groups[$position]['value'] = $byKey[$key];
			}
		}

		return $groups;
	}//end groupsFromTable()

	/**
	 * The blocks with a column per flag on every block that has a table.
	 *
	 * @param array<int, array{widget: array<string, mixed>, data: array<string, mixed>}> $blocks The blocks.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function flaggedBlocks(array $blocks): array {
		$flags = ($this->section['flags'] ?? []);
		if (is_array($flags) === false || $flags === []) {
			return $blocks;
		}

		foreach ($blocks as $position => $block) {
			if (is_array($block['data']['table'] ?? null) === true) {
				$blocks[$position]['data']['table'] = $this->flaggedTable(table: $block['data']['table'], flags: $flags);
			}
		}

		return $blocks;
	}//end flaggedBlocks()

	/**
	 * A table with a column per flag: true when the comparison holds, false when it does not or a figure is absent.
	 *
	 * @param array<string, mixed>             $table The table.
	 * @param array<int, array<string, mixed>> $flags The flags.
	 *
	 * @return array<string, mixed>
	 */
	private function flaggedTable(array $table, array $flags): array {
		$columns = $this->columns();
		$compare = new ReportFigureComparison();
		foreach ($flags as $flag) {
			$table['columns'][] = $flag['name'];
			foreach (($table['rows'] ?? []) as $position => $row) {
				$figures = [($row[$columns[$flag['left']]] ?? null), ($row[$columns[$flag['right']]] ?? null)];
				$table['rows'][$position][] = $compare->holds(op: $flag['op'], figures: $figures);
			}
		}

		return $table;
	}//end flaggedTable()

	/**
	 * The table column of each metric by its `as`: the row key is column 0, the metrics follow in order.
	 *
	 * @return array<string, int>
	 */
	private function columns(): array {
		$columns = [];
		foreach (ReportGroupedTable::metrics(section: $this->section) as $position => $metric) {
			$columns[$metric['as']] = ($position + 1);
		}

		return $columns;
	}//end columns()
}//end class

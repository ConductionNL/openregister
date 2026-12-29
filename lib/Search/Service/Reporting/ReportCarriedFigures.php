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
	 * Refuse a malformed `carry` or `flags` before anything is read.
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
		$this->assertCarry(index: $index);
		$this->assertKnown(index: $index);
		$this->assertFlags(index: $index);
	}//end assertValid()

	/**
	 * Refuse a `carry` on a section that does not repeat over periods, or one that does not name the metric that
	 * opens and the metric that closes a period.
	 *
	 * @param int|string $index The section's position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `carry` is misplaced or incomplete.
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	private function assertCarry(int|string $index): void {
		if (array_key_exists('carry', $this->section) === false) {
			return;
		}

		if (array_key_exists('years', $this->section) === false) {
			throw new InvalidArgumentException(sprintf('Section %s: `carry` needs `years`, the periods it carries a figure across', (string) $index));
		}

		$carry = $this->section['carry'];
		if (is_array($carry) === false || is_string($carry['into'] ?? null) === false || is_string($carry['from'] ?? null) === false) {
			throw new InvalidArgumentException(
				sprintf('Section %s: `carry` MUST name the metric that opens a period (`into`) and the one that closes it (`from`)', (string) $index)
			);
		}
	}//end assertCarry()

	/**
	 * Refuse `flags` that are not a list of `{name, left, op, right}` with a known comparison.
	 *
	 * @param int|string $index The section's position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a flag is malformed or its `op` is unknown.
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	private function assertFlags(int|string $index): void {
		if (array_key_exists('flags', $this->section) === false) {
			return;
		}

		$flags = $this->section['flags'];
		if (is_array($flags) === false || array_is_list($flags) === false) {
			throw new InvalidArgumentException(sprintf('Section %s: `flags` MUST be a list', (string) $index));
		}

		foreach ($flags as $flag) {
			if ((new ReportFigureComparison())->isFlag(flag: $flag) === false) {
				throw new InvalidArgumentException(
					sprintf(
						'Section %s: each of `flags` MUST have a name, a left and a right figure and an `op` of %s',
						(string) $index,
						implode(' ', ReportFigureComparison::OPS)
					)
				);
			}
		}
	}//end assertFlags()

	/**
	 * Refuse a carry whose `into`, `from` or `start` is not one of the section's metrics.
	 *
	 * @param int|string $index The section's position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the carry names a figure the section does not count.
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	private function assertKnown(int|string $index): void {
		$carry = ($this->section['carry'] ?? null);
		if (is_array($carry) === false) {
			return;
		}

		$known = array_keys($this->columns());
		foreach (['into', 'from', 'start'] as $role) {
			$name = ($carry[$role] ?? null);
			if ($name !== null && in_array($name, $known, true) === false) {
				throw new InvalidArgumentException(
					sprintf('Section %s: `carry.%s` names `%s`, which is not one of the section\'s `metrics`', (string) $index, $role, (string) $name)
				);
			}
		}
	}//end assertKnown()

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
		if (is_array($this->section['carry'] ?? null) === true) {
			$previous = null;
			$last     = min($chained, count($blocks));
			for ($i = 0; $i < $last; $i++) {
				$blocks[$i]['data'] = $this->carried(data: $blocks[$i]['data'], previous: $previous);
				$previous = $blocks[$i]['data'];
			}
		}

		if (is_array($this->section['flags'] ?? null) === true && $this->section['flags'] !== []) {
			foreach ($blocks as $i => $block) {
				$blocks[$i]['data'] = $this->flagged(data: $block['data']);
			}
		}

		return $blocks;
	}//end apply()

	/**
	 * One block with each group's `into` set to its `from` in the block before, or to its `start` (or zero) in the first.
	 *
	 * @param array<string, mixed>      $data     The block's data, with its `table`.
	 * @param array<string, mixed>|null $previous The block before, carried already; null for the first.
	 *
	 * @return array<string, mixed>
	 */
	private function carried(array $data, ?array $previous): array {
		$columns = $this->columns();
		$carry = $this->section['carry'];
		$into = $columns[$carry['into']];
		$from = $columns[$carry['from']];
		$start = null;
		if (is_string($carry['start'] ?? null) === true) {
			$start = $columns[$carry['start']];
		}

		$closing = [];
		foreach (($previous['table']['rows'] ?? []) as $row) {
			$closing[(string) $row[0]] = ($row[$from] ?? null);
		}

		$rows = ($data['table']['rows'] ?? []);
		foreach ($rows as $r => $row) {
			$opening = ($row[$start] ?? 0);
			if ($previous !== null) {
				$opening = ($closing[(string) $row[0]] ?? 0);
			}

			$rows[$r][$into] = ($opening ?? 0);
		}

		$data['table']['rows'] = $rows;
		return $this->withGroupValues(data: $data, column: $into);
	}//end carried()

	/**
	 * The block's `groups` brought in line with the table when the carried metric is the first one, which `groups` shows.
	 *
	 * @param array<string, mixed> $data   The block's data.
	 * @param int                  $column The carried metric's column.
	 *
	 * @return array<string, mixed>
	 */
	private function withGroupValues(array $data, int $column): array {
		if ($column !== 1 || is_array($data['groups'] ?? null) === false) {
			return $data;
		}

		$byKey = [];
		foreach ($data['table']['rows'] as $row) {
			$byKey[(string) $row[0]] = $row[1];
		}

		foreach ($data['groups'] as $g => $group) {
			$key = (string) ($group['key'] ?? '');
			if (array_key_exists($key, $byKey) === true) {
				$data['groups'][$g]['value'] = $byKey[$key];
			}
		}

		return $data;
	}//end withGroupValues()

	/**
	 * One block with a column per flag: true when the comparison holds, false when it does not or a figure is absent.
	 *
	 * @param array<string, mixed> $data The block's data, with its `table`.
	 *
	 * @return array<string, mixed>
	 */
	private function flagged(array $data): array {
		if (is_array($data['table'] ?? null) === false) {
			return $data;
		}

		$columns = $this->columns();
		$compare = new ReportFigureComparison();
		foreach ($this->section['flags'] as $flag) {
			$data['table']['columns'][] = $flag['name'];
			foreach (($data['table']['rows'] ?? []) as $r => $row) {
				$left = ($row[($columns[$flag['left']] ?? -1)] ?? null);
				$right = ($row[($columns[$flag['right']] ?? -1)] ?? null);
				$data['table']['rows'][$r][] = $compare->holds(left: $left, op: $flag['op'], right: $right);
			}
		}

		return $data;
	}//end flagged()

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

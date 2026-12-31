<?php

/**
 * ReportCarriedFiguresCheck — refuses a section's malformed `carry` or `flags`
 * before anything is read.
 *
 * A `carry` needs `years` and names the metric that opens a period (`into`),
 * the one that closes it (`from`) and optionally the one the first period
 * opens on (`start`). A flag is `{name, left, op, right}` with a known `op`.
 * Every figure either names MUST be one of the section's `metrics`, by `as`,
 * so a typo is a refusal rather than a column that is silently false.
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
 * Checks one section's `carry` and `flags`.
 *
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 */
final class ReportCarriedFiguresCheck {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 */
	public function __construct(
		private readonly array $section,
		private readonly int|string $index,
	) {
	}//end __construct()

	/**
	 * Refuse a malformed `carry` or `flags`, or one naming a figure that is not among the section's metrics.
	 *
	 * @param array<string, int> $columns The section's metrics by their `as`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `carry` or `flags` is malformed or names an unknown figure.
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	public function assert(array $columns): void {
		if (array_key_exists('carry', $this->section) === true) {
			$this->assertCarry(columns: $columns);
		}

		if (array_key_exists('flags', $this->section) === true) {
			$this->assertFlags(columns: $columns);
		}

		if (array_key_exists('carry', $this->section) === true || array_key_exists('flags', $this->section) === true) {
			$this->assertMetricsTable();
		}
	}//end assert()

	/**
	 * Refuse `carry` or `flags` on a section that renders no metrics table they could work on: one without its own
	 * `metrics` (it renders groups only), a pivot (`columnBy`, whose columns are the pivot values) or one that lists
	 * the keys missing from the period (rendered before the period blocks).
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section renders no metrics table.
	 */
	private function assertMetricsTable(): void {
		if (is_array($this->section['metrics'] ?? null) === false || $this->section['metrics'] === []) {
			$this->refuse(message: '`carry` and `flags` need the section\'s own `metrics`, the figures they name');
		}

		if (array_key_exists('columnBy', $this->section) === true) {
			$this->refuse(message: '`carry` and `flags` cannot be used with `columnBy`: a pivot\'s columns are not the section\'s `metrics`');
		}

		if (($this->section['missingFromPeriod'] ?? false) === true) {
			$this->refuse(message: '`carry` and `flags` cannot be used with `missingFromPeriod`, which lists keys rather than figures');
		}
	}//end assertMetricsTable()

	/**
	 * Refuse a carry without `years`, without both `into` and `from`, or naming an unknown figure.
	 *
	 * @param array<string, int> $columns The section's metrics by their `as`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the carry is misplaced, incomplete or names an unknown figure.
	 */
	private function assertCarry(array $columns): void {
		if (array_key_exists('years', $this->section) === false) {
			$this->refuse(message: '`carry` needs `years`, the periods it carries a figure across');
		}

		$carry = $this->section['carry'];
		if (is_array($carry) === false || is_string($carry['into'] ?? null) === false || is_string($carry['from'] ?? null) === false) {
			$this->refuse(message: '`carry` MUST name the metric that opens a period (`into`) and the one that closes it (`from`)');
		}

		$named = ['carry.into' => $carry['into'], 'carry.from' => $carry['from'], 'carry.start' => ($carry['start'] ?? null)];
		$this->assertKnown(names: array_filter($named, static fn (mixed $name): bool => $name !== null), columns: $columns);
	}//end assertCarry()

	/**
	 * Refuse `flags` that are not a list of `{name, left, op, right}` with a known `op` and known figures.
	 *
	 * @param array<string, int> $columns The section's metrics by their `as`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a flag is malformed or names an unknown figure.
	 */
	private function assertFlags(array $columns): void {
		$flags = $this->section['flags'];
		if (is_array($flags) === false || array_is_list($flags) === false) {
			$this->refuse(message: '`flags` MUST be a list');
		}

		$compare = new ReportFigureComparison();
		foreach ($flags as $flag) {
			if ($compare->isFlag(flag: $flag) === false) {
				$this->refuse(message: 'each of `flags` MUST have a name, a left and a right figure and an `op` of '.implode(' ', ReportFigureComparison::OPS));
			}

			$label = 'flag '.$flag['name'];
			$this->assertKnown(names: [$label.'.left' => $flag['left'], $label.'.right' => $flag['right']], columns: $columns);
		}
	}//end assertFlags()

	/**
	 * Refuse a name that is not one of the section's metrics.
	 *
	 * @param array<string, mixed> $names   The names, keyed by where they are named (`carry.into`, `flag under.left`).
	 * @param array<string, int>   $columns The section's metrics by their `as`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a name is unknown.
	 */
	private function assertKnown(array $names, array $columns): void {
		foreach ($names as $where => $name) {
			if (is_string($name) === false || array_key_exists($name, $columns) === false) {
				$shown = gettype($name);
				if (is_string($name) === true) {
					$shown = $name;
				}

				$this->refuse(message: sprintf('`%s` names `%s`, which is not one of the section\'s `metrics`', $where, $shown));
			}
		}
	}//end assertKnown()

	/**
	 * Refuse the section with a message naming its position.
	 *
	 * @param string $message What is wrong.
	 *
	 * @return never
	 *
	 * @throws InvalidArgumentException Always.
	 */
	private function refuse(string $message): never {
		throw new InvalidArgumentException(sprintf('Section %s: %s', (string) $this->index, $message));
	}//end refuse()
}//end class

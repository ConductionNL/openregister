<?php

/**
 * ReportFigureComparison — the comparison a report section's flag makes between two figures.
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

/**
 * Checks a flag's shape and evaluates its comparison; holds no state.
 *
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 */
final class ReportFigureComparison {

	/**
	 * The comparisons a section's `flags` may make between two figures.
	 *
	 * @var array<int, string>
	 */
	public const OPS = ['<', '<=', '>', '>=', '=', '!='];

	/**
	 * Whether one entry of `flags` has a name, a left and a right figure and a known `op`.
	 *
	 * @param mixed $flag The entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	public function isFlag(mixed $flag): bool {
		if (is_array($flag) === false) {
			return false;
		}

		$named = (is_string($flag['name'] ?? null) === true && is_string($flag['left'] ?? null) === true);

		return ($named === true && is_string($flag['right'] ?? null) === true && in_array($flag['op'] ?? null, self::OPS, true) === true);
	}//end isFlag()

	/**
	 * Whether `left op right` holds for two numbers; false when either is absent or not a number.
	 *
	 * @param string            $op      One of `<`, `<=`, `>`, `>=`, `=`, `!=`.
	 * @param array{mixed, mixed} $figures The left and the right figure.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
	 */
	public function holds(string $op, array $figures): bool {
		if (is_numeric($figures[0]) === false || is_numeric($figures[1]) === false) {
			return false;
		}

		[$left, $right] = array_map(floatval(...), $figures);

		return match ($op) {
			'<' => $left < $right,
			'<=' => $left <= $right,
			'>' => $left > $right,
			'>=' => $left >= $right,
			'=' => $left === $right,
			default => $left !== $right,
		};
	}//end holds()
}//end class

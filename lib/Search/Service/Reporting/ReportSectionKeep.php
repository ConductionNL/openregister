<?php

/**
 * A grouped report section that keeps only the groups whose figure reaches a value.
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
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Reads a section's `keep` option (`atLeast`, `atMost`: a number or the key of
 * a `total` section) and drops the groups whose figure falls outside it.
 *
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */
final class ReportSectionKeep {

	/**
	 * The bounds a `keep` may carry.
	 *
	 * @var list<string>
	 */
	public const BOUNDS = ['atLeast', 'atMost'];

	/**
	 * The section keys a section's `keep` names.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return list<string> The keys, empty without a `keep`.
	 *
	 * @throws InvalidArgumentException When the `keep` is malformed.
	 */
	public static function namedKeys(array $section): array {
		$keys = [];
		foreach (self::bounds(section: $section) as $bound) {
			if (is_string($bound) === true) {
				$keys[] = $bound;
			}
		}

		return $keys;
	}//end namedKeys()

	/**
	 * The section's groups limited by its `keep`.
	 *
	 * @param array<string, mixed>     $section The section.
	 * @param array<string, mixed>     $data    The section's data.
	 * @param array<string, int|float> $totals  The value of each keyed `total` section computed so far.
	 *
	 * @return array<string, mixed> The data with the groups that meet the bounds.
	 *
	 * @throws InvalidArgumentException When a bound names a section that is not a computed total.
	 */
	public static function apply(array $section, array $data, array $totals): array {
		$bounds = self::bounds(section: $section);
		if ($bounds === []) {
			return $data;
		}

		$limits = [];
		foreach ($bounds as $name => $bound) {
			$limits[$name] = self::limit(bound: $bound, totals: $totals);
		}

		$kept = array_filter(
			(array)($data['groups'] ?? []),
			static fn (mixed $group): bool => is_array($group) === true && self::meets(value: ($group['value'] ?? null), limits: $limits) === true
		);

		return ['groups' => array_values($kept)] + $data;
	}//end apply()

	/**
	 * Whether a group's figure is inside every limit.
	 *
	 * @param mixed                    $value  The group's figure.
	 * @param array<string, int|float> $limits The limits by bound name.
	 *
	 * @return bool
	 */
	private static function meets(mixed $value, array $limits): bool {
		if (is_int($value) === false && is_float($value) === false) {
			return false;
		}

		if (isset($limits['atLeast']) === true && $value < $limits['atLeast']) {
			return false;
		}

		return isset($limits['atMost']) === false || $value <= $limits['atMost'];
	}//end meets()

	/**
	 * A bound as a number.
	 *
	 * @param int|float|string         $bound  A number or a section key.
	 * @param array<string, int|float> $totals The computed totals by key.
	 *
	 * @return int|float The limit.
	 *
	 * @throws InvalidArgumentException When the key is not a computed total.
	 */
	private static function limit(int|float|string $bound, array $totals): int|float {
		if (is_string($bound) === false) {
			return $bound;
		}

		if (isset($totals[$bound]) === false) {
			throw new InvalidArgumentException(sprintf('`keep` names section "%s", which MUST be a keyed `total` section', $bound));
		}

		return $totals[$bound];
	}//end limit()

	/**
	 * The bounds of a section's `keep`, by name.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, int|float|string> The bounds.
	 *
	 * @throws InvalidArgumentException When `keep` is not an object of known bounds, or a bound is neither a number nor a key.
	 */
	private static function bounds(array $section): array {
		$keep = ($section['keep'] ?? null);
		if ($keep === null) {
			return [];
		}

		if (is_array($keep) === false || $keep === [] || array_diff(array_keys($keep), self::BOUNDS) !== []) {
			throw new InvalidArgumentException('`keep` MUST be an object with `atLeast` and/or `atMost`');
		}

		foreach ($keep as $bound) {
			if (self::isBound(bound: $bound) === false) {
				throw new InvalidArgumentException('A `keep` bound MUST be a number or the key of a `total` section');
			}
		}

		return $keep;
	}//end bounds()

	/**
	 * Whether a value is a number or a non-empty section key.
	 *
	 * @param mixed $bound The value.
	 *
	 * @return bool
	 */
	private static function isBound(mixed $bound): bool {
		return is_int($bound) === true || is_float($bound) === true || (is_string($bound) === true && $bound !== '');
	}//end isBound()
}//end class

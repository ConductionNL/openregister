<?php

/**
 * The distribution of a report's per-object values: percentiles and buckets.
 *
 * A percentile interpolates linearly between the two nearest ranks (the
 * spreadsheet PERCENTILE.INC rule), so the median of 1, 2, 3, 4 is 2.5 and
 * P90 of 1..10 is 9.1. A histogram counts every value in exactly one bucket:
 * bucket bounds `[7, 30, 90]` make `≤ 7`, `8-30`, `31-90` and `> 90`, each
 * bound inclusive at its top.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Functions over a list of values, without state.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */
final class ReportDistribution {
	/**
	 * The `rank`th percentile of the values, or null when there are none.
	 *
	 * @param array<int, float> $values The values, in any order.
	 * @param float             $rank   The percentile, 0 to 100.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function percentile(array $values, float $rank): ?float {
		if ($values === []) {
			return null;
		}

		sort($values);
		$position = (max(0.0, min(100.0, $rank)) / 100.0) * (float)(count($values) - 1);
		$lower = (int)floor($position);
		$upper = (int)ceil($position);

		return ($values[$lower] + (($values[$upper] - $values[$lower]) * ($position - (float)$lower)));
	}//end percentile()

	/**
	 * The rank of a percentile function name: 50 for MEDIAN, n for P1 to P99, null for any other name.
	 *
	 * @param string $name The function name.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function rankOf(string $name): ?int {
		$upper = strtoupper($name);
		if ($upper === 'MEDIAN') {
			return 50;
		}

		if (preg_match('/^P([1-9][0-9]?)$/', $upper, $match) === 1) {
			return (int)$match[1];
		}

		return null;
	}//end rankOf()

	/**
	 * Bucket bounds from a section: ascending numbers, at least one.
	 *
	 * @param mixed $bounds The section's `buckets`.
	 *
	 * @return array<int, float>
	 *
	 * @throws InvalidArgumentException When they are not ascending numbers.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function bounds(mixed $bounds): array {
		if (is_array($bounds) === false || $bounds === []) {
			throw self::badBounds();
		}

		$result = [];
		foreach (array_values($bounds) as $bound) {
			$result[] = self::nextBound(bound: $bound, previous: ($result[count($result) - 1] ?? null));
		}

		return $result;
	}//end bounds()

	/**
	 * One bound, which must be a number above the one before it.
	 *
	 * @param mixed      $bound    The bound.
	 * @param float|null $previous The bound before it, null for the first.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When it is not a number or not above the previous one.
	 */
	private static function nextBound(mixed $bound, ?float $previous): float {
		if (in_array(gettype($bound), ['integer', 'double'], true) === false) {
			throw self::badBounds();
		}

		if ($previous !== null && (float)$bound <= $previous) {
			throw self::badBounds();
		}

		return (float)$bound;
	}//end nextBound()

	/**
	 * The refusal of bucket bounds that are not ascending numbers.
	 *
	 * @return InvalidArgumentException
	 */
	private static function badBounds(): InvalidArgumentException {
		return new InvalidArgumentException('A histogram section MUST list its `buckets` as ascending upper bounds');
	}//end badBounds()

	/**
	 * The count per bucket, labelled, every value in exactly one bucket.
	 *
	 * @param array<int, float> $values The values.
	 * @param array<int, float> $bounds Ascending upper bounds; the last bucket is above the last bound.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function histogram(array $values, array $bounds): array {
		$counts = array_fill(0, count($bounds) + 1, 0);
		foreach ($values as $value) {
			$counts[self::bucketOf(value: $value, bounds: $bounds)]++;
		}

		$groups = [];
		foreach ($counts as $index => $count) {
			$groups[] = ['key' => self::label(index: $index, bounds: $bounds), 'value' => $count];
		}

		return $groups;
	}//end histogram()

	/**
	 * The index of the bucket a value falls in.
	 *
	 * @param float             $value  The value.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return int
	 */
	private static function bucketOf(float $value, array $bounds): int {
		foreach ($bounds as $index => $bound) {
			if ($value <= $bound) {
				return $index;
			}
		}

		return count($bounds);
	}//end bucketOf()

	/**
	 * A bucket's label: `≤ 7`, `8-30` (or `7-30` for bounds that are not whole), `> 90`.
	 *
	 * @param int               $index  The bucket.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return string
	 */
	private static function label(int $index, array $bounds): string {
		if ($index === 0) {
			return '≤ '.self::number(value: $bounds[0]);
		}

		if ($index === count($bounds)) {
			return '> '.self::number(value: $bounds[$index - 1]);
		}

		$lower = $bounds[$index - 1];
		if (floor($lower) === $lower && floor($bounds[$index]) === $bounds[$index]) {
			$lower += 1.0;
		}

		return self::number(value: $lower).'-'.self::number(value: $bounds[$index]);
	}//end label()

	/**
	 * A bound as text, without a trailing `.0`.
	 *
	 * @param float $value The bound.
	 *
	 * @return string
	 */
	private static function number(float $value): string {
		if (floor($value) === $value) {
			return (string)(int)$value;
		}

		return (string)$value;
	}//end number()
}//end class

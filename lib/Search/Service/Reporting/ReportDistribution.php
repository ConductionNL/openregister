<?php

/**
 * The distribution of a report's per-object values: percentiles and buckets.
 *
 * A percentile interpolates linearly between the two nearest ranks (the
 * spreadsheet PERCENTILE.INC rule), so the median of 1, 2, 3, 4 is 2.5 and
 * P90 of 1..10 is 9.1. A histogram counts every value in exactly one bucket,
 * from its lower bound (included) to its upper bound (not included): bounds
 * `[7, 30, 90]` make `under 7`, `7 to under 30`, `30 to under 90` and `90+`,
 * or `under 7`, `7-29`, `30-89` and `90+` for whole units such as days.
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
	 * Refuse a histogram section that cannot be counted: its `buckets` are not ascending
	 * numbers, or it names neither a numeric `field` nor `dates` with `later` and `earlier`.
	 * A section of any other type passes.
	 *
	 * Checked before anything is read, so a typo is a 400 rather than half a report.
	 *
	 * @param array<string, mixed> $section The histogram section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function assertHistogram(array $section): void {
		if (($section['type'] ?? null) !== 'histogram') {
			return;
		}

		$this->bounds(bounds: ($section['buckets'] ?? null));

		if (self::namesValue(section: $section) === true) {
			return;
		}

		throw new InvalidArgumentException('Name a `field`, or `dates` with `later` and `earlier`');
	}//end assertHistogram()

	/**
	 * Whether a histogram section names a numeric `field`, or `dates` with `later` and `earlier`.
	 *
	 * @param array<string, mixed> $section The histogram section.
	 *
	 * @return bool
	 */
	private static function namesValue(array $section): bool {
		$field = ($section['field'] ?? null);
		if (is_string($field) === true && $field !== '') {
			return true;
		}

		$dates = ($section['dates'] ?? null);

		if (is_array($dates) === false) {
			return false;
		}

		return self::isNamed(value: ($dates['later'] ?? null)) === true && self::isNamed(value: ($dates['earlier'] ?? null)) === true;
	}//end namesValue()

	/**
	 * Whether a date key names a field: a text that is not empty.
	 *
	 * @param mixed $value The value of `later` or `earlier`.
	 *
	 * @return bool
	 */
	private static function isNamed(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNamed()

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
		return new InvalidArgumentException('A histogram section MUST list its `buckets` as ascending numbers');
	}//end badBounds()

	/**
	 * The count per bucket, labelled, every value in exactly one bucket.
	 *
	 * A bucket holds the values from its lower bound (inclusive) to its upper bound
	 * (exclusive): bounds `[7, 30, 90]` give `under 7`, `7 to under 30`, `30 to under 90`
	 * and `90+`. Fractions are kept.
	 *
	 * @param array<int, float> $values The values.
	 * @param array<int, float> $bounds Ascending bounds; the last bucket is from the last bound up.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function histogram(array $values, array $bounds): array {
		$groups = [];
		foreach (self::counts(values: $values, bounds: $bounds) as $index => $count) {
			$groups[] = ['key' => self::label(index: $index, bounds: $bounds), 'value' => $count];
		}

		return $groups;
	}//end histogram()

	/**
	 * The count per bucket of values in whole units, such as a date difference in days.
	 *
	 * Each value is rounded down first, so an age of 7.2 days counts as 7, and the
	 * buckets are labelled as the whole values they hold: `under 7`, `7-29`, `30-89`, `90+`.
	 *
	 * @param array<int, float> $values The values.
	 * @param array<int, float> $bounds Ascending bounds; the last bucket is from the last bound up.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function wholeHistogram(array $values, array $bounds): array {
		$groups = [];
		$whole = array_map(static fn (float $value): float => floor($value), $values);
		foreach (self::counts(values: $whole, bounds: $bounds) as $index => $count) {
			$groups[] = ['key' => self::wholeLabel(index: $index, bounds: $bounds), 'value' => $count];
		}

		return $groups;
	}//end wholeHistogram()

	/**
	 * The number of values per bucket, in bucket order.
	 *
	 * @param array<int, float> $values The values.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return array<int, int>
	 */
	private static function counts(array $values, array $bounds): array {
		$counts = array_fill(0, count($bounds) + 1, 0);
		foreach ($values as $value) {
			$counts[self::bucketOf(value: $value, bounds: $bounds)]++;
		}

		return $counts;
	}//end counts()

	/**
	 * The index of the bucket a value falls in: the first bucket whose upper bound is above it.
	 *
	 * @param float             $value  The value.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return int
	 */
	private static function bucketOf(float $value, array $bounds): int {
		foreach ($bounds as $index => $bound) {
			if ($value < $bound) {
				return $index;
			}
		}

		return count($bounds);
	}//end bucketOf()

	/**
	 * A bucket's label: `under 7`, `7 to under 30`, `90+`.
	 *
	 * @param int               $index  The bucket.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return string
	 */
	private static function label(int $index, array $bounds): string {
		if ($index === 0) {
			return 'under '.self::number(value: $bounds[0]);
		}

		if ($index === count($bounds)) {
			return self::number(value: $bounds[$index - 1]).'+';
		}

		return self::number(value: $bounds[$index - 1]).' to under '.self::number(value: $bounds[$index]);
	}//end label()

	/**
	 * A bucket's label for whole values: `7-29`, or `8` when it holds one whole value; the
	 * first and last bucket, and a bucket that holds no whole value, as in label().
	 *
	 * @param int               $index  The bucket.
	 * @param array<int, float> $bounds The bounds.
	 *
	 * @return string
	 */
	private static function wholeLabel(int $index, array $bounds): string {
		if ($index === 0 || $index === count($bounds)) {
			return self::label(index: $index, bounds: $bounds);
		}

		$first = ceil($bounds[$index - 1]);
		$last = (ceil($bounds[$index]) - 1.0);
		if ($first > $last) {
			return self::label(index: $index, bounds: $bounds);
		}

		return self::wholeRange(first: $first, last: $last);
	}//end wholeLabel()

	/**
	 * The whole values a bucket holds, as `7-29`, or `7` when it holds one.
	 *
	 * @param float $first The first whole value in the bucket.
	 * @param float $last  The last whole value in the bucket.
	 *
	 * @return string
	 */
	private static function wholeRange(float $first, float $last): string {
		if ($first === $last) {
			return self::number(value: $first);
		}

		return self::number(value: $first).'-'.self::number(value: $last);
	}//end wholeRange()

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

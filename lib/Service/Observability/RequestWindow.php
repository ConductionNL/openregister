<?php

/**
 * The window between two request metric snapshots: its length, requests,
 * 5xx answers and durations, with the average and the p95 of a window.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

/**
 * Pure arithmetic over request metric snapshots, used by RequestAlertEvaluator.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */
final class RequestWindow {

	/**
	 * The percentile the response time threshold applies to.
	 *
	 * @var float
	 */
	private const PERCENTILE = 0.95;

	/**
	 * The difference between two snapshots, or null when there is no usable previous one.
	 *
	 * A total that went down (rows removed by the retention cleanup) starts a new baseline.
	 *
	 * @param array<string, mixed>                                                      $previous The previous snapshot.
	 * @param array{at: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>} $current  The totals now.
	 *
	 * @return array{minutes: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function between(array $previous, array $current): ?array {
		if ($previous['at'] === null || $current['requests'] < $previous['requests'] || $current['errors'] < $previous['errors']) {
			return null;
		}

		return [
			'minutes' => $this->minutes(previous: $previous, current: $current),
			'requests' => ($current['requests'] - $previous['requests']),
			'errors' => ($current['errors'] - $previous['errors']),
			'sumMs' => max(0, ($current['sumMs'] - $previous['sumMs'])),
			'buckets' => $this->bucketDelta(previous: $previous['buckets'], current: $current['buckets']),
		];
	}//end between()

	/**
	 * The length of the window between two snapshots in whole minutes, at least one.
	 *
	 * @param array<string, mixed> $previous The previous snapshot.
	 * @param array<string, mixed> $current  The totals now.
	 *
	 * @return int
	 */
	private function minutes(array $previous, array $current): int {
		return max(1, (int) round(($current['at'] - $previous['at']) / 60));
	}//end minutes()

	/**
	 * The bucket counts added since the previous snapshot, never below zero.
	 *
	 * @param array<string, int> $previous The previous bucket counts.
	 * @param array<string, int> $current  The bucket counts now.
	 *
	 * @return array<string, int>
	 */
	private function bucketDelta(array $previous, array $current): array {
		$buckets = [];
		foreach ($current as $bound => $count) {
			$buckets[(string) $bound] = max(0, ($count - (int) ($previous[(string) $bound] ?? 0)));
		}

		return $buckets;
	}//end bucketDelta()

	/**
	 * The summary of a window kept for the dashboard, or null without one.
	 *
	 * @param array{minutes: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}|null $window The window.
	 *
	 * @return array{minutes: int, requests: int, errors: int, averageMs: int|null}|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function summary(?array $window): ?array {
		if ($window === null) {
			return null;
		}

		return [
			'minutes' => $window['minutes'],
			'requests' => $window['requests'],
			'errors' => $window['errors'],
			'averageMs' => $this->averageMs(window: $window),
		];
	}//end summary()

	/**
	 * The average duration of a window's requests in whole milliseconds, null without timed requests.
	 *
	 * @param array{requests: int, errors: int, sumMs: int, buckets: array<string, int>} $window The window.
	 *
	 * @return int|null
	 */
	private function averageMs(array $window): ?int {
		$timed = array_sum($window['buckets']);
		if ($timed <= 0) {
			return null;
		}

		return (int) round($window['sumMs'] / $timed);
	}//end averageMs()

	/**
	 * The p95 of a set of non-cumulative bucket counts, in milliseconds, or null without observations.
	 *
	 * @param array<int|string, int> $buckets Count per bound in ms, `inf` for above the largest.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function percentileMs(array $buckets): ?float {
		$total = array_sum($buckets);
		if ($total <= 0) {
			return null;
		}

		return $this->valueAtRank(buckets: $buckets, rank: (self::PERCENTILE * (float) $total));
	}//end percentileMs()

	/**
	 * The value at a rank of the bucket counts, interpolated linearly inside its bucket.
	 *
	 * Above the largest bound it counts as that bound.
	 *
	 * @param array<int|string, int> $buckets Count per bound in ms.
	 * @param float                  $rank    The rank, between 0 and the total count.
	 *
	 * @return float
	 */
	private function valueAtRank(array $buckets, float $rank): float {
		$lower = 0.0;
		$seen  = 0.0;
		foreach (RequestMetricsRecorder::DURATION_BUCKETS_MS as $bound) {
			$count = (float) ($buckets[(string) $bound] ?? 0);
			$upper = (float) $bound;
			if ($count > 0.0 && ($seen + $count) >= $rank) {
				return ($lower + (($upper - $lower) * (($rank - $seen) / $count)));
			}

			$seen += $count;
			$lower = $upper;
		}

		return $lower;
	}//end valueAtRank()
}//end class

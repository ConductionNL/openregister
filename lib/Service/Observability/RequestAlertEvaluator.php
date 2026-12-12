<?php

/**
 * The error rate and p95 response time alert thresholds over the last window.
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

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compares the request totals with the snapshot of the previous run.
 *
 * The request rows in `openregister_metrics` are cumulative, so a window is the
 * difference between two snapshots: `RequestAlertJob` runs this every five minutes,
 * and each run judges the requests answered since the one before. The error rate is
 * the share of 5xx answers; the p95 response time is read from the duration buckets,
 * interpolated linearly inside the bucket that holds the 95th percentile (above the
 * largest bound it counts as that bound). A threshold that is unset, zero or not a
 * whole number is off. A window without requests keeps the previous outcome.
 *
 * A condition that starts sends one notification to every administrator; no second
 * one follows until a window has passed below the threshold. The outcomes are kept in
 * the snapshot, which `RequestAlertMetricsProvider` publishes as gauges.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */
class RequestAlertEvaluator {

	/**
	 * The app config key of the error rate threshold, in percent of requests.
	 *
	 * @var string
	 */
	public const ERROR_RATE_KEY = 'error_rate_alert_percent';

	/**
	 * The app config key of the p95 response time threshold, in milliseconds.
	 *
	 * @var string
	 */
	public const RESPONSE_TIME_KEY = 'response_time_p95_alert_ms';

	/**
	 * The app config key of the last snapshot and outcomes (JSON).
	 *
	 * @var string
	 */
	public const SNAPSHOT_KEY = 'request_alert_snapshot';

	/**
	 * The notification object type of a request alert.
	 *
	 * @var string
	 */
	public const NOTIFICATION_OBJECT = 'observability_alert';

	/**
	 * The notification subject of a crossed error rate.
	 *
	 * @var string
	 */
	public const SUBJECT_ERROR_RATE = 'observability_error_rate';

	/**
	 * The notification subject of a crossed p95 response time.
	 *
	 * @var string
	 */
	public const SUBJECT_RESPONSE_TIME = 'observability_response_time';

	/**
	 * The percentile the response time threshold applies to.
	 *
	 * @var float
	 */
	private const PERCENTILE = 0.95;

	/**
	 * The snapshot read when none is stored: no time, nothing counted, nothing exceeded.
	 *
	 * @var array{at: null, requests: int, errors: int, sumMs: int, buckets: array<string, int>,
	 *     errorRateExceeded: bool, responseTimeExceeded: bool}
	 */
	private const NO_SNAPSHOT = [
		'at' => null,
		'requests' => 0,
		'errors' => 0,
		'sumMs' => 0,
		'buckets' => [],
		'errorRateExceeded' => false,
		'responseTimeExceeded' => false,
	];

	/**
	 * Constructor.
	 *
	 * @param RequestMetricsStore  $store         The cumulative request rows.
	 * @param IAppConfig           $appConfig     Holds the thresholds and the snapshot.
	 * @param ITimeFactory         $time          The clock of the snapshot.
	 * @param INotificationManager $notifications Sends the alerts.
	 * @param IGroupManager        $groups        Finds the administrators.
	 * @param LoggerInterface      $logger        Logs a crossed threshold.
	 */
	public function __construct(
		private readonly RequestMetricsStore $store,
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
		private readonly INotificationManager $notifications,
		private readonly IGroupManager $groups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Judge the window since the previous snapshot and store the new one; the outcomes.
	 *
	 * @return array{errorRateExceeded: bool, responseTimeExceeded: bool}
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function evaluate(): array {
		$previous = $this->snapshot();
		$current  = $this->currentTotals();
		$window   = self::window(previous: $previous, current: $current);
		$outcome  = $this->judge(previous: $previous, window: $window);
		$summary  = self::summary(window: $window);

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::SNAPSHOT_KEY,
			(string) json_encode([...$current, ...$outcome, 'lastWindow' => $summary])
		);

		return $outcome;
	}//end evaluate()

	/**
	 * The outcomes of a window: both off without one, the previous ones for an empty one.
	 *
	 * @param array<string, mixed>                                                                     $previous The previous snapshot.
	 * @param array{minutes: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}|null $window   The window.
	 *
	 * @return array{errorRateExceeded: bool, responseTimeExceeded: bool}
	 */
	private function judge(array $previous, ?array $window): array {
		if ($window === null) {
			return ['errorRateExceeded' => false, 'responseTimeExceeded' => false];
		}

		if ($window['requests'] <= 0) {
			return ['errorRateExceeded' => $previous['errorRateExceeded'], 'responseTimeExceeded' => $previous['responseTimeExceeded']];
		}

		return [
			'errorRateExceeded' => $this->judgeErrorRate(window: $window, minutes: $window['minutes'], wasExceeded: $previous['errorRateExceeded']),
			'responseTimeExceeded' => $this->judgeResponseTime(window: $window, minutes: $window['minutes'], wasExceeded: $previous['responseTimeExceeded']),
		];
	}//end judge()

	/**
	 * The summary of a window kept for the dashboard, or null without one.
	 *
	 * @param array{minutes: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}|null $window The window.
	 *
	 * @return array{minutes: int, requests: int, errors: int, averageMs: int|null}|null
	 */
	private static function summary(?array $window): ?array {
		if ($window === null) {
			return null;
		}

		return [
			'minutes' => $window['minutes'],
			'requests' => $window['requests'],
			'errors' => $window['errors'],
			'averageMs' => self::averageMs(window: $window),
		];
	}//end summary()

	/**
	 * The length of the window between two snapshots in whole minutes, at least one.
	 *
	 * @param array<string, mixed> $previous The previous snapshot.
	 * @param array<string, mixed> $current  The totals now.
	 *
	 * @return int
	 */
	private static function minutes(array $previous, array $current): int {
		return max(1, (int) round(($current['at'] - $previous['at']) / 60));
	}//end minutes()

	/**
	 * The stored outcomes, both false when there is no snapshot or no threshold.
	 *
	 * @return array{errorRateExceeded: bool, responseTimeExceeded: bool}
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function outcomes(): array {
		$snapshot = $this->snapshot();
		return [
			'errorRateExceeded' => ($snapshot['errorRateExceeded'] && $this->threshold(key: self::ERROR_RATE_KEY) !== null),
			'responseTimeExceeded' => ($snapshot['responseTimeExceeded'] && $this->threshold(key: self::RESPONSE_TIME_KEY) !== null),
		];
	}//end outcomes()

	/**
	 * The last judged window: its length, requests, 5xx answers and average duration, or null before the second run.
	 *
	 * @return array{minutes: int, requests: int, errors: int, averageMs: int|null}|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function lastWindow(): ?array {
		$window = ($this->storedSnapshot()['lastWindow'] ?? null);
		if (is_array($window) === false) {
			return null;
		}

		$average = null;
		if (is_int($window['averageMs'] ?? null) === true) {
			$average = $window['averageMs'];
		}

		return [
			'minutes' => (int) ($window['minutes'] ?? 0),
			'requests' => (int) ($window['requests'] ?? 0),
			'errors' => (int) ($window['errors'] ?? 0),
			'averageMs' => $average,
		];
	}//end lastWindow()

	/**
	 * The average duration of a window's requests in whole milliseconds, null without timed requests.
	 *
	 * @param array{requests: int, errors: int, sumMs: int, buckets: array<string, int>} $window The window.
	 *
	 * @return int|null
	 */
	private static function averageMs(array $window): ?int {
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
	public static function percentileMs(array $buckets): ?float {
		$total = array_sum($buckets);
		if ($total <= 0) {
			return null;
		}

		return self::valueAtRank(buckets: $buckets, rank: (self::PERCENTILE * (float) $total));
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
	private static function valueAtRank(array $buckets, float $rank): float {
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

	/**
	 * Judge the error rate of a window, alerting when it starts exceeding.
	 *
	 * @param array{requests: int, errors: int, sumMs: int, buckets: array<string, int>} $window      The window.
	 * @param int                                                            $minutes     Its length.
	 * @param bool                                                           $wasExceeded The previous outcome.
	 *
	 * @return bool Whether it exceeds.
	 */
	private function judgeErrorRate(array $window, int $minutes, bool $wasExceeded): bool {
		$threshold = $this->threshold(key: self::ERROR_RATE_KEY);
		if ($threshold === null) {
			return false;
		}

		$rate     = (100 * $window['errors'] / $window['requests']);
		$exceeded = ($rate > $threshold);
		if ($exceeded === true && $wasExceeded === false) {
			$this->raise(
				warning: '[Observability] error rate '.round($rate, 1).'% over the last '.$minutes.' minutes is over the alert threshold of '.$threshold.'%',
				subject: self::SUBJECT_ERROR_RATE,
				parameters: ['ratePercent' => round($rate, 1), 'thresholdPercent' => $threshold, 'windowMinutes' => $minutes]
			);
		}

		return $exceeded;
	}//end judgeErrorRate()

	/**
	 * Judge the p95 response time of a window, alerting when it starts exceeding.
	 *
	 * @param array{requests: int, errors: int, sumMs: int, buckets: array<string, int>} $window      The window.
	 * @param int                                                            $minutes     Its length.
	 * @param bool                                                           $wasExceeded The previous outcome.
	 *
	 * @return bool Whether it exceeds.
	 */
	private function judgeResponseTime(array $window, int $minutes, bool $wasExceeded): bool {
		$threshold = $this->threshold(key: self::RESPONSE_TIME_KEY);
		$p95       = self::percentileMs(buckets: $window['buckets']);
		if ($threshold === null || $p95 === null) {
			return false;
		}

		$exceeded = ($p95 > $threshold);
		if ($exceeded === true && $wasExceeded === false) {
			$this->raise(
				warning: '[Observability] p95 response time '.round($p95).' ms over the last '.$minutes
					.' minutes is over the alert threshold of '.$threshold.' ms',
				subject: self::SUBJECT_RESPONSE_TIME,
				parameters: ['p95Ms' => (int) round($p95), 'thresholdMs' => $threshold, 'windowMinutes' => $minutes]
			);
		}

		return $exceeded;
	}//end judgeResponseTime()

	/**
	 * The totals now: requests, 5xx answers and the duration buckets summed over every route.
	 *
	 * @return array{at: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}
	 */
	private function currentTotals(): array {
		$requests = 0;
		$errors   = 0;
		$sumMs    = 0;
		foreach ($this->store->requestTotals() as $row) {
			$requests += $row['count'];
			$sumMs    += $row['sumMs'];
			if (str_starts_with($row['status'], '5') === true) {
				$errors += $row['count'];
			}
		}

		return ['at' => $this->time->getTime(), 'requests' => $requests, 'errors' => $errors, 'sumMs' => $sumMs, 'buckets' => $this->bucketTotals()];
	}//end currentTotals()

	/**
	 * The duration bucket counts now, summed over every route.
	 *
	 * @return array<string, int>
	 */
	private function bucketTotals(): array {
		$buckets = [];
		foreach ($this->store->bucketTotals() as $row) {
			$buckets[$row['bucket']] = (($buckets[$row['bucket']] ?? 0) + $row['count']);
		}

		return $buckets;
	}//end bucketTotals()

	/**
	 * The difference between two snapshots, or null when there is no usable previous one.
	 *
	 * A total that went down (rows removed by the retention cleanup) starts a new baseline.
	 *
	 * @param array<string, mixed>                                                      $previous The previous snapshot.
	 * @param array{at: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>} $current  The totals now.
	 *
	 * @return array{minutes: int, requests: int, errors: int, sumMs: int, buckets: array<string, int>}|null
	 */
	private static function window(array $previous, array $current): ?array {
		if ($previous['at'] === null || $current['requests'] < $previous['requests'] || $current['errors'] < $previous['errors']) {
			return null;
		}

		return [
			'minutes' => self::minutes(previous: $previous, current: $current),
			'requests' => ($current['requests'] - $previous['requests']),
			'errors' => ($current['errors'] - $previous['errors']),
			'sumMs' => max(0, ($current['sumMs'] - $previous['sumMs'])),
			'buckets' => self::bucketDelta(previous: $previous['buckets'], current: $current['buckets']),
		];
	}//end window()

	/**
	 * The bucket counts added since the previous snapshot, never below zero.
	 *
	 * @param array<string, int> $previous The previous bucket counts.
	 * @param array<string, int> $current  The bucket counts now.
	 *
	 * @return array<string, int>
	 */
	private static function bucketDelta(array $previous, array $current): array {
		$buckets = [];
		foreach ($current as $bound => $count) {
			$buckets[(string) $bound] = max(0, ($count - (int) ($previous[(string) $bound] ?? 0)));
		}

		return $buckets;
	}//end bucketDelta()

	/**
	 * The stored snapshot, with `at` null when there is none.
	 *
	 * @return array{at: int|null, requests: int, errors: int, sumMs: int, buckets: array<string, int>,
	 *     errorRateExceeded: bool, responseTimeExceeded: bool}
	 */
	private function snapshot(): array {
		$decoded = $this->storedSnapshot();
		if (is_int($decoded['at'] ?? null) === false) {
			return self::NO_SNAPSHOT;
		}

		return [
			'at' => $decoded['at'],
			'requests' => (int) ($decoded['requests'] ?? 0),
			'errors' => (int) ($decoded['errors'] ?? 0),
			'sumMs' => (int) ($decoded['sumMs'] ?? 0),
			'buckets' => self::storedBuckets(stored: ($decoded['buckets'] ?? null)),
			'errorRateExceeded' => (($decoded['errorRateExceeded'] ?? false) === true),
			'responseTimeExceeded' => (($decoded['responseTimeExceeded'] ?? false) === true),
		];
	}//end snapshot()

	/**
	 * The stored snapshot as decoded, empty when it is missing or unreadable.
	 *
	 * @return array<string, mixed>
	 */
	private function storedSnapshot(): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::SNAPSHOT_KEY, ''), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end storedSnapshot()

	/**
	 * The stored bucket counts keyed by bound, empty when they are unreadable.
	 *
	 * @param mixed $stored The decoded buckets.
	 *
	 * @return array<string, int>
	 */
	private static function storedBuckets(mixed $stored): array {
		if (is_array($stored) === false) {
			return [];
		}

		$buckets = [];
		foreach ($stored as $bound => $count) {
			$buckets[(string) $bound] = (int) $count;
		}

		return $buckets;
	}//end storedBuckets()

	/**
	 * The two configured thresholds, each null when it is not set.
	 *
	 * @return array{errorRatePercent: int|null, responseTimeP95Ms: int|null}
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function thresholds(): array {
		return [
			'errorRatePercent' => $this->threshold(key: self::ERROR_RATE_KEY),
			'responseTimeP95Ms' => $this->threshold(key: self::RESPONSE_TIME_KEY),
		];
	}//end thresholds()

	/**
	 * A configured threshold, or null when it is unset, zero or not a whole number.
	 *
	 * @param string $key The app config key.
	 *
	 * @return int|null
	 */
	private function threshold(string $key): ?int {
		$value = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		if (ctype_digit($value) === false || (int) $value === 0) {
			return null;
		}

		return (int) $value;
	}//end threshold()

	/**
	 * Send one alert to every administrator; a delivery failure is logged, never thrown.
	 *
	 * @param string               $subject    The notification subject.
	 * @param array<string, mixed> $parameters Its parameters.
	 *
	 * @return void
	 */
	private function alert(string $subject, array $parameters): void {
		try {
			$admins = $this->groups->get('admin');
			if ($admins === null) {
				return;
			}

			foreach ($admins->getUsers() as $user) {
				$this->notifyOne(userId: $user->getUID(), subject: $subject, parameters: $parameters);
			}
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] request alert could not be delivered: '.$e->getMessage());
		}
	}//end alert()

	/**
	 * Send one alert to one administrator.
	 *
	 * @param string               $userId     The administrator.
	 * @param string               $subject    The notification subject.
	 * @param array<string, mixed> $parameters Its parameters.
	 *
	 * @return void
	 */
	private function notifyOne(string $userId, string $subject, array $parameters): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp(AppIdentity::APP_ID)
			->setUser($userId)
			->setDateTime(new DateTime('@'.$this->time->getTime()))
			->setObject(self::NOTIFICATION_OBJECT, $subject)
			->setSubject($subject, $parameters);
		$this->notifications->notify($notification);
	}//end notifyOne()

	/**
	 * Log a threshold that started being crossed and alert every administrator.
	 *
	 * @param string               $warning    The log line.
	 * @param string               $subject    The notification subject.
	 * @param array<string, mixed> $parameters Its parameters.
	 *
	 * @return void
	 */
	private function raise(string $warning, string $subject, array $parameters): void {
		$this->logger->warning($warning);
		$this->alert(subject: $subject, parameters: $parameters);
	}//end raise()
}//end class

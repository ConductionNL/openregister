<?php

/**
 * Records each API request in APCu and flushes the counters to the database every 60 seconds.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The per-request recording path of the request and error metrics.
 *
 * A request costs a few APCu atomic increments, never a database write.
 * Every 60 seconds one request of the PHP process pool wins an APCu marker
 * and flushes: it takes each counter's value out with an atomic subtract
 * (increments that race with the flush stay for the next one) and adds it to
 * the cumulative rows of RequestMetricsStore. A row that cannot be written is
 * put back into APCu, so a failing database delays counts instead of losing
 * them. The flush runs inside a web request on purpose: APCu memory is per
 * process pool, so a cron job run from the CLI would see none of it.
 *
 * Without APCu nothing is recorded.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class RequestMetricsRecorder implements RequestMetricsInterface {

	/**
	 * The prefix of every counter key.
	 */
	public const PREFIX = 'openregister_reqm:';

	/**
	 * The marker that elects the flushing request.
	 */
	public const FLUSH_MARKER = 'openregister_reqm_flush';

	/**
	 * Seconds between flushes.
	 */
	public const FLUSH_INTERVAL = 60;

	/**
	 * The upper bounds of the request duration buckets, in milliseconds.
	 */
	public const DURATION_BUCKETS_MS = [10, 50, 100, 250, 500, 1000, 2500, 5000, 10000];

	/**
	 * The overflow bucket.
	 */
	public const BUCKET_INF = 'inf';

	/**
	 * Constructor.
	 *
	 * @param ApcuCounters        $apcu   The APCu counters.
	 * @param RequestMetricsStore $store  The durable rows.
	 * @param LoggerInterface     $logger The logger.
	 */
	public function __construct(
		private readonly ApcuCounters $apcu,
		private readonly RequestMetricsStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Count one answered request and, when its duration is known, put it in its bucket.
	 *
	 * @param string   $method     The HTTP method.
	 * @param string   $route      The route key (for example `objects.index`).
	 * @param int      $status     The HTTP status.
	 * @param int|null $durationMs The request duration, null when unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function record(string $method, string $route, int $status, ?int $durationMs): void {
		if ($this->apcu->available() === false) {
			return;
		}

		$method = self::clean(value: strtoupper($method));
		$route  = self::clean(value: $route);

		$this->apcu->increment(key: self::PREFIX.'r|'.$method.'|'.$route.'|'.$status, amount: 1);
		if ($durationMs === null) {
			return;
		}

		$durationMs = max(0, $durationMs);
		$this->apcu->increment(key: self::PREFIX.'t|'.$method.'|'.$route.'|'.$status, amount: $durationMs);
		$this->apcu->increment(key: self::PREFIX.'b|'.$method.'|'.$route.'|'.self::bucketOf(durationMs: $durationMs), amount: 1);
	}//end record()

	/**
	 * Count one error of a type.
	 *
	 * @param string $type The error type (`database`, `validation`, `other`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function recordError(string $type): void {
		$this->apcu->increment(key: self::PREFIX.'e|'.self::clean(value: $type), amount: 1);
	}//end recordError()

	/**
	 * Count cache lookups of one cache as hits or misses.
	 *
	 * @param string $cache The cache (`object`, `name`).
	 * @param bool   $hit   Whether the lookups were answered from the cache.
	 * @param int    $count The number of lookups, at least 1.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-performance-baseline-metrics
	 */
	#[\Override]
	public function recordCacheLookup(string $cache, bool $hit, int $count=1): void {
		$outcome = 'miss';
		if ($hit === true) {
			$outcome = 'hit';
		}

		$this->apcu->increment(key: self::PREFIX.'c|'.self::clean(value: $cache).'|'.$outcome, amount: $count);
	}//end recordCacheLookup()

	/**
	 * Count one timed database operation: its duration bucket and, when slow, the slow counter.
	 *
	 * @param string $operation  The operation (`select`, `insert`, `update`, `delete`).
	 * @param int    $durationMs The duration in milliseconds.
	 * @param bool   $slow       Whether it passed the slow-query threshold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function recordQuery(string $operation, int $durationMs, bool $slow): void {
		if ($this->apcu->available() === false) {
			return;
		}

		$operation  = self::clean(value: strtolower($operation));
		$durationMs = max(0, $durationMs);
		$this->apcu->increment(key: self::PREFIX.'q|'.$operation, amount: 1);
		$this->apcu->increment(key: self::PREFIX.'qt|'.$operation, amount: $durationMs);
		$this->apcu->increment(key: self::PREFIX.'qb|'.$operation.'|'.self::bucketOf(durationMs: $durationMs), amount: 1);
		if ($slow === true) {
			$this->apcu->increment(key: self::PREFIX.'qs|'.$operation, amount: 1);
		}
	}//end recordQuery()

	/**
	 * Flush when this request wins the 60-second marker; the number of rows written, 0 otherwise.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function flushIfDue(): int {
		if ($this->apcu->claim(key: self::FLUSH_MARKER, ttl: self::FLUSH_INTERVAL) === false) {
			return 0;
		}

		return $this->flush();
	}//end flushIfDue()

	/**
	 * Move every counter into the durable rows; the number of rows written.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function flush(): int {
		$taken   = $this->takeAll();
		$written = 0;
		foreach ([...self::rowsOf(taken: $taken), ...self::queryRowsOf(taken: $taken)] as $row) {
			if ($this->write(row: $row) === true) {
				$written++;
			}
		}

		return $written;
	}//end flush()

	/**
	 * Take every counter out of APCu: read them, then subtract what was read.
	 *
	 * @return array<string, int> The counters taken.
	 */
	private function takeAll(): array {
		$taken = $this->apcu->entries(prefix: self::PREFIX);
		foreach ($taken as $key => $value) {
			$this->apcu->subtract(key: $key, amount: $value);
		}

		return $taken;
	}//end takeAll()

	/**
	 * Write one row to the store; on failure its counters go back into APCu for the next flush.
	 *
	 * @param array<string, mixed> $row A row of the row() shape, with its keys.
	 *
	 * @return bool Whether it was written.
	 */
	private function write(array $row): bool {
		try {
			$this->store->add(labels: self::labelsOf(row: $row), tally: new MetricTally(count: $row['count'], sumMs: $row['sumMs']));
			return true;
		} catch (Throwable $e) {
			foreach ($row['keys'] as $key => $value) {
				$this->apcu->increment(key: $key, amount: $value);
			}

			$this->logger->warning('[Observability] request metrics flush failed, kept for the next flush: '.$e->getMessage());
			return false;
		}
	}//end write()

	/**
	 * The store labels of a row.
	 *
	 * @param array<string, mixed> $row A row of the row() shape.
	 *
	 * @return MetricLabels The labels.
	 */
	private static function labelsOf(array $row): MetricLabels {
		return new MetricLabels(
			metricType: $row['metricType'],
			entityType: $row['entityType'],
			entityId: $row['entityId'],
			status: $row['status']
		);
	}//end labelsOf()

	/**
	 * The bucket of a duration: the smallest bound it does not exceed, `inf` above the largest.
	 *
	 * @param int $durationMs The duration.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public static function bucketOf(int $durationMs): string {
		foreach (self::DURATION_BUCKETS_MS as $bound) {
			if ($durationMs <= $bound) {
				return (string) $bound;
			}
		}

		return self::BUCKET_INF;
	}//end bucketOf()

	/**
	 * The store rows of the taken counters, each with the keys it was built from.
	 *
	 * A request row joins the count key (`r`) and the duration sum key (`t`)
	 * of one method, route and status. Keys that do not parse are dropped.
	 *
	 * @param array<string, int> $taken The counters taken out of APCu.
	 *
	 * @return array<string, array<string, mixed>> Rows of the row() shape.
	 */
	private static function rowsOf(array $taken): array {
		$rows = [];
		foreach ($taken as $key => $value) {
			$counter = new MetricCounter(key: $key, value: $value);
			if (self::isRequestCounter(counter: $counter) === true) {
				self::addRequestRow(rows: $rows, counter: $counter);
				continue;
			}

			$shape = self::countShape(counter: $counter);
			if ($shape !== null) {
				$rows[$counter->counterId()] = self::countRow(counter: $counter, shape: $shape);
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Whether a counter is a per-request count or time: kind `r` or `t`, with three key parts.
	 *
	 * @param MetricCounter $counter The counter.
	 *
	 * @return bool
	 */
	private static function isRequestCounter(MetricCounter $counter): bool {
		return ($counter->kind === 'r' || $counter->kind === 't') && count($counter->parts) === 3;
	}//end isRequestCounter()

	/**
	 * The store row of a plain count counter.
	 *
	 * @param MetricCounter                                     $counter The counter.
	 * @param array{0: string, 1: string, 2: string, 3: string} $shape   Metric type, entity type, entity id and status.
	 *
	 * @return array<string, mixed> A row of the row() shape, with its key.
	 */
	private static function countRow(MetricCounter $counter, array $shape): array {
		return array_merge(
			self::row(metricType: $shape[0], entityType: $shape[1], entityId: $shape[2], status: $shape[3]),
			[
				'count' => $counter->value,
				'keys'  => [$counter->key => $counter->value],
			]
		);
	}//end countRow()

	/**
	 * Fold one request counter (kind r: the count, kind t: the duration sum) into the store rows.
	 *
	 * @param array<string, array<string, mixed>> $rows    The rows so far, by id.
	 * @param MetricCounter                       $counter The counter, kind r or t, labelled method, route and status.
	 *
	 * @return void
	 */
	private static function addRequestRow(array &$rows, MetricCounter $counter): void {
		$parts = $counter->parts;
		$id    = 'r|'.implode('|', $parts);
		$rows[$id] ??= self::row(metricType: RequestMetricsStore::METRIC_REQUEST, entityType: $parts[0], entityId: $parts[1], status: $parts[2]);
		$field = 'sumMs';
		if ($counter->kind === 'r') {
			$field = 'count';
		}

		$rows[$id][$field] += $counter->value;
		$rows[$id]['keys'][$counter->key] = $counter->value;
	}//end addRequestRow()

	/**
	 * The metric type, entity type, entity id and status of a bucket (b), cache (c) or error (e) counter,
	 * or null when the kind is none of these or the key has the wrong number of parts.
	 *
	 * @param MetricCounter $counter The counter.
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string}|null
	 */
	private static function countShape(MetricCounter $counter): ?array {
		$kind  = $counter->kind;
		$parts = $counter->parts;
		$arity = ['b' => 3, 'c' => 2, 'e' => 1];
		if (isset($arity[$kind]) === false || count($parts) !== $arity[$kind]) {
			return null;
		}

		return match ($kind) {
			'b' => [RequestMetricsStore::METRIC_BUCKET, $parts[0], $parts[1], $parts[2]],
			'c' => [RequestMetricsStore::METRIC_CACHE, $parts[0], '', $parts[1]],
			default => [RequestMetricsStore::METRIC_ERROR, $parts[0], '', ''],
		};
	}//end countShape()

	/**
	 * The store rows of the database query counters among the taken ones.
	 *
	 * @param array<string, int> $taken The taken counters by APCu key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function queryRowsOf(array $taken): array {
		$rows = [];
		foreach ($taken as $key => $value) {
			$counter = new MetricCounter(key: $key, value: $value);
			if (str_starts_with($counter->kind, 'q') === true) {
				self::addQueryRow(rows: $rows, counter: $counter);
			}
		}

		return $rows;
	}//end queryRowsOf()

	/**
	 * Fold one database query counter (kinds q, qt, qb, qs) into the store rows.
	 *
	 * @param array<string, array<string, mixed>> $rows    The rows so far, by id.
	 * @param MetricCounter                       $counter The counter, kind q, qt, qb or qs.
	 *
	 * @return void
	 */
	private static function addQueryRow(array &$rows, MetricCounter $counter): void {
		if (self::foldQueryTally(rows: $rows, counter: $counter) === true) {
			return;
		}

		$parts = $counter->parts;
		$shape = ['qb' => [RequestMetricsStore::METRIC_DB_BUCKET, 2], 'qs' => [RequestMetricsStore::METRIC_DB_SLOW, 1]][$counter->kind] ?? null;
		if ($shape === null || count($parts) !== $shape[1]) {
			return;
		}

		$rows[$counter->counterId()] = self::countRow(counter: $counter, shape: [$shape[0], $parts[0], '', ($parts[1] ?? '')]);
	}//end addQueryRow()

	/**
	 * Fold a query count (q) or duration sum (qt) counter into its table's row.
	 *
	 * @param array<string, array<string, mixed>> $rows    The rows so far, by id.
	 * @param MetricCounter                       $counter The counter.
	 *
	 * @return bool Whether the counter was a query count or sum of one table.
	 */
	private static function foldQueryTally(array &$rows, MetricCounter $counter): bool {
		$parts = $counter->parts;
		$field = ['q' => 'count', 'qt' => 'sumMs'][$counter->kind] ?? null;
		if ($field === null || count($parts) !== 1) {
			return false;
		}

		$id = 'q|'.$parts[0];
		$rows[$id] ??= self::row(metricType: RequestMetricsStore::METRIC_DB_QUERY, entityType: $parts[0], entityId: '', status: '');
		$rows[$id][$field] += $counter->value;
		$rows[$id]['keys'][$counter->key] = $counter->value;
		return true;
	}//end foldQueryTally()

	/**
	 * An empty store row.
	 *
	 * @param string $metricType The metric type.
	 * @param string $entityType The method or error type.
	 * @param string $entityId   The route.
	 * @param string $status     The status or bucket.
	 *
	 * @return array{metricType: string, entityType: string, entityId: string, status: string, count: int, sumMs: int, keys: array<string, int>}
	 */
	private static function row(string $metricType, string $entityType, string $entityId, string $status): array {
		return [
			'metricType' => $metricType,
			'entityType' => $entityType,
			'entityId' => $entityId,
			'status' => $status,
			'count' => 0,
			'sumMs' => 0,
			'keys' => [],
		];
	}//end row()

	/**
	 * A key part without the separator or whitespace, at most 64 characters.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private static function clean(string $value): string {
		$value = (string) preg_replace('/[|\s]+/', '_', $value);
		if ($value === '') {
			return 'unknown';
		}

		return substr($value, 0, 64);
	}//end clean()
}//end class

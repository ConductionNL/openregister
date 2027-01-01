<?php

/**
 * The request counter, the request duration histogram and the error counter.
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

use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes `requests_total`, `request_duration_seconds` and `errors_total` from the flushed request rows.
 *
 * The counts are those of the last flush (at most a minute behind); the
 * `endpoint` label is the URL template of the route. A family whose query
 * fails is left out and logged; the others are still published.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class RequestMetricsProvider implements IMetricsProvider {

	/**
	 * Constructor.
	 *
	 * @param RequestMetricsStore $store     The flushed rows.
	 * @param RouteTemplates      $templates The route → endpoint map.
	 * @param LoggerInterface     $logger    The logger.
	 */
	public function __construct(
		private readonly RequestMetricsStore $store,
		private readonly RouteTemplates $templates,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The request counter, the duration histogram, then the error counter.
	 *
	 * @return array<int, MetricSample>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function metrics(): array {
		return array_merge($this->requestSamples(), $this->errorSamples(), $this->querySamples());
	}//end metrics()

	/**
	 * The request counter and the request duration histogram.
	 *
	 * @return list<MetricSample> The samples read before the store failed, if it did (logged).
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function requestSamples(): array {
		$samples = [];
		try {
			$requests  = $this->store->requestTotals();
			$samples[] = $this->requestCounter(requests: $requests);
			$samples[] = $this->durationHistogram(requests: $requests, buckets: $this->store->bucketTotals());
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] request metrics unavailable: '.$e->getMessage());
		}

		return $samples;
	}//end requestSamples()

	/**
	 * The error counter.
	 *
	 * @return list<MetricSample> The samples read before the store failed, if it did (logged).
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function errorSamples(): array {
		try {
			return [$this->errorCounter(errors: $this->store->errorTotals())];
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] error metrics unavailable: '.$e->getMessage());
			return [];
		}
	}//end errorSamples()

	/**
	 * The database query histogram and the slow query counter.
	 *
	 * @return list<MetricSample> The samples read before the store failed, if it did (logged).
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function querySamples(): array {
		$samples = [];
		try {
			$samples[] = $this->queryHistogram(totals: $this->store->dbQueryTotals(), buckets: $this->store->dbBucketTotals());
			$samples[] = $this->slowQueryCounter(slow: $this->store->dbSlowTotals());
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] database query metrics unavailable: '.$e->getMessage());
		}

		return $samples;
	}//end querySamples()

	/**
	 * `requests_total{method,endpoint,status}`; routes sharing a template are added up.
	 *
	 * @param array<int, array{method: string, route: string, status: string, count: int, sumMs: int}> $requests The request rows.
	 *
	 * @return MetricSample
	 */
	private function requestCounter(array $requests): MetricSample {
		$points = [];
		foreach ($requests as $row) {
			$labels = ['method' => $row['method'], 'endpoint' => $this->templates->endpointOf(route: $row['route']), 'status' => $row['status']];
			$id     = implode("\n", $labels);
			$points[$id] ??= ['labels' => $labels, 'value' => 0];
			$points[$id]['value'] += $row['count'];
		}

		return new MetricSample(
			name: 'requests_total',
			type: 'counter',
			help: 'Total API requests by method, endpoint and status',
			samples: array_values($points)
		);
	}//end requestCounter()

	/**
	 * `request_duration_seconds{method,endpoint}`: cumulative buckets, `+Inf`, sum and count.
	 *
	 * @param array<int, array{method: string, route: string, status: string, count: int, sumMs: int}> $requests The request rows (for the sum).
	 * @param array<int, array{method: string, route: string, bucket: string, count: int}>               $buckets  The bucket rows.
	 *
	 * @return MetricSample
	 */
	private function durationHistogram(array $requests, array $buckets): MetricSample {
		return new MetricSample(
			name: 'request_duration_seconds',
			type: 'histogram',
			help: 'API request duration in seconds by method and endpoint',
			samples: self::histogramPoints(series: $this->durationSeries(requests: $requests, buckets: $buckets))
		);
	}//end durationHistogram()

	/**
	 * The duration series by method and endpoint: bucket counts from the bucket rows, the sum from the request rows.
	 *
	 * @param array<int, array{method: string, route: string, status: string, count: int, sumMs: int}> $requests The request rows (for the sum).
	 * @param array<int, array{method: string, route: string, bucket: string, count: int}>               $buckets  The bucket rows.
	 *
	 * @return array<string, array<string, mixed>> The series by id.
	 */
	private function durationSeries(array $requests, array $buckets): array {
		$series = [];
		foreach ($buckets as $row) {
			$id = $this->seriesId(row: $row, series: $series);
			self::countInto(one: $series[$id], row: $row);
		}

		foreach ($requests as $row) {
			$id = $this->seriesId(row: $row, series: $series);
			$series[$id]['sumMs'] += $row['sumMs'];
		}

		return $series;
	}//end durationSeries()

	/**
	 * Counts and overflow of a series with no observation yet.
	 *
	 * @return array{counts: array<int, int>, overflow: int}
	 */
	private static function emptyCounts(): array {
		return ['counts' => array_fill_keys(RequestMetricsRecorder::DURATION_BUCKETS_MS, 0), 'overflow' => 0];
	}//end emptyCounts()

	/**
	 * Add one non-cumulative bucket row to a series: `+Inf` to the overflow, a known bound to its count.
	 *
	 * A bound the recorder no longer uses is dropped rather than published as a bucket nobody declared.
	 *
	 * @param array<string, mixed>                $one The series (mutated by reference).
	 * @param array{bucket: string, count: int} $row The bucket row.
	 *
	 * @return void
	 */
	private static function countInto(array &$one, array $row): void {
		if ($row['bucket'] === RequestMetricsRecorder::BUCKET_INF) {
			$one['overflow'] += $row['count'];
			return;
		}

		$bound = (int) $row['bucket'];
		if (array_key_exists($bound, $one['counts']) === true) {
			$one['counts'][$bound] += $row['count'];
		}
	}//end countInto()

	/**
	 * The histogram points of every series, in series order.
	 *
	 * @param array<array-key, array<string, mixed>> $series Each with labels, counts, overflow and sumMs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function histogramPoints(array $series): array {
		$points = [];
		foreach ($series as $one) {
			$points = [...$points, ...self::seriesPoints(one: $one)];
		}

		return $points;
	}//end histogramPoints()

	/**
	 * One series as cumulative buckets, `+Inf`, sum and count.
	 *
	 * @param array<string, mixed> $one The series: labels, counts, overflow and sumMs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function seriesPoints(array $one): array {
		$cumulative = [];
		$running    = 0;
		foreach ($one['counts'] as $bound => $count) {
			$running           += $count;
			$cumulative[$bound] = $running;
		}

		return HistogramPoints::points(labels: $one['labels'], buckets: $cumulative, count: $running + $one['overflow'], sumMs: (float) $one['sumMs']);
	}//end seriesPoints()

	/**
	 * The id of a method and endpoint series, created empty when new.
	 *
	 * @param array{method: string, route: string}  $row    A request or bucket row: its method and route key.
	 * @param array<string, array<string, mixed>>   $series The series so far (labels, counts, overflow, sumMs).
	 *
	 * @return string
	 */
	private function seriesId(array $row, array &$series): string {
		$labels = ['method' => $row['method'], 'endpoint' => $this->templates->endpointOf(route: $row['route'])];
		$id     = implode("\n", $labels);
		$series[$id] ??= ['labels' => $labels, ...self::emptyCounts(), 'sumMs' => 0];

		return $id;
	}//end seriesId()

	/**
	 * `errors_total{type}`: `database`, `validation` and `other` always present.
	 *
	 * @param array<string, int> $errors The error totals by type.
	 *
	 * @return MetricSample
	 */
	private function errorCounter(array $errors): MetricSample {
		$errors = [...['database' => 0, 'validation' => 0, 'other' => 0], ...$errors];
		$points = [];
		foreach ($errors as $type => $count) {
			$points[] = ['labels' => ['type' => (string) $type], 'value' => $count];
		}

		return new MetricSample(
			name: 'errors_total',
			type: 'counter',
			help: 'Total API errors by type',
			samples: $points
		);
	}//end errorCounter()

	/**
	 * The database query duration histogram, one series per operation.
	 *
	 * @param array<string, array{count: int, sumMs: int}>                    $totals  Count and summed duration per operation.
	 * @param array<int, array{operation: string, bucket: string, count: int}> $buckets Non-cumulative bucket counts.
	 *
	 * @return MetricSample
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	private function queryHistogram(array $totals, array $buckets): MetricSample {
		return new MetricSample(
			name: 'db_query_duration_seconds',
			type: 'histogram',
			help: 'Database query duration in seconds by operation, timed around the object mapper',
			samples: self::histogramPoints(series: self::querySeries(totals: $totals, buckets: $buckets))
		);
	}//end queryHistogram()

	/**
	 * The bucket counts, label and summed duration per operation, every timed operation included.
	 *
	 * @param array<string, array{count: int, sumMs: int}>                    $totals  Count and summed duration per operation.
	 * @param array<int, array{operation: string, bucket: string, count: int}> $buckets Non-cumulative bucket counts.
	 *
	 * @return array<string, array<string, mixed>> The series per operation.
	 */
	private static function querySeries(array $totals, array $buckets): array {
		$series = array_fill_keys(DatabaseQueryTimer::OPERATIONS, self::emptyCounts());
		foreach ($buckets as $row) {
			$series[$row['operation']] ??= self::emptyCounts();
			self::countInto(one: $series[$row['operation']], row: $row);
		}

		foreach (array_keys($series) as $operation) {
			$series[$operation]['labels'] = ['operation' => (string) $operation];
			$series[$operation]['sumMs']  = ($totals[$operation]['sumMs'] ?? 0);
		}

		return $series;
	}//end querySeries()

	/**
	 * The slow database query counter by operation.
	 *
	 * @param array<string, int> $slow Count per operation.
	 *
	 * @return MetricSample
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	private function slowQueryCounter(array $slow): MetricSample {
		$slow   = [...array_fill_keys(DatabaseQueryTimer::OPERATIONS, 0), ...$slow];
		$points = [];
		foreach ($slow as $operation => $count) {
			$points[] = ['labels' => ['operation' => (string) $operation], 'value' => $count];
		}

		return new MetricSample(
			name: 'db_slow_queries_total',
			type: 'counter',
			help: 'Database queries slower than the configured threshold, by operation',
			samples: $points
		);
	}//end slowQueryCounter()
}//end class

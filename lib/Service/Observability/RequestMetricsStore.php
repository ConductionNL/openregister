<?php

/**
 * Durable aggregate rows of the request metrics in openregister_metrics.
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

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Keeps one cumulative row per label set and reads them back grouped.
 *
 * A row holds a running total in `sample_count` (and `sample_sum_ms` for the
 * request rows): a flush adds to the existing row of its label set, or
 * inserts one. `created_at` is set to the time of the last flush, so the
 * retention cleanup only removes a label set that saw no traffic for the
 * whole retention period, and the table grows with the number of label sets,
 * not with the number of requests.
 *
 * Columns: `entity_type` the HTTP method or the error type, `entity_id` the
 * route, `status` the HTTP status (request rows) or the bucket bound in
 * milliseconds, `inf` for the overflow bucket (bucket rows).
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class RequestMetricsStore {

	/**
	 * The metrics table.
	 */
	private const TABLE = 'openregister_metrics';

	/**
	 * The request counter rows: count and summed duration per method, route and status.
	 */
	public const METRIC_REQUEST = 'http_request';

	/**
	 * The duration bucket rows: non-cumulative count per method, route and bucket.
	 */
	public const METRIC_BUCKET = 'http_request_bucket';

	/**
	 * The error rows: count per error type.
	 */
	public const METRIC_ERROR = 'http_error';

	/**
	 * The metric type of a cache lookup row (entity type: cache, status: hit or miss).
	 */
	public const METRIC_CACHE = 'cache_lookup';

	/**
	 * The database query rows: count and summed duration per operation (entity type).
	 */
	public const METRIC_DB_QUERY = 'db_query';

	/**
	 * The database query bucket rows: non-cumulative count per operation (entity type) and bucket (status).
	 */
	public const METRIC_DB_BUCKET = 'db_query_bucket';

	/**
	 * The slow database query rows: count per operation (entity type).
	 */
	public const METRIC_DB_SLOW = 'db_slow_query';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db   The database connection.
	 * @param ITimeFactory  $time The clock.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Add observations to the row of one label set, inserting the row when it does not exist.
	 *
	 * Of the labels at most 32 characters of the entity type, 64 of the entity id
	 * and 20 of the status are kept.
	 *
	 * @param MetricLabels $labels The label set of the row.
	 * @param MetricTally  $tally  The number of observations and their summed duration in milliseconds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function add(MetricLabels $labels, MetricTally $tally): void {
		$row = [
			'metric_type' => $labels->metricType,
			'entity_type' => substr($labels->entityType, 0, 32),
			'entity_id' => substr($labels->entityId, 0, 64),
			'status' => substr($labels->status, 0, 20),
			'created_at' => $this->time->getTime(),
		];

		if ($this->increment(row: $row, tally: $tally) === true) {
			return;
		}

		$this->insertRow(row: $row, tally: $tally);
	}//end add()

	/**
	 * Add the observations to the existing row of a label set.
	 *
	 * @param array{metric_type: string, entity_type: string, entity_id: string, status: string, created_at: int} $row   The label set and flush time.
	 * @param MetricTally                                                                                       $tally The observations.
	 *
	 * @return bool True when a row was updated; false when the label set has no row yet.
	 */
	private function increment(array $row, MetricTally $tally): bool {
		$update = $this->db->getQueryBuilder();
		$count  = $update->createNamedParameter($tally->count, IQueryBuilder::PARAM_INT);
		$sumMs  = $update->createNamedParameter($tally->sumMs, IQueryBuilder::PARAM_INT);
		$update->update(self::TABLE)
			->set('sample_count', $update->createFunction('COALESCE(sample_count, 0) + '.(string) $count))
			->set('sample_sum_ms', $update->createFunction('COALESCE(sample_sum_ms, 0) + '.(string) $sumMs))
			->set('created_at', $update->createNamedParameter($row['created_at'], IQueryBuilder::PARAM_INT))
			->where($update->expr()->eq('metric_type', $update->createNamedParameter($row['metric_type'])))
			->andWhere($update->expr()->eq('entity_type', $update->createNamedParameter($row['entity_type'])))
			->andWhere($update->expr()->eq('entity_id', $update->createNamedParameter($row['entity_id'])))
			->andWhere($update->expr()->eq('status', $update->createNamedParameter($row['status'])));

		return (int) $update->executeStatement() > 0;
	}//end increment()

	/**
	 * Insert the first row of a label set.
	 *
	 * @param array{metric_type: string, entity_type: string, entity_id: string, status: string, created_at: int} $row   The label set and flush time.
	 * @param MetricTally                                                                                       $tally The observations.
	 *
	 * @return void
	 */
	private function insertRow(array $row, MetricTally $tally): void {
		$insert = $this->db->getQueryBuilder();
		$values = [];
		foreach (['metric_type', 'entity_type', 'entity_id', 'status'] as $column) {
			$values[$column] = $insert->createNamedParameter($row[$column]);
		}

		$values['sample_count']  = $insert->createNamedParameter($tally->count, IQueryBuilder::PARAM_INT);
		$values['sample_sum_ms'] = $insert->createNamedParameter($tally->sumMs, IQueryBuilder::PARAM_INT);
		$values['created_at']    = $insert->createNamedParameter($row['created_at'], IQueryBuilder::PARAM_INT);
		$insert->insert(self::TABLE)->values($values);
		$insert->executeStatement();
	}//end insertRow()

	/**
	 * The request totals: method, route, status, count and summed milliseconds.
	 *
	 * @return array<int, array{method: string, route: string, status: string, count: int, sumMs: int}>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function requestTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_REQUEST) as $row) {
			$totals[] = [
				'method' => (string) ($row['entity_type'] ?? ''),
				'route' => (string) ($row['entity_id'] ?? ''),
				'status' => (string) ($row['status'] ?? ''),
				'count' => (int) ($row['total'] ?? 0),
				'sumMs' => (int) ($row['sum_ms'] ?? 0),
			];
		}

		return $totals;
	}//end requestTotals()

	/**
	 * The duration bucket totals: method, route, bucket (bound in ms or `inf`) and non-cumulative count.
	 *
	 * @return array<int, array{method: string, route: string, bucket: string, count: int}>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function bucketTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_BUCKET) as $row) {
			$totals[] = [
				'method' => (string) ($row['entity_type'] ?? ''),
				'route' => (string) ($row['entity_id'] ?? ''),
				'bucket' => (string) ($row['status'] ?? ''),
				'count' => (int) ($row['total'] ?? 0),
			];
		}

		return $totals;
	}//end bucketTotals()

	/**
	 * The error totals by type.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function errorTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_ERROR) as $row) {
			$type          = (string) ($row['entity_type'] ?? '');
			$totals[$type] = ($totals[$type] ?? 0) + (int) ($row['total'] ?? 0);
		}

		return $totals;
	}//end errorTotals()

	/**
	 * The cache lookup totals: per cache, its hits and misses.
	 *
	 * @return array<string, array{hit: int, miss: int}>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-performance-baseline-metrics
	 */
	public function cacheTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_CACHE) as $row) {
			$cache   = (string) ($row['entity_type'] ?? '');
			$outcome = (string) ($row['status'] ?? '');
			if ($outcome !== 'hit' && $outcome !== 'miss') {
				continue;
			}

			$totals[$cache] ??= ['hit' => 0, 'miss' => 0];
			$totals[$cache][$outcome] += (int) ($row['total'] ?? 0);
		}

		return $totals;
	}//end cacheTotals()

	/**
	 * The database query totals: per operation, its count and summed duration.
	 *
	 * @return array<string, array{count: int, sumMs: int}>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function dbQueryTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_DB_QUERY) as $row) {
			$operation            = (string) ($row['entity_type'] ?? '');
			$totals[$operation] ??= ['count' => 0, 'sumMs' => 0];
			$totals[$operation]['count'] += (int) ($row['total'] ?? 0);
			$totals[$operation]['sumMs'] += (int) ($row['sum_ms'] ?? 0);
		}

		return $totals;
	}//end dbQueryTotals()

	/**
	 * The database query bucket totals: non-cumulative count per operation and bucket.
	 *
	 * @return array<int, array{operation: string, bucket: string, count: int}>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function dbBucketTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_DB_BUCKET) as $row) {
			$totals[] = [
				'operation' => (string) ($row['entity_type'] ?? ''),
				'bucket' => (string) ($row['status'] ?? ''),
				'count' => (int) ($row['total'] ?? 0),
			];
		}

		return $totals;
	}//end dbBucketTotals()

	/**
	 * The slow database query totals: count per operation.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function dbSlowTotals(): array {
		$totals = [];
		foreach ($this->grouped(metricType: self::METRIC_DB_SLOW) as $row) {
			$operation          = (string) ($row['entity_type'] ?? '');
			$totals[$operation] = ($totals[$operation] ?? 0) + (int) ($row['total'] ?? 0);
		}

		return $totals;
	}//end dbSlowTotals()

	/**
	 * The rows of one metric type summed per label set (normally one row each).
	 *
	 * @param string $metricType The metric type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function grouped(string $metricType): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('entity_type', 'entity_id', 'status')
			->selectAlias($qb->createFunction('SUM(sample_count)'), 'total')
			->selectAlias($qb->createFunction('SUM(sample_sum_ms)'), 'sum_ms')
			->from(self::TABLE)
			->where($qb->expr()->eq('metric_type', $qb->createNamedParameter($metricType)))
			->groupBy('entity_type', 'entity_id', 'status');

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end grouped()
}//end class

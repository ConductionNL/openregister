<?php

/**
 * Reads the search and embedding aggregates the metrics endpoint publishes.
 *
 * MetricsService records one `openregister_metrics` row per search (keyword,
 * semantic, hybrid) and per embedding generation. This reader aggregates
 * those rows in the database, so the scrape never loads individual rows:
 * one grouped query for the search counts and duration buckets, one for the
 * embedding outcomes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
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

namespace OCA\OpenRegister\Search\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Aggregates recorded search and embedding metrics.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class SearchMetricsReader {

	/**
	 * The metrics table.
	 */
	private const TABLE = 'openregister_metrics';

	/**
	 * The metric types MetricsService records; equal to its METRIC_* constants (pinned by a test).
	 *
	 * Restated so the metrics reader (Integrations) does not name the Search service.
	 */
	public const METRIC_SEARCH_KEYWORD = 'search_keyword';

	/**
	 * A semantic search.
	 */
	public const METRIC_SEARCH_SEMANTIC = 'search_semantic';

	/**
	 * A hybrid search.
	 */
	public const METRIC_SEARCH_HYBRID = 'search_hybrid';

	/**
	 * One generated embedding.
	 */
	public const METRIC_EMBEDDING_GENERATED = 'embedding_generated';

	/**
	 * The search type label of each recorded search metric type.
	 */
	public const SEARCH_TYPES = [
		self::METRIC_SEARCH_KEYWORD => 'keyword',
		self::METRIC_SEARCH_SEMANTIC => 'semantic',
		self::METRIC_SEARCH_HYBRID => 'hybrid',
	];

	/**
	 * The upper bounds of the search duration buckets, in milliseconds.
	 */
	public const DURATION_BUCKETS_MS = [50, 100, 250, 500, 1000, 2500, 5000];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Per search type: the request count, the timed count, the summed duration and the cumulative buckets.
	 *
	 * Every type is present; a type without rows reads as zeros. `buckets`
	 * maps each bound of DURATION_BUCKETS_MS to the number of timed searches
	 * that took at most that long. A row without a duration counts as a
	 * request but not as a timed search.
	 *
	 * @return array<string, array{total: int, timed: int, sumMs: float, buckets: array<int, int>}>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function searchStats(): array {
		$stats = array_fill_keys(array_values(self::SEARCH_TYPES), self::statsOf(row: []));
		foreach ($this->searchRows() as $row) {
			$label = self::SEARCH_TYPES[(string) ($row['metric_type'] ?? '')] ?? null;
			if ($label !== null) {
				$stats[$label] = self::statsOf(row: $row);
			}
		}

		return $stats;
	}//end searchStats()

	/**
	 * The stats of one search type from its grouped row; an empty row reads as zeros.
	 *
	 * @param array<string, mixed> $row The grouped row.
	 *
	 * @return array{total: int, timed: int, sumMs: float, buckets: array<int, int>}
	 */
	private static function statsOf(array $row): array {
		$buckets = [];
		foreach (self::DURATION_BUCKETS_MS as $bound) {
			$buckets[$bound] = (int) ($row['le_'.$bound] ?? 0);
		}

		return [
			'total' => (int) ($row['total'] ?? 0),
			'timed' => (int) ($row['timed'] ?? 0),
			'sumMs' => (float) ($row['sum_ms'] ?? 0),
			'buckets' => $buckets,
		];
	}//end statsOf()

	/**
	 * The embedding generations by outcome: `success` rows, and every other status as `failure`.
	 *
	 * @return array{success: int, failure: int}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function embeddingCounts(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('status')
			->selectAlias($qb->func()->count('*'), 'total')
			->from(self::TABLE)
			->where($qb->expr()->eq('metric_type', $qb->createNamedParameter(self::METRIC_EMBEDDING_GENERATED)))
			->groupBy('status');

		return self::outcomeCounts(rows: self::fetchRows(qb: $qb));
	}//end embeddingCounts()

	/**
	 * Sum status rows into `success` and, for every other status, `failure`.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of status and total.
	 *
	 * @return array{success: int, failure: int}
	 */
	private static function outcomeCounts(array $rows): array {
		$counts = ['success' => 0, 'failure' => 0];
		foreach ($rows as $row) {
			$outcome = 'failure';
			if (($row['status'] ?? null) === 'success') {
				$outcome = 'success';
			}

			$counts[$outcome] += (int) ($row['total'] ?? 0);
		}

		return $counts;
	}//end outcomeCounts()

	/**
	 * The grouped search rows: one per recorded search metric type.
	 *
	 * The bucket expressions are built from the integer constants above,
	 * never from input.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function searchRows(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('metric_type')
			->selectAlias($qb->func()->count('*'), 'total')
			->selectAlias($qb->createFunction('COUNT(duration_ms)'), 'timed')
			->selectAlias($qb->createFunction('SUM(duration_ms)'), 'sum_ms');
		self::selectBuckets(qb: $qb);

		$qb->from(self::TABLE)
			->where($qb->expr()->in('metric_type', $qb->createNamedParameter(array_keys(self::SEARCH_TYPES), IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('metric_type');

		return self::fetchRows(qb: $qb);
	}//end searchRows()

	/**
	 * Select one count per duration bucket: the searches that took at most its bound.
	 *
	 * @param IQueryBuilder $qb The search-rows query.
	 *
	 * @return void
	 */
	private static function selectBuckets(IQueryBuilder $qb): void {
		foreach (self::DURATION_BUCKETS_MS as $bound) {
			$qb->selectAlias(
				$qb->createFunction('SUM(CASE WHEN duration_ms <= '.(int) $bound.' THEN 1 ELSE 0 END)'),
				'le_'.$bound
			);
		}
	}//end selectBuckets()

	/**
	 * Run a query and return all its rows, closing the cursor.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private static function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end fetchRows()
}//end class

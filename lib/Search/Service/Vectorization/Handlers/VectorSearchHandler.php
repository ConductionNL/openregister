<?php

/**
 * Vector Search Handler
 *
 * Handles semantic and hybrid search operations using vectors.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * VectorSearchHandler
 *
 * Responsible for searching vectors using semantic search and hybrid search.
 * On PostgreSQL with a populated pgvector ANN sidecar (`openregister_vec_ann`)
 * the primary path is an index-backed SQL KNN query (`ORDER BY embedding <=> :query`);
 * the PHP cosine-similarity loop over serialized BLOBs remains as the explicit
 * fallback for MariaDB/SQLite, Postgres installs without the pgvector extension,
 * and rows whose stored dimension doesn't match the column.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class deliberately carries BOTH
 *   ranking paths (index-backed SQL KNN primary + PHP-cosine fallback) plus RRF fusion;
 *   splitting them would separate two implementations of one contract that must stay
 *   result-shape-identical.
 */
class VectorSearchHandler {

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db Database connection
	 * @param PgVectorPlatform $pgVector pgvector fast-path capability helper
	 * @param LoggerInterface $logger PSR-3 logger
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly PgVectorPlatform $pgVector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The KNN path's results, or null when it is unavailable or its query fails (logged).
	 *
	 * @param VectorQuery $query The query embedding, limit and filters.
	 *
	 * @return array<int,array<string,mixed>>|null The results, or null.
	 */
	private function knnResults(VectorQuery $query): ?array {
		try {
			return (new VectorKnnSearch(db: $this->db, pgVector: $this->pgVector))->search(query: $query);
		} catch (Exception $e) {
			$this->logKnnFailure(error: $e);

			return null;
		}
	}//end knnResults()

	/**
	 * Log a failed KNN query; the caller falls back to the PHP scan.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return void
	 */
	private function logKnnFailure(Exception $error): void {
		$this->logger->warning(
			message: '[VectorSearchHandler] pgvector KNN query failed, using PHP fallback',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
			]
		);
	}//end logKnnFailure()

	/**
	 * The PHP cosine fallback.
	 *
	 * @return VectorCosineRanking The ranking.
	 */
	private function ranking(): VectorCosineRanking {
		return new VectorCosineRanking(logger: $this->logger);
	}//end ranking()

	/**
	 * Perform semantic similarity search
	 *
	 * Primary path: SQL K-nearest-neighbour on PostgreSQL via the pgvector
	 * ANN sidecar (`openregister_vec_ann`) and its HNSW index (index-backed
	 * `ORDER BY embedding <=> :query LIMIT :n`). Fallback path: fetch
	 * candidate rows and score them with a PHP cosine loop (MariaDB/SQLite,
	 * missing pgvector extension, dimension mismatch, or no converted rows
	 * yet during warm-up).
	 *
	 * @param VectorQuery $query The query embedding, limit and filters (entity_type, etc.)
	 *
	 * @return array<int,array<string,mixed>> Search results
	 *
	 * @throws \Exception If search fails
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#3.1
	 */
	public function semanticSearch(VectorQuery $query): array {
		$startTime = microtime(true);
		$this->logSemanticSearchStarted(query: $query);

		try {
			return $this->bestPathResults(query: $query, startTime: $startTime);
		} catch (Exception $e) {
			$this->failSemanticSearch(error: $e, startTime: $startTime);
		}
	}//end semanticSearch()

	/**
	 * Log the start of a semantic search.
	 *
	 * @param VectorQuery $query The query limit and filters.
	 *
	 * @return void
	 */
	private function logSemanticSearchStarted(VectorQuery $query): void {
		$this->logger->info(
			message: '[VectorSearchHandler] Performing semantic search',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'limit' => $query->limit,
				'filters' => $query->filters,
			]
		);
	}//end logSemanticSearchStarted()

	/**
	 * Answer a semantic search from the pgvector KNN path, falling back to the PHP cosine loop.
	 *
	 * @param VectorQuery $query     The query embedding, limit and filters.
	 * @param float       $startTime When the search started (microtime).
	 *
	 * @return array<int,array<string,mixed>> Search results
	 *
	 * @throws \Exception If a path fails
	 */
	private function bestPathResults(VectorQuery $query, float $startTime): array {
		// Primary path: index-backed SQL KNN on PostgreSQL/pgvector.
		$knnResults = $this->knnResults(query: $query);

		if ($knnResults !== null && $knnResults !== []) {
			$this->logSemanticSearchCompleted(path: 'pgvector KNN path', run: ['results' => $knnResults, 'startTime' => $startTime]);
			return $knnResults;
		}

		return $this->fallbackResults(query: $query, startTime: $startTime);
	}//end bestPathResults()

	/**
	 * Fallback path: score candidate BLOB rows with the PHP cosine loop.
	 *
	 * @param VectorQuery $query     The query embedding, limit and filters.
	 * @param float       $startTime When the search started (microtime).
	 *
	 * @return array<int,array<string,mixed>> Search results, most similar first
	 *
	 * @throws \Exception If fetching the rows fails
	 */
	private function fallbackResults(VectorQuery $query, float $startTime): array {
		$vectors = $this->fetchVectors(filters: $query->filters);

		if ($vectors === []) {
			$this->logNoVectorsFound(filters: $query->filters);
			return [];
		}

		$results = array_slice($this->ranking()->rankVectors(queryEmbedding: $query->embedding, vectors: $vectors), 0, $query->limit);

		$this->logSemanticSearchCompleted(path: 'PHP fallback path', run: ['results' => $results, 'startTime' => $startTime]);

		return $results;
	}//end fallbackResults()

	/**
	 * Log that the fallback found no vector rows.
	 *
	 * @param array<string, mixed> $filters The fetch filters.
	 *
	 * @return void
	 */
	private function logNoVectorsFound(array $filters): void {
		$this->logger->warning(
			message: '[VectorSearchHandler] No vectors found in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'filters' => $filters,
			]
		);
	}//end logNoVectorsFound()

	/**
	 * Log a failed semantic search and rethrow it wrapped.
	 *
	 * @param Exception $error     Why the search failed.
	 * @param float     $startTime When the search started (microtime).
	 *
	 * @return never
	 *
	 * @throws \Exception Always: "Semantic search failed: <reason>".
	 */
	private function failSemanticSearch(Exception $error, float $startTime): never {
		$this->logger->error(
			message: '[VectorSearchHandler] Semantic search failed',
			context: $this->failureContext(error: $error, startTime: $startTime)
		);
		throw new Exception('Semantic search failed: ' . $error->getMessage());
	}//end failSemanticSearch()

	/**
	 * The log context of a failed search: where, why, and how long it ran.
	 *
	 * @param Exception $error     Why the search failed.
	 * @param float     $startTime When the search started (microtime).
	 *
	 * @return array<string, mixed> The log context.
	 */
	private function failureContext(Exception $error, float $startTime): array {
		$searchTime = round((microtime(true) - $startTime) * 1000.0, 2);

		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'error' => $error->getMessage(),
			'search_time_ms' => $searchTime,
		];
	}//end failureContext()

	/**
	 * Log a completed semantic search.
	 *
	 * @param string                                                     $path Which search path answered.
	 * @param array{results: array<int, array<string, mixed>>, startTime: float} $run  The results and the start time.
	 *
	 * @return void
	 */
	private function logSemanticSearchCompleted(string $path, array $run): void {
		$this->logger->info(
			message: "[VectorSearchHandler] Semantic search completed ($path)",
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'results_count' => count($run['results']),
				'top_similarity' => $run['results'][0]['similarity'] ?? 0,
				'search_time_ms' => round((microtime(true) - $run['startTime']) * 1000.0, 2),
			]
		);
	}//end logSemanticSearchCompleted()

	/**
	 * Perform hybrid search combining keyword and semantic (vectors)
	 *
	 * Uses Reciprocal Rank Fusion (RRF) to combine results.
	 * The keyword results set is passed in by the caller; vector search
	 * always runs against the PostgreSQL database backend.
	 *
	 * @param VectorQuery   $query   Query embedding vector and the maximum number of results
	 * @param KeywordFusion $keyword Keyword search results to fuse with vector results, and the
	 *                               weights for each search type ['keyword' => 0.5, 'vector' => 0.5]
	 *
	 * @return (((array|bool|float|int|mixed|null)[]|float|int)[]|float|int)[]
	 *
	 * @throws \Exception If hybrid search fails
	 *
	 * @psalm-return array{results: list<array{chunk_index: 0|mixed,
	 *     chunk_text: mixed|null, combined_score: 0|float, entity_id: mixed,
	 *     entity_type: mixed, in_keyword: bool, in_vector: bool,
	 *     metadata: array<never, never>|mixed, keyword_rank: int|null,
	 *     keyword_score: mixed|null, vector_rank: int|null,
	 *     vector_similarity: mixed|null}>, total: int<0, max>,
	 *     search_time_ms: float,
	 *     source_breakdown: array{vector_only: int<0, max>,
	 *     keyword_only: int<0, max>, both: int<0, max>},
	 *     weights: array{keyword: float, vector: float}}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function hybridSearch(VectorQuery $query, KeywordFusion $keyword): array {
		$startTime = microtime(true);

		try {
			$weight = $this->normalisedWeights(keyword: $keyword);

			// Return top N results.
			$finalResults = array_slice($this->fusedResults(query: $query, keyword: $keyword), 0, $query->limit);

			$response = $this->hybridResponse(results: $finalResults, weights: $weight);
			$response['search_time_ms'] = round((microtime(true) - $startTime) * 1000.0, 2);

			return $response;
		} catch (Exception $e) {
			$this->failHybridSearch(error: $e, startTime: $startTime);
		}//end try
	}//end hybridSearch()

	/**
	 * The hybrid search response for the final results; the caller stamps `search_time_ms`.
	 *
	 * @param array<int, array<string, mixed>>     $results The fused, limited results.
	 * @param array{keyword: float, vector: float} $weights The normalised weights.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int<0, max>,
	 *     search_time_ms: float, source_breakdown: array{vector_only: int<0, max>,
	 *     keyword_only: int<0, max>, both: int<0, max>},
	 *     weights: array{keyword: float, vector: float}} The response.
	 */
	private function hybridResponse(array $results, array $weights): array {
		return [
			'results' => $results,
			'total' => count($results),
			'search_time_ms' => 0.0,
			'source_breakdown' => (new ReciprocalRankFusion())->sourceBreakdown(results: $results),
			'weights' => $weights,
		];
	}//end hybridResponse()

	/**
	 * The vector and keyword results fused with Reciprocal Rank Fusion, best first.
	 *
	 * The weights are the same normalised weights the response reports.
	 *
	 * @param VectorQuery   $query   Query embedding vector and the maximum number of results.
	 * @param KeywordFusion $keyword Keyword results and the requested weights.
	 *
	 * @return array<int, array<string, mixed>> Every fused result.
	 */
	private function fusedResults(VectorQuery $query, KeywordFusion $keyword): array {
		$weight = $this->normalisedWeights(keyword: $keyword);

		// Combine results using Reciprocal Rank Fusion (RRF).
		return (new ReciprocalRankFusion())->fuse(
			vector: $this->vectorSide(query: $query, weight: $weight['vector']),
			keyword: new RankedResults(results: $keyword->results, weight: $weight['keyword'])
		);
	}//end fusedResults()

	/**
	 * The vector side of a hybrid search, ranked with its weight; none when its weight is zero.
	 *
	 * @param VectorQuery $query  Query embedding vector and the hybrid limit.
	 * @param mixed       $weight The normalised vector weight.
	 *
	 * @return RankedResults The vector results and their weight.
	 */
	private function vectorSide(VectorQuery $query, mixed $weight): RankedResults {
		// No vector side when its weight is zero.
		$vectorResults = [];
		if ($weight > 0) {
			$vectorResults = $this->hybridVectorResults(query: $query);
		}

		return new RankedResults(results: $vectorResults, weight: $weight);
	}//end vectorSide()

	/**
	 * Log a failed hybrid search and rethrow it wrapped.
	 *
	 * @param Exception $error     Why the search failed.
	 * @param float     $startTime When the search started (microtime).
	 *
	 * @return never
	 *
	 * @throws \Exception Always: "Hybrid search failed: <reason>".
	 */
	private function failHybridSearch(Exception $error, float $startTime): never {
		$this->logger->error(
			message: '[VectorSearchHandler] Hybrid search failed',
			context: $this->failureContext(error: $error, startTime: $startTime)
		);
		throw new Exception('Hybrid search failed: ' . $error->getMessage());
	}//end failHybridSearch()

	/**
	 * The keyword and vector weights, scaled to sum to one when positive;
	 * a missing weight is 0.5.
	 *
	 * @param KeywordFusion $keyword The keyword side carrying the requested weights.
	 *
	 * @return array{keyword: mixed, vector: mixed} The weights.
	 */
	private function normalisedWeights(KeywordFusion $keyword): array {
		$weights       = $keyword->weights;
		$keywordWeight = $weights['keyword'] ?? 0.5;
		$vectorWeight  = $weights['vector'] ?? 0.5;

		$totalWeight = $keywordWeight + $vectorWeight;
		if ($totalWeight > 0) {
			$keywordWeight = $keywordWeight / $totalWeight;
			$vectorWeight  = $vectorWeight / $totalWeight;
		}

		return ['keyword' => $keywordWeight, 'vector' => $vectorWeight];
	}//end normalisedWeights()

	/**
	 * The vector side of a hybrid search: the limit times HybridSearchRequest::CANDIDATE_FACTOR
	 * (the same widening the keyword half gets), and none (logged) when the search fails.
	 *
	 * @param VectorQuery $query Query embedding vector and the hybrid limit.
	 *
	 * @return array<int, array<string, mixed>> The vector results.
	 */
	private function hybridVectorResults(VectorQuery $query): array {
		try {
			return $this->semanticSearch(
				query: new VectorQuery(
					embedding: $query->embedding,
					limit: $query->limit * HybridSearchRequest::CANDIDATE_FACTOR,
					filters: $query->filters
				)
			);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[VectorSearchHandler] Vector search failed in hybrid search',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'error' => $e->getMessage(),
				]
			);
			return [];
		}
	}//end hybridVectorResults()

	/**
	 * Fetch vectors from database with optional filters
	 *
	 * @param array $filters Filters (entity_type, entity_id, etc.)
	 *
	 * @return array<int, array> Vector records from database
	 *
	 * @throws \Exception If query fails
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#3.2
	 */
	private function fetchVectors(array $filters = []): array {
		try {
			return $this->queryVectors(filters: $filters);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[VectorSearchHandler] Failed to fetch vectors',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'error' => $e->getMessage(),
				]
			);
			throw new Exception('Failed to fetch vectors: ' . $e->getMessage());
		}//end try
	}//end fetchVectors()

	/**
	 * Read the vector rows for the PHP fallback, filtered and capped.
	 *
	 * @param array $filters Filters (entity_type, entity_id, max_vectors).
	 *
	 * @return array<int, array> Vector records from database
	 */
	private function queryVectors(array $filters): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_vectors');

		// Apply filters.
		$this->applyFetchFilters(qb: $qb, filters: $filters);

		// Approximate-fallback bound (hybrid-document-search, decision 4):
		// max_vectors caps how many BLOB rows the O(n) PHP cosine fallback
		// will unserialize and score per request. It is a documented safety
		// cap, NOT a relevance mechanism — ordering is by primary key
		// (stable, non-biasing) instead of the former `created_at DESC`,
		// which silently substituted "newest" for "most relevant" past the
		// cap. The index-backed pgvector KNN path has no such cap.
		$maxVectors = $filters['max_vectors'] ?? 500;
		$qb->setMaxResults($maxVectors);
		$qb->orderBy('id', 'ASC');

		$result = $qb->executeQuery();

		return $result->fetchAll();
	}//end queryVectors()

	/**
	 * Narrow the fallback fetch on each entity column (entity_type, entity_id):
	 * IN for a list, = for a value, nothing for null.
	 *
	 * @param IQueryBuilder        $qb      The fetch being built.
	 * @param array<string, mixed> $filters The filters (entity_type, entity_id, etc.).
	 *
	 * @return void
	 */
	private function applyFetchFilters(IQueryBuilder $qb, array $filters): void {
		foreach (array_keys(VectorKnnSearch::KNN_PARAMETER_NAMES) as $column) {
			$value = ($filters[$column] ?? null);
			if ($value === null) {
				continue;
			}

			if (is_array($value) === true) {
				$qb->andWhere($qb->expr()->in($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_STR_ARRAY)));
				continue;
			}

			$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)));
		}
	}//end applyFetchFilters()
}//end class

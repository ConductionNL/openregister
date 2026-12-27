<?php

/**
 * Hybrid Vector Fusion
 *
 * Fuses the vector side of a hybrid search with the keyword results the
 * caller passes in, by weighted Reciprocal Rank Fusion. Split out of
 * VectorSearchHandler so that handler stays under the coupling limit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use Psr\Log\LoggerInterface;

/**
 * Weighted Reciprocal Rank Fusion of vector and keyword results.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class HybridVectorFusion {

	/**
	 * Constructor
	 *
	 * @param VectorSearchHandler $vectors The semantic search that supplies the vector side.
	 * @param LoggerInterface     $logger  PSR-3 logger.
	 */
	public function __construct(
		private readonly VectorSearchHandler $vectors,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run a hybrid search: the vector side, fused with the keyword results.
	 *
	 * @param VectorQuery   $query   Query embedding vector and the maximum number of results
	 * @param KeywordFusion $keyword Keyword search results and the weights for each search type
	 *
	 * @return array<string, mixed> Results, total, search time, source breakdown and weights.
	 *
	 * @throws \Exception If hybrid search fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function search(VectorQuery $query, KeywordFusion $keyword): array {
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
	}//end search()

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
			return $this->vectors->semanticSearch(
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
}//end class

<?php

/**
 * VectorSearchFacade — semantic and hybrid search over OpenRegister's vectors, for other apps.
 *
 * PUBLIC API — stable cross-app contract, like ToolRegistryFacade. Other apps
 * (hermiq `vector-rag`, buildiq) call these four methods by this class name.
 * A change to a signature or to the row shape needs an OpenSpec change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCA\OpenRegister\Search\Service\Vectorization\SemanticSearchRequest;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Vector search as the calling user: every row is one the caller can open.
 *
 * Rows have `entity_id`, `entity_type` (`object` or `file`), `chunk_text`,
 * `similarity` and `metadata`. `views` narrows object rows to the registers
 * and schemas of those views; file rows are not in a register and are not
 * narrowed by it.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class VectorSearchFacade {

	/**
	 * The most rows one search returns.
	 */
	public const MAX_LIMIT = 50;

	/**
	 * Wire the vector store, the read filter and the settings.
	 *
	 * @param VectorizationServiceInterface $vectors  Semantic and hybrid search, and embeddings.
	 * @param VectorResultFilter       $filter   Keeps the rows the caller may open, inside the views.
	 * @param ChunkMapperInterface     $chunks   The keyword arm of hybrid search.
	 * @param AppSettingsInterface     $settings Whether an embedding provider is configured.
	 * @param LoggerInterface          $logger   Logs why the facade reports itself unavailable.
	 */
	public function __construct(
		private readonly VectorizationServiceInterface $vectors,
		private readonly VectorResultFilter $filter,
		private readonly ChunkMapperInterface $chunks,
		private readonly AppSettingsInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether vector search can answer: LLM features on and an embedding provider set.
	 *
	 * False lets a caller keep its own keyword search.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function isAvailable(): bool {
		try {
			$llm = $this->settings->getLLMSettingsOnly();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[VectorSearchFacade] LLM settings unreadable, vector search unavailable',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return false;
		}

		$provider = ($llm['embeddingProvider'] ?? null);

		return ($llm['enabled'] ?? false) === true && is_string($provider) === true && $provider !== '';
	}//end isAvailable()

	/**
	 * The id of the model embeddings are made with now: `<provider>:<model>`.
	 *
	 * Vectors from two models cannot be compared, so a consumer that caches
	 * embeddings (hermiq's tool search) keys its cache on this. The model is the
	 * one the embedding service uses for the configured provider, its default
	 * included. Empty while no embedding provider is available.
	 *
	 * @return string The model id, or '' when vector search is unavailable.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function embeddingModelId(): string {
		if ($this->isAvailable() === false) {
			return '';
		}

		try {
			$llm = $this->settings->getLLMSettingsOnly();
		} catch (Throwable $e) {
			return '';
		}

		return self::modelIdOf(llm: $llm);
	}//end embeddingModelId()

	/**
	 * The `<provider>:<model>` id of the embedding model the LLM settings configure.
	 *
	 * @param array<string, mixed> $llm The LLM settings.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private static function modelIdOf(array $llm): string {
		$provider = (string)$llm['embeddingProvider'];
		$model    = match ($provider) {
			'fireworks' => $llm['fireworksConfig']['embeddingModel'] ?? 'thenlper/gte-base',
			'ollama' => $llm['ollamaConfig']['model'] ?? 'nomic-embed-text',
			'openai' => $llm['openaiConfig']['model'] ?? 'text-embedding-ada-002',
			default => 'text-embedding-ada-002',
		};

		return $provider . ':' . (string)$model;
	}//end modelIdOf()

	/**
	 * The passages most similar to a query, as the caller.
	 *
	 * @param string                 $query   The question.
	 * @param int                    $limit   At most this many rows, capped at MAX_LIMIT.
	 * @param array<int, int|string> $views   View ids narrowing object rows; empty for all.
	 * @param array<int, int|string> $fileIds Only passages of these files; empty for no file scope.
	 *
	 * @return array<int, array{entity_id: int|string, entity_type: string, chunk_text: string|null, similarity: float, metadata: array}>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function searchSemantic(string $query, int $limit = 10, array $views = [], array $fileIds = []): array {
		$limit   = self::cappedLimit(limit: $limit);
		$request = new SemanticSearchRequest(
			query: $query,
			limit: $limit * VectorResultFilter::OVER_FETCH,
			filters: self::fileFilters(fileIds: $fileIds)
		);
		$candidates = self::inFiles(results: $this->vectors->semanticSearch(request: $request), fileIds: $fileIds);

		return $this->rows(candidates: $candidates, views: $views, limit: $limit, score: 'similarity');
	}//end searchSemantic()

	/**
	 * The passages that best match a query by keyword and by meaning, as the caller.
	 *
	 * `similarity` holds the fused rank score.
	 *
	 * @param string                 $query   The question.
	 * @param int                    $limit   At most this many rows, capped at MAX_LIMIT.
	 * @param array<int, int|string> $views   View ids narrowing object rows; empty for all.
	 * @param array<int, int|string> $fileIds Only passages of these files; empty for no file scope.
	 *
	 * @return array<int, array{entity_id: int|string, entity_type: string, chunk_text: string|null, similarity: float, metadata: array}>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function searchHybrid(string $query, int $limit = 10, array $views = [], array $fileIds = []): array {
		$limit = self::cappedLimit(limit: $limit);
		$pool  = $limit * VectorResultFilter::OVER_FETCH;

		// Scoped before fusion, so an unreadable hit (or one outside the file
		// scope) cannot lift a readable one's rank.
		$keyword = $this->keywordHits(
			search: new KeywordChunkSearch(query: $query, limit: $pool * HybridSearchRequest::CANDIDATE_FACTOR),
			fileIds: $fileIds
		);
		$request = (new HybridSearchRequest(query: $query, keywordResults: $keyword, limit: $pool))
			->withFilters(filters: self::fileFilters(fileIds: $fileIds));
		$fused = $this->vectors->hybridSearch(request: $request);
		$candidates = self::inFiles(results: ($fused['results'] ?? []), fileIds: $fileIds);

		return $this->rows(candidates: $candidates, views: $views, limit: $limit, score: 'combined_score');
	}//end searchHybrid()

	/**
	 * The readable keyword hits of a search, within a file scope.
	 *
	 * @param KeywordChunkSearch     $search  The keyword search.
	 * @param array<int, int|string> $fileIds The files in scope; empty for no file scope.
	 *
	 * @return array<int, mixed> The hits the caller may open.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function keywordHits(KeywordChunkSearch $search, array $fileIds): array {
		return $this->filter->readable(
			results: self::inFiles(results: $this->chunks->searchByKeyword(search: $search), fileIds: $fileIds)
		);
	}//end keywordHits()

	/**
	 * Embed texts with the configured provider, one vector per text, in order.
	 *
	 * @param array<int, string> $texts The texts.
	 *
	 * @return array<int, array<int, float>>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function embedTexts(array $texts): array {
		$vectors = [];
		foreach (array_values($texts) as $text) {
			$vectors[] = $this->vectors->generateEmbedding(text: (string)$text)['embedding'];
		}

		return $vectors;
	}//end embedTexts()

	/**
	 * Candidates narrowed to the views and to what the caller may open, as rows.
	 *
	 * @param array<int, array<string, mixed>> $candidates Ranked candidates.
	 * @param array<int, int|string>           $views      View ids.
	 * @param int                              $limit      How many rows to keep.
	 * @param string                           $score      The candidate key holding the score.
	 *
	 * @return array<int, array{entity_id: int|string, entity_type: string, chunk_text: string|null, similarity: float, metadata: array}>
	 */
	private function rows(array $candidates, array $views, int $limit, string $score): array {
		$kept = $this->filter->readable(results: $this->filter->inViews(results: $candidates, viewIds: $views));

		$rows = [];
		foreach (array_slice($kept, 0, $limit) as $hit) {
			$rows[] = self::rowOf(hit: $hit, score: $score);
		}

		return $rows;
	}//end rows()

	/**
	 * One search hit as a result row, its similarity read from the given score key.
	 *
	 * @param array<string, mixed> $hit   The hit.
	 * @param string               $score The key of the score to report.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function rowOf(array $hit, string $score): array {
		$metadata = ($hit['metadata'] ?? []);
		if (is_array($metadata) === false) {
			$metadata = [];
		}

		return [
			'entity_id' => $hit['entity_id'],
			'entity_type' => (string)$hit['entity_type'],
			'chunk_text' => ($hit['chunk_text'] ?? null),
			'similarity' => (float)($hit[$score] ?? 0),
			'metadata' => $metadata,
		];
	}//end rowOf()

	/**
	 * The vector filters of a file scope: file passages of those files only; none without a scope.
	 *
	 * @param array<int, int|string> $fileIds The files in scope.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private static function fileFilters(array $fileIds): array {
		if ($fileIds === []) {
			return [];
		}

		return [
			'entity_type' => 'file',
			'entity_id' => array_values(array_unique(array_map('strval', $fileIds))),
		];
	}//end fileFilters()

	/**
	 * The results within a file scope: file results of those files only; all without a scope.
	 *
	 * Applied after the store's own filter too, so a backend that ignores a filter
	 * still cannot return a passage outside the scope.
	 *
	 * @param array<int, mixed>      $results The results.
	 * @param array<int, int|string> $fileIds The files in scope.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private static function inFiles(array $results, array $fileIds): array {
		if ($fileIds === []) {
			return $results;
		}

		$scope = array_map('strval', $fileIds);

		return array_values(
			array_filter(
				$results,
				static fn (mixed $row): bool => is_array($row) === true
					&& ($row['entity_type'] ?? null) === 'file'
					&& in_array((string)($row['entity_id'] ?? ''), $scope, true) === true
			)
		);
	}//end inFiles()

	/**
	 * A requested limit between 1 and MAX_LIMIT.
	 *
	 * @param int $limit The requested limit.
	 *
	 * @return int
	 */
	private static function cappedLimit(int $limit): int {
		return max(1, min($limit, self::MAX_LIMIT));
	}//end cappedLimit()
}//end class

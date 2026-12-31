<?php

/**
 * OpenRegister Unified Vectorization Service
 *
 * Generic service for vectorizing any entity type (objects, files, etc).
 * Uses strategy pattern for entity-specific logic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Search\Service\Vectorization\SemanticSearchRequest;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\VectorizationStrategyInterface;
use OCA\OpenRegister\Search\Service\Vectorization\VectorizationRun;
use OCA\OpenRegister\Search\Service\Vectorization\EntityVectorizer;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddingsInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingProbe;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;

/**
 * VectorizationService
 *
 * Unified service for vectorizing entities using pluggable strategies.
 *
 * ARCHITECTURE:
 * - Generic vectorization logic (batch processing, error handling, progress)
 * - Entity-specific logic delegated to Strategy implementations
 * - Strategies handle: fetching entities, extracting text, preparing metadata
 *
 * BENEFITS:
 * - Single service to maintain
 * - Easy to add new entity types (just add a strategy)
 * - Consistent vectorization API across all entities
 * - Reduced code duplication
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class VectorizationService implements VectorizationServiceInterface {

	/**
	 * Vector embeddings coordinator
	 *
	 * @var VectorEmbeddingsInterface
	 */
	private VectorEmbeddingsInterface $vectorService;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Embeds and stores the items of one entity
	 *
	 * @var EntityVectorizer
	 */
	private EntityVectorizer $entityVectorizer;

	/**
	 * Registered strategies by entity type
	 *
	 * @var array<string, VectorizationStrategyInterface>
	 */
	private array $strategies = [];

	/**
	 * Constructor
	 *
	 * @param VectorEmbeddingsInterface $vectorService Vector embeddings coordinator
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		VectorEmbeddingsInterface $vectorService,
		LoggerInterface $logger,
	) {
		$this->vectorService = $vectorService;
		$this->logger = $logger;
		$this->entityVectorizer = new EntityVectorizer(vectorService: $vectorService, logger: $logger);
	}//end __construct()

	/**
	 * Register a vectorization strategy for an entity type
	 *
	 * @param string $entityType Entity type identifier
	 * @param VectorizationStrategyInterface $strategy Strategy implementation
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function registerStrategy(string $entityType, VectorizationStrategyInterface $strategy): void {
		$this->strategies[$entityType] = $strategy;
		$this->logger->debug(
			message: '[VectorizationService] Strategy registered',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'strategyClass' => get_class($strategy),
			]
		);
	}//end registerStrategy()

	/**
	 * Vectorize entities in batch
	 *
	 * Generic batch vectorization that works for any entity type.
	 * Delegates entity-specific logic to registered strategy.
	 *
	 * @param string $entityType Entity type ('object', 'file', etc)
	 * @param array $options Strategy-specific options
	 *
	 * @return array Vectorization result with success, stats, and optional errors.
	 *
	 * @throws \Exception If strategy not found or vectorization fails.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function vectorizeBatch(string $entityType, array $options = []): array {
		$this->logger->info(
			message: '[VectorizationService] Starting batch vectorization',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entityType' => $entityType, 'options' => $options]
		);

		// Get strategy for entity type (an unknown type throws before the batch starts).
		$strategy = $this->getStrategy(entityType: $entityType);

		try {
			return $this->runBatch(run: new VectorizationRun(strategy: $strategy, options: $options, entityType: $entityType));
		} catch (\Exception $e) {
			$this->logBatchFailure(entityType: $entityType, error: $e);
			throw $e;
		}
	}//end vectorizeBatch()

	/**
	 * Log a batch that failed after its strategy was found.
	 *
	 * @param string     $entityType Entity type.
	 * @param \Exception $error      The failure, rethrown by the caller.
	 *
	 * @return void
	 */
	private function logBatchFailure(string $entityType, \Exception $error): void {
		$this->logger->error(
			message: '[VectorizationService] Batch vectorization failed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entityType' => $entityType, 'error' => $error->getMessage()]
		);
	}//end logBatchFailure()

	/**
	 * Fetch the run's entities and vectorize them.
	 *
	 * @param VectorizationRun $run Strategy, processing options and entity type.
	 *
	 * @return array Vectorization result with success, stats, and optional errors.
	 */
	private function runBatch(VectorizationRun $run): array {
		// Strategy fetches entities to process.
		$entities = $run->strategy->fetchEntities($run->options);
		if ($entities === []) {
			return $this->emptyBatch(entityType: $run->entityType);
		}

		$tally = $this->vectorizeEntities(entities: $entities, run: $run);

		return $this->completedBatch(entityType: $run->entityType, tally: $tally);
	}//end runBatch()

	/**
	 * The result of a batch that found nothing to vectorize.
	 *
	 * @param string $entityType Entity type.
	 *
	 * @return array Vectorization result with zero counts.
	 */
	private function emptyBatch(string $entityType): array {
		return [
			'success' => true,
			'message' => 'No entities found to vectorize',
			'entity_type' => $entityType,
			'total_entities' => 0,
			'total_items' => 0,
			'vectorized' => 0,
			'failed' => 0,
		];
	}//end emptyBatch()

	/**
	 * Vectorize every entity of a batch and tally the outcome.
	 *
	 * @param array            $entities The entities to vectorize
	 * @param VectorizationRun $run      Strategy, processing options and entity type
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>, total_entities: int}
	 */
	private function vectorizeEntities(array $entities, VectorizationRun $run): array {
		$this->logProcessing(entityType: $run->entityType, entityCount: count($entities));

		$tally = EntityVectorizer::NO_ITEMS;
		foreach ($entities as $entity) {
			$tally = $this->entityVectorizer->addTally(
				tally: $tally,
				part: $this->vectorizeEntitySafely(entity: $entity, run: $run)
			);
		}

		$tally['total_entities'] = count($entities);
		return $tally;
	}//end vectorizeEntities()

	/**
	 * Log the start of processing a run's entities.
	 *
	 * @param string $entityType  Entity type
	 * @param int    $entityCount How many entities the run holds
	 *
	 * @return void
	 */
	private function logProcessing(string $entityType, int $entityCount): void {
		$this->logger->info(
			message: '[VectorizationService] Processing entities',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'entityCount' => $entityCount,
			]
		);
	}//end logProcessing()

	/**
	 * Log a completed batch and build its result.
	 *
	 * @param string $entityType Entity type
	 * @param array  $tally      The batch's tally, with how many entities it held
	 *
	 * @return array The vectorization result.
	 */
	private function completedBatch(string $entityType, array $tally): array {
		$this->logBatchCompleted(entityType: $entityType, tally: $tally);

		return [
			'success' => true,
			'message' => "Batch vectorization completed: {$tally['vectorized']} vectorized, {$tally['failed']} failed",
			'entity_type' => $entityType,
			'total_entities' => $tally['total_entities'],
			'total_items' => $tally['total_items'],
			'vectorized' => $tally['vectorized'],
			'failed' => $tally['failed'],
			'errors' => $tally['errors'],
		];
	}//end completedBatch()

	/**
	 * Log a completed batch with its counts.
	 *
	 * @param string $entityType Entity type
	 * @param array  $tally      The batch's tally, with how many entities it held
	 *
	 * @return void
	 */
	private function logBatchCompleted(string $entityType, array $tally): void {
		$this->logger->info(
			message: '[VectorizationService] Batch vectorization completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'totalEntities' => $tally['total_entities'],
				'totalItems' => $tally['total_items'],
				'vectorized' => $tally['vectorized'],
				'failed' => $tally['failed'],
			]
		);
	}//end logBatchCompleted()

	/**
	 * Vectorize one entity, turning a failure into one listed error.
	 *
	 * @param mixed            $entity Entity to vectorize
	 * @param VectorizationRun $run    Strategy, processing options and entity type
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function vectorizeEntitySafely($entity, VectorizationRun $run): array {
		try {
			return $this->entityVectorizer->vectorize(entity: $entity, run: $run);
		} catch (\Exception $e) {
			$entityId = $run->strategy->getEntityIdentifier($entity);
			$this->logEntityFailure(entityType: $run->entityType, failure: ['entityId' => $entityId, 'error' => $e->getMessage()]);
			$failure = EntityVectorizer::NO_ITEMS;
			$failure['errors'][] = [
				'entity_id' => $entityId,
				'error' => $e->getMessage(),
			];
			return $failure;
		}//end try
	}//end vectorizeEntitySafely()

	/**
	 * Log an entity that could not be vectorized.
	 *
	 * @param string                                  $entityType Entity type
	 * @param array{entityId: mixed, error: string} $failure    The entity's id and the error
	 *
	 * @return void
	 */
	private function logEntityFailure(string $entityType, array $failure): void {
		$this->logger->error(
			message: '[VectorizationService] Failed to vectorize entity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'entityId' => $failure['entityId'],
				'error' => $failure['error'],
			]
		);
	}//end logEntityFailure()

	/**
	 * Get strategy for entity type
	 *
	 * @param string $entityType Entity type identifier
	 *
	 * @return VectorizationStrategyInterface
	 *
	 * @throws \Exception If strategy not registered
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function getStrategy(string $entityType): VectorizationStrategyInterface {
		if (isset($this->strategies[$entityType]) === false) {
			throw new Exception("No vectorization strategy registered for entity type: {$entityType}");
		}

		return $this->strategies[$entityType];
	}//end getStrategy()

	// =============================================================================
	// PUBLIC API FACADE METHODS - Delegate to VectorEmbeddingService
	// =============================================================================
	// These methods provide a single entry point for all vector operations.
	// Other services should call VectorizationService instead of
	// VectorEmbeddingService directly.
	// =============================================================================

	/**
	 * Generate embedding for a single text
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @param string $text Text to embed
	 * @param string|null $provider Embedding provider (null = use default from settings)
	 *
	 * @return (float[]|int|string)[] Embedding data
	 *
	 * @throws \Exception If embedding generation fails
	 *
	 * @psalm-return array{embedding: array<float>, model: string, dimensions: int<0, max>}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function generateEmbedding(string $text, ?string $provider = null): array {
		return $this->vectorService->generateEmbedding(text: $text, provider: $provider);
	}//end generateEmbedding()

	/**
	 * Perform semantic similarity search
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @param SemanticSearchRequest $request The query text, the maximum results, the filters and the embedding provider.
	 *
	 * @return array<int,array<string,mixed>> Search results
	 *
	 * @throws \Exception If search fails
	 *
	 * @spec exclude One-line facade delegation to VectorEmbeddings::semanticSearch; no logic of its own.
	 */
	#[\Override]
	public function semanticSearch(SemanticSearchRequest $request): array {
		return $this->vectorService->semanticSearch(request: $request);
	}//end semanticSearch()

	/**
	 * Perform hybrid search combining keyword and semantic (vector) results
	 *
	 * Delegates to VectorEmbeddings. Caller supplies keyword search results;
	 * vector search runs against the PostgreSQL database.
	 *
	 * @param HybridSearchRequest $request The query text, the pre-fetched keyword results to fuse, the maximum
	 *                                     results and the weight per search type.
	 *
	 * @return array Hybrid search results with combined scores and source breakdown.
	 *
	 * @throws \Exception If hybrid search fails.
	 *
	 * @spec exclude One-line facade delegation to VectorEmbeddings::hybridSearch; no logic of its own.
	 */
	#[\Override]
	public function hybridSearch(HybridSearchRequest $request): array {
		return $this->vectorService->hybridSearch(request: $request);
	}//end hybridSearch()

	/**
	 * Get vector statistics
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @return array Vector statistics with totals and breakdowns by type and model.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function getVectorStats(): array {
		return $this->vectorService->getVectorStats();
	}//end getVectorStats()

	/**
	 * Test embedding generation with custom configuration
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @param EmbeddingProbe $probe The provider ('openai', 'fireworks', 'ollama'), its configuration and the text to embed.
	 *
	 * @return ((float[]|int|mixed|string)[]|bool|string)[] Test results
	 *
	 * @psalm-return array{success: bool, error?: string, message: string,
	 *     data?: array{provider: string, model: 'unknown'|mixed,
	 *     vectorLength: int<0, max>, sampleValues: array<float>,
	 *     testText: string}}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function testEmbedding(EmbeddingProbe $probe): array {
		return $this->vectorService->testEmbedding(probe: $probe);
	}//end testEmbedding()

	/**
	 * Check if embedding model has changed since vectors were created
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @return (array|bool|int|mixed|string)[] Model mismatch information
	 *
	 * @psalm-return array{has_vectors: bool, mismatch: bool, error?: string,
	 *     message?: string, current_model?: mixed,
	 *     existing_models?: list{0?: mixed,...}, total_vectors?: int,
	 *     null_model_count?: int, mismatched_models?: list<mixed>}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function checkEmbeddingModelMismatch(): array {
		return $this->vectorService->checkEmbeddingModelMismatch();
	}//end checkEmbeddingModelMismatch()

	/**
	 * Clear all embeddings from the database
	 *
	 * Delegates to VectorEmbeddings.
	 *
	 * @return (bool|int|string)[] Deletion results
	 *
	 * @psalm-return array{success: bool, error?: string, message: string, deleted?: int}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function clearAllEmbeddings(): array {
		return $this->vectorService->clearAllEmbeddings();
	}//end clearAllEmbeddings()
}//end class

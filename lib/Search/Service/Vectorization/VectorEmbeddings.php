<?php

/**
 * Vector Embeddings Coordinator
 *
 * Main entry point for all vector embedding operations.
 * Coordinates handlers for generation, storage, search, and statistics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization;

use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingProbe;
use Exception;
use LLPhant\Embeddings\EmbeddingGenerator\EmbeddingGeneratorInterface as LlphantEmbeddingGenerator;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Kernel\Contracts\EmbeddingGeneratorInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingAdministrationInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\VectorSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorEmbeddingHandlers;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * VectorEmbeddings
 *
 * Facade/Coordinator for all vector embedding operations.
 * Delegates to specialized handlers for generation, storage, search, and statistics.
 *
 * ARCHITECTURE:
 * - This is the public API for vector operations
 * - All operations are delegated to specialized handlers
 * - Handlers are: EmbeddingGeneratorHandler, VectorStorageHandler, VectorSearchHandler, VectorStatsHandler
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
 */
class VectorEmbeddings implements VectorEmbeddingsInterface, EmbeddingGeneratorInterface, VectorSearchInterface, EmbeddingAdministrationInterface {
	/**
	 * Constructor
	 *
	 * @param IDBConnection $db Database connection
	 * @param AppSettingsInterface $settingsService The app settings (LLM settings)
	 * @param VectorEmbeddingHandlers $handlers The generation, storage, search and statistics handlers
	 * @param LoggerInterface $logger PSR-3 logger
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly AppSettingsInterface $settingsService,
		private readonly VectorEmbeddingHandlers $handlers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	// =============================================================================
	// EMBEDDING GENERATION
	// =============================================================================

	/**
	 * Generate embedding for a single text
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
		$config = $this->getEmbeddingConfig(provider: $provider);
		$this->logGenerating(text: $text, config: $config);

		try {
			return $this->embedOne(config: $config, text: $text);
		} catch (Exception $e) {
			$this->logEmbeddingFailure(error: $e, context: ['provider' => $config['provider'], 'text_length' => strlen($text)]);
			throw new Exception('Embedding generation failed: ' . $e->getMessage());
		}
	}//end generateEmbedding()

	/**
	 * Log, at debug level, that one embedding is about to be generated.
	 *
	 * @param string               $text   The text to embed.
	 * @param array<string, mixed> $config The embedding config (provider, model).
	 *
	 * @return void
	 */
	private function logGenerating(string $text, array $config): void {
		$this->logger->debug(
			message: '[VectorEmbeddings] Generating embedding',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'text_length' => strlen($text),
				'provider' => $config['provider'],
				'model' => $config['model'],
			]
		);
	}//end logGenerating()

	/**
	 * Embed one text with the generator of a config and log the result.
	 *
	 * @param array{model: string} $config The embedding config.
	 * @param string               $text   The text.
	 *
	 * @return array{embedding: array<float>, model: string, dimensions: int<0, max>}
	 */
	private function embedOne(array $config, string $text): array {
		$embedding  = $this->handlers->generator->getGenerator($config)->embedText($text);
		$dimensions = count($embedding);

		$this->logger->debug(
			message: '[VectorEmbeddings] Embedding generated successfully',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'dimensions' => $dimensions,
				'model' => $config['model'],
			]
		);

		return ['embedding' => $embedding, 'model' => $config['model'], 'dimensions' => $dimensions];
	}//end embedOne()

	/**
	 * Log why a single embedding could not be generated.
	 *
	 * @param Exception                                 $error   Why it failed.
	 * @param array{provider: string, text_length: int} $context The provider and the text length.
	 *
	 * @return void
	 */
	private function logEmbeddingFailure(Exception $error, array $context): void {
		$this->logger->error(
			message: '[VectorEmbeddings] Failed to generate embedding',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()] + $context
		);
	}//end logEmbeddingFailure()

	/**
	 * Generate embedding with custom configuration (for testing)
	 *
	 * @param string $text Text to embed
	 * @param array $config Custom configuration array
	 *
	 * @return float[] Embedding vector (array of floats)
	 *
	 * @throws \Exception If embedding generation fails
	 *
	 * @psalm-return array<float>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function generateEmbeddingWithCustomConfig(string $text, array $config): array {
		$this->logCustomConfigStart(text: $text, config: $config);

		try {
			$normalizedConfig = $this->normalizeCustomConfig(config: $config);
			$this->assertUsableCustomConfig(normalizedConfig: $normalizedConfig);

			return $this->embedWithCustomConfig(text: $text, normalizedConfig: $normalizedConfig);
		} catch (Exception $e) {
			throw $this->customConfigFailure(
				error: $e->getMessage(),
				attempt: ['provider' => $config['provider'] ?? 'unknown', 'text_length' => strlen($text)]
			);
		}
	}//end generateEmbeddingWithCustomConfig()

	/**
	 * Log the start of a custom-config embedding.
	 *
	 * @param string $text   Text to embed
	 * @param array  $config Custom configuration array
	 *
	 * @return void
	 */
	private function logCustomConfigStart(string $text, array $config): void {
		$this->logger->debug(
			message: '[VectorEmbeddings] Generating embedding with custom config',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'text_length' => strlen($text),
				'provider' => $config['provider'] ?? 'unknown',
				'model' => $config['model'] ?? 'unknown',
			]
		);
	}//end logCustomConfigStart()

	/**
	 * The custom configuration in the generator's format.
	 *
	 * @param array $config Custom configuration array
	 *
	 * @return array{provider: mixed, model: mixed, api_key: mixed, base_url: mixed} The normalised config.
	 */
	private function normalizeCustomConfig(array $config): array {
		return [
			'provider' => $config['provider'],
			'model' => $config['model'] ?? null,
			'api_key' => $config['apiKey'] ?? null,
			'base_url' => $config['baseUrl'] ?? $config['url'] ?? null,
		];
	}//end normalizeCustomConfig()

	/**
	 * Refuse a normalised config without a provider, a model, or the API key its provider needs.
	 *
	 * @param array $normalizedConfig The normalised config.
	 *
	 * @return void
	 *
	 * @throws Exception When a required field is missing.
	 */
	private function assertUsableCustomConfig(array $normalizedConfig): void {
		if (empty($normalizedConfig['provider']) === true) {
			throw new Exception('Provider is required');
		}

		if (empty($normalizedConfig['model']) === true) {
			throw new Exception('Model is required');
		}

		// Validate API keys for providers that need them.
		if (in_array($normalizedConfig['provider'], ['openai', 'fireworks'], true) === true
			&& empty($normalizedConfig['api_key']) === true
		) {
			throw new Exception("API key is required for {$normalizedConfig['provider']}");
		}
	}//end assertUsableCustomConfig()

	/**
	 * Create the embedding generator for a normalised config and embed the text.
	 *
	 * @param string $text             Text to embed
	 * @param array  $normalizedConfig The normalised config.
	 *
	 * @return float[] Embedding vector (array of floats)
	 */
	private function embedWithCustomConfig(string $text, array $normalizedConfig): array {
		$generator = $this->handlers->generator->getGenerator($normalizedConfig);
		$embedding = $generator->embedText($text);

		$this->logger->debug(
			message: '[VectorEmbeddings] Embedding generated successfully with custom config',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'dimensions' => count($embedding),
				'model' => $normalizedConfig['model'],
			]
		);

		return $embedding;
	}//end embedWithCustomConfig()

	/**
	 * Log a failed custom-config embedding and build the exception that reports it.
	 *
	 * @param string $error   The failure message.
	 * @param array  $attempt The provider and text length of the attempt, as logged.
	 *
	 * @return Exception The exception to throw.
	 */
	private function customConfigFailure(string $error, array $attempt): Exception {
		$this->logger->error(
			message: '[VectorEmbeddings] Failed to generate embedding with custom config',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error] + $attempt
		);

		return new Exception('Embedding generation failed: ' . $error);
	}//end customConfigFailure()

	/**
	 * Test embedding generation with custom configuration
	 *
	 * @param EmbeddingProbe $probe The provider ('openai', 'fireworks', 'ollama'), its configuration and the text to embed.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function testEmbedding(EmbeddingProbe $probe): array {
		return $this->probe(probe: $probe);
	}//end testEmbedding()

	/**
	 * Generate one embedding for a probe's text with its provider and config, and report the outcome.
	 *
	 * @param EmbeddingProbe $probe The provider, the config and the test text.
	 *
	 * @return array{success: bool, message: string, data?: array, error?: string}
	 */
	private function probe(EmbeddingProbe $probe): array {
		$this->logProbeStart(probe: $probe);

		try {
			$embedding = $this->generateEmbeddingWithCustomConfig(text: $probe->testText, config: $probe->customConfig());
			return $this->probeSucceeded(probe: $probe, embedding: $embedding);
		} catch (Exception $e) {
			return $this->probeFailed(probe: $probe, error: $e);
		}
	}//end probe()

	/**
	 * Log that a probe is about to generate its test embedding.
	 *
	 * @param EmbeddingProbe $probe The probe.
	 *
	 * @return void
	 */
	private function logProbeStart(EmbeddingProbe $probe): void {
		$this->logger->info(
			message: '[VectorEmbeddings] Testing embedding generation',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $probe->provider,
				'model' => $probe->model(),
				'testTextLength' => strlen($probe->testText),
			]
		);
	}//end logProbeStart()

	/**
	 * Log and report a probe that produced an embedding.
	 *
	 * @param EmbeddingProbe $probe     The probe.
	 * @param array          $embedding The embedding it produced.
	 *
	 * @return array{success: true, message: string, data: array}
	 */
	private function probeSucceeded(EmbeddingProbe $probe, array $embedding): array {
		$this->logger->info(
			message: '[VectorEmbeddings] Embedding test successful',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $probe->provider,
				'model' => $probe->model(),
				'dimensions' => count($embedding),
			]
		);

		return self::probeSuccessReport(probe: $probe, embedding: $embedding);
	}//end probeSucceeded()

	/**
	 * The report of a probe that produced an embedding: its length and first five values.
	 *
	 * @param EmbeddingProbe $probe     The probe.
	 * @param array          $embedding The embedding it produced.
	 *
	 * @return array{success: true, message: string, data: array}
	 */
	private static function probeSuccessReport(EmbeddingProbe $probe, array $embedding): array {
		return [
			'success' => true,
			'message' => 'Embedding test successful',
			'data' => [
				'provider' => $probe->provider,
				'model' => $probe->model(),
				'vectorLength' => count($embedding),
				'sampleValues' => array_slice($embedding, 0, 5),
				'testText' => $probe->testText,
			],
		];
	}//end probeSuccessReport()

	/**
	 * Log and report a probe that failed.
	 *
	 * @param EmbeddingProbe $probe The probe.
	 * @param Exception      $error Why it failed.
	 *
	 * @return array{success: false, error: string, message: string}
	 */
	private function probeFailed(EmbeddingProbe $probe, Exception $error): array {
		$this->logger->error(
			message: '[VectorEmbeddings] Embedding test failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $probe->provider,
				'error' => $error->getMessage(),
			]
		);

		return self::failureReport(error: $error, prefix: 'Failed to generate embedding: ');
	}//end probeFailed()

	/**
	 * The report of a failed operation: the error and a message naming it.
	 *
	 * @param Exception $error  Why it failed.
	 * @param string    $prefix The message before the error text.
	 *
	 * @return array{success: false, error: string, message: string}
	 */
	private static function failureReport(Exception $error, string $prefix): array {
		return [
			'success' => false,
			'error' => $error->getMessage(),
			'message' => $prefix . $error->getMessage(),
		];
	}//end failureReport()

	/**
	 * Generate embeddings for multiple texts in batch
	 *
	 * Per-text failures are tolerated: the failing entry carries a null
	 * embedding and an error message instead of aborting the whole batch.
	 *
	 * @param array<string> $texts Array of texts to embed
	 * @param string|null $provider Embedding provider
	 *
	 * @return array<int, array{embedding: array<float>|null, model: string, dimensions: int, error?: string}> Array of embeddings
	 *
	 * @throws \Exception If batch embedding generation fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function generateBatchEmbeddings(array $texts, ?string $provider = null): array {
		$config = $this->getEmbeddingConfig(provider: $provider);
		$this->logBatchStart(count: count($texts), config: $config);

		$generator = $this->batchGenerator(config: $config, count: count($texts));
		$results   = $this->embedAll(generator: $generator, texts: $texts, model: $config['model']);

		$this->logBatchCompleted(total: count($texts), results: $results);

		return $results;
	}//end generateBatchEmbeddings()

	/**
	 * Log that a batch of embeddings is about to be generated.
	 *
	 * @param int                  $count  How many texts the batch holds.
	 * @param array<string, mixed> $config The embedding config (provider, model).
	 *
	 * @return void
	 */
	private function logBatchStart(int $count, array $config): void {
		$this->logger->info(
			message: '[VectorEmbeddings] Generating batch embeddings',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'count' => $count,
				'provider' => $config['provider'],
				'model' => $config['model'],
			]
		);
	}//end logBatchStart()

	/**
	 * The generator for a batch; a generator that cannot be built fails the whole batch.
	 *
	 * @param array<string, mixed> $config The embedding config.
	 * @param int                  $count  How many texts the batch holds, for the log.
	 *
	 * @return LlphantEmbeddingGenerator The generator.
	 *
	 * @throws Exception When no generator can be built for the config.
	 */
	private function batchGenerator(array $config, int $count): LlphantEmbeddingGenerator {
		try {
			return $this->handlers->generator->getGenerator($config);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[VectorEmbeddings] Failed to generate batch embeddings',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage(), 'count' => $count]
			);
			throw new Exception('Batch embedding generation failed: ' . $e->getMessage());
		}
	}//end batchGenerator()

	/**
	 * Embed every text of a batch; a text that fails gets a null embedding and its error instead.
	 *
	 * @param LlphantEmbeddingGenerator $generator The generator.
	 * @param array<string>             $texts     The texts.
	 * @param string                    $model     The model the generator uses.
	 *
	 * @return array<int, array{embedding: array<float>|null, model: string, dimensions: int, error?: string}>
	 */
	private function embedAll(LlphantEmbeddingGenerator $generator, array $texts, string $model): array {
		$results = [];
		foreach ($texts as $index => $text) {
			try {
				$embedding = $generator->embedText($text);
				$results[] = ['embedding' => $embedding, 'model' => $model, 'dimensions' => count($embedding)];
			} catch (Exception $e) {
				$results[] = ['embedding' => null, 'model' => $model, 'dimensions' => 0, 'error' => $this->loggedBatchError(index: $index, error: $e)];
			}
		}

		return $results;
	}//end embedAll()

	/**
	 * Log a text of a batch that failed and give the error its entry carries.
	 *
	 * @param int|string $index The text's position in the batch.
	 * @param Exception  $error Why it failed.
	 *
	 * @return string The error message.
	 */
	private function loggedBatchError(int|string $index, Exception $error): string {
		$this->logger->warning(
			message: '[VectorEmbeddings] Failed to generate embedding for text',
			context: ['file' => __FILE__, 'line' => __LINE__, 'index' => $index, 'error' => $error->getMessage()]
		);

		return $error->getMessage();
	}//end loggedBatchError()

	/**
	 * Log how many entries of a batch got an embedding.
	 *
	 * @param int                                      $total   How many texts the batch had.
	 * @param array<int, array{embedding: array|null}> $results The batch entries.
	 *
	 * @return void
	 */
	private function logBatchCompleted(int $total, array $results): void {
		$successful = count(array_filter($results, fn ($r) => $r['embedding'] !== null));

		$this->logger->info(
			message: '[VectorEmbeddings] Batch embedding generation completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'total' => $total,
				'successful' => $successful,
				'failed' => $total - $successful,
			]
		);
	}//end logBatchCompleted()

	// =============================================================================
	// VECTOR STORAGE
	// =============================================================================

	/**
	 * Store vector embedding in the PostgreSQL database
	 *
	 * @param StoredVector $vector The entity, its embedding and its chunk position
	 *
	 * @return int The ID of the inserted vector
	 *
	 * @throws \Exception If storage fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function storeVector(StoredVector $vector): int {
		return $this->handlers->storage->storeVector(vector: $vector);
	}//end storeVector()

	// =============================================================================
	// VECTOR SEARCH
	// =============================================================================

	/**
	 * Perform semantic similarity search
	 *
	 * @param SemanticSearchRequest $request The query text, the maximum results, the filters and the embedding provider.
	 *
	 * @return array<int,array<string,mixed>> Search results
	 *
	 * @throws \Exception If search fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function semanticSearch(SemanticSearchRequest $request): array {
		$embedding = $this->generateEmbedding(text: $request->query, provider: $request->provider)['embedding'];
		return $this->handlers->search->semanticSearch(query: new VectorQuery(embedding: $embedding, limit: $request->limit, filters: $request->filters));
	}//end semanticSearch()

	/**
	 * Perform hybrid search combining keyword and semantic (vector) results
	 *
	 * Caller supplies keyword search results; vector search runs against the database.
	 * Results are fused using Reciprocal Rank Fusion (RRF).
	 *
	 * @param HybridSearchRequest $request The query text, the pre-fetched keyword results to fuse, the maximum
	 *                                     results and the weight per search type.
	 *
	 * @return array Hybrid search results with combined scores and source breakdown
	 *
	 * @throws \Exception If hybrid search fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function hybridSearch(HybridSearchRequest $request): array {
		// The query embedding comes from the configured provider.
		$vectorQuery = new VectorQuery(
			embedding: $this->generateEmbedding(text: $request->query)['embedding'],
			limit: $request->limit,
			filters: $request->filters()
		);
		$keyword     = new KeywordFusion(results: $request->keywordResults, weights: $request->weights);
		return $this->handlers->search->hybridSearch(query: $vectorQuery, keyword: $keyword);
	}//end hybridSearch()

	// =============================================================================
	// STATISTICS
	// =============================================================================

	/**
	 * Get vector statistics from the PostgreSQL database
	 *
	 * @return ((int|mixed)[]|int|string)[] Statistics about stored vectors
	 *
	 * @psalm-return array{total_vectors: int, by_type: array<int>,
	 *     by_model: array<int|mixed>, object_vectors: int, file_vectors: int}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function getVectorStats(): array {
		return $this->handlers->stats->getStats();
	}//end getVectorStats()

	// =============================================================================
	// MANAGEMENT
	// =============================================================================

	/**
	 * Check if embedding model has changed since vectors were created
	 *
	 * @return array
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex model comparison logic
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple database queries and conditions
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Thorough model mismatch detection
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function checkEmbeddingModelMismatch(): array {
		try {
			return $this->modelMismatchReport();
		} catch (Exception $e) {
			$this->logger->error(
				message: '[VectorEmbeddings] Failed to check embedding model mismatch',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return [
				'has_vectors' => false,
				'mismatch' => false,
				'error' => $e->getMessage(),
			];
		}
	}//end checkEmbeddingModelMismatch()

	/**
	 * The model mismatch report: nothing to compare without a configured model or without vectors.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function modelMismatchReport(): array {
		$currentModel = $this->configuredEmbeddingModel(settings: $this->settingsService->getLLMSettingsOnly());
		if ($currentModel === null || $currentModel === '') {
			return [
				'has_vectors' => false,
				'mismatch' => false,
				'message' => 'No embedding model configured',
			];
		}

		$totalVectors = $this->countVectors();
		if ($totalVectors === 0) {
			return self::noVectorsReport(currentModel: $currentModel);
		}

		return $this->modelReport(currentModel: $currentModel, totalVectors: $totalVectors);
	}//end modelMismatchReport()

	/**
	 * The mismatch report when a model is configured but no vectors exist yet.
	 *
	 * @param mixed $currentModel The configured model.
	 *
	 * @return array<string, mixed> The report.
	 */
	private static function noVectorsReport(mixed $currentModel): array {
		return [
			'has_vectors' => false,
			'mismatch' => false,
			'current_model' => $currentModel,
			'message' => 'No vectors exist yet',
		];
	}//end noVectorsReport()

	/**
	 * The embedding model the configured provider uses, or null.
	 *
	 * @param array<string, mixed> $settings The LLM settings.
	 *
	 * @return mixed The model.
	 */
	private function configuredEmbeddingModel(array $settings): mixed {
		return match ($settings['embeddingProvider'] ?? null) {
			'openai' => $settings['openaiConfig']['model'] ?? null,
			'ollama' => $settings['ollamaConfig']['model'] ?? null,
			'fireworks' => $settings['fireworksConfig']['embeddingModel'] ?? null,
			default => null,
		};
	}//end configuredEmbeddingModel()

	/**
	 * How many vectors are stored.
	 *
	 * @return int The count.
	 */
	private function countVectors(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'total'))
			->from('openregister_vectors');
		$result = $qb->executeQuery();
		$total  = (int)$result->fetchOne();
		$result->closeCursor();

		return $total;
	}//end countVectors()

	/**
	 * How many stored vectors carry no model.
	 *
	 * @return int The count.
	 */
	private function countVectorsWithoutModel(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'null_count'))
			->from('openregister_vectors')
			->where($qb->expr()->isNull('embedding_model'));
		$result = $qb->executeQuery();
		$count  = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countVectorsWithoutModel()

	/**
	 * The distinct models the stored vectors were embedded with.
	 *
	 * @return array<int, mixed> The models.
	 */
	private function distinctEmbeddingModels(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('embedding_model')
			->from('openregister_vectors')
			->where($qb->expr()->isNotNull('embedding_model'));
		$result = $qb->executeQuery();
		$models = [];
		while (($row = $result->fetch()) !== false) {
			$models[] = $row['embedding_model'];
		}

		$result->closeCursor();

		return $models;
	}//end distinctEmbeddingModels()

	/**
	 * The mismatch report over existing vectors: reads the distinct stored
	 * models, then how many vectors carry no model.
	 *
	 * @param mixed $currentModel The configured model.
	 * @param int   $totalVectors How many vectors exist.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function modelReport(mixed $currentModel, int $totalVectors): array {
		$existingModels = $this->distinctEmbeddingModels();
		$nullModelCount = $this->countVectorsWithoutModel();
		$mismatchDetails = array_values(array_filter($existingModels, static fn ($model): bool => $model !== $currentModel));

		return [
			'has_vectors' => true,
			'mismatch' => $mismatchDetails !== [] || $nullModelCount > 0,
			'current_model' => $currentModel,
			'existing_models' => $existingModels,
			'total_vectors' => $totalVectors,
			'null_model_count' => $nullModelCount,
			'mismatched_models' => $mismatchDetails,
			'message' => self::mismatchMessage(hasMismatch: $mismatchDetails !== [], nullModelCount: $nullModelCount),
		];
	}//end modelReport()

	/**
	 * The message of a mismatch report: several models first, then vectors without a model.
	 *
	 * @param bool $hasMismatch    Whether a stored model differs from the configured one.
	 * @param int  $nullModelCount How many vectors carry no model.
	 *
	 * @return string The message.
	 */
	private static function mismatchMessage(bool $hasMismatch, int $nullModelCount): string {
		if ($hasMismatch === true) {
			return 'Multiple embedding models detected. Consider re-embedding all vectors with a single model.';
		}

		if ($nullModelCount > 0) {
			return sprintf('%d vectors have no model information.', $nullModelCount);
		}

		return 'All vectors use the same embedding model.';
	}//end mismatchMessage()

	/**
	 * Clear all embeddings from the database
	 *
	 * @return (bool|int|string)[]
	 *
	 * @psalm-return array{success: bool, error?: string, message: string, deleted?: int}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function clearAllEmbeddings(): array {
		try {
			if ($this->countVectors() === 0) {
				return [
					'success' => true,
					'deleted' => 0,
					'message' => 'No vectors to delete',
				];
			}

			return $this->deleteAllVectors();
		} catch (Exception $e) {
			return $this->clearFailed(error: $e);
		}//end try
	}//end clearAllEmbeddings()

	/**
	 * Log and report a clear of every embedding that failed.
	 *
	 * @param Exception $error Why it failed.
	 *
	 * @return array{success: false, error: string, message: string}
	 */
	private function clearFailed(Exception $error): array {
		$this->logger->error(
			message: '[VectorEmbeddings] Failed to clear embeddings',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);

		return self::failureReport(error: $error, prefix: 'Failed to clear embeddings: ');
	}//end clearFailed()

	/**
	 * Delete every stored vector and report how many went.
	 *
	 * @return array{success: true, deleted: int, message: string}
	 */
	private function deleteAllVectors(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('openregister_vectors');
		$deletedCount = $qb->executeStatement();

		$this->logger->info(
			message: '[VectorEmbeddings] All embeddings cleared',
			context: ['file' => __FILE__, 'line' => __LINE__, 'deleted_count' => $deletedCount]
		);

		return [
			'success' => true,
			'deleted' => $deletedCount,
			'message' => "Deleted {$deletedCount} vectors successfully",
		];
	}//end deleteAllVectors()

	// =============================================================================
	// CONFIGURATION HELPERS
	// =============================================================================

	/**
	 * Get embedding configuration from settings
	 *
	 * @param string|null $provider Override provider (null = use default from settings)
	 *
	 * @return array{provider: string, model: string, dimensions: int,
	 *               api_key: string|null, base_url: string|null} Configuration
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Provider-specific configuration mapping
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function getEmbeddingConfig(?string $provider = null): array {
		$llmSettings        = $this->settingsService->getLLMSettingsOnly();
		$configuredProvider = $provider ?? ($llmSettings['embeddingProvider'] ?? 'openai');
		$providerConfig     = self::providerSettings(llmSettings: $llmSettings, provider: $configuredProvider);
		$model = $this->embeddingModelFor(provider: $configuredProvider, providerConfig: $providerConfig);

		return [
			'provider' => $configuredProvider,
			'model' => $model,
			'dimensions' => $this->handlers->generator->getDefaultDimensions($model),
			'api_key' => $providerConfig['apiKey'] ?? null,
			'base_url' => $providerConfig['baseUrl'] ?? $providerConfig['url'] ?? null,
		];
	}//end getEmbeddingConfig()

	/**
	 * The settings block of one embedding provider, empty for an unknown provider.
	 *
	 * @param array<string, mixed> $llmSettings The LLM settings.
	 * @param string               $provider    The provider.
	 *
	 * @return array<string, mixed> The provider's settings.
	 */
	private static function providerSettings(array $llmSettings, string $provider): array {
		return match ($provider) {
			'fireworks' => $llmSettings['fireworksConfig'] ?? [],
			'ollama' => $llmSettings['ollamaConfig'] ?? [],
			'openai' => $llmSettings['openaiConfig'] ?? [],
			default => []
		};
	}//end providerSettings()

	/**
	 * The embedding model a provider's config names, or that provider's default.
	 *
	 * @param string               $provider       The provider.
	 * @param array<string, mixed> $providerConfig The provider's settings.
	 *
	 * @return string The model.
	 */
	private function embeddingModelFor(string $provider, array $providerConfig): string {
		return match ($provider) {
			'fireworks' => $providerConfig['embeddingModel'] ?? 'thenlper/gte-base',
			'ollama' => $providerConfig['model'] ?? 'nomic-embed-text',
			'openai' => $providerConfig['model'] ?? 'text-embedding-ada-002',
			default => 'text-embedding-ada-002'
		};
	}//end embeddingModelFor()
}//end class

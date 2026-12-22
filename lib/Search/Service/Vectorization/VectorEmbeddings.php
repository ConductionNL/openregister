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
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Kernel\Contracts\EmbeddingGeneratorInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingAdministrationInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\VectorSearchInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorEmbeddingHandlers;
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
		return $this->runs()->embed(text: $text, config: $config);
	}//end generateEmbeddingWithCustomConfig()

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
		return $this->runs()->probe(probe: $probe);
	}//end testEmbedding()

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
		$config = $this->getEmbeddingConfig(provider: $provider);
		
		return $this->runs()->batch(texts: $texts, config: $config);
	}//end generateBatchEmbeddings()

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
		return $this->runs()->semantic(request: $request, embedding: $embedding);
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
		return $this->runs()->hybrid(request: $request, embedding: $this->generateEmbedding(text: $request->query)['embedding']);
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
			return (new VectorModelMismatch(db: $this->db, settingsService: $this->settingsService))->report();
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
			if ((new VectorModelMismatch(db: $this->db, settingsService: $this->settingsService))->countVectors() === 0) {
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

		return [
			'success' => false,
			'error' => $error->getMessage(),
			'message' => 'Failed to clear embeddings: ' . $error->getMessage(),
		];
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
	 * The embedding runs over this facade's handlers and logger.
	 *
	 * @return VectorEmbeddingRuns The runs.
	 */
	private function runs(): VectorEmbeddingRuns {
		return new VectorEmbeddingRuns(handlers: $this->handlers, logger: $this->logger);
	}//end runs()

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

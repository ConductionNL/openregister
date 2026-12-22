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

use Exception;
use LLPhant\Embeddings\EmbeddingGenerator\EmbeddingGeneratorInterface as LlphantEmbeddingGenerator;
use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingProbe;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorEmbeddingHandlers;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use Psr\Log\LoggerInterface;

/**
 * VectorEmbeddingRuns
 *
 * The custom-config, probe and batch embedding runs behind VectorEmbeddings.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
 */
class VectorEmbeddingRuns {
	/**
	 * Constructor
	 *
	 * @param VectorEmbeddingHandlers $handlers The generation handlers
	 * @param LoggerInterface         $logger   PSR-3 logger
	 */
	public function __construct(
		private readonly VectorEmbeddingHandlers $handlers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Generate one embedding with a custom configuration.
	 *
	 * @param string               $text   Text to embed
	 * @param array<string, mixed> $config Custom configuration array
	 *
	 * @return float[] Embedding vector
	 *
	 * @throws Exception If embedding generation fails
	 */
	public function embed(string $text, array $config): array {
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
	}//end embed()

	/**
	 * Semantic similarity search over a query embedding.
	 *
	 * @param SemanticSearchRequest $request   The request
	 * @param array<float>          $embedding The query embedding
	 *
	 * @return array<int, array<string, mixed>> Search results
	 */
	public function semantic(SemanticSearchRequest $request, array $embedding): array {
		return $this->handlers->search->semanticSearch(query: new VectorQuery(embedding: $embedding, limit: $request->limit, filters: $request->filters));
	}//end semantic()

	/**
	 * Hybrid search fusing the request's keyword results with a vector search.
	 *
	 * @param HybridSearchRequest $request   The request
	 * @param array<float>        $embedding The query embedding
	 *
	 * @return array Hybrid search results
	 */
	public function hybrid(HybridSearchRequest $request, array $embedding): array {
		$vectorQuery = new VectorQuery(embedding: $embedding, limit: $request->limit, filters: $request->filters());
		$keyword     = new KeywordFusion(results: $request->keywordResults, weights: $request->weights);
		return $this->handlers->search->hybridSearch(query: $vectorQuery, keyword: $keyword);
	}//end hybrid()

	/**
	 * Generate embeddings for several texts; a failing text carries its error instead.
	 *
	 * @param array<string>        $texts  The texts
	 * @param array<string, mixed> $config The embedding config
	 *
	 * @return array<int, array{embedding: array<float>|null, model: string, dimensions: int, error?: string}> The entries
	 *
	 * @throws Exception If no generator can be built
	 */
	public function batch(array $texts, array $config): array {
		$this->logBatchStart(count: count($texts), config: $config);

		$generator = $this->batchGenerator(config: $config, count: count($texts));
		$results   = $this->embedAll(generator: $generator, texts: $texts, model: $config['model']);

		$this->logBatchCompleted(total: count($texts), results: $results);

		return $results;
	}//end batch()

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
	 * Generate one embedding for a probe's text with its provider and config, and report the outcome.
	 *
	 * @param EmbeddingProbe $probe The provider, the config and the test text.
	 *
	 * @return array{success: bool, message: string, data?: array, error?: string}
	 */
	public function probe(EmbeddingProbe $probe): array {
		$this->logProbeStart(probe: $probe);

		try {
			$embedding = $this->embed(text: $probe->testText, config: $probe->customConfig());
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

		return $this->probeSuccessReport(probe: $probe, embedding: $embedding);
	}//end probeSucceeded()

	/**
	 * The report of a probe that produced an embedding: its length and first five values.
	 *
	 * @param EmbeddingProbe $probe     The probe.
	 * @param array          $embedding The embedding it produced.
	 *
	 * @return array{success: true, message: string, data: array}
	 */
	private function probeSuccessReport(EmbeddingProbe $probe, array $embedding): array {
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

		return $this->failureReport(error: $error, prefix: 'Failed to generate embedding: ');
	}//end probeFailed()

	/**
	 * The report of a failed operation: the error and a message naming it.
	 *
	 * @param Exception $error  Why it failed.
	 * @param string    $prefix The message before the error text.
	 *
	 * @return array{success: false, error: string, message: string}
	 */
	private function failureReport(Exception $error, string $prefix): array {
		return [
			'success' => false,
			'error' => $error->getMessage(),
			'message' => $prefix . $error->getMessage(),
		];
	}//end failureReport()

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
}//end class

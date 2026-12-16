<?php

/**
 * One batch of unvectorized chunks embedded and stored by ChunkVectorizationJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\BackgroundJob;

use DateTime;
use Exception;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\VectorIndexInterface;
use OCA\OpenRegister\Kernel\Contracts\EmbeddingGeneratorInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Embeds one batch of unvectorized chunks, stores their vectors and marks them vectorized
 *
 * A single chunk's embedding or storage failure is logged and skipped; the
 * rest of the batch continues, and the failed chunk stays `vectorized = false`
 * for retry on the next scheduled run.
 */
final class ChunkVectorizationBatch {
	/**
	 * Maximum chunks to embed per run (bounded provider calls)
	 */
	private const BATCH_SIZE = 50;

	/**
	 * Chunk mapper
	 *
	 * @var ChunkStoreInterface
	 */
	private readonly ChunkStoreInterface $chunkMapper;

	/**
	 * Embedding coordinator
	 *
	 * @var EmbeddingGeneratorInterface
	 */
	private readonly EmbeddingGeneratorInterface $embeddings;

	/**
	 * Builds and stores the vector row of a chunk
	 *
	 * @var VectorIndexInterface
	 */
	private readonly VectorIndexInterface $index;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Chunk count per source (`<type>_<id>`), looked up once per batch
	 *
	 * @var array<string, int>
	 */
	private array $totalChunks = [];

	/**
	 * Constructor
	 *
	 * @param ContainerInterface $container App container the collaborators are resolved from
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#5.2
	 */
	public function __construct(ContainerInterface $container) {
		$this->chunkMapper    = $container->get(ChunkStoreInterface::class);
		$this->embeddings     = $container->get(EmbeddingGeneratorInterface::class);
		$this->index          = $container->get(VectorIndexInterface::class);
		$this->logger         = $container->get(LoggerInterface::class);
	}//end __construct()

	/**
	 * Vectorize a batch of unvectorized chunks.
	 *
	 * @return array{0: int, 1: int} [vectorized count, failed count]
	 *
	 * @throws Exception When the batch-embedding call itself fails (e.g. no provider configured)
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#5.2
	 */
	public function vectorize(): array {
		$chunks = $this->chunkMapper->findUnvectorized(limit: self::BATCH_SIZE);

		if ($chunks === []) {
			return [0, 0];
		}

		// The batch-embedding call tolerates per-text failures (null embedding
		// entries) but throws when the provider itself is unavailable.
		$vectorized = $this->vectorizeAll(chunks: $chunks, embeddingResults: $this->embedBatch(chunks: $chunks));

		return [$vectorized, count($chunks) - $vectorized];
	}//end vectorize()

	/**
	 * Store each chunk's embedding, counting the chunks that were vectorized.
	 *
	 * @param Chunk[]                  $chunks           The chunks
	 * @param array<int|string, mixed> $embeddingResults The batch-embedding result, keyed as the chunks
	 *
	 * @return int How many chunks were vectorized
	 */
	private function vectorizeAll(array $chunks, array $embeddingResults): int {
		$vectorized = 0;
		foreach ($chunks as $index => $chunk) {
			if ($this->vectorizeChunk(chunk: $chunk, embeddingData: $embeddingResults[$index] ?? null) === true) {
				$vectorized++;
			}
		}

		return $vectorized;
	}//end vectorizeAll()

	/**
	 * Store one chunk's embedding and mark the chunk vectorized.
	 *
	 * @param Chunk                     $chunk         The chunk
	 * @param array<string, mixed>|null $embeddingData Its entry from the batch-embedding result
	 *
	 * @return bool Whether the chunk was vectorized
	 */
	private function vectorizeChunk(Chunk $chunk, ?array $embeddingData): bool {
		if ($this->hasEmbedding(chunk: $chunk, embeddingData: $embeddingData) === false) {
			return false;
		}

		try {
			$this->storeVector(chunk: $chunk, embeddingData: $embeddingData);
			$this->markVectorized(chunk: $chunk);
			return true;
		} catch (Exception $e) {
			$this->warnStoreFailed(chunk: $chunk, error: $e);
			return false;
		}
	}//end vectorizeChunk()

	/**
	 * Log a chunk whose vector could not be stored; it is retried next run.
	 *
	 * @param Chunk     $chunk The chunk
	 * @param Exception $error Why storing failed
	 *
	 * @return void
	 */
	private function warnStoreFailed(Chunk $chunk, Exception $error): void {
		$this->logger->warning(
			message: '[ChunkVectorizationJob] Failed to store vector for chunk, will retry next run',
			context: self::retryContext(chunk: $chunk, error: $error->getMessage())
		);
	}//end warnStoreFailed()

	/**
	 * Whether the batch returned an embedding for the chunk; a missing one is logged for retry.
	 *
	 * @param Chunk                     $chunk         The chunk
	 * @param array<string, mixed>|null $embeddingData Its entry from the batch-embedding result
	 *
	 * @return bool Whether an embedding is present
	 *
	 * @psalm-assert-if-true array<string, mixed> $embeddingData
	 * @phpstan-assert-if-true array<string, mixed> $embeddingData
	 */
	private function hasEmbedding(Chunk $chunk, ?array $embeddingData): bool {
		if ($embeddingData !== null && ($embeddingData['embedding'] ?? null) !== null) {
			return true;
		}

		$this->logger->warning(
			message: '[ChunkVectorizationJob] Embedding failed for chunk, will retry next run',
			context: self::retryContext(chunk: $chunk, error: $embeddingData['error'] ?? 'No embedding returned')
		);
		return false;
	}//end hasEmbedding()

	/**
	 * Embed the text of every chunk in one batch call.
	 *
	 * @param Chunk[] $chunks The chunks, keyed as the result is
	 *
	 * @return array<int|string, mixed> The batch-embedding result, one entry per chunk
	 *
	 * @throws Exception When the batch-embedding call itself fails
	 */
	private function embedBatch(array $chunks): array {
		$texts = array_map(
			static fn (Chunk $chunk): string => (string)$chunk->getTextContent(),
			$chunks
		);

		return $this->embeddings->generateBatchEmbeddings($texts);
	}//end embedBatch()

	/**
	 * Mark a chunk vectorized and persist it.
	 *
	 * @param Chunk $chunk The chunk
	 *
	 * @return void
	 *
	 * @throws Exception When the chunk cannot be updated
	 */
	private function markVectorized(Chunk $chunk): void {
		$chunk->setVectorized(true);
		$chunk->setUpdatedAt(new DateTime());
		$this->chunkMapper->update($chunk);
	}//end markVectorized()

	/**
	 * The log context of a chunk that will be retried next run.
	 *
	 * @param Chunk  $chunk The chunk
	 * @param string $error Why it failed
	 *
	 * @return array<string, mixed> The log context
	 */
	private static function retryContext(Chunk $chunk, string $error): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'chunk_id' => $chunk->getId(),
			'error' => $error,
		];
	}//end retryContext()

	/**
	 * Store the vector of one chunk.
	 *
	 * @param Chunk                $chunk         The chunk
	 * @param array<string, mixed> $embeddingData Its embedding, model and dimensions
	 *
	 * @return void
	 *
	 * @throws Exception When the vector cannot be stored
	 */
	private function storeVector(Chunk $chunk, array $embeddingData): void {
		$this->index->storeChunk(
			chunk: new ChunkAsVectorSource(chunk: $chunk, totalChunks: $this->totalChunksOf(chunk: $chunk)),
			embedding: $embeddingData
		);
	}//end storeVector()

	/**
	 * Count the chunks of the chunk's source, once per source per batch.
	 *
	 * @param Chunk $chunk The chunk
	 *
	 * @return int
	 */
	private function totalChunksOf(Chunk $chunk): int {
		$sourceKey = $chunk->getSourceType() . '_' . $chunk->getSourceId();
		if (isset($this->totalChunks[$sourceKey]) === false) {
			$this->totalChunks[$sourceKey] = count(
				$this->chunkMapper->findBySource(
					sourceType: (string)$chunk->getSourceType(),
					sourceId: (int)$chunk->getSourceId()
				)
			);
		}

		return $this->totalChunks[$sourceKey];
	}//end totalChunksOf()
}//end class

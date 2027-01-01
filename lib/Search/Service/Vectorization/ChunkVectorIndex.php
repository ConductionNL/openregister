<?php
/**
 * ChunkVectorIndex: writes into the vector index for callers outside Search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization;

use OCA\OpenRegister\Kernel\Contracts\Search\VectorIndexInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactoryInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorSourceInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStorageHandlerInterface;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;

/**
 * One port over the three vector-index writes: a batch, one chunk, and the backfill.
 *
 * Each method delegates to the service the callers use today, in the same order
 * and with the same failures: the batch to VectorizationService, the chunk to
 * ChunkVectorFactory then VectorStorageHandler, the backfill to VectorStorageHandler.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class ChunkVectorIndex implements VectorIndexInterface {

	/**
	 * Wire the vectorization services.
	 *
	 * @param VectorizationServiceInterface $vectorization Vectorizes a batch per entity type.
	 * @param ChunkVectorFactoryInterface   $vectors       Builds the stored vector of a chunk.
	 * @param VectorStorageHandlerInterface $storage       Stores vectors and backfills the native column.
	 */
	public function __construct(
		private readonly VectorizationServiceInterface $vectorization,
		private readonly ChunkVectorFactoryInterface $vectors,
		private readonly VectorStorageHandlerInterface $storage,
	) {
	}//end __construct()

	/**
	 * Vectorize a batch of one entity type.
	 *
	 * @param string               $entityType The entity type ('object' or 'file').
	 * @param array<string, mixed> $options    The batch options.
	 *
	 * @return array<string, mixed> The batch outcome.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function vectorizeBatch(string $entityType, array $options = []): array {
		return $this->vectorization->vectorizeBatch(entityType: $entityType, options: $options);
	}//end vectorizeBatch()

	/**
	 * Store the vector of one chunk.
	 *
	 * @param ChunkVectorSourceInterface $chunk     The chunk, as a vector source.
	 * @param array<string, mixed>       $embedding Its embedding, model and dimensions.
	 *
	 * @return int The stored vector id.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function storeChunk(ChunkVectorSourceInterface $chunk, array $embedding): int {
		return $this->storage->storeVector(vector: $this->vectors->forChunk(source: $chunk, embeddingData: $embedding));
	}//end storeChunk()

	/**
	 * Copy stored embeddings into the native vector column, one batch after a cursor.
	 *
	 * @param int $batchSize The batch size.
	 * @param int $afterId   The last id of the previous batch; 0 to start.
	 *
	 * @return array{converted: int, failed: int, last_id: int, remaining: int} The batch outcome.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function backfill(int $batchSize, int $afterId): array {
		return $this->storage->backfillEmbeddingVectors(batchSize: $batchSize, afterId: $afterId);
	}//end backfill()
}//end class

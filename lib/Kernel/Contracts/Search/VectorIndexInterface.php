<?php

/**
 * VectorIndexInterface: write into the vector index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorSourceInterface;

/**
 * Vectorize a batch, store the vector of one chunk, and backfill the native vector column.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
interface VectorIndexInterface {

	/**
	 * Vectorize a batch of one entity type.
	 *
	 * @param string               $entityType The entity type ('object' or 'file').
	 * @param array<string, mixed> $options    The batch options (mode, max, file types, ...).
	 *
	 * @return array<string, mixed> The batch outcome.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function vectorizeBatch(string $entityType, array $options = []): array;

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
	public function storeChunk(ChunkVectorSourceInterface $chunk, array $embedding): int;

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
	public function backfill(int $batchSize, int $afterId): array;
}//end interface

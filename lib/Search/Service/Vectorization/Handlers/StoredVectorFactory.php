<?php

/**
 * Builds the vector row to store for one vectorized item.
 *
 * One embedding together with what it embeds, as one row of the vector table.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

/**
 * Puts a strategy's vector metadata and an embedding result together as a StoredVector.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class StoredVectorFactory {

	/**
	 * The vector to store for one item: its subject and chunk position from the strategy's metadata, its payload from the embedding.
	 *
	 * A metadata array that names no chunk is a single whole chunk.
	 *
	 * @param array $metadata      The strategy's vector metadata for the item
	 * @param array $embeddingData Embedding result
	 *
	 * @return StoredVector
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function make(array $metadata, array $embeddingData): StoredVector {
		return new StoredVector(
			subject: new VectorSubject(entityType: $metadata['entity_type'], entityId: $metadata['entity_id']),
			payload: self::payloadOf(embeddingData: $embeddingData),
			position: self::positionOf(metadata: $metadata),
			metadata: $metadata['additional_metadata'] ?? []
		);
	}//end make()

	/**
	 * The embedding, its model and its dimensions.
	 *
	 * @param array<string, mixed> $embeddingData The embedding data.
	 *
	 * @return VectorPayload
	 */
	private static function payloadOf(array $embeddingData): VectorPayload {
		return new VectorPayload(
			embedding: $embeddingData['embedding'],
			model: $embeddingData['model'],
			dimensions: $embeddingData['dimensions']
		);
	}//end payloadOf()

	/**
	 * Where the chunk sits in its entity: the first of one, without text, unless the metadata says otherwise.
	 *
	 * @param array<string, mixed> $metadata The vector metadata.
	 *
	 * @return VectorChunkPosition
	 */
	private static function positionOf(array $metadata): VectorChunkPosition {
		return new VectorChunkPosition(
			chunkIndex: $metadata['chunk_index'] ?? 0,
			totalChunks: $metadata['total_chunks'] ?? 1,
			chunkText: $metadata['chunk_text'] ?? null
		);
	}//end positionOf()
}//end class

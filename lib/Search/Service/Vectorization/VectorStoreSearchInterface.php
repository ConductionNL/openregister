<?php

/**
 * VectorStoreSearchInterface: Stores vectors and searches them, and reports on and clears the vector store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;

/**
 * Stores vectors and searches them, and reports on and clears the vector store.
 *
 * One role of VectorEmbeddingsInterface: a caller that needs only this role types against it.
 */
interface VectorStoreSearchInterface {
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
	public function storeVector(StoredVector $vector): int;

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
	public function semanticSearch(SemanticSearchRequest $request): array;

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
	public function hybridSearch(HybridSearchRequest $request): array;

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
	public function getVectorStats(): array;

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
	public function checkEmbeddingModelMismatch(): array;

	/**
	 * Clear all embeddings from the database
	 *
	 * @return (bool|int|string)[]
	 *
	 * @psalm-return array{success: bool, error?: string, message: string, deleted?: int}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function clearAllEmbeddings(): array;
}//end interface

<?php

/**
 * VectorizationRunInterface: generating embeddings and vectorizing entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service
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

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\VectorizationStrategyInterface;

/**
 * Generate one embedding, register a vectorization strategy and vectorize a batch of entities.
 */
interface VectorizationRunInterface {

	/**
	 * Generate an embedding for a text
	 *
	 * @param string      $text     Text to embed
	 * @param string|null $provider Embedding provider (null = use default from settings)
	 *
	 * @return array Embedding data: `embedding` (float[]), `model` and `dimensions`.
	 *
	 * @throws \Exception If embedding generation fails
	 *
	 * @psalm-return array{embedding: array<float>, model: string, dimensions: int<0, max>}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function generateEmbedding(string $text, ?string $provider = null): array;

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
	public function registerStrategy(string $entityType, VectorizationStrategyInterface $strategy): void;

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
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex batch processing with error handling
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple processing paths with exceptions
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Comprehensive batch processing with progress tracking
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function vectorizeBatch(string $entityType, array $options = []): array;
}//end interface

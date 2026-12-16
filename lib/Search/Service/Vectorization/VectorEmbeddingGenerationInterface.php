<?php

/**
 * VectorEmbeddingGenerationInterface: Generates and tests embeddings for text, one at a time or in a batch.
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

use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingProbe;

/**
 * Generates and tests embeddings for text, one at a time or in a batch.
 *
 * One role of VectorEmbeddingsInterface: a caller that needs only this role types against it.
 */
interface VectorEmbeddingGenerationInterface {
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
	public function generateEmbedding(string $text, ?string $provider = null): array;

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
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Complex config validation logic
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function generateEmbeddingWithCustomConfig(string $text, array $config): array;

	/**
	 * Test embedding generation with custom configuration
	 *
	 * @param EmbeddingProbe $probe The provider ('openai', 'fireworks', 'ollama'), its configuration and the text to embed.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function testEmbedding(EmbeddingProbe $probe): array;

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
	public function generateBatchEmbeddings(array $texts, ?string $provider = null): array;
}//end interface

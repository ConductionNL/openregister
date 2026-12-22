<?php

/**
 * Vector Cosine Ranking
 *
 * The PHP fallback of the vector search: candidate rows scored by cosine similarity against the query embedding, best first.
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
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec;
use Psr\Log\LoggerInterface;

/**
 * Scores stored vector rows with a PHP cosine loop, for MariaDB/SQLite and for PostgreSQL without a usable ANN sidecar.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
final class VectorCosineRanking {
	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger PSR-3 logger
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Score stored vector rows against the query, most similar first.
	 *
	 * @param array                            $queryEmbedding Query embedding vector.
	 * @param array<int, array<string, mixed>> $vectors        Stored vector rows.
	 *
	 * @return array<int, array<string, mixed>> One result per usable row.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function rankVectors(array $queryEmbedding, array $vectors): array {
		$results = [];
		foreach ($vectors as $vector) {
			$result = $this->scoreVectorRow(queryEmbedding: $queryEmbedding, vector: $vector);
			if ($result !== null) {
				$results[] = $result;
			}
		}

		usort($results, fn ($a, $b) => $b['similarity'] <=> $a['similarity']);

		return $results;
	}//end rankVectors()

	/**
	 * Score one stored vector row against the query.
	 *
	 * @param array                $queryEmbedding Query embedding vector.
	 * @param array<string, mixed> $vector         Stored vector row.
	 *
	 * @return array<string, mixed>|null The result, or null when the row holds no usable embedding.
	 */
	private function scoreVectorRow(array $queryEmbedding, array $vector): ?array {
		try {
			$similarity = $this->similarityTo(queryEmbedding: $queryEmbedding, vector: $vector);
			if ($similarity === null) {
				return null;
			}

			return $this->vectorResult(vector: $vector, similarity: $similarity);
		} catch (Exception $e) {
			$this->logUnusableVector(vector: $vector, error: $e);
			return null;
		}//end try
	}//end scoreVectorRow()

	/**
	 * The cosine similarity of a stored vector row to the query.
	 *
	 * @param array                $queryEmbedding Query embedding vector.
	 * @param array<string, mixed> $vector         Stored vector row.
	 *
	 * @return float|null The similarity, or null when the row holds no usable embedding.
	 *
	 * @throws InvalidArgumentException When the dimensions differ.
	 */
	private function similarityTo(array $queryEmbedding, array $vector): ?float {
		$storedEmbedding = $this->storedEmbedding(vector: $vector);
		if ($storedEmbedding === null) {
			return null;
		}

		return $this->cosineSimilarity(vector1: $queryEmbedding, vector2: $storedEmbedding);
	}//end similarityTo()

	/**
	 * The search result for one scored vector row.
	 *
	 * @param array<string, mixed> $vector     Stored vector row.
	 * @param float                $similarity Its cosine similarity to the query.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function vectorResult(array $vector, float $similarity): array {
		return [
			'vector_id' => $vector['id'],
			'entity_type' => $vector['entity_type'],
			'entity_id' => $vector['entity_id'],
			'similarity' => $similarity,
			'chunk_index' => $vector['chunk_index'],
			'total_chunks' => $vector['total_chunks'],
			'chunk_text' => $vector['chunk_text'],
			'metadata' => $this->decodedMetadata(vector: $vector),
			'model' => $vector['embedding_model'],
			'dimensions' => $vector['embedding_dimensions'],
		];
	}//end vectorResult()

	/**
	 * A vector row's metadata, decoded; empty when it has none.
	 *
	 * @param array<string, mixed> $vector Stored vector row.
	 *
	 * @return mixed The decoded metadata.
	 */
	private function decodedMetadata(array $vector): mixed {
		$metadata = [];
		if (empty($vector['metadata']) === false) {
			$metadata = json_decode($vector['metadata'], true) ?? [];
		}

		return $metadata;
	}//end decodedMetadata()

	/**
	 * Log a vector row that could not be scored.
	 *
	 * @param array<string, mixed> $vector Stored vector row.
	 * @param Exception            $error  Why scoring failed.
	 *
	 * @return void
	 */
	private function logUnusableVector(array $vector, Exception $error): void {
		$this->logger->warning(
			message: '[VectorSearchHandler] Failed to process vector',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'vector_id' => $vector['id'],
				'error' => $error->getMessage(),
			]
		);
	}//end logUnusableVector()

	/**
	 * The embedding stored in a vector row, or null when it holds none.
	 *
	 * The column holds a JSON array; rows from before #14265 a PHP-serialized
	 * one, still read (without classes, SEC-SVC-9) by EmbeddingCodec.
	 *
	 * @param array<string, mixed> $vector Stored vector row.
	 *
	 * @return array|null The embedding, or null.
	 */
	private function storedEmbedding(array $vector): ?array {
		return EmbeddingCodec::decode(stored: $vector['embedding']);
	}//end storedEmbedding()

	/**
	 * Calculate cosine similarity between two vectors
	 *
	 * @param array<float> $vector1 First vector
	 * @param array<float> $vector2 Second vector
	 *
	 * @return float Similarity score (0-1, where 1 is identical)
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function cosineSimilarity(array $vector1, array $vector2): float {
		if (count($vector1) !== count($vector2)) {
			throw new InvalidArgumentException('Vectors must have same dimensions');
		}

		[$dotProduct, $magnitude1, $magnitude2] = $this->dotAndMagnitudes(vector1: $vector1, vector2: $vector2);

		if ($magnitude1 === 0.0 || $magnitude2 === 0.0) {
			return 0.0;
		}

		return $dotProduct / ($magnitude1 * $magnitude2);
	}//end cosineSimilarity()

	/**
	 * The dot product of two equal-length vectors and the magnitude of each.
	 *
	 * @param array<float> $vector1 First vector
	 * @param array<float> $vector2 Second vector
	 *
	 * @return array{0: float, 1: float, 2: float} The dot product, the first magnitude and the second.
	 */
	private function dotAndMagnitudes(array $vector1, array $vector2): array {
		$dotProduct = 0.0;
		$magnitude1 = 0.0;
		$magnitude2 = 0.0;
		$vectorLength = count($vector1);

		for ($i = 0; $i < $vectorLength; $i++) {
			$dotProduct += $vector1[$i] * $vector2[$i];
			$magnitude1 += $vector1[$i] ** 2;
			$magnitude2 += $vector2[$i] ** 2;
		}

		return [$dotProduct, sqrt($magnitude1), sqrt($magnitude2)];
	}//end dotAndMagnitudes()
}//end class

<?php

/**
 * Vector Similarity
 *
 * Cosine similarity of two embeddings, and the decoding of a stored one.
 * Split out of VectorSearchHandler so that handler stays under the coupling limit.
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
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec;

/**
 * Stateless vector math for the PHP fallback search path.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class VectorSimilarity {

	/**
	 * The embedding a stored vector column holds, or null when it holds none.
	 *
	 * @param mixed $stored The stored column value (JSON, or legacy PHP-serialized).
	 *
	 * @return array|null The embedding, or null.
	 */
	public function decode(mixed $stored): ?array {
		return EmbeddingCodec::decode(stored: $stored);
	}//end decode()

	/**
	 * Calculate cosine similarity between two vectors
	 *
	 * @param array<float> $vector1 First vector
	 * @param array<float> $vector2 Second vector
	 *
	 * @return float Similarity score (0-1, where 1 is identical)
	 *
	 * @throws InvalidArgumentException When the dimensions differ.
	 */
	public function cosine(array $vector1, array $vector2): float {
		if (count($vector1) !== count($vector2)) {
			throw new InvalidArgumentException('Vectors must have same dimensions');
		}

		[$dotProduct, $magnitude1, $magnitude2] = $this->dotAndMagnitudes(vector1: $vector1, vector2: $vector2);

		if ($magnitude1 === 0.0 || $magnitude2 === 0.0) {
			return 0.0;
		}

		return $dotProduct / ($magnitude1 * $magnitude2);
	}//end cosine()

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

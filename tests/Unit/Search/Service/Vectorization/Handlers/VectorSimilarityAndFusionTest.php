<?php

/**
 * Tests for VectorSimilarity and HybridVectorFusion.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\HybridVectorFusion;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSearchHandler;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSimilarity;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class VectorSimilarityAndFusionTest extends TestCase {

	public function testCosineOfIdenticalOrthogonalAndZeroVectors(): void {
		$math = new VectorSimilarity();
		$this->assertEqualsWithDelta(1.0, $math->cosine(vector1: [2.0, 2.0], vector2: [1.0, 1.0]), 1e-9);
		$this->assertEqualsWithDelta(0.0, $math->cosine(vector1: [1.0, 0.0], vector2: [0.0, 1.0]), 1e-9);
		$this->assertSame(0.0, $math->cosine(vector1: [0.0, 0.0], vector2: [1.0, 1.0]));
	}

	public function testCosineRefusesDifferentDimensions(): void {
		$this->expectException(InvalidArgumentException::class);
		(new VectorSimilarity())->cosine(vector1: [1.0], vector2: [1.0, 0.0]);
	}

	public function testDecodeReadsAJsonEmbedding(): void {
		$this->assertSame([0.5, 0.25], (new VectorSimilarity())->decode(stored: '[0.5,0.25]'));
	}

	public function testKeywordOnlyFusionSkipsTheVectorSideAndNormalisesWeights(): void {
		$vectors = $this->createMock(VectorSearchHandler::class);
		$vectors->expects($this->never())->method('semanticSearch');
		$fusion  = new HybridVectorFusion(vectors: $vectors, logger: $this->createMock(LoggerInterface::class));

		$result = $fusion->search(
			query: new VectorQuery(embedding: [1.0], limit: 5, filters: []),
			keyword: new KeywordFusion(results: [], weights: ['keyword' => 2.0, 'vector' => 0.0])
		);

		$this->assertSame([], $result['results']);
		$this->assertSame(0, $result['total']);
		$this->assertSame(['keyword' => 1.0, 'vector' => 0.0], $result['weights']);
	}

	public function testAFailingVectorSideLeavesTheKeywordResults(): void {
		$vectors = $this->createMock(VectorSearchHandler::class);
		$vectors->method('semanticSearch')->willThrowException(new Exception('down'));
		$fusion  = new HybridVectorFusion(vectors: $vectors, logger: $this->createMock(LoggerInterface::class));

		$result = $fusion->search(
			query: new VectorQuery(embedding: [1.0], limit: 5, filters: []),
			keyword: new KeywordFusion(results: [], weights: [])
		);

		$this->assertSame(0, $result['total']);
		$this->assertSame(['keyword' => 0.5, 'vector' => 0.5], $result['weights']);
	}
}

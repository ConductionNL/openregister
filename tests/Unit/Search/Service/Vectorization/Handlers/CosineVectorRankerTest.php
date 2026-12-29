<?php

/**
 * CosineVectorRanker on its own: ranking order, skipped rows and the cosine value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\CosineVectorRanker;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\CosineVectorRanker::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec::class)]
class CosineVectorRankerTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private CosineVectorRanker $ranker;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->ranker = new CosineVectorRanker($this->logger);
	}//end setUp()

	/**
	 * A stored vector row.
	 *
	 * @param int        $id        The row id.
	 * @param mixed      $embedding The stored embedding column.
	 * @param string|null $metadata The stored metadata column.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(int $id, mixed $embedding, ?string $metadata = null): array {
		return [
			'id' => $id,
			'entity_type' => 'object',
			'entity_id' => 'e' . $id,
			'chunk_index' => 0,
			'total_chunks' => 1,
			'chunk_text' => 'text ' . $id,
			'metadata' => $metadata,
			'embedding_model' => 'm',
			'embedding_dimensions' => 2,
			'embedding' => $embedding,
		];
	}//end row()

	public function testRowsAreRankedMostSimilarFirst(): void {
		$results = $this->ranker->rank(
			[1.0, 0.0],
			[self::row(1, '[0.0,1.0]'), self::row(2, '[1.0,0.0]', '{"k":"v"}'), self::row(3, '[1.0,1.0]')]
		);

		$this->assertSame(['e2', 'e3', 'e1'], array_column($results, 'entity_id'));
		$this->assertSame(1.0, $results[0]['similarity']);
		$this->assertEqualsWithDelta(0.7071, $results[1]['similarity'], 0.0001);
		$this->assertSame(['k' => 'v'], $results[0]['metadata']);
		$this->assertSame([], $results[1]['metadata']);
		$this->assertSame(2, $results[0]['vector_id']);
		$this->assertSame('m', $results[0]['model']);
		$this->assertSame(2, $results[0]['dimensions']);
	}//end testRowsAreRankedMostSimilarFirst()

	public function testARowWithoutAnEmbeddingIsSkippedSilently(): void {
		$this->logger->expects($this->never())->method('warning');

		$results = $this->ranker->rank([1.0, 0.0], [self::row(1, null), self::row(2, '[1.0,0.0]')]);

		$this->assertSame(['e2'], array_column($results, 'entity_id'));
	}//end testARowWithoutAnEmbeddingIsSkippedSilently()

	public function testARowOfAnotherDimensionIsSkippedAndLogged(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'[VectorSearchHandler] Failed to process vector',
			$this->callback(
				static fn (array $context): bool => $context['vector_id'] === 1
					&& $context['error'] === 'Vectors must have same dimensions'
			)
		);

		$results = $this->ranker->rank([1.0, 0.0], [self::row(1, '[1.0,0.0,0.0]'), self::row(2, '[0.0,1.0]')]);

		$this->assertSame(['e2'], array_column($results, 'entity_id'));
		$this->assertSame(0.0, $results[0]['similarity']);
	}//end testARowOfAnotherDimensionIsSkippedAndLogged()

	public function testCosineSimilarityValues(): void {
		$this->assertEqualsWithDelta(1.0, $this->ranker->cosineSimilarity([2.0, 2.0], [1.0, 1.0]), 1e-12);
		$this->assertSame(-1.0, $this->ranker->cosineSimilarity([1.0, 0.0], [-1.0, 0.0]));
		$this->assertSame(0.0, $this->ranker->cosineSimilarity([0.0, 0.0], [1.0, 1.0]));
	}//end testCosineSimilarityValues()

	public function testCosineSimilarityRefusesDifferentDimensions(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->ranker->cosineSimilarity([1.0], [1.0, 0.0]);
	}//end testCosineSimilarityRefusesDifferentDimensions()
}//end class

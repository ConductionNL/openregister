<?php

/**
 * ReciprocalRankFusion::fuseWeighted(): two plain result lists fused with their weights.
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

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\RankedResults;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ReciprocalRankFusion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\ReciprocalRankFusion::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\RankedResults::class)]
class ReciprocalRankFusionTest extends TestCase {

	/**
	 * A vector result row.
	 *
	 * @param string $id         The entity id.
	 * @param float  $similarity The cosine similarity.
	 *
	 * @return array<string, mixed>
	 */
	private static function vectorRow(string $id, float $similarity): array {
		return [
			'entity_type' => 'object',
			'entity_id' => $id,
			'chunk_index' => 0,
			'chunk_text' => 'text '.$id,
			'metadata' => [],
			'similarity' => $similarity,
		];
	}//end vectorRow()

	/**
	 * A keyword result row.
	 *
	 * @param string $id    The entity id.
	 * @param float  $score The keyword score.
	 *
	 * @return array<string, mixed>
	 */
	private static function keywordRow(string $id, float $score): array {
		return ['entity_type' => 'object', 'entity_id' => $id, 'score' => $score];
	}//end keywordRow()

	public function testFuseWeightedScoresEachSideByWeightOverRankPlusSixty(): void {
		$results = (new ReciprocalRankFusion())->fuseWeighted(
			sides: ['vector' => [self::vectorRow('a', 0.9), self::vectorRow('b', 0.8)], 'keyword' => [self::keywordRow('b', 3.0)]],
			weights: ['vector' => 0.75, 'keyword' => 0.25]
		);

		$this->assertCount(2, $results);
		// The b row is in both lists: 0.75 / 62 + 0.25 / 61, above a's 0.75 / 61.
		$this->assertSame('b', $results[0]['entity_id']);
		$this->assertEqualsWithDelta(0.75 / 62 + 0.25 / 61, $results[0]['combined_score'], 1e-12);
		$this->assertSame(2, $results[0]['vector_rank']);
		$this->assertSame(1, $results[0]['keyword_rank']);
		$this->assertTrue($results[0]['in_vector']);
		$this->assertTrue($results[0]['in_keyword']);
		$this->assertSame(3.0, $results[0]['keyword_score']);

		$this->assertSame('a', $results[1]['entity_id']);
		$this->assertEqualsWithDelta(0.75 / 61, $results[1]['combined_score'], 1e-12);
		$this->assertFalse($results[1]['in_keyword']);
		$this->assertNull($results[1]['keyword_rank']);
		$this->assertSame(0.9, $results[1]['vector_similarity']);
	}//end testFuseWeightedScoresEachSideByWeightOverRankPlusSixty()

	public function testFuseWeightedGivesTheSameResultAsFuseWithRankedResults(): void {
		$vector  = [self::vectorRow('a', 0.9), self::vectorRow('c', 0.4)];
		$keyword = [self::keywordRow('c', 5.0), self::keywordRow('d', 1.0)];
		$fusion  = new ReciprocalRankFusion();

		$this->assertSame(
			$fusion->fuse(
				vector: new RankedResults(results: $vector, weight: 0.4),
				keyword: new RankedResults(results: $keyword, weight: 0.6)
			),
			$fusion->fuseWeighted(sides: ['vector' => $vector, 'keyword' => $keyword], weights: ['vector' => 0.4, 'keyword' => 0.6])
		);
	}//end testFuseWeightedGivesTheSameResultAsFuseWithRankedResults()

	public function testFuseWeightedWithAnEmptyVectorSideKeepsTheKeywordOrder(): void {
		$results = (new ReciprocalRankFusion())->fuseWeighted(
			sides: ['vector' => [], 'keyword' => [self::keywordRow('x', 2.0), self::keywordRow('y', 1.0)]],
			weights: ['vector' => 0.0, 'keyword' => 1.0]
		);

		$this->assertSame(['x', 'y'], array_column($results, 'entity_id'));
		$this->assertSame(
			['vector_only' => 0, 'keyword_only' => 2, 'both' => 0],
			(new ReciprocalRankFusion())->sourceBreakdown(results: $results)
		);
	}//end testFuseWeightedWithAnEmptyVectorSideKeepsTheKeywordOrder()
}//end class

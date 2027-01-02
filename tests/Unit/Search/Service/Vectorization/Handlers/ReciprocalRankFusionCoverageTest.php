<?php

/**
 * ReciprocalRankFusion: fusing a vector and a keyword result list by rank.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\RankedResults;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ReciprocalRankFusion;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/vector-embeddings/spec.md#requirement-the-system-must-execute-vector-queries-via-semantic-knncosine-similarity-and-hybrid-reciprocal-rank-fusion-search
 */
class ReciprocalRankFusionCoverageTest extends TestCase {

	/**
	 * The fusion under test.
	 *
	 * @var ReciprocalRankFusion
	 */
	private ReciprocalRankFusion $fusion;

	protected function setUp(): void {
		$this->fusion = new ReciprocalRankFusion();
	}

	/**
	 * @param string $id         The entity id.
	 * @param float  $similarity The cosine similarity.
	 *
	 * @return array<string, mixed> A vector search hit.
	 */
	private static function vectorHit(string $id, float $similarity): array {
		return [
			'entity_type' => 'object',
			'entity_id' => $id,
			'chunk_index' => 2,
			'chunk_text' => 'text of '.$id,
			'metadata' => ['source' => 'vector'],
			'similarity' => $similarity,
		];
	}

	/**
	 * @param string $id    The entity id.
	 * @param float  $score The keyword score.
	 *
	 * @return array<string, mixed> A keyword search hit, with only the fields a keyword backend must give.
	 */
	private static function keywordHit(string $id, float $score): array {
		return ['entity_type' => 'object', 'entity_id' => $id, 'score' => $score];
	}

	/**
	 * @param array<int, array<string, mixed>> $results The fused results.
	 *
	 * @return array<string, array<string, mixed>> The results keyed by entity id.
	 */
	private static function byId(array $results): array {
		return array_column($results, null, 'entity_id');
	}

	public function testEachSideScoresItsWeightOverSixtyPlusTheRank(): void {
		$results = self::byId(
			$this->fusion->fuse(
				vector: new RankedResults(results: [self::vectorHit('a', 0.9), self::vectorHit('b', 0.8)], weight: 0.7),
				keyword: new RankedResults(results: [self::keywordHit('c', 12.0)], weight: 0.3)
			)
		);

		$this->assertEqualsWithDelta(0.7 / 61, $results['a']['combined_score'], 1e-12);
		$this->assertEqualsWithDelta(0.7 / 62, $results['b']['combined_score'], 1e-12);
		$this->assertEqualsWithDelta(0.3 / 61, $results['c']['combined_score'], 1e-12);
		$this->assertSame(1, $results['a']['vector_rank']);
		$this->assertSame(2, $results['b']['vector_rank']);
		$this->assertSame(1, $results['c']['keyword_rank']);
	}

	public function testAnEntityFoundByBothSidesAddsBothScoresIntoOneResult(): void {
		$results = $this->fusion->fuse(
			vector: new RankedResults(results: [self::vectorHit('x', 0.5), self::vectorHit('a', 0.4)], weight: 0.5),
			keyword: new RankedResults(results: [self::keywordHit('a', 7.5)], weight: 0.5)
		);

		$this->assertCount(2, $results);
		$a = self::byId($results)['a'];
		$this->assertEqualsWithDelta((0.5 / 62) + (0.5 / 61), $a['combined_score'], 1e-12);
		$this->assertTrue($a['in_vector']);
		$this->assertTrue($a['in_keyword']);
		$this->assertSame(2, $a['vector_rank']);
		$this->assertSame(1, $a['keyword_rank']);
		$this->assertSame(0.4, $a['vector_similarity']);
		$this->assertSame(7.5, $a['keyword_score']);
		$this->assertSame('text of a', $a['chunk_text'], 'An entity first seen by vector search keeps its chunk.');
	}

	public function testResultsAreOrderedByCombinedScoreHighestFirst(): void {
		$results = $this->fusion->fuse(
			vector: new RankedResults(results: [self::vectorHit('only-vector', 0.9), self::vectorHit('both', 0.8)], weight: 0.5),
			keyword: new RankedResults(results: [self::keywordHit('only-keyword', 3.0), self::keywordHit('both', 2.0)], weight: 0.4)
		);

		$this->assertSame(['both', 'only-vector', 'only-keyword'], array_column($results, 'entity_id'));
	}

	public function testTheSameIdUnderAnotherEntityTypeStaysASeparateResult(): void {
		$results = $this->fusion->fuse(
			vector: new RankedResults(results: [self::vectorHit('1', 0.9)], weight: 1.0),
			keyword: new RankedResults(results: [['entity_type' => 'file', 'entity_id' => '1', 'score' => 1.0]], weight: 1.0)
		);

		$this->assertCount(2, $results);
		$this->assertSame(['object', 'file'], array_column($results, 'entity_type'));
	}

	public function testAKeywordOnlyResultGetsDefaultsForTheFieldsKeywordSearchLacks(): void {
		$results = $this->fusion->fuse(
			vector: new RankedResults(results: [], weight: 0.5),
			keyword: new RankedResults(results: [['entity_type' => 'object', 'entity_id' => 'k']], weight: 0.5)
		);

		$this->assertSame(
			[
				'entity_type' => 'object',
				'entity_id' => 'k',
				'chunk_index' => 0,
				'chunk_text' => null,
				'metadata' => [],
				'vector_similarity' => null,
				'keyword_score' => null,
				'combined_score' => 0.5 / 61,
				'in_vector' => false,
				'in_keyword' => true,
				'vector_rank' => null,
				'keyword_rank' => 1,
			],
			$results[0]
		);
	}

	public function testAVectorOnlyResultHasNoKeywordRankOrScore(): void {
		$result = $this->fusion->fuse(
			vector: new RankedResults(results: [self::vectorHit('v', 0.66)], weight: 1.0),
			keyword: new RankedResults(results: [], weight: 1.0)
		)[0];

		$this->assertTrue($result['in_vector']);
		$this->assertFalse($result['in_keyword']);
		$this->assertNull($result['keyword_rank']);
		$this->assertNull($result['keyword_score']);
		$this->assertSame(0.66, $result['vector_similarity']);
		$this->assertSame(['source' => 'vector'], $result['metadata']);
		$this->assertSame(2, $result['chunk_index']);
	}

	public function testAZeroWeightSideRanksButAddsNothing(): void {
		$results = self::byId(
			$this->fusion->fuse(
				vector: new RankedResults(results: [self::vectorHit('v', 0.9)], weight: 0.0),
				keyword: new RankedResults(results: [self::keywordHit('k', 1.0)], weight: 1.0)
			)
		);

		$this->assertEqualsWithDelta(0.0, $results['v']['combined_score'], 1e-12);
		$this->assertSame(1, $results['v']['vector_rank']);
		$this->assertSame(['k', 'v'], array_keys($results));
	}

	public function testNoResultsOnEitherSideFuseToNothing(): void {
		$this->assertSame(
			[],
			$this->fusion->fuse(vector: new RankedResults(results: [], weight: 1.0), keyword: new RankedResults(results: [], weight: 1.0))
		);
	}

	public function testTheSourceBreakdownCountsEachSideAndBoth(): void {
		$fused = $this->fusion->fuse(
			vector: new RankedResults(results: [self::vectorHit('a', 0.9), self::vectorHit('b', 0.8), self::vectorHit('c', 0.7)], weight: 0.5),
			keyword: new RankedResults(results: [self::keywordHit('b', 2.0), self::keywordHit('d', 1.0)], weight: 0.5)
		);

		$this->assertSame(['vector_only' => 2, 'keyword_only' => 1, 'both' => 1], $this->fusion->sourceBreakdown(results: $fused));
	}

	public function testTheSourceBreakdownSkipsAResultFromNeitherSide(): void {
		$this->assertSame(
			['vector_only' => 0, 'keyword_only' => 0, 'both' => 0],
			$this->fusion->sourceBreakdown(results: [['in_vector' => false, 'in_keyword' => false]])
		);
	}
}

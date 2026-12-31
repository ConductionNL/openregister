<?php

/**
 * VectorSearchHandler pinned where the other tests stay loose: the pgvector
 * KNN statement and its results, a failing KNN query falling back, the
 * fallback fetch's bounds, and the exact fused output of a hybrid search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vectorization\Handlers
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

namespace OCA\OpenRegister\Tests\Unit\Service\Vectorization\Handlers;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorPlatform;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSearchHandler;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorKnnSearch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\CosineVectorRanker::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\KnnStatement::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\RankedResults::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec::class)]
class VectorSearchHandlerKnnAndFusionTest extends TestCase {

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	/** @var PgVectorPlatform&MockObject */
	private PgVectorPlatform $pgVector;

	/** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
	private array $logs = [];

	private VectorSearchHandler $handler;

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->pgVector = $this->createMock(PgVectorPlatform::class);
		$this->pgVector->method('formatVector')->willReturnCallback(
			static fn (array $embedding): string => '[' . implode(',', $embedding) . ']'
		);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning', 'error', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context=[]) use ($level): void {
					unset($context['file'], $context['line'], $context['search_time_ms']);
					$this->logs[] = [$level, (string) $message, $context];
				}
			);
		}

		$this->handler = new VectorSearchHandler($this->db, $this->pgVector, $logger);
	}//end setUp()

	/**
	 * A fallback fetch answering these rows, recording its bounds.
	 *
	 * @param list<array<string, mixed>> $rows  The rows.
	 * @param array<string, mixed>       $calls Filled with the bounds the fetch set.
	 *
	 * @return void
	 */
	private function fallbackAnswers(array $rows, array &$calls): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$result = $this->createMock(IResult::class);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnCallback(function (...$a) use ($qb, &$calls) { $calls['select'] = $a; return $qb; });
		$qb->method('from')->willReturnCallback(function (...$a) use ($qb, &$calls) { $calls['from'] = $a; return $qb; });
		$qb->method('andWhere')->willReturnCallback(function (...$a) use ($qb, &$calls) { $calls['where'][] = $a; return $qb; });
		$qb->method('setMaxResults')->willReturnCallback(function (...$a) use ($qb, &$calls) { $calls['max'] = $a; return $qb; });
		$qb->method('orderBy')->willReturnCallback(function (...$a) use ($qb, &$calls) { $calls['order'] = $a; return $qb; });
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturnCallback(static fn ($c, $p) => $c . ' = ' . $p);
		$expr->method('in')->willReturnCallback(static fn ($c, $p) => $c . ' IN ' . $p);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($v) => ':' . json_encode($v));
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn($rows);
	}//end fallbackAnswers()

	/**
	 * A stored vector row.
	 *
	 * @param int          $id        The row id.
	 * @param string       $entityId  The entity id.
	 * @param array<float> $embedding The embedding.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function row(int $id, string $entityId, array $embedding): array {
		return [
			'id' => $id,
			'entity_type' => 'object',
			'entity_id' => $entityId,
			'chunk_index' => 0,
			'total_chunks' => 1,
			'chunk_text' => 'text ' . $entityId,
			'metadata' => '{"k":"v"}',
			'embedding_model' => 'm',
			'embedding_dimensions' => count($embedding),
			'embedding' => json_encode($embedding),
		];
	}//end row()

	public function testTheKnnPathRunsTheSidecarStatementAndMapsItsRows(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(2);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([
			['id' => 7, 'entity_type' => 'file', 'entity_id' => '9', 'distance' => '0.25', 'chunk_index' => 1, 'total_chunks' => 3,
				'chunk_text' => 'c', 'metadata' => '', 'embedding_model' => 'm', 'embedding_dimensions' => 2],
			['id' => 8, 'entity_type' => 'file', 'entity_id' => '10', 'distance' => 0.5, 'chunk_index' => 0, 'total_chunks' => 1,
				'chunk_text' => 'd', 'metadata' => '{"a":1}', 'embedding_model' => 'm', 'embedding_dimensions' => 2],
		]);
		$result->expects($this->once())->method('closeCursor');
		$this->db->expects($this->once())->method('executeQuery')->with(
			'SELECT v.id, v.entity_type, v.entity_id, v.chunk_index, v.total_chunks, v.chunk_text, '
			. 'v.metadata, v.embedding_model, v.embedding_dimensions, '
			. '(a.embedding <=> :qvec::vector) AS distance '
			. 'FROM ' . PgVectorPlatform::SIDECAR_TABLE . ' a '
			. 'JOIN *PREFIX*openregister_vectors v ON v.id = a.vector_id '
			. 'WHERE v.entity_type IN (:entityTypes) AND v.entity_id = :entityId '
			. 'ORDER BY a.embedding <=> :qvec::vector ASC '
			. 'LIMIT 1',
			['qvec' => '[1,0]', 'entityTypes' => ['file', 'object'], 'entityId' => '9'],
			['entityTypes' => IQueryBuilder::PARAM_STR_ARRAY]
		)->willReturn($result);

		$results = $this->handler->semanticSearch(
			new VectorQuery(embedding: [1, 0], limit: 0, filters: ['entity_id' => '9', 'entity_type' => ['file', 'object']])
		);

		$this->assertSame(
			[
				['vector_id' => 7, 'entity_type' => 'file', 'entity_id' => '9', 'similarity' => 0.75, 'chunk_index' => 1, 'total_chunks' => 3,
					'chunk_text' => 'c', 'metadata' => [], 'model' => 'm', 'dimensions' => 2],
				['vector_id' => 8, 'entity_type' => 'file', 'entity_id' => '10', 'similarity' => 0.5, 'chunk_index' => 0, 'total_chunks' => 1,
					'chunk_text' => 'd', 'metadata' => ['a' => 1], 'model' => 'm', 'dimensions' => 2],
			],
			$results
		);
	}//end testTheKnnPathRunsTheSidecarStatementAndMapsItsRows()

	public function testAKnnStatementWithoutFiltersHasNoWhere(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(1);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([
			['id' => 1, 'entity_type' => 'o', 'entity_id' => '1', 'distance' => 0, 'chunk_index' => 0, 'total_chunks' => 1,
				'chunk_text' => null, 'metadata' => null, 'embedding_model' => 'm', 'embedding_dimensions' => 1],
		]);
		$this->db->expects($this->once())->method('executeQuery')->with(
			$this->callback(static fn (string $sql): bool => str_contains($sql, 'a.vector_id ORDER BY') && str_ends_with($sql, 'LIMIT 4')),
			['qvec' => '[1]'],
			[]
		)->willReturn($result);

		$this->assertSame(1.0, $this->handler->semanticSearch(new VectorQuery(embedding: [1], limit: 4))[0]['similarity']);
	}//end testAKnnStatementWithoutFiltersHasNoWhere()

	public function testAFailingKnnQueryIsLoggedAndFallsBackToTheBoundedPhpScan(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(2);
		$this->db->method('executeQuery')->willThrowException(new RuntimeException('no sidecar'));
		$calls = [];
		$this->fallbackAnswers([self::row(1, 'a', [1.0, 0.0]), self::row(2, 'b', [0.0, 1.0])], $calls);

		$results = $this->handler->semanticSearch(
			new VectorQuery(embedding: [1.0, 0.0], limit: 5, filters: ['entity_type' => 'object', 'entity_id' => ['a', 'b'], 'max_vectors' => 3])
		);

		$this->assertSame(['a', 'b'], array_column($results, 'entity_id'));
		$this->assertSame([1.0, 0.0], array_column($results, 'similarity'));
		$this->assertSame(['k' => 'v'], $results[0]['metadata']);
		$this->assertSame(
			['warning', '[VectorSearchHandler] pgvector KNN query failed, using PHP fallback', ['error' => 'no sidecar']],
			$this->logs[1]
		);
		$this->assertSame(['*'], $calls['select']);
		$this->assertSame(['openregister_vectors', null], $calls['from']);
		$this->assertSame([['entity_type = :"object"'], ['entity_id IN :["a","b"]']], $calls['where']);
		$this->assertSame([3], $calls['max']);
		$this->assertSame(['id', 'ASC'], $calls['order']);
	}//end testAFailingKnnQueryIsLoggedAndFallsBackToTheBoundedPhpScan()

	public function testADimensionMismatchSkipsKnnAndTheFallbackIsCappedAtFiveHundred(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(3);
		$this->db->expects($this->never())->method('executeQuery');
		$calls = [];
		$this->fallbackAnswers([self::row(1, 'a', [0.0, 0.0])], $calls);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [1.0, 0.0], limit: 5));

		$this->assertSame([0.0], array_column($results, 'similarity'));
		$this->assertSame([500], $calls['max']);
		$this->assertArrayNotHasKey('where', $calls);
	}//end testADimensionMismatchSkipsKnnAndTheFallbackIsCappedAtFiveHundred()

	public function testAFallbackFetchThatFailsIsLoggedAndWrapped(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(null);
		$this->db->method('getQueryBuilder')->willThrowException(new RuntimeException('db down'));

		try {
			$this->handler->semanticSearch(new VectorQuery(embedding: [1.0], limit: 5));
			$this->fail('expected the search to fail');
		} catch (\Exception $e) {
			$this->assertSame('Semantic search failed: Failed to fetch vectors: db down', $e->getMessage());
		}

		$this->assertSame(['error', '[VectorSearchHandler] Failed to fetch vectors', ['error' => 'db down']], $this->logs[1]);
	}//end testAFallbackFetchThatFailsIsLoggedAndWrapped()

	public function testAHybridSearchFusesBothSidesExactly(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(null);
		$calls = [];
		$this->fallbackAnswers([self::row(1, 'both', [1.0, 0.0]), self::row(2, 'vec', [0.6, 0.8])], $calls);

		$hybrid = $this->handler->hybridSearch(
			new VectorQuery(embedding: [1.0, 0.0], limit: 3),
			new KeywordFusion(
				results: [
					['entity_type' => 'object', 'entity_id' => 'kw', 'score' => 3.0, 'chunk_text' => 'kw text', 'metadata' => ['m' => 1]],
					['entity_type' => 'object', 'entity_id' => 'both', 'score' => 2.0, 'chunk_index' => 5],
					['entity_type' => 'object', 'entity_id' => 'kw2'],
				],
				weights: ['keyword' => 3, 'vector' => 1]
			)
		);

		$this->assertSame([500], $calls['max']);
		$this->assertIsFloat($hybrid['search_time_ms']);
		unset($hybrid['search_time_ms']);
		$rrf = static fn (float $weight, int $rank): float => $weight / (60 + $rank);
		$this->assertSame(
			[
				'results' => [
					[
						'entity_type' => 'object', 'entity_id' => 'both', 'chunk_index' => 0, 'chunk_text' => 'text both',
						'metadata' => ['k' => 'v'], 'vector_similarity' => 1.0, 'keyword_score' => 2.0,
						'combined_score' => $rrf(0.25, 1) + $rrf(0.75, 2), 'in_vector' => true, 'in_keyword' => true,
						'vector_rank' => 1, 'keyword_rank' => 2,
					],
					[
						'entity_type' => 'object', 'entity_id' => 'kw', 'chunk_index' => 0, 'chunk_text' => 'kw text',
						'metadata' => ['m' => 1], 'vector_similarity' => null, 'keyword_score' => 3.0,
						'combined_score' => 0 + $rrf(0.75, 1), 'in_vector' => false, 'in_keyword' => true,
						'vector_rank' => null, 'keyword_rank' => 1,
					],
					[
						'entity_type' => 'object', 'entity_id' => 'kw2', 'chunk_index' => 0, 'chunk_text' => null,
						'metadata' => [], 'vector_similarity' => null, 'keyword_score' => null,
						'combined_score' => 0 + $rrf(0.75, 3), 'in_vector' => false, 'in_keyword' => true,
						'vector_rank' => null, 'keyword_rank' => 3,
					],
				],
				'total' => 3,
				'source_breakdown' => ['vector_only' => 0, 'keyword_only' => 2, 'both' => 1],
				'weights' => ['keyword' => 0.75, 'vector' => 0.25],
			],
			$hybrid
		);
	}//end testAHybridSearchFusesBothSidesExactly()
}//end class

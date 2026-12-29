<?php

declare(strict_types=1);

/**
 * ChunkMapper keyword-search + unvectorized-queue Unit Tests
 *
 * Covers the hybrid-document-search additions to ChunkMapper:
 * searchByKeyword() (ranked ts_rank keyword arm, PostgreSQL only, tolerant
 * degradation elsewhere) and findUnvectorized() (FIFO work queue for
 * ChunkVectorizationJob).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#7.2
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ChunkMapperKeywordSearchTest extends TestCase {
	private IDBConnection&MockObject $db;
	private LoggerInterface&MockObject $logger;
	private ChunkMapper $mapper;

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->mapper = new ChunkMapper($this->db, $this->logger);
	}//end setUp()

	/**
	 * Build a raw keyword-search row as returned by the ts_rank SQL query.
	 */
	private function makeKeywordRow(int $id, string $text, float $score, int $chunkIndex = 0): array {
		return [
			'id' => $id,
			'source_type' => 'file',
			'source_id' => 100 + $id,
			'text_content' => $text,
			'chunk_index' => $chunkIndex,
			'score' => $score,
		];
	}//end makeKeywordRow()

	// =========================================================================
	// searchByKeyword — PostgreSQL path
	// =========================================================================

	public function testSearchByKeywordBuildsRankedTsQueryOnPostgres(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn(
			[
				$this->makeKeywordRow(1, 'quarterly report full of terms', 0.9),
				$this->makeKeywordRow(2, 'a quarterly mention', 0.4),
			]
		);

		$capturedSql = null;
		$capturedParams = null;
		$this->db->expects($this->once())
			->method('executeQuery')
			->willReturnCallback(
				function (string $sql, array $params = [], $types = []) use (&$capturedSql, &$capturedParams, $stmt) {
					$capturedSql = $sql;
					$capturedParams = $params;
					return $stmt;
				}
			);

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly report', limit: 10));

		// Expression form — matches the functional GIN index (no tsvector column).
		$this->assertStringContainsString(
			"to_tsvector('simple', text_content) @@ plainto_tsquery('simple', :query)",
			$capturedSql
		);
		$this->assertStringContainsString(
			"ts_rank(to_tsvector('simple', text_content), plainto_tsquery('simple', :query)) AS score",
			$capturedSql
		);
		$this->assertStringContainsString('ORDER BY score DESC', $capturedSql);
		$this->assertStringContainsString('LIMIT 10', $capturedSql);
		$this->assertSame('quarterly report', $capturedParams['query']);

		// Ranked-by-ts_rank descending, shaped for reciprocalRankFusion().
		$this->assertCount(2, $results);
		$this->assertSame('file', $results[0]['entity_type']);
		$this->assertSame('101', $results[0]['entity_id']);
		$this->assertEqualsWithDelta(0.9, $results[0]['score'], 0.0001);
		$this->assertSame('quarterly report full of terms', $results[0]['chunk_text']);
		$this->assertSame(0, $results[0]['chunk_index']);
		$this->assertSame([], $results[0]['metadata']);
		$this->assertGreaterThan($results[1]['score'], $results[0]['score']);
	}//end testSearchByKeywordBuildsRankedTsQueryOnPostgres()

	/**
	 * An object's chunk names its owner by uuid as well as by id; a file's chunk names none.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 *
	 * @return void
	 */
	public function testAnObjectHitCarriesTheObjectsUuid(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$objectRow = ['source_type' => 'object', 'source_id' => 42, 'source_uuid' => 'uuid-of-b'] + $this->makeKeywordRow(1, 'only b', 0.9);
		$fileRow   = ['source_uuid' => null] + $this->makeKeywordRow(2, 'only b in a file', 0.5);
		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([$objectRow, $fileRow]);
		$capturedSql = '';
		$this->db->method('executeQuery')->willReturnCallback(
			function (string $sql) use (&$capturedSql, $stmt) {
				$capturedSql = $sql;
				return $stmt;
			}
		);

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'only b', limit: 10));

		$this->assertStringContainsString('source_uuid', $capturedSql);
		$this->assertSame(['object', '42', 'uuid-of-b'], [$results[0]['entity_type'], $results[0]['entity_id'], $results[0]['entity_uuid']]);
		$this->assertArrayNotHasKey('entity_uuid', $results[1], 'a file chunk names no object uuid');
	}//end testAnObjectHitCarriesTheObjectsUuid()

	public function testSearchByKeywordHonoursSourceTypeFilter(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([]);

		$capturedSql = null;
		$capturedParams = null;
		$this->db->method('executeQuery')
			->willReturnCallback(
				function (string $sql, array $params = [], $types = []) use (&$capturedSql, &$capturedParams, $stmt) {
					$capturedSql = $sql;
					$capturedParams = $params;
					return $stmt;
				}
			);

		$this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'term', limit: 5, filters: ['source_type' => 'file']));

		$this->assertStringContainsString('source_type = :sourceType', $capturedSql);
		$this->assertSame('file', $capturedParams['sourceType']);
	}//end testSearchByKeywordHonoursSourceTypeFilter()

	// =========================================================================
	// searchByKeyword — degradation paths
	// =========================================================================

	public function testSearchByKeywordReturnsEmptyWithWarningOnNonPostgres(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->expects($this->never())->method('executeQuery');

		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('keyword search unavailable'), $this->anything());

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly report', limit: 10));

		$this->assertSame([], $results);
	}//end testSearchByKeywordReturnsEmptyWithWarningOnNonPostgres()

	public function testSearchByKeywordReturnsEmptyWithWarningWhenQueryFails(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		// Query failure → degrade, don't throw.
		$this->db->method('executeQuery')
			->willThrowException(new \Exception('text search configuration error'));

		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('Keyword search query failed'), $this->anything());

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly report', limit: 10));

		$this->assertSame([], $results);
	}//end testSearchByKeywordReturnsEmptyWithWarningWhenColumnMissing()

	// =========================================================================
	// searchByKeyword — unranked fallback (expose-content-search-in-object-service, task 5)
	// =========================================================================

	public function testSearchByKeywordUnrankedFallbackRunsLikeQueryOnMariaDbWhenRequested(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->method('escapeLikeParameter')->willReturnArgument(0);
		$this->logger->expects($this->never())->method('warning');

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('iLike')->willReturnCallback(fn (string $col, $val): string => "$col ILIKE $val");
		$expr->method('eq')->willReturnCallback(fn (string $col, $val): string => "$col = $val");

		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([$this->makeKeywordRow(1, 'quarterly mention in a memo', 0.0)]);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willReturn($stmt);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$this->db->expects($this->never())->method('executeQuery');

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly', limit: 10, unrankedFallback: true));

		$this->assertCount(1, $results);
		$this->assertSame('file', $results[0]['entity_type']);
		$this->assertSame('101', $results[0]['entity_id']);
		$this->assertSame(0.0, $results[0]['score']);
		$this->assertSame([], $results[0]['metadata']);
	}//end testSearchByKeywordUnrankedFallbackRunsLikeQueryOnMariaDbWhenRequested()

	public function testSearchByKeywordUnrankedFallbackHonoursSourceTypeFilter(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->method('escapeLikeParameter')->willReturnArgument(0);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('iLike')->willReturnCallback(fn (string $col, $val): string => "$col ILIKE $val");

		$capturedFilterCol = null;
		$expr->method('eq')->willReturnCallback(
			function (string $col, $val) use (&$capturedFilterCol): string {
				$capturedFilterCol = $col;
				return "$col = $val";
			}
		);

		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([]);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->expects($this->once())->method('andWhere')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willReturn($stmt);

		$this->db->method('getQueryBuilder')->willReturn($qb);

		$this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly', limit: 10, filters: ['source_type' => 'file'], unrankedFallback: true));

		$this->assertSame('source_type', $capturedFilterCol);
	}//end testSearchByKeywordUnrankedFallbackHonoursSourceTypeFilter()

	public function testSearchByKeywordUnrankedFallbackDegradesGracefullyOnQueryFailure(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->method('escapeLikeParameter')->willReturnArgument(0);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('iLike')->willReturnCallback(fn (string $col, $val): string => "$col ILIKE $val");

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willThrowException(new \Exception('syntax error'));

		$this->db->method('getQueryBuilder')->willReturn($qb);

		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('Unranked keyword search query failed'), $this->anything());

		$results = $this->mapper->searchByKeyword(search: new KeywordChunkSearch(query: 'quarterly', limit: 10, unrankedFallback: true));

		$this->assertSame([], $results);
	}//end testSearchByKeywordUnrankedFallbackDegradesGracefullyOnQueryFailure()

	// =========================================================================
	// findUnvectorized — FIFO work queue (task 5.1)
	// =========================================================================

	public function testFindUnvectorizedFiltersOnVectorizedFalseFifoOrder(): void {
		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetch')->willReturn(false);
		$stmt->method('fetchAll')->willReturn([]);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())
			->method('eq')
			->with('vectorized', $this->anything())
			->willReturn('vectorized = false');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('expr')->willReturn($expr);
		$qb->method('executeQuery')->willReturn($stmt);
		$qb->expects($this->once())
			->method('orderBy')
			->with('created_at', 'ASC')
			->willReturnSelf();
		$qb->expects($this->once())
			->method('setMaxResults')
			->with(50)
			->willReturnSelf();

		$this->db->method('getQueryBuilder')->willReturn($qb);

		$results = $this->mapper->findUnvectorized(limit: 50);

		$this->assertSame([], $results);
	}//end testFindUnvectorizedFiltersOnVectorizedFalseFifoOrder()
	/**
	 * A dictionary-expanded term (#4038) ORs the alternatives of a group and ANDs the groups,
	 * one plainto_tsquery per alternative, so the word "OR" is never searched.
	 */
	public function testRankedSearchOfTermGroupsOrsAlternativesAndAndsGroups(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([]);
		$capturedSql = '';
		$capturedParams = [];
		$this->db->expects($this->once())->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []) use (&$capturedSql, &$capturedParams, $stmt) {
				$capturedSql = $sql;
				$capturedParams = $params;
				return $stmt;
			}
		);

		$this->mapper->searchByKeyword(
			search: new KeywordChunkSearch(query: '(fiets OR rijwiel) lamp', limit: 5, termGroups: [['fiets', 'rijwiel'], ['lamp']])
		);

		$this->assertStringContainsString(
			"to_tsvector('simple', text_content) @@ ((plainto_tsquery('simple', :term0x0) || plainto_tsquery('simple', :term0x1)) && (plainto_tsquery('simple', :term1x0)))",
			$capturedSql
		);
		$this->assertStringNotContainsString(':query', $capturedSql);
		$this->assertSame(['term0x0' => 'fiets', 'term0x1' => 'rijwiel', 'term1x0' => 'lamp'], $capturedParams);
	}//end testRankedSearchOfTermGroupsOrsAlternativesAndAndsGroups()

	/**
	 * The unranked scan of a dictionary-expanded term asks one alternative of every group (#4038).
	 */
	public function testUnrankedSearchOfTermGroupsLikesOneAlternativeOfEveryGroup(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->method('escapeLikeParameter')->willReturnArgument(0);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('iLike')->willReturnCallback(fn (string $col, $val): string => "$col ILIKE $val");
		$ors = [];
		$ands = [];
		$expr->method('orX')->willReturnCallback(function (...$parts) use (&$ors) {
			$ors[] = $parts;
			return $this->createMock(ICompositeExpression::class);
		});
		$expr->method('andX')->willReturnCallback(function (...$parts) use (&$ands) {
			$ands[] = $parts;
			return $this->createMock(ICompositeExpression::class);
		});

		$stmt = $this->createMock(IResult::class);
		$stmt->method('fetchAll')->willReturn([]);
		$where = null;
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnCallback(function ($condition) use (&$where, &$qb) {
			$where = $condition;
			return $qb;
		});
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willReturn($stmt);
		$this->db->method('getQueryBuilder')->willReturn($qb);

		$this->mapper->searchByKeyword(
			search: new KeywordChunkSearch(query: '(fiets OR rijwiel) lamp', limit: 5, unrankedFallback: true, termGroups: [['fiets', 'rijwiel'], ['lamp']])
		);

		$this->assertSame([['text_content ILIKE %fiets%', 'text_content ILIKE %rijwiel%'], ['text_content ILIKE %lamp%']], $ors);
		$this->assertCount(1, $ands);
		$this->assertCount(2, $ands[0]);
		$this->assertInstanceOf(ICompositeExpression::class, $where);
	}//end testUnrankedSearchOfTermGroupsLikesOneAlternativeOfEveryGroup()

}//end class

<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Vectorization;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorPlatform;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSearchHandler;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;

/**
 * Coverage tests for VectorSearchHandler — targets uncovered branches in
 * cosineSimilarity, extractEntityId, semanticSearch (php fallback paths),
 * hybridSearch, and reciprocalRankFusion.
 */
class VectorSearchHandlerCoverageTest extends TestCase {
	private VectorSearchHandler $handler;
	private IDBConnection&MockObject $db;
	private PgVectorPlatform&MockObject $pgVector;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->pgVector = $this->createMock(PgVectorPlatform::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// pgvector fast path unavailable → PHP fallback (pre-change behaviour).
		$this->pgVector->method('getVectorColumnDimension')->willReturn(null);

		$this->handler = new VectorSearchHandler(
			$this->db,
			$this->pgVector,
			$this->logger
		);
	}

	// =========================================================================
	// cosineSimilarity via semanticSearch with php backend
	// =========================================================================

	public function testSemanticSearchPhpBackendNoVectors(): void {
		// Mock fetchVectors returning empty array
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn([]);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [0.1, 0.2, 0.3], limit: 5, filters: []));

		$this->assertSame([], $results);
	}

	public function testSemanticSearchPhpBackendWithVectors(): void {
		$embedding = serialize([0.1, 0.2, 0.3]);
		$vectors = [
			[
				'id' => 1,
				'entity_type' => 'object',
				'entity_id' => '123',
				'chunk_index' => 0,
				'total_chunks' => 1,
				'chunk_text' => 'test text',
				'metadata' => json_encode(['key' => 'val']),
				'embedding_model' => 'test-model',
				'embedding_dimensions' => 3,
				'embedding' => $embedding,
			],
		];

		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn($vectors);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [0.1, 0.2, 0.3], limit: 5, filters: []));

		$this->assertCount(1, $results);
		$this->assertSame('object', $results[0]['entity_type']);
		$this->assertSame('123', $results[0]['entity_id']);
		$this->assertGreaterThan(0, $results[0]['similarity']);
	}

	public function testSemanticSearchPhpBackendWithBadSerializedEmbedding(): void {
		$vectors = [
			[
				'id' => 1,
				'entity_type' => 'object',
				'entity_id' => '123',
				'chunk_index' => 0,
				'total_chunks' => 1,
				'chunk_text' => 'test text',
				'metadata' => '',
				'embedding_model' => 'test-model',
				'embedding_dimensions' => 3,
				'embedding' => serialize('not-an-array'),
			],
		];

		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn($vectors);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [0.1, 0.2, 0.3], limit: 5, filters: []));

		// Non-array embedding is skipped
		$this->assertSame([], $results);
	}

	public function testSemanticSearchWithEntityTypeFilter(): void {
		$embedding = serialize([1.0, 0.0]);
		$vectors = [
			[
				'id' => 1,
				'entity_type' => 'file',
				'entity_id' => '42',
				'chunk_index' => 0,
				'total_chunks' => 1,
				'chunk_text' => 'file text',
				'metadata' => '',
				'embedding_model' => 'model',
				'embedding_dimensions' => 2,
				'embedding' => $embedding,
			],
		];

		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn($vectors);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [1.0, 0.0], limit: 5, filters: ['entity_type' => 'file']));

		$this->assertCount(1, $results);
		$this->assertSame('file', $results[0]['entity_type']);
	}

	public function testSemanticSearchWithEntityTypeArrayFilter(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn([]);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [1.0], limit: 5, filters: [
				'entity_type' => ['file', 'object'],
				'entity_id' => ['1', '2'],
			]));

		$this->assertSame([], $results);
	}

	public function testSemanticSearchWithEntityIdStringFilter(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn([]);

		$results = $this->handler->semanticSearch(new VectorQuery(embedding: [1.0], limit: 5, filters: ['entity_id' => '42']));

		$this->assertSame([], $results);
	}

	// =========================================================================
	// hybridSearch
	// =========================================================================

	public function testHybridSearchCombinesVectorAndSolrResults(): void {
		// Mock fetchVectors to return empty (so vector results are empty)
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$result = $this->createMock(\OCP\DB\IResult::class);

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn([]);

		$solrResults = [
			[
				'entity_type' => 'object',
				'entity_id' => 'abc',
				'score' => 1.5,
				'chunk_index' => 0,
				'chunk_text' => 'solr text',
				'metadata' => [],
			],
		];

		$hybrid = $this->handler->hybridSearch(new VectorQuery(embedding: [0.1, 0.2], limit: 10), new KeywordFusion(results: $solrResults, weights: ['keyword' => 0.7, 'vector' => 0.3]));

		$this->assertArrayHasKey('results', $hybrid);
		$this->assertArrayHasKey('source_breakdown', $hybrid);
		$this->assertArrayHasKey('weights', $hybrid);
		$this->assertGreaterThan(0, $hybrid['total']);
		$this->assertTrue($hybrid['results'][0]['in_keyword']);
	}

	public function testHybridSearchWithZeroVectorWeight(): void {
		$solrResults = [
			[
				'entity_type' => 'object',
				'entity_id' => 'xyz',
				'score' => 2.0,
			],
		];

		$hybrid = $this->handler->hybridSearch(new VectorQuery(embedding: [0.1], limit: 5), new KeywordFusion(results: $solrResults, weights: ['keyword' => 1.0, 'vector' => 0.0]));

		$this->assertSame(1, $hybrid['total']);
		$this->assertSame(1, $hybrid['source_breakdown']['keyword_only']);
	}

	public function testHybridSearchWithBothVectorAndSolr(): void {
		// Vectors return empty (no db), but we test the RRF with overlapping results
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$dbResult = $this->createMock(\OCP\DB\IResult::class);

		$embedding = serialize([1.0, 0.0]);
		$vectors = [
			[
				'id' => 1,
				'entity_type' => 'object',
				'entity_id' => 'shared-id',
				'chunk_index' => 0,
				'total_chunks' => 1,
				'chunk_text' => 'shared text',
				'metadata' => '',
				'embedding_model' => 'model',
				'embedding_dimensions' => 2,
				'embedding' => $embedding,
			],
		];

		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$expr->method('in')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeQuery')->willReturn($dbResult);
		$dbResult->method('fetchAll')->willReturn($vectors);

		$solrResults = [
			[
				'entity_type' => 'object',
				'entity_id' => 'shared-id',
				'score' => 2.0,
			],
			[
				'entity_type' => 'object',
				'entity_id' => 'solr-only',
				'score' => 1.0,
			],
		];

		$hybrid = $this->handler->hybridSearch(new VectorQuery(embedding: [1.0, 0.0], limit: 10), new KeywordFusion(results: $solrResults, weights: ['keyword' => 0.5, 'vector' => 0.5]));

		$this->assertGreaterThanOrEqual(2, $hybrid['total']);
		$this->assertGreaterThanOrEqual(1, $hybrid['source_breakdown']['both']);
	}

	public function testAHybridSearchThatFailsIsLoggedAndRethrownWrapped(): void {
		// The vector side's database read fails, and so does the warning it logs: the failure leaves the vector side.
		$this->db->method('getQueryBuilder')->willThrowException(new \RuntimeException('database gone'));
		$this->logger->method('warning')->willThrowException(new \RuntimeException('log sink full'));
		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$errors): void {
				$errors[$message] = $context;
			}
		);

		try {
			$this->handler->hybridSearch(new VectorQuery(embedding: [0.1], limit: 5), new KeywordFusion(results: [], weights: ['keyword' => 0.5, 'vector' => 0.5]));
			$this->fail('expected the hybrid search to fail');
		} catch (\Exception $e) {
			$this->assertSame('Hybrid search failed: log sink full', $e->getMessage());
		}

		$this->assertArrayHasKey('[VectorSearchHandler] Hybrid search failed', $errors);
		$this->assertSame('log sink full', $errors['[VectorSearchHandler] Hybrid search failed']['error']);
		$this->assertIsFloat($errors['[VectorSearchHandler] Hybrid search failed']['search_time_ms']);
	}
}

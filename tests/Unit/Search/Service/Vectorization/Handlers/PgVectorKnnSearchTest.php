<?php

/**
 * PgVectorKnnSearch on its own: when the fast path answers, what it runs, and when it answers null.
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

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorKnnSearch;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorPlatform;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorKnnSearch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\KnnStatement::class)]
class PgVectorKnnSearchTest extends TestCase {

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	/** @var PgVectorPlatform&MockObject */
	private PgVectorPlatform $pgVector;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private PgVectorKnnSearch $knn;

	protected function setUp(): void {
		$this->db       = $this->createMock(IDBConnection::class);
		$this->pgVector = $this->createMock(PgVectorPlatform::class);
		$this->pgVector->method('formatVector')->willReturnCallback(
			static fn (array $vector): string => '[' . implode(',', $vector) . ']'
		);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->knn    = new PgVectorKnnSearch($this->db, $this->pgVector, $this->logger);
	}//end setUp()

	public function testNoSidecarAnswersNullWithoutAQuery(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(null);
		$this->db->expects($this->never())->method('executeQuery');

		$this->assertNull($this->knn->search(new VectorQuery(embedding: [1.0, 0.0], limit: 5)));
	}//end testNoSidecarAnswersNullWithoutAQuery()

	public function testADimensionMismatchAnswersNullWithoutAQuery(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(3);
		$this->db->expects($this->never())->method('executeQuery');

		$this->assertNull($this->knn->search(new VectorQuery(embedding: [1.0, 0.0], limit: 5)));
	}//end testADimensionMismatchAnswersNullWithoutAQuery()

	public function testAFailingQueryIsLoggedAndAnswersNull(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(2);
		$this->db->method('executeQuery')->willThrowException(new RuntimeException('no sidecar'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[VectorSearchHandler] pgvector KNN query failed, using PHP fallback',
			$this->callback(static fn (array $context): bool => $context['error'] === 'no sidecar')
		);

		$this->assertNull($this->knn->search(new VectorQuery(embedding: [1.0, 0.0], limit: 5)));
	}//end testAFailingQueryIsLoggedAndAnswersNull()

	public function testFiltersBindAndRowsMapToResults(): void {
		$this->pgVector->method('getVectorColumnDimension')->willReturn(2);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([
			['id' => 3, 'entity_type' => 'object', 'entity_id' => 'u1', 'distance' => '0.2', 'chunk_index' => 0,
				'total_chunks' => 2, 'chunk_text' => 't', 'metadata' => '{"k":"v"}', 'embedding_model' => 'm',
				'embedding_dimensions' => 2],
			['id' => 4, 'entity_type' => 'object', 'entity_id' => 'u2', 'distance' => 1, 'chunk_index' => 1,
				'total_chunks' => 2, 'chunk_text' => 'u', 'metadata' => null, 'embedding_model' => 'm',
				'embedding_dimensions' => 2],
		]);
		$result->expects($this->once())->method('closeCursor');
		$this->db->expects($this->once())->method('executeQuery')->with(
			$this->callback(
				static fn (string $sql): bool => str_contains($sql, 'WHERE v.entity_type = :entityType AND v.entity_id IN (:entityIds) ')
					&& str_ends_with($sql, 'LIMIT 7')
			),
			['qvec' => '[1,0]', 'entityType' => 'object', 'entityIds' => ['u1', 'u2']],
			['entityIds' => IQueryBuilder::PARAM_STR_ARRAY]
		)->willReturn($result);

		$results = $this->knn->search(
			new VectorQuery(embedding: [1, 0], limit: 7, filters: ['entity_type' => 'object', 'entity_id' => ['u1', 'u2'], 'other' => 'x'])
		);

		$this->assertSame(['u1', 'u2'], array_column($results, 'entity_id'));
		$this->assertEqualsWithDelta(0.8, $results[0]['similarity'], 0.0001);
		$this->assertSame(0.0, $results[1]['similarity']);
		$this->assertSame(['k' => 'v'], $results[0]['metadata']);
		$this->assertSame([], $results[1]['metadata']);
		$this->assertSame(3, $results[0]['vector_id']);
		$this->assertSame('m', $results[0]['model']);
	}//end testFiltersBindAndRowsMapToResults()

	public function testTheFilterColumnsAreTheTwoEntityColumns(): void {
		$this->assertSame(['entity_type', 'entity_id'], array_keys(PgVectorKnnSearch::FILTER_PARAMETERS));
	}//end testTheFilterColumnsAreTheTwoEntityColumns()
}//end class

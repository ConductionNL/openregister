<?php

/**
 * Unit tests for the EntityRelationMapper constructor and the
 * `existsForFileAtPosition` + `insertBatch` extensions added by
 * the `manual-entity-anonymisation` change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests\Unit\Db
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCP\AppFramework\Db\Entity;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Test subclass exposing the inherited `insert` hook + the inherited
 * `findEntities` so we can intercept persistence without booting a
 * real DB.
 */
class TestableEntityRelationMapper extends EntityRelationMapper {

	/**
	 * Captured EntityRelation entities passed to insert().
	 *
	 * @var EntityRelation[]
	 */
	public array $insertedEntities = [];

	/**
	 * Optional throwable: set to a Throwable to make insert() throw on
	 * the next call (simulates a DB error inside a transaction).
	 *
	 * @var \Throwable|null
	 */
	public ?\Throwable $throwOnNthInsert = null;

	/**
	 * Number of insert() calls so far (used together with the throw counter).
	 *
	 * @var integer
	 */
	public int $insertCalls = 0;

	/**
	 * Override the inherited QBMapper::insert to capture without DB I/O.
	 *
	 * @param Entity $entity Relation being persisted.
	 *
	 * @return Entity The same entity, with a generated id assigned.
	 */
	public function insert(Entity $entity): Entity {
		$this->insertCalls++;
		if ($this->throwOnNthInsert !== null && $this->insertCalls === 1) {
			throw $this->throwOnNthInsert;
		}

		// Assign a deterministic id based on the call count.
		$entity->setId(1000 + $this->insertCalls);
		if ($entity instanceof EntityRelation) {
			$this->insertedEntities[] = $entity;
		}

		return $entity;
	}//end insert()
}//end class

/**
 * Verifies the construction wiring (which now includes `AuditTrailMapper`,
 * `IUserSession`, `IEventDispatcher`, and `LoggerInterface` per the
 * `entity-relation-grondslagen` change) + the public surface added by
 * the `manual-entity-anonymisation` change.
 *
 * DB-heavy query behaviour (SQL semantics, JOIN correctness) is
 * covered by integration tests; these tests focus on the entity-row
 * mapping + return-value contract. The audited write path's logic is
 * covered by `EntityRelationMapperUpdateDecisionMetadataTest`.
 */
class EntityRelationMapperTest extends TestCase {
	/**
	 * DB connection mock — supplies the QueryBuilder chain.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Audit-trail persistence mock (used by updateDecisionMetadata).
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $auditTrailMapper;

	/**
	 * Session user lookup mock for the audit-trail actor.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Event dispatcher mock (used by updateDecisionMetadata).
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $eventDispatcher;

	/**
	 * Structured log sink mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Wire fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build a TestableEntityRelationMapper with the standard deps wired.
	 *
	 * @return TestableEntityRelationMapper
	 */
	private function makeMapper(): TestableEntityRelationMapper {
		$sinks = new EntityRelationDecisionSinks(
			audit: new EntityRelationDecisionAudit(auditTrailMapper: $this->auditTrailMapper, userSession: $this->userSession),
			notices: new EntityRelationDecisionNotices(entityEvents: new EntityEventPublisher(dispatcher: $this->eventDispatcher), logger: $this->logger)
		);

		return new TestableEntityRelationMapper(db: $this->db, decisionWriter: new EntityRelationDecisionWriter(db: $this->db, sinks: $sinks));

	}//end makeMapper()
//end testConstructsWithInjectedDependencies()

	// =====================================================================
	// insertBatch
	// =====================================================================

	/**
	 * InsertBatch passes each row through `buildRelationFromRow` then
	 * `insert`, returning the inserted entities in input order.
	 *
	 * @return void
	 */
	public function testInsertBatchInsertsEachRowInOrder(): void {
		$mapper = $this->makeMapper();

		$rows = [
			[
				'entityId' => 7,
				'fileId' => 42,
				'chunkId' => 100,
				'positionStart' => 13,
				'positionEnd' => 23,
				'context' => '... Jan Jansen ...',
				'detectionMethod' => DetectionMethod::MANUAL,
				'role' => 'anonymisable',
				'confidence' => 1.0,
				'anonymized' => false,
				'skipAnonymization' => false,
			],
			[
				'entityId' => 7,
				'fileId' => 42,
				'chunkId' => 101,
				'positionStart' => 80,
				'positionEnd' => 90,
				'detectionMethod' => DetectionMethod::MANUAL,
			],
		];

		$inserted = $mapper->insertBatch(rows: $rows);

		$this->assertCount(2, $inserted);
		$this->assertSame(1001, (int)$inserted[0]->getId());
		$this->assertSame(1002, (int)$inserted[1]->getId());

		// Verify each row's fields were transferred onto its entity.
		$this->assertSame(7, $inserted[0]->getEntityId());
		$this->assertSame(42, $inserted[0]->getFileId());
		$this->assertSame(100, $inserted[0]->getChunkId());
		$this->assertSame(13, $inserted[0]->getPositionStart());
		$this->assertSame(23, $inserted[0]->getPositionEnd());
		$this->assertSame(
			DetectionMethod::MANUAL,
			$inserted[0]->getDetectionMethod()
		);
		$this->assertSame(1.0, $inserted[0]->getConfidence());
		$this->assertFalse($inserted[0]->getAnonymized());
		$this->assertFalse($inserted[0]->getSkipAnonymization());

	}//end testInsertBatchInsertsEachRowInOrder()

	/**
	 * Empty input → empty output, no insert call.
	 *
	 * @return void
	 */
	public function testInsertBatchWithEmptyRowsReturnsEmpty(): void {
		$mapper = $this->makeMapper();

		$result = $mapper->insertBatch(rows: []);

		$this->assertSame([], $result);
		$this->assertSame(0, $mapper->insertCalls);

	}//end testInsertBatchWithEmptyRowsReturnsEmpty()

	/**
	 * If insert() throws, the exception propagates to the caller (which
	 * manages the transaction). Subsequent rows MUST NOT be inserted.
	 *
	 * @return void
	 */
	public function testInsertBatchPropagatesExceptions(): void {
		$mapper = $this->makeMapper();
		$mapper->throwOnNthInsert = new RuntimeException(message: 'unique key violation');

		$rows = [
			['entityId' => 7, 'fileId' => 42, 'chunkId' => 100, 'positionStart' => 13, 'positionEnd' => 23],
			['entityId' => 7, 'fileId' => 42, 'chunkId' => 100, 'positionStart' => 50, 'positionEnd' => 60],
		];

		try {
			$mapper->insertBatch(rows: $rows);
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('unique key violation', $e->getMessage());
		}

		// Only one insert was attempted before the throw, and nothing was captured.
		$this->assertSame(1, $mapper->insertCalls);
		$this->assertSame([], $mapper->insertedEntities);

	}//end testInsertBatchPropagatesExceptions()

	/**
	 * Without an explicit `createdAt`, the row builder fills in a
	 * timestamp via `new DateTime()`. Verify it ends up populated.
	 *
	 * @return void
	 */
	public function testInsertBatchDefaultsCreatedAt(): void {
		$mapper = $this->makeMapper();

		$mapper->insertBatch(
			rows: [['entityId' => 7, 'fileId' => 42, 'chunkId' => 100, 'positionStart' => 13, 'positionEnd' => 23]]
		);

		$this->assertInstanceOf(
			DateTime::class,
			$mapper->insertedEntities[0]->getCreatedAt()
		);
		$this->assertEqualsWithDelta(time(), $mapper->insertedEntities[0]->getCreatedAt()->getTimestamp(), 5);
	}//end testInsertBatchDefaultsCreatedAt()

	/**
	 * Explicit `createdAt` is preserved on the inserted row.
	 *
	 * @return void
	 */
	public function testInsertBatchKeepsExplicitCreatedAt(): void {
		$mapper = $this->makeMapper();

		$when = new DateTime(datetime: '2026-05-20T12:34:56Z');
		$mapper->insertBatch(
			rows: [
				[
					'entityId' => 7,
					'fileId' => 42,
					'chunkId' => 100,
					'positionStart' => 13,
					'positionEnd' => 23,
					'createdAt' => $when,
				],
			]
		);

		$this->assertSame(
			$when,
			$mapper->insertedEntities[0]->getCreatedAt()
		);

	}//end testInsertBatchKeepsExplicitCreatedAt()

	// =====================================================================
	// existsForFileAtPosition
	// =====================================================================

	/**
	 * Wire a mock IQueryBuilder + IResult chain onto $this->db so the
	 * SUT's `existsForFileAtPosition` can run without a real DB.
	 *
	 * @param mixed $fetchResult Value returned by IResult::fetch(). false
	 *                           when no row matches; array otherwise.
	 *
	 * @return void
	 */
	private function setupExistsQueryReturning(mixed $fetchResult): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($fetchResult);
		$result->method('closeCursor');

		$composite = $this->createMock(ICompositeExpression::class);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('andX')->willReturn($composite);
		$expr->method('eq')->willReturn('eq');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeQuery')->willReturn($result);

		$this->db->method('getQueryBuilder')->willReturn($qb);

	}//end setupExistsQueryReturning()

	/**
	 * Row exists → returns true.
	 *
	 * @return void
	 */
	public function testExistsForFileAtPositionTrue(): void {
		$this->setupExistsQueryReturning(fetchResult: ['id' => 200]);

		$mapper = $this->makeMapper();

		$this->assertTrue(
			$mapper->existsForFileAtPosition(
				fileId: 42,
				mention: new EntityMention(entityId: 7, chunkId: 100, positionStart: 13, positionEnd: 23)
			)
		);

	}//end testExistsForFileAtPositionTrue()

	/**
	 * No row matches → returns false.
	 *
	 * @return void
	 */
	public function testExistsForFileAtPositionFalse(): void {
		$this->setupExistsQueryReturning(fetchResult: false);

		$mapper = $this->makeMapper();

		$this->assertFalse(
			$mapper->existsForFileAtPosition(
				fileId: 42,
				mention: new EntityMention(entityId: 7, chunkId: 100, positionStart: 13, positionEnd: 23)
			)
		);

	}//end testExistsForFileAtPositionFalse()

	/**
	 * Wire a mock QB whose executeQuery returns the given fetchAll rows, so
	 * `findEntityIdsByValueForFiles` can run without a real DB.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows returned by IResult::fetchAll().
	 *
	 * @return void
	 */
	private function setupFilesQueryReturning(array $rows): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->method('closeCursor');

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('in')->willReturn('in');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeQuery')->willReturn($result);

		$this->db->method('getQueryBuilder')->willReturn($qb);

	}//end setupFilesQueryReturning()

	/**
	 * Empty file-id list short-circuits to [] without touching the DB.
	 *
	 * @return void
	 */
	public function testFindEntityIdsByValueForFilesEmptyShortCircuits(): void {
		$mapper = $this->makeMapper();

		$this->assertSame([], $mapper->findEntityIdsByValueForFiles(fileIds: []));

	}//end testFindEntityIdsByValueForFilesEmptyShortCircuits()

	/**
	 * Returns the mapped union of relation rows across the given file ids,
	 * each normalised to {entity_id, file_id, position_start}.
	 *
	 * @return void
	 */
	public function testFindEntityIdsByValueForFilesMapsUnionRows(): void {
		$this->setupFilesQueryReturning(
			rows: [
				['entity_id' => 7, 'file_id' => 1, 'position_start' => 50],
				['entity_id' => 8, 'file_id' => 1, 'position_start' => 10],
				['entity_id' => 9, 'file_id' => 2, 'position_start' => 5],
			]
		);

		$mapper = $this->makeMapper();
		$records = $mapper->findEntityIdsByValueForFiles(fileIds: [1, 2]);

		$this->assertCount(3, $records);
		$this->assertSame(
			['entity_id' => 7, 'file_id' => 1, 'position_start' => 50],
			$records[0]
		);
		$this->assertSame(
			['entity_id' => 9, 'file_id' => 2, 'position_start' => 5],
			$records[2]
		);

	}//end testFindEntityIdsByValueForFilesMapsUnionRows()

}//end class

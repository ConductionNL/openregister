<?php

/**
 * A read row is built at the read and written when the request ends.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Deferred read rows: nothing is written at the read, every row is written at the flush, and a full buffer writes itself.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */
class AuditTrailMapperDeferredReadTest extends TestCase {

	/**
	 * The migrated audit table.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var AuditTrailMapper
	 */
	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$this->mapper   = new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger(),
				userSession: $this->createMock(IUserSession::class),
				request: $this->createMock(IRequest::class)
			)
		);
	}//end setUp()

	/**
	 * An object to read.
	 *
	 * @param int $id The object id.
	 *
	 * @return ObjectEntity
	 */
	private static function object(int $id): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId($id);
		$object->setUuid(sprintf('11111111-1111-4111-8111-%012d', $id));
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['name' => 'object '.$id]);

		return $object;
	}//end object()

	/**
	 * The read rows in the table.
	 *
	 * @return list<string> Their object uuids, in id order.
	 */
	private function readRows(): array {
		$qb = $this->database->idbConnection()->getQueryBuilder();
		$qb->select('object_uuid')->from('openregister_audit_trails')->where($qb->expr()->eq('action', $qb->createNamedParameter('read')))->orderBy('id');
		$result = $qb->executeQuery();
		$uuids  = [];
		while (($row = $result->fetch()) !== false) {
			$uuids[] = (string)$row['object_uuid'];
		}

		$result->closeCursor();
		return $uuids;
	}//end readRows()

	/**
	 * Nothing is written at the read; the flush writes every row of the request, once.
	 *
	 * @return void
	 */
	public function testTheRowsAreWrittenAtTheFlush(): void {
		$entry = $this->mapper->deferRead(object: self::object(1));
		$this->mapper->deferRead(object: self::object(2));

		$this->assertSame('read', $entry->getAction());
		$this->assertNull($entry->getId());
		$this->assertSame([], $this->readRows());

		$this->mapper->flushDeferredReads();
		$this->mapper->flushDeferredReads();

		$this->assertSame(
			['11111111-1111-4111-8111-000000000001', '11111111-1111-4111-8111-000000000002'],
			$this->readRows()
		);
	}//end testTheRowsAreWrittenAtTheFlush()

	/**
	 * Opening the same object twice writes two read rows: reads are not collapsed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#opening-the-same-record-twice-writes-two-entries
	 */
	public function testOpeningTheSameObjectTwiceWritesTwoRows(): void {
		$this->mapper->deferRead(object: self::object(5));
		$this->mapper->deferRead(object: self::object(5));
		$this->mapper->flushDeferredReads();

		$this->assertSame(
			['11111111-1111-4111-8111-000000000005', '11111111-1111-4111-8111-000000000005'],
			$this->readRows()
		);
	}//end testOpeningTheSameObjectTwiceWritesTwoRows()

	/**
	 * A single read row is one INSERT of its own, with every column insert() writes.
	 *
	 * @return void
	 */
	public function testASingleRowIsWrittenOnItsOwn(): void {
		$this->mapper->deferRead(object: self::object(7));
		$this->mapper->flushDeferredReads();

		$this->assertSame(['11111111-1111-4111-8111-000000000007'], $this->readRows());
		$this->assertFalse($this->database->idbConnection()->inTransaction());

		$qb = $this->database->idbConnection()->getQueryBuilder();
		$qb->select('category', 'object')->from('openregister_audit_trails');
		$row = $qb->executeQuery()->fetch();
		$this->assertNotEmpty($row['category']);
		$this->assertSame(7, (int)$row['object']);
	}//end testASingleRowIsWrittenOnItsOwn()

	/**
	 * A long-running process writes its rows once the buffer is full.
	 *
	 * @return void
	 */
	public function testAFullBufferWritesItself(): void {
		for ($id = 1; $id <= AuditTrailMapper::DEFERRED_READS_MAX + 1; $id++) {
			$this->mapper->deferRead(object: self::object($id));
		}

		$this->assertCount(AuditTrailMapper::DEFERRED_READS_MAX, $this->readRows());
	}//end testAFullBufferWritesItself()

	/**
	 * The row returned is never written yet, also when it fills the buffer, so a caller can add to it.
	 *
	 * @return void
	 */
	public function testTheRowThatFillsTheBufferCanStillBeAddedTo(): void {
		for ($id = 1; $id < AuditTrailMapper::DEFERRED_READS_MAX; $id++) {
			$this->mapper->deferRead(object: self::object(id: $id));
		}

		$last = $this->mapper->deferRead(object: self::object(id: AuditTrailMapper::DEFERRED_READS_MAX));
		$this->assertSame(expected: [], actual: $this->readRows());
		$last->setResultSummary(['reportTemplate' => 'throughput']);
		$this->mapper->flushDeferredReads();

		$qb = $this->database->idbConnection()->getQueryBuilder();
		$qb->select('result_summary')->from('openregister_audit_trails')
			->where($qb->expr()->eq(x: 'object_uuid', y: $qb->createNamedParameter(value: sprintf('11111111-1111-4111-8111-%012d', AuditTrailMapper::DEFERRED_READS_MAX))));
		$summary = $qb->executeQuery()->fetchOne();
		$this->assertStringContainsString(needle: 'throughput', haystack: (string)$summary);
	}//end testTheRowThatFillsTheBufferCanStillBeAddedTo()
}//end class

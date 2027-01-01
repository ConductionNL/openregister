<?php

/**
 * Tests for the purge of an expired soft-deleted object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionClockRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Deletion\ExpiredDeletionPurge;
use OCA\OpenRegister\Service\Deletion\PurgeGuard;
use OCA\OpenRegister\Service\Deletion\PurgeRecords;
use OCA\OpenRegister\Service\Deletion\PurgeTargets;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An expired soft-deleted object is recorded, audited as system.purge and then deleted, as the system.
 */
class ExpiredDeletionPurgeTest extends TestCase {
	private const NOW = '2026-12-27T00:00:00+00:00';

	/**
	 * A due row gets its destruction record and a system.purge row before it is deleted; no caller is asked.
	 *
	 * @return void
	 */
	public function testADueRowIsRecordedAuditedThenDeleted(): void {
		$object = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00');
		$order  = [];

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->expects($this->never())->method('destructionRefusal');
		$destruction->method('destroyScope')->willReturn(['scope' => []]);
		$destruction->expects($this->once())->method('recordDestruction')->willReturnCallback(
			static function () use (&$order): array {
				$order[] = 'record';
				return [];
			}
		);
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->expects($this->once())->method('writeObjectEvent')->willReturnCallback(
			static function (ObjectAuditEntry $entry) use (&$order, $object): void {
				self::assertSame(expected: $object, actual: $entry->object);
				self::assertSame(expected: 'system.purge', actual: $entry->action);
				$order[] = 'audit';
			}
		);
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->once())->method('delete')->with($object)->willReturnCallback(
			static function () use (&$order, $object): ObjectEntity {
				$order[] = 'delete';
				return $object;
			}
		);

		$outcome = $this->purgeOver(destruction: $destruction, audit: $audit, objects: $objects)
			->purge(object: $object, now: new DateTimeImmutable(self::NOW));

		$this->assertSame(expected: 'purged', actual: $outcome);
		$this->assertSame(expected: ['record', 'audit', 'delete'], actual: $order);
	}//end testADueRowIsRecordedAuditedThenDeleted()

	/**
	 * A row whose date is ahead, or that has none, is left alone without asking anything.
	 *
	 * @return void
	 */
	public function testARowNotYetDueIsLeftAlone(): void {
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->expects($this->never())->method('recordDestruction');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$purge = $this->purgeOver(destruction: $destruction, audit: $audit, objects: $objects);
		$now   = new DateTimeImmutable(self::NOW);

		$ahead = self::deleted(purgeDate: '2027-01-15T00:00:00+00:00');
		$this->assertSame(expected: 'not-due', actual: $purge->purge(object: $ahead, now: $now));
		$this->assertFalse(condition: $purge->isDue(object: self::deleted(purgeDate: 'not a date'), now: $now));
		$this->assertFalse(condition: $purge->isDue(object: new ObjectEntity(), now: $now));
	}//end testARowNotYetDueIsLeftAlone()

	/**
	 * A row under a legal hold stays, nothing is recorded or deleted, and the hold's reason is reported.
	 *
	 * @return void
	 */
	public function testARowTheLegalHoldKeepsStaysAndSaysWhy(): void {
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->expects($this->never())->method('recordDestruction');
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->expects($this->never())->method('writeObjectEvent');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');

		$outcome = $this->purgeOver(destruction: $destruction, audit: $audit, objects: $objects, hold: 'under legal hold')
			->purge(object: self::deleted(purgeDate: '2026-12-01T00:00:00+00:00'), now: new DateTimeImmutable(self::NOW));

		$this->assertSame(expected: 'refused: under legal hold', actual: $outcome);
	}//end testARowTheLegalHoldKeepsStaysAndSaysWhy()

	/**
	 * A row whose schema no longer resolves is refused before any record is written, so no run records it again.
	 *
	 * @return void
	 */
	public function testAnOrphanedRowIsRefusedBeforeAnyRecord(): void {
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->expects($this->never())->method('recordDestruction');
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->expects($this->never())->method('writeObjectEvent');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');
		$orphan = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'orphan', schema: 'gone');

		$outcome = $this->purgeOver(destruction: $destruction, audit: $audit, objects: $objects)
			->purge(object: $orphan, now: new DateTimeImmutable(self::NOW));

		$this->assertStringStartsWith(prefix: 'refused: ', string: $outcome);
		$this->assertStringContainsString(needle: 'no longer resolves', haystack: $outcome);
	}//end testAnOrphanedRowIsRefusedBeforeAnyRecord()

	/**
	 * A delete that throws on one row is reported for that row; the sweep goes on across pages and purges the rest.
	 *
	 * @return void
	 */
	public function testAFailingRowDoesNotStopTheSweep(): void {
		$firstPage = [];
		for ($i = 0; $i < ExpiredDeletionPurge::PAGE_SIZE; $i++) {
			$firstPage[] = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'row-' . $i);
		}

		$broken  = $firstPage[0];
		$last    = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'last');
		$offsets = [];
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->method('findDeletedPageAcrossAllMagicTables')->willReturnCallback(
			static function (ListQuery $page) use (&$offsets, $firstPage, $last): array {
				$offsets[] = $page->offset;
				if ($page->offset === 0) {
					return ['objects' => $firstPage, 'total' => 0];
				}

				return ['objects' => [$last], 'total' => 0];
			}
		);
		$objects->method('delete')->willReturnCallback(
			static function (ObjectEntity $object) use ($broken): ObjectEntity {
				if ($object === $broken) {
					throw new RuntimeException('the table is locked');
				}

				return $object;
			}
		);
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('destroyScope')->willReturn([]);
		$destruction->method('recordDestruction')->willReturn([]);

		$audit  = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$report = $this->purgeOver(destruction: $destruction, audit: $audit, objects: $objects)->sweep(now: new DateTimeImmutable(self::NOW));

		$this->assertSame(expected: ExpiredDeletionPurge::PAGE_SIZE, actual: $report['purged']);
		$this->assertSame(expected: ['row-0' => 'the table is locked'], actual: $report['refused']);
		$this->assertSame(expected: [0, 1], actual: $offsets);
	}//end testAFailingRowDoesNotStopTheSweep()

	/**
	 * The sweep reads the bin as the system, without read rules or the organisation boundary.
	 *
	 * @return void
	 */
	public function testTheSweepReadsTheWholeBin(): void {
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->once())->method('findDeletedPageAcrossAllMagicTables')
			->with(
				$this->callback(callback: static fn (ListQuery $page): bool => $page->limit === 200 && $page->offset === 0),
				['rbac' => false, 'multitenancy' => false]
			)
			->willReturn(['objects' => [], 'total' => 0]);

		$report = $this->purgeOver(
			destruction: $this->createMock(originalClassName: ObjectDestructionInterface::class),
			audit: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		)->sweep(now: new DateTimeImmutable(self::NOW));

		$this->assertSame(expected: ['purged' => 0, 'refused' => []], actual: $report);
	}//end testTheSweepReadsTheWholeBin()

	/**
	 * A purge over the given collaborators; the clocks hold nothing unless a hold reason is given.
	 *
	 * @param ObjectDestructionInterface   $destruction The scope and the record.
	 * @param ObjectAuditRecorderInterface $audit       The audit trail.
	 * @param MagicMapperInterface         $objects     The object tables.
	 * @param string|null                  $hold        The legal hold's reason, when the clocks hold the row.
	 *
	 * @return ExpiredDeletionPurge
	 */
	private function purgeOver(
		ObjectDestructionInterface $destruction,
		ObjectAuditRecorderInterface $audit,
		MagicMapperInterface $objects,
		?string $hold = null
	): ExpiredDeletionPurge {
		$clocks = $this->createStub(originalClassName: RetentionClockRefusalInterface::class);
		$body   = null;
		if ($hold !== null) {
			$body = ['rule' => 'legal-hold', 'message' => $hold];
		}

		$clocks->method('refusalBodyFor')->willReturn($body);
		$schemas = $this->createStub(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ($id === 'gone') {
					throw new RuntimeException('no such schema');
				}

				return new Schema();
			}
		);

		return new ExpiredDeletionPurge(
			records: new PurgeRecords(destruction: $destruction, auditTrail: $audit),
			targets: new PurgeTargets(objects: $objects, guard: new PurgeGuard(clocks: $clocks, schemas: $schemas))
		);
	}//end purgeOver()

	/**
	 * A soft-deleted row with the given purge date, in register reg and the given schema.
	 *
	 * @param string $purgeDate The purge date.
	 * @param string $uuid      The row's uuid.
	 * @param string $schema    The row's schema.
	 *
	 * @return ObjectEntity
	 */
	private static function deleted(string $purgeDate, string $uuid = 'obj-1', string $schema = 'schema-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('reg');
		$object->setSchema($schema);
		$object->setDeleted(['deleted' => '2026-11-01T00:00:00+00:00', 'purgeDate' => $purgeDate]);

		return $object;
	}//end deleted()
}//end class

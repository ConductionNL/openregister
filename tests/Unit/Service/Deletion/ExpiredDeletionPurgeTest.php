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
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\ExpiredDeletionPurge;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use PHPUnit\Framework\TestCase;

/**
 * An expired soft-deleted object is recorded, audited as system.purge and then deleted.
 */
class ExpiredDeletionPurgeTest extends TestCase {
	/**
	 * A due row gets its destruction record and a system.purge row before it is deleted.
	 *
	 * @return void
	 */
	public function testADueRowIsRecordedAuditedThenDeleted(): void {
		$object = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00');
		$order  = [];

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('destructionRefusal')->willReturn(null);
		$destruction->method('destroyScope')->willReturn(['scope' => []]);
		$destruction->expects($this->once())->method('recordDestruction')->willReturnCallback(
			static function (RecordDestructionCommand $command) use (&$order): array {
				$order[] = 'record:' . $command->rule;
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
			static function () use (&$order, $object) {
				$order[] = 'delete';
				return $object;
			}
		);

		$outcome = (new ExpiredDeletionPurge(destruction: $destruction, auditTrail: $audit, objects: $objects))
			->purge(object: $object, schema: null, now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 'purged', actual: $outcome);
		$this->assertSame(expected: ['record:retention-purge', 'audit', 'delete'], actual: $order);
	}//end testADueRowIsRecordedAuditedThenDeleted()

	/**
	 * A row whose date is ahead, or that has none, is left alone without asking anything.
	 *
	 * @return void
	 */
	public function testARowNotYetDueIsLeftAlone(): void {
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->expects($this->never())->method('destructionRefusal');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');
		$purge = new ExpiredDeletionPurge(
			destruction: $destruction,
			auditTrail: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		);
		$now   = new DateTimeImmutable('2026-12-27T00:00:00+00:00');

		$ahead = self::deleted(purgeDate: '2027-01-15T00:00:00+00:00');
		$this->assertSame(expected: 'not-due', actual: $purge->purge(object: $ahead, schema: null, now: $now));
		$this->assertFalse(condition: $purge->isDue(object: self::deleted(purgeDate: 'not a date'), now: $now));
		$this->assertFalse(condition: $purge->isDue(object: new ObjectEntity(), now: $now));
	}//end testARowNotYetDueIsLeftAlone()

	/**
	 * A refused row stays, nothing is audited or deleted, and the refusal is reported.
	 *
	 * @return void
	 */
	public function testARefusedRowStaysAndSaysWhy(): void {
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('destructionRefusal')->willReturn(new DestructionRefusedException(rule: 'legal-hold', reason: 'under legal hold'));
		$destruction->expects($this->never())->method('destroyScope');
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->expects($this->never())->method('writeObjectEvent');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');

		$outcome = (new ExpiredDeletionPurge(destruction: $destruction, auditTrail: $audit, objects: $objects))
			->purge(object: self::deleted(purgeDate: '2026-12-01T00:00:00+00:00'), schema: null, now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertStringStartsWith(prefix: 'refused: ', string: $outcome);
		$this->assertStringContainsString(needle: 'under legal hold', haystack: $outcome);
	}//end testARefusedRowStaysAndSaysWhy()

	/**
	 * The sweep reads the whole bin without read rules, purges the due row, keeps the others and names the refused one.
	 *
	 * @return void
	 */
	public function testTheSweepPurgesTheDueRowsAndReportsTheRefusedOnes(): void {
		$due     = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'due');
		$ahead   = self::deleted(purgeDate: '2027-02-01T00:00:00+00:00', uuid: 'ahead');
		$held    = self::deleted(purgeDate: '2026-12-02T00:00:00+00:00', uuid: 'held');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->once())->method('findDeletedPageAcrossAllMagicTables')
			->with(200, 0, false, false)
			->willReturn(['objects' => [$due, $ahead, $held], 'total' => 3]);
		$objects->expects($this->once())->method('delete')->with($due)->willReturn($due);

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$refusal     = new DestructionRefusedException(rule: 'legal-hold', reason: 'under legal hold');
		$destruction->method('destructionRefusal')->willReturnMap([[$due, null, null], [$held, null, $refusal]]);
		$destruction->method('destroyScope')->willReturn([]);
		$destruction->method('recordDestruction')->willReturn([]);

		$report = (new ExpiredDeletionPurge(
			destruction: $destruction,
			auditTrail: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		))->sweep(now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 1, actual: $report['purged']);
		$this->assertSame(expected: ['held'], actual: array_keys($report['refused']));
		$this->assertStringContainsString(needle: 'under legal hold', haystack: $report['refused']['held']);
	}//end testTheSweepPurgesTheDueRowsAndReportsTheRefusedOnes()

	/**
	 * An orphaned row ahead of the others is refused before any record is
	 * written, and the rows after it are still purged in the same run.
	 *
	 * @return void
	 */
	public function testAnOrphanedRowIsRefusedWithoutRecordsAndTheSweepMovesOn(): void {
		$orphanSchema   = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'no-schema', register: '1', schema: '404');
		$orphanRegister = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'no-register', register: '404', schema: '7');
		$after          = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'after', register: '1', schema: '7');

		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->method('findDeletedPageAcrossAllMagicTables')
			->willReturn(['objects' => [$orphanSchema, $orphanRegister, $after], 'total' => 3]);
		$objects->expects($this->once())->method('delete')->with($after)->willReturn($after);

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('destroyScope')->willReturn([]);
		$recorded = [];
		$destruction->method('recordDestruction')->willReturnCallback(
			static function (RecordDestructionCommand $command) use (&$recorded): array {
				$recorded[] = $command->object->getUuid();
				return [];
			}
		);
		$audited = [];
		$audit   = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->method('writeObjectEvent')->willReturnCallback(
			static function (ObjectAuditEntry $entry) use (&$audited): void {
				$audited[] = $entry->object->getUuid();
			}
		);

		$report = $this->purgeWithMappers(destruction: $destruction, audit: $audit, objects: $objects)
			->sweep(now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 1, actual: $report['purged']);
		$this->assertSame(expected: ['no-schema', 'no-register'], actual: array_keys($report['refused']));
		$this->assertStringContainsString(needle: 'its schema 404 no longer resolves', haystack: $report['refused']['no-schema']);
		$this->assertStringContainsString(needle: 'its register 404 no longer resolves', haystack: $report['refused']['no-register']);
		$this->assertSame(expected: ['after'], actual: $recorded, message: 'no destruction record for an orphaned row');
		$this->assertSame(expected: ['after'], actual: $audited, message: 'no system.purge row for an orphaned row');
	}//end testAnOrphanedRowIsRefusedWithoutRecordsAndTheSweepMovesOn()

	/**
	 * A delete that still fails is reported for that row, and the sweep goes on past it.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsReportedAndTheSweepGoesOn(): void {
		$broken  = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'broken', register: '1', schema: '7');
		$after   = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'after', register: '1', schema: '7');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->once())->method('findDeletedPageAcrossAllMagicTables')
			->willReturn(['objects' => [$broken, $after], 'total' => 2]);
		$deleted = [];
		$objects->method('delete')->willReturnCallback(
			static function (ObjectEntity $object) use (&$deleted): ObjectEntity {
				if ($object->getUuid() === 'broken') {
					throw new Exception('Cannot delete object without register and schema context');
				}

				$deleted[] = $object->getUuid();
				return $object;
			}
		);
		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('destroyScope')->willReturn([]);
		$destruction->method('recordDestruction')->willReturn([]);

		$report = $this->purgeWithMappers(
			destruction: $destruction,
			audit: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		)->sweep(now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 1, actual: $report['purged']);
		$this->assertSame(expected: ['after'], actual: $deleted);
		$this->assertSame(
			expected: ['broken' => 'the purge failed: Cannot delete object without register and schema context'],
			actual: $report['refused']
		);
	}//end testAFailedDeleteIsReportedAndTheSweepGoesOn()

	/**
	 * The purge with mappers that know register 1 and schema 7 only.
	 *
	 * @param ObjectDestructionInterface   $destruction The destruction port.
	 * @param ObjectAuditRecorderInterface $audit       The audit trail.
	 * @param MagicMapperInterface         $objects     The object mapper.
	 *
	 * @return ExpiredDeletionPurge
	 */
	private function purgeWithMappers(
		ObjectDestructionInterface $destruction,
		ObjectAuditRecorderInterface $audit,
		MagicMapperInterface $objects
	): ExpiredDeletionPurge {
		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (int|string $id): Schema {
				if ((string) $id !== '7') {
					throw new Exception('Schema not found');
				}

				return new Schema();
			}
		);
		$registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (int|string $id): Register {
				if ((string) $id !== '1') {
					throw new Exception('Register not found');
				}

				return new Register();
			}
		);

		return new ExpiredDeletionPurge(
			destruction: $destruction,
			auditTrail: $audit,
			objects: $objects,
			schemas: $schemas,
			registers: $registers
		);
	}//end purgeWithMappers()

	/**
	 * A soft-deleted row with the given purge date.
	 *
	 * @param string $purgeDate The purge date.
	 * @param string      $uuid      The row's uuid.
	 * @param string|null $register  The row's register id.
	 * @param string|null $schema    The row's schema id.
	 *
	 * @return ObjectEntity
	 */
	private static function deleted(string $purgeDate, string $uuid = 'obj-1', ?string $register = null, ?string $schema = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister($register);
		$object->setSchema($schema);
		$object->setDeleted(['deleted' => '2026-11-01T00:00:00+00:00', 'purgeDate' => $purgeDate]);

		return $object;
	}//end deleted()
}//end class

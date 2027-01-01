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
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\ExpiredDeletionPurge;
use OCA\OpenRegister\Service\Deletion\PurgeRecords;
use OCA\OpenRegister\Service\Deletion\PurgeTargets;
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
		$destruction->method('systemDestructionRefusal')->willReturn(null);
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

		$outcome = self::purgeOver(destruction: $destruction, audit: $audit, objects: $objects)
			->purge(object: $object, now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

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
		$destruction->expects($this->never())->method('systemDestructionRefusal');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');
		$purge = self::purgeOver(
			destruction: $destruction,
			audit: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		);
		$now   = new DateTimeImmutable('2026-12-27T00:00:00+00:00');

		$ahead = self::deleted(purgeDate: '2027-01-15T00:00:00+00:00');
		$this->assertSame(expected: 'not-due', actual: $purge->purge(object: $ahead, now: $now));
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
		$destruction->method('systemDestructionRefusal')->willReturn(new DestructionRefusedException(rule: 'legal-hold', reason: 'under legal hold'));
		$destruction->expects($this->never())->method('destroyScope');
		$audit = $this->createMock(originalClassName: ObjectAuditRecorderInterface::class);
		$audit->expects($this->never())->method('writeObjectEvent');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->never())->method('delete');

		$outcome = self::purgeOver(destruction: $destruction, audit: $audit, objects: $objects)
			->purge(object: self::deleted(purgeDate: '2026-12-01T00:00:00+00:00'), now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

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
			->with(
				$this->callback(callback: static fn (ListQuery $page): bool => $page->limit === 200 && $page->offset === 0),
				['rbac' => false, 'multitenancy' => false]
			)
			->willReturn(['objects' => [$due, $ahead, $held], 'total' => 3]);
		$objects->expects($this->once())->method('delete')->with($due)->willReturn($due);

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$refusal     = new DestructionRefusedException(rule: 'legal-hold', reason: 'under legal hold');
		$destruction->method('systemDestructionRefusal')->willReturnMap([[$due, null], [$held, $refusal]]);
		$destruction->method('destroyScope')->willReturn([]);
		$destruction->method('recordDestruction')->willReturn([]);

		$report = self::purgeOver(
			destruction: $destruction,
			audit: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		)
			->sweep(now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 1, actual: $report['purged']);
		$this->assertSame(expected: ['held'], actual: array_keys($report['refused']));
		$this->assertStringContainsString(needle: 'under legal hold', haystack: $report['refused']['held']);
	}//end testTheSweepPurgesTheDueRowsAndReportsTheRefusedOnes()

	/**
	 * A row whose delete throws is reported as refused and the rows after it, on the same and the next page, still go.
	 *
	 * @return void
	 */
	public function testARowThatFailsDoesNotStopTheSweep(): void {
		$broken = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'broken');
		$page   = [$broken];
		for ($i = 0; $i < 199; $i++) {
			$page[] = self::deleted(purgeDate: '2027-02-01T00:00:00+00:00', uuid: 'later-' . $i);
		}

		$last    = self::deleted(purgeDate: '2026-12-01T00:00:00+00:00', uuid: 'last');
		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->expects($this->exactly(2))->method('findDeletedPageAcrossAllMagicTables')
			->willReturnOnConsecutiveCalls(['objects' => $page, 'total' => 201], ['objects' => [$last], 'total' => 201]);
		$objects->expects($this->exactly(2))->method('delete')->willReturnCallback(
			static function (ObjectEntity $row) use ($broken) {
				if ($row === $broken) {
					throw new \RuntimeException('schema no longer resolves');
				}

				return $row;
			}
		);

		$destruction = $this->createMock(originalClassName: ObjectDestructionInterface::class);
		$destruction->method('systemDestructionRefusal')->willReturn(null);
		$destruction->method('destroyScope')->willReturn([]);
		$destruction->method('recordDestruction')->willReturn([]);

		$report = self::purgeOver(
			destruction: $destruction,
			audit: $this->createMock(originalClassName: ObjectAuditRecorderInterface::class),
			objects: $objects
		)->sweep(now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertSame(expected: 1, actual: $report['purged']);
		$this->assertSame(expected: ['broken'], actual: array_keys($report['refused']));
		$this->assertStringContainsString(needle: 'schema no longer resolves', haystack: $report['refused']['broken']);
	}//end testARowThatFailsDoesNotStopTheSweep()

	/**
	 * A purge over the given collaborators.
	 *
	 * @param ObjectDestructionInterface   $destruction The refusals, the scope and the record.
	 * @param ObjectAuditRecorderInterface $audit       The audit trail.
	 * @param MagicMapperInterface         $objects     The object tables.
	 *
	 * @return ExpiredDeletionPurge
	 */
	private static function purgeOver(
		ObjectDestructionInterface $destruction,
		ObjectAuditRecorderInterface $audit,
		MagicMapperInterface $objects
	): ExpiredDeletionPurge {
		return new ExpiredDeletionPurge(
			records: new PurgeRecords(destruction: $destruction, auditTrail: $audit),
			targets: new PurgeTargets(objects: $objects)
		);
	}//end purgeOver()

	/**
	 * A soft-deleted row with the given purge date.
	 *
	 * @param string $purgeDate The purge date.
	 * @param string $uuid      The row's uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function deleted(string $purgeDate, string $uuid = 'obj-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setDeleted(['deleted' => '2026-11-01T00:00:00+00:00', 'purgeDate' => $purgeDate]);

		return $object;
	}//end deleted()
}//end class

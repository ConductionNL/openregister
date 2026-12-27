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
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\ChangeWriterInterface;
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
		$audit = $this->createMock(originalClassName: ChangeWriterInterface::class);
		$audit->expects($this->once())->method('createAuditTrail')->with($object, null, 'system.purge')->willReturnCallback(
			static function () use (&$order) {
				$order[] = 'audit';
				return new \OCA\OpenRegister\Db\AuditTrail();
			}
		);
		$objects = $this->createMock(originalClassName: MagicMapper::class);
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
		$objects = $this->createMock(originalClassName: MagicMapper::class);
		$objects->expects($this->never())->method('delete');
		$purge = new ExpiredDeletionPurge(
			destruction: $destruction,
			auditTrail: $this->createMock(originalClassName: ChangeWriterInterface::class),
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
		$audit = $this->createMock(originalClassName: ChangeWriterInterface::class);
		$audit->expects($this->never())->method('createAuditTrail');
		$objects = $this->createMock(originalClassName: MagicMapper::class);
		$objects->expects($this->never())->method('delete');

		$outcome = (new ExpiredDeletionPurge(destruction: $destruction, auditTrail: $audit, objects: $objects))
			->purge(object: self::deleted(purgeDate: '2026-12-01T00:00:00+00:00'), schema: null, now: new DateTimeImmutable('2026-12-27T00:00:00+00:00'));

		$this->assertStringStartsWith(prefix: 'refused: ', string: $outcome);
		$this->assertStringContainsString(needle: 'under legal hold', haystack: $outcome);
	}//end testARefusedRowStaysAndSaysWhy()

	/**
	 * A soft-deleted row with the given purge date.
	 *
	 * @param string $purgeDate The purge date.
	 *
	 * @return ObjectEntity
	 */
	private static function deleted(string $purgeDate): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setDeleted(['deleted' => '2026-11-01T00:00:00+00:00', 'purgeDate' => $purgeDate]);

		return $object;
	}//end deleted()
}//end class

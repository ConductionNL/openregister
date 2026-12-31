<?php

/**
 * DedupeRecordReminderTest
 *
 * Direct tests of NotificationDedupeStateMapper::recordReminder(): a first
 * sighting inserts a row, a later one updates it, a dispatch stamps the
 * moment, and an insert that lost the race reads the winner's row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeState;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\ReminderSighting;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Reminder sightings recorded by {@see NotificationDedupeStateMapper::recordReminder()}.
 */
class DedupeRecordReminderTest extends TestCase {

	/**
	 * A mapper whose row lookup, insert and update are stubbed; recordReminder itself runs for real.
	 *
	 * @return NotificationDedupeStateMapper&MockObject
	 */
	private function mapper(): NotificationDedupeStateMapper&MockObject {
		return $this->createPartialMock(NotificationDedupeStateMapper::class, ['findByKey', 'insert', 'update']);
	}//end mapper()

	/**
	 * The key every test records under.
	 *
	 * @return NotificationDedupeKey
	 */
	private function key(): NotificationDedupeKey {
		return new NotificationDedupeKey(schemaId: 12, ruleKey: 'termijn-herinnering', objectUuid: 'obj-1');
	}//end key()

	/**
	 * A stored row as it was after an earlier sighting.
	 *
	 * @param DateTime $dispatchedAt When it was last dispatched.
	 *
	 * @return NotificationDedupeState
	 */
	private function stored(DateTime $dispatchedAt): NotificationDedupeState {
		$row = new NotificationDedupeState();
		$row->setSchemaId(12);
		$row->setRuleKey('termijn-herinnering');
		$row->setObjectUuid('obj-1');
		$row->setFingerprint('oud');
		$row->setDispatchedAt($dispatchedAt);
		$row->setSeenAt($dispatchedAt);
		$row->setReminderSent(1);

		return $row;
	}//end stored()

	/**
	 * A first sighting inserts a row with the key, the fingerprint, the moment and the progress.
	 *
	 * @return void
	 */
	public function testAFirstSightingInsertsTheRow(): void {
		$now = new DateTime('2026-12-06 09:00:00');
		$mapper = $this->mapper();
		$mapper->method('findByKey')->willReturn(null);
		$mapper->expects($this->never())->method('update');
		$mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$row = $mapper->recordReminder($this->key(), $this->sighting(new ReminderProgress(fingerprint: 'fp-1', sent: 1), $now, true));

		$this->assertSame(12, $row->getSchemaId());
		$this->assertSame('termijn-herinnering', $row->getRuleKey());
		$this->assertSame('obj-1', $row->getObjectUuid());
		$this->assertSame('fp-1', $row->getFingerprint());
		$this->assertSame($now, $row->getSeenAt());
		$this->assertSame($now, $row->getDispatchedAt());
		$this->assertSame(1, $row->getReminderSent());
		$this->assertNull($row->getReminderStopped());
	}//end testAFirstSightingInsertsTheRow()

	/**
	 * A later sighting without a dispatch updates the stored row and keeps its dispatch moment.
	 *
	 * @return void
	 */
	public function testALaterSightingUpdatesAndKeepsTheDispatchMoment(): void {
		$earlier = new DateTime('2026-12-01 09:00:00');
		$now = new DateTime('2026-12-06 09:00:00');
		$stored = $this->stored($earlier);
		$mapper = $this->mapper();
		$mapper->method('findByKey')->willReturn($stored);
		$mapper->expects($this->never())->method('insert');
		$mapper->expects($this->once())->method('update')->with($this->identicalTo($stored))->willReturnArgument(0);

		$row = $mapper->recordReminder($this->key(), $this->sighting(new ReminderProgress(fingerprint: 'fp-2', sent: 3, stopped: 'closed'), $now, false));

		$this->assertSame($stored, $row);
		$this->assertSame('fp-2', $row->getFingerprint());
		$this->assertSame($now, $row->getSeenAt());
		$this->assertSame($earlier, $row->getDispatchedAt());
		$this->assertSame(3, $row->getReminderSent());
		$this->assertSame('closed', $row->getReminderStopped());
	}//end testALaterSightingUpdatesAndKeepsTheDispatchMoment()

	/**
	 * A later sighting that dispatched stamps the new dispatch moment.
	 *
	 * @return void
	 */
	public function testALaterDispatchStampsTheMoment(): void {
		$now = new DateTime('2026-12-06 09:00:00');
		$mapper = $this->mapper();
		$mapper->method('findByKey')->willReturn($this->stored(new DateTime('2026-12-01 09:00:00')));
		$mapper->method('update')->willReturnArgument(0);

		$row = $mapper->recordReminder($this->key(), $this->sighting(new ReminderProgress(fingerprint: 'fp-2', sent: 2), $now, true));

		$this->assertSame($now, $row->getDispatchedAt());
	}//end testALaterDispatchStampsTheMoment()

	/**
	 * An insert that loses the race to a concurrent dispatcher answers the winner's row.
	 *
	 * @return void
	 */
	public function testALostInsertRaceReadsTheWinner(): void {
		$winner = $this->stored(new DateTime('2026-12-06 08:59:59'));
		$mapper = $this->mapper();
		$mapper->method('findByKey')->willReturnOnConsecutiveCalls(null, $winner);
		$mapper->method('insert')->willThrowException($this->dbException(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION));

		$row = $mapper->recordReminder($this->key(), $this->sighting(new ReminderProgress(fingerprint: 'fp-1'), new DateTime(), true));

		$this->assertSame($winner, $row);
	}//end testALostInsertRaceReadsTheWinner()

	/**
	 * Any other insert failure is thrown, even when a row could be read back.
	 *
	 * @return void
	 */
	public function testAnotherInsertFailureIsThrown(): void {
		$failure = $this->dbException(DbException::REASON_DRIVER);
		$mapper = $this->mapper();
		$mapper->method('findByKey')->willReturnOnConsecutiveCalls(null, $this->stored(new DateTime()));
		$mapper->method('insert')->willThrowException($failure);

		$this->expectExceptionObject($failure);
		$mapper->recordReminder($this->key(), $this->sighting(new ReminderProgress(fingerprint: 'fp-1'), new DateTime(), true));
	}//end testAnotherInsertFailureIsThrown()

	/**
	 * A database exception with the given reason.
	 *
	 * @param int $reason The DbException reason.
	 *
	 * @return DbException
	 */
	private function dbException(int $reason): DbException {
		return new class($reason) extends DbException {
			/**
			 * @param int $reason The reason.
			 */
			public function __construct(
				private readonly int $fixedReason,
			) {
				parent::__construct('db');
			}

			/**
			 * @return int The reason.
			 */
			public function getReason(): ?int {
				return $this->fixedReason;
			}
		};
	}//end dbException()

	/**
	 * The reminder sighting of one sweep: the progress, and its fingerprint seen at the moment.
	 *
	 * @param ReminderProgress $progress   The progress to store.
	 * @param DateTime         $now        The evaluation moment.
	 * @param bool             $dispatched Whether the sweep sent a reminder.
	 *
	 * @return ReminderSighting
	 */
	private function sighting(ReminderProgress $progress, DateTime $now, bool $dispatched): ReminderSighting {
		return new ReminderSighting(progress: $progress, seen: new DedupeSighting(fingerprint: $progress->fingerprint, now: $now, dispatched: $dispatched));
	}//end sighting()
}//end class

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\BackgroundJob\ReminderHit;
use OCA\OpenRegister\Notifications\BackgroundJob\ReminderLedger;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeState;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\ReminderSighting;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The reminder's stored state and its dispatch: the key it uses, and that failures are logged.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ReminderLedgerTest extends TestCase {

	private AnnotationNotificationDispatcher&MockObject $dispatcher;

	private NotificationDedupeStateMapper&MockObject $dedupe;

	private LoggerInterface&MockObject $logger;

	private ReminderLedger $ledger;

	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(AnnotationNotificationDispatcher::class);
		$this->dedupe     = $this->createMock(NotificationDedupeStateMapper::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->ledger     = new ReminderLedger(
			delivery: new ScheduledNotificationDelivery($this->dispatcher, $this->dedupe, $this->createMock(IAppConfig::class), $this->logger)
		);
	}//end setUp()

	public function testStoredReadsTheRowOfTheRuleOnTheObject(): void {
		$state = new NotificationDedupeState();
		$state->setFingerprint('f-1');
		$state->setReminderSent(2);
		$this->dedupe->expects($this->once())->method('findByKey')
			->with($this->callback(static fn (NotificationDedupeKey $key): bool => $key->schemaId === 7 && $key->ruleKey === 'chase' && $key->objectUuid === 'u-1'))
			->willReturn($state);

		$progress = $this->ledger->stored(fire: $this->fire(), object: $this->object());

		$this->assertNotNull($progress);
		$this->assertSame('f-1', $progress->fingerprint);
		$this->assertSame(2, $progress->sent);
	}//end testStoredReadsTheRowOfTheRuleOnTheObject()

	public function testStoredIsNullWithoutARow(): void {
		$this->dedupe->method('findByKey')->willReturn(null);

		$this->assertNull($this->ledger->stored(fire: $this->fire(), object: $this->object()));
	}//end testStoredIsNullWithoutARow()

	public function testSentWritesTheProgressAtTheSweepTime(): void {
		$fire     = $this->fire();
		$progress = new ReminderProgress(fingerprint: 'f-1', sent: 1);
		$this->dedupe->expects($this->once())->method('recordReminder')
			->with(
				$this->callback(static fn (NotificationDedupeKey $key): bool => $key->objectUuid === 'u-1'),
				$this->callback(static fn (ReminderSighting $sighting): bool => $sighting->progress === $progress
					&& $sighting->seen->fingerprint === 'f-1'
					&& $sighting->seen->now === $fire->seenAt
					&& $sighting->seen->dispatched === true)
			);
		$this->logger->expects($this->never())->method('warning');

		$this->ledger->sent(hit: new ReminderHit(fire: $fire, object: $this->object()), progress: $progress);
	}//end testSentWritesTheProgressAtTheSweepTime()

	public function testKeepWritesTheProgressAsNotDispatched(): void {
		$fire     = $this->fire();
		$progress = new ReminderProgress(fingerprint: 'f-1', sent: 1);
		$this->dedupe->expects($this->once())->method('recordReminder')
			->with(
				$this->callback(static fn (NotificationDedupeKey $key): bool => $key->ruleKey === 'chase' && $key->objectUuid === 'u-1'),
				$this->callback(static fn (ReminderSighting $sighting): bool => $sighting->progress === $progress
					&& $sighting->seen->fingerprint === 'f-1'
					&& $sighting->seen->now === $fire->seenAt
					&& $sighting->seen->dispatched === false)
			);

		$this->ledger->keep(hit: new ReminderHit(fire: $fire, object: $this->object()), progress: $progress);
	}//end testKeepWritesTheProgressAsNotDispatched()

	public function testALostWriteIsLoggedNotThrown(): void {
		$this->dedupe->method('recordReminder')->willThrowException(new \RuntimeException('db gone'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] reminder "chase" state not stored for object u-1: db gone');

		$this->ledger->keep(hit: new ReminderHit(fire: $this->fire(), object: $this->object()), progress: new ReminderProgress(fingerprint: 'f-1'));
	}//end testALostWriteIsLoggedNotThrown()

	public function testSendDispatchesAsScheduledAndReportsTaken(): void {
		$object  = $this->object();
		$payload = ['notificationName' => 'chase', 'reminderSequence' => 2];
		$this->dispatcher->expects($this->once())->method('dispatch')->with($object, 'scheduled', $payload);

		$this->assertTrue($this->ledger->send(object: $object, payload: $payload));
	}//end testSendDispatchesAsScheduledAndReportsTaken()

	public function testAFailedSendIsLoggedAndReportedNotSent(): void {
		$this->dispatcher->method('dispatch')->willThrowException(new \RuntimeException('no channel'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] reminder "chase" dispatch failed for object u-1: no channel');

		$this->assertFalse($this->ledger->send(object: $this->object(), payload: ['notificationName' => 'chase', 'reminderSequence' => 1]));
	}//end testAFailedSendIsLoggedAndReportedNotSent()

	private function fire(): ScheduledFire {
		$schema = new Schema();
		$schema->setId(7);

		return new ScheduledFire(schema: $schema, name: 'chase', trigger: ['type' => 'scheduled', 'intervalSec' => 60], nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
	}//end fire()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['status' => 'open']);

		return $object;
	}//end object()
}//end class

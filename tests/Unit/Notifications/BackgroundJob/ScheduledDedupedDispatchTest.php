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
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledDedupedDispatch;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeState;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Dispatch for a matching object unless its fingerprint is unchanged.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ScheduledDedupedDispatchTest extends TestCase {

	private AnnotationNotificationDispatcher&MockObject $dispatcher;

	private NotificationDedupeStateMapper&MockObject $dedupe;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(AnnotationNotificationDispatcher::class);
		$this->dedupe     = $this->createMock(NotificationDedupeStateMapper::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
	}//end setUp()

	public function testANewObjectIsDispatchedAndRecordedAsDispatched(): void {
		$this->dedupe->method('findByKey')
			->with($this->callback(static fn (NotificationDedupeKey $key): bool => $key->objectUuid === 'u-1' && $key->ruleKey === 'due'))
			->willReturn(null);
		$this->dispatcher->expects($this->once())->method('dispatch')
			->with($this->isInstanceOf(ObjectEntity::class), 'scheduled', ['notificationName' => 'due']);
		$this->dedupe->expects($this->once())->method('upsert')
			->with($this->anything(), $this->callback(static fn (DedupeSighting $sighting): bool => $sighting->dispatched === true && $sighting->fingerprint === 'fp-new'));

		$fire = $this->dispatch(stored: null);

		$this->assertSame(1, $fire->dispatched);
		$this->assertSame(0, $fire->deduplicated);
	}//end testANewObjectIsDispatchedAndRecordedAsDispatched()

	public function testAChangedFingerprintIsDispatchedAgain(): void {
		$this->dispatcher->expects($this->once())->method('dispatch');

		$this->assertSame(1, $this->dispatch(stored: 'fp-old')->dispatched);
	}//end testAChangedFingerprintIsDispatchedAgain()

	public function testAnUnchangedFingerprintOnlyTouchesTheRow(): void {
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->dedupe->expects($this->once())->method('upsert')
			->with($this->anything(), $this->callback(static fn (DedupeSighting $sighting): bool => $sighting->dispatched === false));

		$fire = $this->dispatch(stored: 'fp-new');

		$this->assertSame(0, $fire->dispatched);
		$this->assertSame(1, $fire->deduplicated);
	}//end testAnUnchangedFingerprintOnlyTouchesTheRow()

	public function testAFailedTouchIsLoggedAndStillCountsAsDeduplicated(): void {
		$this->dedupe->method('upsert')->willThrowException(new \RuntimeException('deadlock'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] Could not touch the dedupe state, the sweep reclaims it', $this->anything());

		$this->assertSame(1, $this->dispatch(stored: 'fp-new')->deduplicated);
	}//end testAFailedTouchIsLoggedAndStillCountsAsDeduplicated()

	public function testAFailedDispatchIsLoggedNotRecordedNotCounted(): void {
		$this->dispatcher->method('dispatch')->willThrowException(new \RuntimeException('mail server down'));
		$this->dedupe->expects($this->never())->method('upsert');
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] dispatch failed for object u-1: mail server down');

		$this->assertSame(0, $this->dispatch(stored: null)->dispatched);
	}//end testAFailedDispatchIsLoggedNotRecordedNotCounted()

	private function dispatch(?string $stored): ScheduledFire {
		if ($stored !== null) {
			$state = new NotificationDedupeState();
			$state->setFingerprint($stored);
			$this->dedupe->method('findByKey')->willReturn($state);
		}

		$schema = new Schema();
		$schema->setId(7);
		$fire = new ScheduledFire(schema: $schema, name: 'due', trigger: ['type' => 'scheduled', 'intervalSec' => 60], nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
		$fire->objectUuid  = 'u-1';
		$fire->fingerprint = 'fp-new';
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$dispatch = new ScheduledDedupedDispatch(
			delivery: new ScheduledNotificationDelivery($this->dispatcher, $this->dedupe, $this->createMock(IAppConfig::class), $this->logger)
		);
		$dispatch->dispatchUnlessUnchanged(fire: $fire, object: $object);

		return $fire;
	}//end dispatch()
}//end class

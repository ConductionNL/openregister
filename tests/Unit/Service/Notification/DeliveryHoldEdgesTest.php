<?php

/**
 * Direct tests for DeliveryHold: keepsRows()/keep(), the missing collaborators and the hold moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Db\QueuedNotification;
use OCA\OpenRegister\Notifications\Db\QueuedNotificationMapper;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\DigestScheduleEvaluator;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDeliveryWindowService;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\QueuedNotification::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\HoldDecision::class)]
final class DeliveryHoldEdgesTest extends TestCase {

	/**
	 * A firing with the given rule spec.
	 *
	 * @param array<string, mixed> $spec The rule spec.
	 *
	 * @return RuleFiring
	 */
	private function firing(array $spec): RuleFiring {
		return new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', $spec, new Schema(), 'object_created'), new ObjectEntity(), []);
	}//end firing()

	/**
	 * Rows are kept only when a queue is wired.
	 *
	 * @return void
	 */
	public function testKeepsRowsOnlyWithAQueue(): void {
		$this->assertFalse((new DeliveryHold())->keepsRows());
		$this->assertTrue((new DeliveryHold(null, null, $this->createMock(QueuedNotificationMapper::class)))->keepsRows());
	}//end testKeepsRowsOnlyWithAQueue()

	/**
	 * keep() inserts the row into the queue once.
	 *
	 * @return void
	 */
	public function testKeepInsertsTheRow(): void {
		$row   = new QueuedNotification();
		$queue = $this->createMock(QueuedNotificationMapper::class);
		$queue->expects($this->once())->method('insert')->with($row)->willReturn($row);

		(new DeliveryHold(null, null, $queue))->keep($row);
	}//end testKeepInsertsTheRow()

	/**
	 * Without a queue keep() does nothing and does not fail.
	 *
	 * @return void
	 */
	public function testKeepWithoutAQueueIsANoOp(): void {
		$hold = new DeliveryHold();
		$hold->keep(new QueuedNotification());

		$this->assertFalse($hold->keepsRows());
	}//end testKeepWithoutAQueueIsANoOp()

	/**
	 * With no window service and no evaluator, nothing is held, even with a digest declared.
	 *
	 * @return void
	 */
	public function testNothingIsHeldWithoutCollaborators(): void {
		$this->assertNull((new DeliveryHold())->decide($this->firing(['digest' => ['at' => '08:00']]), 'alice'));
	}//end testNothingIsHeldWithoutCollaborators()

	/**
	 * A user without a quiet-hours window is not asked whether now is inside it.
	 *
	 * @return void
	 */
	public function testAUserWithoutAWindowIsNotHeld(): void {
		$window = $this->createMock(NotificationDeliveryWindowService::class);
		$window->expects($this->once())->method('getForUser')->with('alice')->willReturn(null);
		$window->expects($this->never())->method('isInsideWindow');

		$this->assertNull((new DeliveryHold($window))->decide($this->firing([]), 'alice'));
	}//end testAUserWithoutAWindowIsNotHeld()

	/**
	 * A digest the evaluator refuses, or one that is not a block, does not hold the message.
	 *
	 * @return void
	 */
	public function testAnInvalidDigestDoesNotHold(): void {
		$evaluator = $this->createMock(DigestScheduleEvaluator::class);
		$evaluator->method('isValidDigestSpec')->willReturn(false);
		$hold = new DeliveryHold(null, $evaluator);

		$this->assertNull($hold->decide($this->firing(['digest' => ['at' => 'soon']]), 'alice'));

		$strict = $this->createMock(DigestScheduleEvaluator::class);
		$strict->expects($this->never())->method('isValidDigestSpec');
		$this->assertNull((new DeliveryHold(null, $strict))->decide($this->firing(['digest' => '08:00']), 'alice'));
	}//end testAnInvalidDigestDoesNotHold()

	/**
	 * The hold carries the clock's moment, and quiet hours are checked at that moment.
	 *
	 * @return void
	 */
	public function testTheHoldCarriesTheClockMoment(): void {
		$moment = new DateTime('2026-03-04 23:30:00', new DateTimeZone('Europe/Amsterdam'));
		$clock  = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn($moment);

		$window = $this->createMock(NotificationDeliveryWindowService::class);
		$window->method('getForUser')->willReturn(['start' => '22:00', 'end' => '07:00']);
		$window->expects($this->once())->method('isInsideWindow')
			->with(['start' => '22:00', 'end' => '07:00'], $this->callback(
				fn (\DateTimeImmutable $now): bool => $now->format(DATE_ATOM) === '2026-03-04T23:30:00+01:00'
			))
			->willReturn(true);

		$decision = (new DeliveryHold($window, null, null, $clock))->decide($this->firing([]), 'alice');

		$this->assertSame(QueuedNotification::REASON_QUIET_HOURS, $decision?->reason);
		$this->assertSame('2026-03-04T23:30:00+01:00', $decision->at->format(DATE_ATOM));
	}//end testTheHoldCarriesTheClockMoment()
}//end class

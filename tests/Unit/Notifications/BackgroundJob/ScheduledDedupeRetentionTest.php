<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledDedupeRetention;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The retention sweep of the scheduled notifications' dedupe rows.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ScheduledDedupeRetentionTest extends TestCase {

	private NotificationDedupeStateMapper&MockObject $dedupe;

	private IAppConfig&MockObject $appConfig;

	protected function setUp(): void {
		parent::setUp();
		$this->dedupe    = $this->createMock(NotificationDedupeStateMapper::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
	}//end setUp()

	public function testRowsSeenBeforeTheConfiguredDaysAreDropped(): void {
		$this->appConfig->method('getValueString')
			->with('openregister', 'notification_dedupe_retention_days', $this->anything())
			->willReturn('10');
		$this->dedupe->expects($this->once())->method('deleteSeenBefore')
			->with($this->callback(static fn (DateTime $cutoff): bool => $cutoff->format('Y-m-d H:i') === '2027-03-06 06:00'));

		$this->retention()->sweep(nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
	}//end testRowsSeenBeforeTheConfiguredDaysAreDropped()

	public function testARetentionOfZeroDaysKeepsEveryRow(): void {
		$this->appConfig->method('getValueString')->willReturn('0');
		$this->dedupe->expects($this->never())->method('deleteSeenBefore');

		$this->retention()->sweep(nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
	}//end testARetentionOfZeroDaysKeepsEveryRow()

	public function testAnUnreadableSettingFallsBackToTheMapperDefault(): void {
		$this->appConfig->method('getValueString')->willThrowException(new \RuntimeException('config down'));
		$days     = NotificationDedupeStateMapper::DEFAULT_RETENTION_DAYS;
		$expected = (new DateTime('2027-03-16 06:00:00'))->modify(sprintf('-%d days', $days))->format('Y-m-d');
		$this->dedupe->expects($this->once())->method('deleteSeenBefore')
			->with($this->callback(static fn (DateTime $cutoff): bool => $cutoff->format('Y-m-d') === $expected));

		$this->retention()->sweep(nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
	}//end testAnUnreadableSettingFallsBackToTheMapperDefault()

	private function retention(): ScheduledDedupeRetention {
		return new ScheduledDedupeRetention(
			delivery: new ScheduledNotificationDelivery(
				$this->createMock(AnnotationNotificationDispatcher::class),
				$this->dedupe,
				$this->appConfig,
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end retention()
}//end class

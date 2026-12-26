<?php

/**
 * Tail tests for ScheduledMessageScheduler: an audit trail that cannot be written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageScheduler;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageTrail;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledSendMoment;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStoreInterface;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failed audit write is logged and never fails the scheduling.
 */
#[CoversClass(ScheduledMessageScheduler::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectAuditEntry::class)]
#[UsesClass(ScheduledMessageTrail::class)]
#[UsesClass(ScheduledSendMoment::class)]
final class ScheduledMessageSchedulerTailTest extends TestCase {

	/**
	 * The message is still stored and answered when the audit trail throws.
	 *
	 * @return void
	 */
	public function testAnAuditFailureIsLoggedAndTheMessageStillScheduled(): void {
		$store = $this->createMock(ScheduledMessageStoreInterface::class);
		$store->expects($this->once())->method('insert')->willReturn('msg-1');
		$audit = $this->createMock(ObjectAuditRecorderInterface::class);
		$audit->method('writeObjectEvent')->willThrowException(new RuntimeException('trail locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ScheduledMessageScheduler] audit entry failed',
			['action' => ScheduledMessageScheduler::AUDIT_SCHEDULED, 'error' => 'trail locked']
		);
		$object = new ObjectEntity();
		$object->setUuid('case-1');

		$scheduler = new ScheduledMessageScheduler(
			$store,
			$this->createMock(TimelineVisibilityService::class),
			new ScheduledMessageTrail($audit, $logger),
			$this->createMock(IUserSession::class)
		);
		$result = $scheduler->schedule(
			['channel' => 'email', 'sendAt' => '2026-11-20T09:00:00+00:00'],
			$object,
			new DateTimeImmutable('2026-11-13T16:00:00+00:00')
		);

		$this->assertSame('msg-1', $result['id']);
		$this->assertSame('email', $result['channel']);
	}//end testAnAuditFailureIsLoggedAndTheMessageStillScheduled()
}//end class

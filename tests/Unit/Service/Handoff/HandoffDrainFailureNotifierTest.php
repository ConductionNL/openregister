<?php

/**
 * HandoffDrainFailureNotifier: telling the requester a queued handoff failed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the handoff drain failure notification.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntryMapperInterface;
use OCA\OpenRegister\Service\Handoff\HandoffDrainFailureNotifier;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffRequesters;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for HandoffDrainFailureNotifier.
 */
class HandoffDrainFailureNotifierTest extends TestCase {

	/**
	 * The notification manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager&MockObject $manager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The unit under test.
	 *
	 * @var HandoffDrainFailureNotifier
	 */
	private HandoffDrainFailureNotifier $notifier;

	/**
	 * Wire the notifier over a mocked notification manager and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->manager  = $this->createMock(IManager::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->notifier = new HandoffDrainFailureNotifier(
			requesters: new HandoffRequesters(
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				notificationManager: $this->manager,
				eventDispatcher: $this->createMock(IEventDispatcher::class)
			),
			ledger: new HandoffLedger(
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				queueMapper: $this->createMock(HandoffQueueEntryMapperInterface::class),
				db: $this->createMock(IDBConnection::class),
				logger: $this->logger
			)
		);
	}

	/**
	 * A failed queue entry 12 of alice's.
	 *
	 * @return HandoffQueueEntry
	 */
	private function entry(): HandoffQueueEntry {
		$entry = new HandoffQueueEntry();
		$entry->setId(12);
		$entry->setRequestingUser('alice');
		$entry->setHandoffId('h-1');
		$entry->setTargetKind('Invoice');
		$entry->setStatus('failed');
		return $entry;
	}

	/**
	 * The requester gets an openregister notification about the entry.
	 *
	 * @return void
	 */
	public function testTheRequesterIsNotified(): void {
		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setApp')->with('openregister');
		$notification->expects($this->once())->method('setUser')->with('alice');
		$notification->expects($this->once())->method('setDateTime');
		$notification->expects($this->once())->method('setObject')->with('handoff_queue_entry', '12');
		$notification->expects($this->once())->method('setSubject')->with(
			'handoff_drain_failed',
			['handoffId' => 'h-1', 'targetKind' => 'Invoice', 'status' => 'failed', 'target' => 'Invoice', 'reason' => 'failed']
		);
		$this->manager->method('createNotification')->willReturn($notification);
		$this->manager->expects($this->once())->method('notify')->with($notification);
		$this->logger->expects($this->never())->method('warning');
		$this->notifier->notifyDrainFailure($this->entry());
	}

	/**
	 * A failing notify is logged as a warning naming the entry, not thrown.
	 *
	 * @return void
	 */
	public function testANotifyFailureIsLogged(): void {
		$this->manager->method('createNotification')->willReturn($this->createMock(INotification::class));
		$this->manager->method('notify')->willThrowException(new RuntimeException('no app'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[HandoffService] Could not notify requester of drain failure',
			$this->callback(static fn (array $context): bool => $context['entry'] === 12 && $context['error'] === 'no app')
		);
		$this->notifier->notifyDrainFailure($this->entry());
	}

	/**
	 * A failure while building the notification is logged too, and nothing is sent.
	 *
	 * @return void
	 */
	public function testABuildFailureIsLogged(): void {
		$this->manager->method('createNotification')->willThrowException(new RuntimeException('no manager'));
		$this->manager->expects($this->never())->method('notify');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['error'] === 'no manager')
		);
		$this->notifier->notifyDrainFailure($this->entry());
	}
}

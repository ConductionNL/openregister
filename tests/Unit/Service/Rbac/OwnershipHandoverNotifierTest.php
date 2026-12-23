<?php

/**
 * OwnershipHandoverNotifier: telling the previous owner a record was handed over.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the ownership handover notification.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectOwnerWriter;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandoverNotifier;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipWriters;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for OwnershipHandoverNotifier.
 */
class OwnershipHandoverNotifierTest extends TestCase {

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
	 * @var OwnershipHandoverNotifier
	 */
	private OwnershipHandoverNotifier $notifier;

	/**
	 * Wire the notifier over a mocked notification manager and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->manager = $this->createMock(IManager::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$this->notifier = new OwnershipHandoverNotifier(
			writers: new OwnershipWriters(
				ownerWriter: $blank(ObjectOwnerWriter::class),
				authorizationWriter: $this->createMock(ObjectAuthorizationWriter::class),
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				notificationManager: $this->manager
			),
			log: new OwnershipLog(logger: $this->logger)
		);
	}

	/**
	 * A record of obj-1, owned by bob before the handover.
	 *
	 * @return OwnedRecord
	 */
	private function record(): OwnedRecord {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setOwner('bob');
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $object);
	}

	/**
	 * The previous owner gets an ownership-changed notification about the object.
	 *
	 * @return void
	 */
	public function testThePreviousOwnerIsNotified(): void {
		$subject = ['newOwner' => 'carol'];
		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setApp')->with('openregister');
		$notification->expects($this->once())->method('setUser')->with('bob');
		$notification->expects($this->once())->method('setDateTime');
		$notification->expects($this->once())->method('setObject')->with('object', 'obj-1');
		$notification->expects($this->once())->method('setSubject')->with(ObjectOwnershipService::NOTIFICATION_SUBJECT, $subject);
		$this->manager->method('createNotification')->willReturn($notification);
		$this->manager->expects($this->once())->method('notify')->with($notification);
		$this->logger->expects($this->never())->method('warning');
		$this->notifier->notifyPreviousOwner($this->record(), $subject);
	}

	/**
	 * A failing notification is logged with the object's uuid, not thrown.
	 *
	 * @return void
	 */
	public function testANotifyFailureIsLogged(): void {
		$this->manager->method('createNotification')->willReturn($this->createMock(INotification::class));
		$this->manager->method('notify')->willThrowException(new RuntimeException('no app'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[ObjectOwnershipService] Could not tell the previous owner about a handover',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'obj-1' && $context['error'] === 'no app')
		);
		$this->notifier->notifyPreviousOwner($this->record(), []);
	}

	/**
	 * The previous owner is the owner when the record was taken, not after a later change.
	 *
	 * @return void
	 */
	public function testThePreviousOwnerIsTakenWhenTheRecordIsMade(): void {
		$record = $this->record();
		$record->object->setOwner('carol');
		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setUser')->with('bob');
		$this->manager->method('createNotification')->willReturn($notification);
		$this->notifier->notifyPreviousOwner($record, []);
	}
}

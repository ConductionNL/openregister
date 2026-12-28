<?php

/**
 * Unit tests for TransferRecordService::recordTransferListEvent().
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-log-all-transfer-actions-in-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * TransferRecordServiceAuditTest.
 */
class TransferRecordServiceAuditTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private EventRecorderInterface&MockObject $recorder;

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->recorder = $this->createMock(EventRecorderInterface::class);
	}//end setUp()

	/**
	 * The named entry is written on the stored list object, with its action and context.
	 *
	 * @return void
	 */
	public function testEntryIsWrittenOnTheStoredList(): void {
		$list = new ObjectEntity();
		$list->setUuid('tl-8');
		$this->objectService->method('find')->willReturn($list);

		$recorded = null;
		$this->recorder->expects($this->once())->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use (&$recorded): AuditTrail {
				$recorded = $event;
				return new AuditTrail();
			}
		);

		$service = new TransferRecordService(objectService: $this->objectService, logger: $this->createMock(LoggerInterface::class), auditRecorder: $this->recorder);
		$written = $service->recordTransferListEvent(uuid: 'tl-8', action: 'archival.transfer_approved', context: ['approvedBy' => 'archivist-1']);

		$this->assertTrue($written);
		$this->assertSame($list, $recorded->object);
		$this->assertSame('archival.transfer_approved', $recorded->action);
		$this->assertSame(['approvedBy' => 'archivist-1'], $recorded->context);
	}//end testEntryIsWrittenOnTheStoredList()

	/**
	 * A list that cannot be found leaves no entry and says so.
	 *
	 * @return void
	 */
	public function testUnknownListWritesNoEntry(): void {
		$this->objectService->method('find')->willThrowException(new \RuntimeException('not found'));
		$this->recorder->expects($this->never())->method('recordObjectEvent');

		$service = new TransferRecordService(objectService: $this->objectService, logger: $this->createMock(LoggerInterface::class), auditRecorder: $this->recorder);

		$this->assertFalse($service->recordTransferListEvent(uuid: 'missing', action: 'archival.transfer_approved'));
	}//end testUnknownListWritesNoEntry()

	/**
	 * Without a recorder the entry cannot be written, and the call reports that.
	 *
	 * @return void
	 */
	public function testMissingRecorderWritesNoEntry(): void {
		$list = new ObjectEntity();
		$list->setUuid('tl-8');
		$this->objectService->method('find')->willReturn($list);

		$service = new TransferRecordService(objectService: $this->objectService, logger: $this->createMock(LoggerInterface::class));

		$this->assertFalse($service->recordTransferListEvent(uuid: 'tl-8', action: 'archival.transfer_approved'));
	}//end testMissingRecorderWritesNoEntry()
}//end class

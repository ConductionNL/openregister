<?php

/**
 * Unit tests for MergeOperationRecord.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergeOperationRecord;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeOperationRecord
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Event\ObjectsMergedEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
final class MergeOperationRecordTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private IEventDispatcher&MockObject $dispatcher;

	private MergeOperationRecord $record;

	protected function setUp(): void {
		$this->objects    = $this->createMock(ObjectOperationsInterface::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$reporting        = new MergeReportingServices($this->dispatcher, $this->createMock(AuditTrailMapperInterface::class), $this->createMock(LoggerInterface::class));
		$this->record     = new MergeOperationRecord(new MergeObjectWrites($this->objects, $reporting));
	}//end setUp()

	public function testMergeOperationReturnsTheStoredOperation(): void {
		$entity = new ObjectEntity();
		$this->objects->method('find')->willReturn($entity);
		$this->assertSame($entity, $this->record->mergeOperation('op-1'));
	}//end testMergeOperationReturnsTheStoredOperation()

	public function testAnUnknownOperationIsRefused(): void {
		$this->objects->method('find')->willReturn(null);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Merge operation not found.');
		$this->record->mergeOperation('nope');
	}//end testAnUnknownOperationIsRefused()

	public function testMarkReversedStampsTheOperationAndSavesIt(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('op-1');
		$entity->setObject(['reversible' => true, 'mergedIntoUuid' => 'b']);
		$this->objects->expects($this->once())->method('saveObject')->willReturnArgument(0);
		$saved = $this->record->markReversed($entity, 'ann');
		$data = $saved->getObject();
		$this->assertFalse($data['reversible']);
		$this->assertSame('ann', $data['reversedBy']);
		$this->assertSame('b', $data['mergedIntoUuid']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $data['reversedAt']));
	}//end testMarkReversedStampsTheOperationAndSavesIt()

	public function testDispatchReversedAnnouncesTheReversalToListeners(): void {
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with($this->callback(
			static fn (ObjectsMergedEvent $event): bool => $event->getSurvivorUuid() === 'b'
				&& $event->getMergedFromUuids() === ['a']
				&& $event->getMergeOperationId() === 'op-1'
				&& $event->isReversal() === true
		));
		$this->record->dispatchReversed(['mergedIntoUuid' => 'b', 'mergedFromUuids' => ['a']], 'op-1');
	}//end testDispatchReversedAnnouncesTheReversalToListeners()
}//end class

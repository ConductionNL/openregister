<?php

/**
 * Deleting one recorded example-set row: why it is refused (no object service, unreadable, under legal hold), that a gone row is fine, and the delete itself.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowDeletes;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowReads;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/example-sets/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowDeletes::class)]
final class ExampleSetRowDeletesTest extends TestCase {

	/**
	 * The row reads.
	 *
	 * @var ExampleSetRowReads&MockObject
	 */
	private ExampleSetRowReads&MockObject $reads;

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $service;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private ExampleSetRowDeletes $deletes;

	private ObjectRef $ref;

	/**
	 * Build the subject over mocked reads with an object service available.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reads = $this->createMock(ExampleSetRowReads::class);
		$this->service = $this->createMock(ObjectOperationsInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->ref = new ObjectRef(register: 2, schema: 'person', id: 'u-1');

		$this->deletes = new ExampleSetRowDeletes(reads: $this->reads, logger: $this->logger);
	}//end setUp()

	/**
	 * Make the object service available and the row read return the given object.
	 *
	 * @param ObjectEntity|null $row The row found.
	 *
	 * @return void
	 */
	private function found(?ObjectEntity $row): void {
		$this->reads->method('objects')->willReturn($this->service);
		$this->reads->method('findUnscoped')->with($this->service, $this->ref)->willReturn($row);
	}//end found()

	/**
	 * Without the object service nothing is read or deleted.
	 *
	 * @return void
	 */
	public function testWithoutObjectService(): void {
		$this->reads->method('objects')->willReturn(null);
		$this->reads->expects($this->never())->method('findUnscoped');

		$this->assertSame('OpenRegister\'s object service is not available', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testWithoutObjectService()

	/**
	 * A row that is already gone is not deleted again and is no error.
	 *
	 * @return void
	 */
	public function testGoneRowIsFine(): void {
		$this->reads->method('objects')->willReturn($this->service);
		$this->reads->method('findUnscoped')->willThrowException(new DoesNotExistException('gone'));
		$this->service->expects($this->never())->method('deleteObject');

		$this->assertSame('', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testGoneRowIsFine()

	/**
	 * A row read as null is not deleted.
	 *
	 * @return void
	 */
	public function testNullRowIsNotDeleted(): void {
		$this->found(row: null);
		$this->service->expects($this->never())->method('deleteObject');

		$this->assertSame('', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testNullRowIsNotDeleted()

	/**
	 * A failed read refuses the delete with the reason, and is logged.
	 *
	 * @return void
	 */
	public function testUnreadableRowIsRefused(): void {
		$this->reads->method('objects')->willReturn($this->service);
		$this->reads->method('findUnscoped')->willThrowException(new RuntimeException('db down'));
		$this->service->expects($this->never())->method('deleteObject');
		$this->logger->expects($this->once())->method('warning')
			->with('OpenRegister: example set read before delete failed', ['schema' => 'person', 'id' => 'u-1', 'reason' => 'db down']);

		$this->assertSame('it could not be read: db down', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testUnreadableRowIsRefused()

	/**
	 * A row under an active legal hold is refused; a released hold is not.
	 *
	 * @return void
	 */
	public function testActiveLegalHoldIsRefused(): void {
		$row = new ObjectEntity();
		$row->setRetention(['legalHold' => ['active' => true]]);
		$this->found(row: $row);
		$this->service->expects($this->never())->method('deleteObject');

		$this->assertSame('it is under an active legal hold', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testActiveLegalHoldIsRefused()

	/**
	 * A found row is deleted in sweep mode, without RBAC or tenancy, by its uuid within its register and schema.
	 *
	 * @return void
	 */
	public function testFoundRowIsDeletedInSweepMode(): void {
		$row = new ObjectEntity();
		$row->setRetention(['legalHold' => ['active' => false]]);
		$this->found(row: $row);
		$this->service->expects($this->once())->method('deleteObject')
			->with(
				$this->callback(
					fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'u-1'
						&& $deletion->target->register === 2
						&& $deletion->target->schema === 'person'
				),
				false,
				false,
				true
			)
			->willReturn(true);

		$this->assertSame('', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testFoundRowIsDeletedInSweepMode()

	/**
	 * A delete that reports false says so.
	 *
	 * @return void
	 */
	public function testDeleteThatDidNotDelete(): void {
		$this->found(row: new ObjectEntity());
		$this->service->method('deleteObject')->willReturn(false);

		$this->assertSame('OpenRegister did not delete it', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testDeleteThatDidNotDelete()

	/**
	 * A delete that throws returns the message and logs it.
	 *
	 * @return void
	 */
	public function testDeleteThatThrows(): void {
		$this->found(row: new ObjectEntity());
		$this->service->method('deleteObject')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('OpenRegister: example set delete failed', ['schema' => 'person', 'id' => 'u-1', 'reason' => 'locked']);

		$this->assertSame('locked', $this->deletes->deleteRecorded(ref: $this->ref));
	}//end testDeleteThatThrows()
}//end class

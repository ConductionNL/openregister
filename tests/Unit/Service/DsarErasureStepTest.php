<?php

/**
 * One DSAR erasure entry: an object that cannot be loaded fails, an archival hold withholds it, otherwise it is stamped and soft-deleted, and a failed write is recorded.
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\DsarErasureRun;
use OCA\OpenRegister\Service\DsarErasureStep;
use OCA\OpenRegister\Service\DsarObjectAccess;
use OCA\OpenRegister\Service\DsarStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\DsarErasureRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\DsarStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\DsarObjectAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\Service\DsarErasureStep::class)]
final class DsarErasureStepTest extends TestCase {

	/**
	 * The object reader.
	 *
	 * @var ObjectReaderInterface&MockObject
	 */
	private ObjectReaderInterface&MockObject $objects;

	/**
	 * The object writer.
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface&MockObject $writer;

	/**
	 * The archival retention guard.
	 *
	 * @var ArchivalRetentionGuard&MockObject
	 */
	private ArchivalRetentionGuard&MockObject $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private DsarErasureStep $step;

	/**
	 * Build the step over mocked stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectReaderInterface::class);
		$this->writer = $this->createMock(ObjectWriterInterface::class);
		$this->guard = $this->createMock(ArchivalRetentionGuard::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$stores = new DsarStores(
			db: $this->createMock(IDBConnection::class),
			access: new DsarObjectAccess(objects: $this->objects, writer: $this->writer),
			vrwMapper: $this->createMock(VerwerkingsactiviteitMapperInterface::class),
			appConfig: $this->createMock(IAppConfig::class)
		);

		$this->step = new DsarErasureStep(stores: $stores, archivalGuard: $this->guard, logger: $this->logger);
	}//end setUp()

	/**
	 * An object with a uuid, register and schema.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('7');
		$object->setSchema('9');

		return $object;
	}//end object()

	/**
	 * The uuid is the identifier when it is set, the numeric id otherwise.
	 *
	 * @return void
	 */
	public function testLoadObjectByEntryPrefersTheUuid(): void {
		$object = $this->object();
		$this->objects->expects($this->exactly(2))->method('findUnscoped')
			->willReturnCallback(fn (string|int $identifier): ObjectEntity => ($identifier === 'u-1' || $identifier === 12) ? $object : throw new RuntimeException('wrong id ' . $identifier));

		$this->assertSame($object, $this->step->loadObjectByEntry(entry: ['object_id' => 12, 'object_uuid' => 'u-1']));
		$this->assertSame($object, $this->step->loadObjectByEntry(entry: ['object_id' => 12, 'object_uuid' => '']));
	}//end testLoadObjectByEntryPrefersTheUuid()

	/**
	 * An entry with neither a uuid nor a non-zero id is not looked up.
	 *
	 * @return void
	 */
	public function testLoadObjectByEntryWithoutIdentifierIsNull(): void {
		$this->objects->expects($this->never())->method('findUnscoped');

		$this->assertNull($this->step->loadObjectByEntry(entry: ['object_id' => 0, 'object_uuid' => '']));
	}//end testLoadObjectByEntryWithoutIdentifierIsNull()

	/**
	 * A missing object is null without a log line; any other failure is null and logged at debug.
	 *
	 * @return void
	 */
	public function testLoadObjectByEntrySwallowsLookupFailures(): void {
		$this->objects->method('findUnscoped')->willReturnCallback(
			fn (string|int $identifier): ObjectEntity => throw ($identifier === 'gone' ? new DoesNotExistException('gone') : new RuntimeException('db down'))
		);
		$this->logger->expects($this->once())->method('debug')
			->with('[DSAR] Failed to load object', ['identifier' => 'broken', 'error' => 'db down']);

		$this->assertNull($this->step->loadObjectByEntry(entry: ['object_id' => 1, 'object_uuid' => 'gone']));
		$this->assertNull($this->step->loadObjectByEntry(entry: ['object_id' => 1, 'object_uuid' => 'broken']));
	}//end testLoadObjectByEntrySwallowsLookupFailures()

	/**
	 * An entry whose object cannot be loaded fails the run and is logged with its reference.
	 *
	 * @return void
	 */
	public function testUnloadableEntryFails(): void {
		$entry = ['object_id' => '3', 'object_uuid' => 'u-3'];
		$this->objects->method('findUnscoped')->willThrowException(new DoesNotExistException('gone'));
		$this->writer->expects($this->never())->method('update');
		$this->logger->expects($this->once())->method('warning')
			->with('[DSAR] Matched object could not be loaded during vergetelheid', ['objectId' => 3, 'objectUuid' => 'u-3']);

		$run = new DsarErasureRun();
		$this->step->eraseOneEntry(entry: $entry, run: $run);

		$this->assertSame([['object' => $entry, 'error' => 'Object could not be loaded for erasure']], $run->failed);
		$this->assertSame([], $run->erased);
	}//end testUnloadableEntryFails()

	/**
	 * An object under an archival hold is withheld, not deleted.
	 *
	 * @return void
	 */
	public function testArchivalHoldWithholdsTheObject(): void {
		$this->objects->method('findUnscoped')->willReturn($this->object());
		$this->guard->method('erasureRefusal')->willReturn(['uuid' => 'u-1', 'reason' => 'retention']);
		$this->writer->expects($this->never())->method('update');

		$run = new DsarErasureRun();
		$this->step->eraseOneEntry(entry: ['object_id' => 1, 'object_uuid' => 'u-1'], run: $run);

		$this->assertSame([['uuid' => 'u-1', 'reason' => 'retention']], $run->withheld);
		$this->assertSame([], $run->erased);
		$this->assertSame([], $run->failed);
	}//end testArchivalHoldWithholdsTheObject()

	/**
	 * An erasable object is stamped with the run's deletion data and activity, written, and listed as erased.
	 *
	 * @return void
	 */
	public function testErasableObjectIsStampedAndWritten(): void {
		$object = $this->object();
		$this->objects->method('findUnscoped')->willReturn($object);
		$this->guard->method('erasureRefusal')->willReturn(null);
		$this->writer->expects($this->once())->method('update')->with($object)->willReturn($object);

		$run = new DsarErasureRun(deletionData: ['reason' => 'dsar']);
		$run->activityUuid = 'act-1';
		$this->step->eraseOneEntry(entry: ['object_id' => 1, 'object_uuid' => 'u-1'], run: $run);

		$this->assertSame([['uuid' => 'u-1', 'register' => '7', 'schema' => '9']], $run->erased);
		$this->assertSame([], $run->failed);
		$this->assertSame(['reason' => 'dsar'], $object->getDeleted());
		$this->assertSame('act-1', $object->getProcessingActivityId());
	}//end testErasableObjectIsStampedAndWritten()

	/**
	 * A failed write fails the entry with the error message and logs it.
	 *
	 * @return void
	 */
	public function testFailedWriteFailsTheEntry(): void {
		$entry = ['object_id' => 4, 'object_uuid' => 'u-1'];
		$this->objects->method('findUnscoped')->willReturn($this->object());
		$this->guard->method('erasureRefusal')->willReturn(null);
		$this->writer->method('update')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('[DSAR] Soft-delete failed during vergetelheid', ['objectId' => 4, 'objectUuid' => 'u-1', 'error' => 'locked']);

		$run = new DsarErasureRun();
		$this->step->eraseOneEntry(entry: $entry, run: $run);

		$this->assertSame([['object' => $entry, 'error' => 'locked']], $run->failed);
		$this->assertSame([], $run->erased);
	}//end testFailedWriteFailsTheEntry()
}//end class

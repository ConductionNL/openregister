<?php

/**
 * Destroying one object of an approved erasure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ErasurePreview;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestroyer;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestroyGuard;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestructionSteps;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRunner;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The guard is asked first; then the scope is destroyed, the destruction recorded and the row deleted.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestroyer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ErasurePreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestructionSteps::class)]
final class ErasureDestroyerTest extends TestCase {

	/**
	 * Destruction.
	 *
	 * @var ObjectDestructionInterface&MockObject
	 */
	private ObjectDestructionInterface&MockObject $destruction;

	/**
	 * The object writer.
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface&MockObject $objects;

	/**
	 * The destroy guard.
	 *
	 * @var ErasureDestroyGuard&MockObject
	 */
	private ErasureDestroyGuard&MockObject $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The object's schema.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * The destroyer under test.
	 *
	 * @var ErasureDestroyer
	 */
	private ErasureDestroyer $destroyer;

	/**
	 * Build the destroyer over mocks; the schema resolver answers one schema.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schema      = new Schema();
		$schemas           = $this->createMock(ErasureSchemaResolver::class);
		$schemas->method('schemaOf')->willReturn($this->schema);
		$this->destruction = $this->createMock(ObjectDestructionInterface::class);
		$this->objects     = $this->createMock(ObjectWriterInterface::class);
		$this->guard       = $this->createMock(ErasureDestroyGuard::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->destroyer   = new ErasureDestroyer(
			steps: new ErasureDestructionSteps(schemas: $schemas, destruction: $this->destruction, objects: $this->objects),
			guard: $this->guard,
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * A refusal from the guard stops everything: nothing is destroyed, recorded or deleted.
	 *
	 * @return void
	 */
	public function testAGuardRefusalDestroysNothing(): void {
		$object = $this->object();
		$this->guard->expects($this->once())->method('refusalFor')->with($object, $this->schema)
			->willReturn(new DestructionRefusedException(rule: 'legal-hold', reason: 'On hold.'));
		$this->destruction->expects($this->never())->method('destroyScope');
		$this->destruction->expects($this->never())->method('recordDestruction');
		$this->objects->expects($this->never())->method('delete');

		$this->assertSame(
			['refused', ['uuid' => 'obj-1', 'rule' => 'legal-hold', 'message' => 'On hold.']],
			$this->destroyer->destroy(object: $object, record: $this->record())
		);
	}//end testAGuardRefusalDestroysNothing()

	/**
	 * An allowed object has its scope destroyed, the destruction recorded with the request, and its row deleted.
	 *
	 * @return void
	 */
	public function testAnAllowedObjectIsDestroyedRecordedAndDeleted(): void {
		$object = $this->object();
		$scope  = ['destroyed' => ['files' => 2, 'timeline' => 1], 'total' => 3];
		$this->guard->method('refusalFor')->willReturn(null);
		$this->destruction->expects($this->once())->method('destroyScope')->with($object, $this->schema)->willReturn($scope);
		$this->destruction->expects($this->once())->method('recordDestruction')->with(
			$this->callback(
				function (RecordDestructionCommand $command) use ($object, $scope): bool {
					$this->assertSame($object, $command->object);
					$this->assertSame($scope, $command->scope);
					$this->assertSame(ErasureRunner::RULE, $command->rule);
					$this->assertSame(
						[
							'dataSubjectRequest' => 'dsr-1',
							'erasurePreview'     => 'preview-1',
							'dataSubject'        => 'bsn-1',
							'approvedBy'         => 'officer',
							'windowWaived'       => true,
						],
						$command->context
					);
					return true;
				}
			)
		)->willReturn([]);
		$this->objects->expects($this->once())->method('delete')->with($object);

		$this->assertSame(
			['destroyed', ['uuid' => 'obj-1', 'scope' => ['files' => 2, 'timeline' => 1], 'total' => 3]],
			$this->destroyer->destroy(object: $object, record: $this->record())
		);
	}//end testAnAllowedObjectIsDestroyedRecordedAndDeleted()

	/**
	 * A scope report without its fields reports an empty scope and a zero total.
	 *
	 * @return void
	 */
	public function testAnEmptyScopeReportIsReportedAsNothing(): void {
		$this->guard->method('refusalFor')->willReturn(null);
		$this->destruction->method('destroyScope')->willReturn([]);

		$this->assertSame(
			['destroyed', ['uuid' => 'obj-1', 'scope' => [], 'total' => 0]],
			$this->destroyer->destroy(object: $this->object(), record: $this->record())
		);
	}//end testAnEmptyScopeReportIsReportedAsNothing()

	/**
	 * A refusal raised while destroying the scope is reported as refused, and the row is kept.
	 *
	 * @return void
	 */
	public function testARefusalDuringDestructionIsReportedAsRefused(): void {
		$this->guard->method('refusalFor')->willReturn(null);
		$this->destruction->method('destroyScope')
			->willThrowException(new DestructionRefusedException(rule: 'window-open', reason: 'Still in the window.'));
		$this->objects->expects($this->never())->method('delete');

		$this->assertSame(
			['refused', ['uuid' => 'obj-1', 'rule' => 'window-open', 'message' => 'Still in the window.']],
			$this->destroyer->destroy(object: $this->object(), record: $this->record())
		);
	}//end testARefusalDuringDestructionIsReportedAsRefused()

	/**
	 * Any other error while recording is reported as failed, and the row is kept.
	 *
	 * @return void
	 */
	public function testAnErrorWhileRecordingIsReportedAsFailed(): void {
		$this->guard->method('refusalFor')->willReturn(null);
		$this->destruction->method('destroyScope')->willReturn([]);
		$this->destruction->method('recordDestruction')->willThrowException(new RuntimeException('log full'));
		$this->objects->expects($this->never())->method('delete');

		$this->assertSame(
			['failed', ['uuid' => 'obj-1', 'error' => 'log full']],
			$this->destroyer->destroy(object: $this->object(), record: $this->record())
		);
	}//end testAnErrorWhileRecordingIsReportedAsFailed()

	/**
	 * A delete that fails after the record was written is reported as failed and logged as an error.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsReportedAndLogged(): void {
		$this->guard->method('refusalFor')->willReturn(null);
		$this->destruction->method('destroyScope')->willReturn([]);
		$this->destruction->expects($this->once())->method('recordDestruction')->willReturn([]);
		$this->objects->method('delete')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('error')->with(
			$this->anything(),
			['uuid' => 'obj-1', 'error' => 'locked']
		);

		$this->assertSame(
			['failed', ['uuid' => 'obj-1', 'error' => 'locked']],
			$this->destroyer->destroy(object: $this->object(), record: $this->record())
		);
	}//end testAFailedDeleteIsReportedAndLogged()

	/**
	 * An object with a uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return $object;
	}//end object()

	/**
	 * An approved preview for a data subject request.
	 *
	 * @return ErasurePreview
	 */
	private function record(): ErasurePreview {
		$record = new ErasurePreview();
		$record->setUuid('preview-1');
		$record->setRequestId('dsr-1');
		$record->setSubject('bsn-1');
		$record->setApprovedBy('officer');

		return $record;
	}//end record()
}//end class

<?php

/**
 * DestructionServices answers the destruction port through its scope service and recorder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use LogicException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Deletion\ApprovedDestructionDelete;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each port method calls one member of the bundle with the same arguments.
 */
final class DestructionServicesPortTest extends TestCase {

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionScopeService&MockObject
	 */
	private DestructionScopeService&MockObject $scope;

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionRecorder&MockObject
	 */
	private DestructionRecorder&MockObject $recorder;

	/**
	 * Collaborator under test.
	 *
	 * @var DestructionServices
	 */
	private DestructionServices $services;

	/**
	 * @var DestroyRightService&MockObject
	 */
	private DestroyRightService $right;

	/**
	 * @var RetentionClockService&MockObject
	 */
	private RetentionClockService $clocks;

	public function testRefusalAsksTheDestroyRightFirst(): void {
		$object  = new ObjectEntity();
		$refusal = new DestructionRefusedException(rule: 'right', reason: 'no');
		$this->right->expects($this->once())->method('refusalFor')->with($object, null)->willReturn($refusal);
		$this->clocks->expects($this->never())->method('refusalFor');

		$this->assertSame($refusal, $this->services->destructionRefusal(object: $object, schema: null));
	}

	public function testRefusalThenAsksTheRetentionClocks(): void {
		$object  = new ObjectEntity();
		$refusal = new DestructionRefusedException(rule: 'clock', reason: 'held');
		$this->right->method('refusalFor')->willReturn(null);
		$this->clocks->expects($this->once())->method('refusalFor')->with($object)->willReturn($refusal);

		$this->assertSame($refusal, $this->services->destructionRefusal(object: $object, schema: null));
	}

	public function testNoRefusalWhenNeitherRefuses(): void {
		$this->right->method('refusalFor')->willReturn(null);
		$this->clocks->method('refusalFor')->willReturn(null);

		$this->assertNull($this->services->destructionRefusal(object: new ObjectEntity(), schema: new Schema()));
	}

	public function testPreviewAsksTheScopeService(): void {
		$object = new ObjectEntity();
		$schema = new Schema();
		$this->scope->expects($this->once())->method('preview')->with($object, $schema)->willReturn(['scope' => ['files']]);

		$this->assertSame(['scope' => ['files']], $this->services->previewDestruction(object: $object, schema: $schema));
	}

	public function testDestroyScopeCarriesOutTheScopeAndPassesItsRefusalOn(): void {
		$object = new ObjectEntity();
		$this->scope->expects($this->once())->method('destroy')->with($object, null)
			->willThrowException(new DestructionRefusedException(rule: 'scope', reason: 'held'));

		$this->expectException(DestructionRefusedException::class);
		$this->services->destroyScope(object: $object, schema: null);
	}

	public function testRecordDestructionWritesThroughTheRecorder(): void {
		$command = new RecordDestructionCommand(object: new ObjectEntity(), scope: [], rule: 'retention');
		$this->recorder->expects($this->once())->method('recordDestruction')->with($command)->willReturn(['id' => 1]);

		$this->assertSame(['id' => 1], $this->services->recordDestruction(command: $command));
	}

	public function testDeleteRunsTheUnscopedDeleteInsideTheRetentionDestructionFrame(): void {
		$frames  = 0;
		$frame   = $this->createMock(RetentionDestructionInterface::class);
		$frame->expects($this->once())->method('run')->willReturnCallback(
			function (callable $operation) use (&$frames): mixed {
				$frames++;
				return $operation();
			}
		);
		$deleter = $this->createMock(DeleteObject::class);
		$deleter->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (DeletionRequest $request, bool $rbac, bool $multitenancy) use (&$frames): bool {
				$this->assertSame(1, $frames, 'The delete runs inside the frame.');
				$this->assertSame(['5', '7', 'u-1', true, null], [$request->register, $request->schema, $request->uuid, $request->options->permanent, $request->options->originalObjectId]);
				$this->assertFalse($rbac);
				$this->assertFalse($multitenancy);
				return true;
			}
		);
		$services = new DestructionServices(scope: $this->scope, recorder: $this->recorder, destroyRight: $this->right, clocks: $this->clocks, approvedDelete: new ApprovedDestructionDelete(deleter: $deleter, retentionDestruction: $frame));

		$this->assertTrue($services->delete(new ObjectDeletion(uuid: 'u-1', target: new ObjectFindTarget(register: '5', schema: '7'), permanent: true)));
	}

	public function testDeletePassesAFailedDeleteOn(): void {
		$deleter = $this->createMock(DeleteObject::class);
		$deleter->method('deleteObject')->willThrowException(new \RuntimeException('locked'));
		$services = new DestructionServices(scope: $this->scope, recorder: $this->recorder, destroyRight: $this->right, clocks: $this->clocks, approvedDelete: new ApprovedDestructionDelete(deleter: $deleter));

		$this->expectExceptionMessage('locked');
		$services->delete(new ObjectDeletion(uuid: 'u-1'));
	}

	public function testDeleteWithoutAFrameUsesTheSharedOneAndClosesIt(): void {
		$shared  = new RetentionDestruction();
		$deleter = $this->createMock(DeleteObject::class);
		$deleter->method('deleteObject')->willReturnCallback(fn (): bool => $shared->isRunning());
		$services = new DestructionServices(scope: $this->scope, recorder: $this->recorder, destroyRight: $this->right, clocks: $this->clocks, approvedDelete: new ApprovedDestructionDelete(deleter: $deleter));

		$this->assertTrue($services->delete(new ObjectDeletion(uuid: 'u-1')));
		$this->assertFalse($shared->isRunning());
	}

	public function testDeleteWithoutADeleterIsALogicError(): void {
		$this->expectException(LogicException::class);
		$this->services->delete(new ObjectDeletion(uuid: 'u-1'));
	}

	protected function setUp(): void {
		$this->scope    = $this->createMock(DestructionScopeService::class);
		$this->recorder = $this->createMock(DestructionRecorder::class);
		$this->right    = $this->createMock(DestroyRightService::class);
		$this->clocks   = $this->createMock(RetentionClockService::class);
		$this->services = new DestructionServices(scope: $this->scope, recorder: $this->recorder, destroyRight: $this->right, clocks: $this->clocks);
	}
}

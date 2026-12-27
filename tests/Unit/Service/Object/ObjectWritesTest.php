<?php

/**
 * ObjectWrites delegates each write to the existing service, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

/**
 * The writer port is a facade: same arguments in, same result or failure out.
 */
final class ObjectWritesTest extends TestCase {

	/**
	 * Collaborator under test.
	 *
	 * @var MagicObjectWriterInterface&MockObject
	 */
	private MagicObjectWriterInterface&MockObject $mapper;

	/**
	 * Collaborator under test.
	 *
	 * @var SaveObjectWriterInterface&MockObject
	 */
	private SaveObjectWriterInterface&MockObject $saver;

	/**
	 * Collaborator under test.
	 *
	 * @var ObjectValidatorInterface&MockObject
	 */
	private ObjectValidatorInterface&MockObject $validator;

	/**
	 * Collaborator under test.
	 *
	 * @var RunLockReleaseInterface&MockObject
	 */
	private RunLockReleaseInterface&MockObject $runLocks;

	/**
	 * Collaborator under test.
	 *
	 * @var MasterRecomputeInterface&MockObject
	 */
	private MasterRecomputeInterface&MockObject $masters;

	/**
	 * Collaborator under test.
	 *
	 * @var ObjectWrites
	 */
	private ObjectWrites $writes;

	public function testUpdateStoresTheObjectThroughTheMapper(): void {
		$object = new ObjectEntity();
		$stored = new ObjectEntity();
		$this->mapper->expects($this->once())->method('update')->with($object)->willReturn($stored);

		$this->assertSame($stored, $this->writes->update(object: $object));
	}

	public function testUpdateRefusesAMapperResultThatIsNotAnObject(): void {
		$this->mapper->method('update')->willReturn($this->createMock(\OCP\AppFramework\Db\Entity::class));

		$this->expectException(\UnexpectedValueException::class);
		$this->expectExceptionMessage('The object mapper stored something other than an object.');
		$this->writes->update(object: new ObjectEntity());
	}

	public function testDeleteDeletesTheObjectThroughTheMapper(): void {
		$object = new ObjectEntity();
		$this->mapper->expects($this->once())->method('delete')->with($object)->willReturn($object);

		$this->writes->delete(object: $object);
	}

	public function testSaveRunsTheSavePathWithTheSameDataAndOptions(): void {
		$options = new ObjectSaveOptions(uuid: "u-1");
		$saved   = new ObjectEntity();
		$this->saver->expects($this->once())->method('saveObject')->with(['title' => 'a'], $options)->willReturn($saved);

		$this->assertSame($saved, $this->writes->save(data: ['title' => 'a'], options: $options));
	}

	public function testSaveUnscopedRunsTheSavePathWithoutRbacOrMultitenancy(): void {
		$options = new ObjectSaveOptions(uuid: "u-1");
		$saved   = new ObjectEntity();
		$this->saver->expects($this->once())->method('saveObject')->with(['title' => 'a'], $options, new ObjectSaveGuards(rbac: false, multitenancy: false))->willReturn($saved);

		$this->assertSame($saved, $this->writes->saveUnscoped(data: ['title' => 'a'], options: $options));
	}

	public function testASaveFailureReachesTheCallerUnchanged(): void {
		$this->saver->method('saveObject')->willThrowException(new RuntimeException('refused'));

		$this->expectExceptionMessage('refused');
		$this->writes->save(data: [], options: new ObjectSaveOptions());
	}

	public function testValidateAsksTheValidatorForTheGivenSchema(): void {
		$result = new ValidationResult(null);
		$this->validator->expects($this->once())->method('validateObject')->with(['a' => 1], 7)->willReturn($result);

		$this->assertSame($result, $this->writes->validate(object: ['a' => 1], schema: 7));
	}

	public function testGenerateErrorMessageAsksTheValidatorForTheSameResult(): void {
		$result = new ValidationResult(null);
		$this->validator->expects($this->once())->method('generateErrorMessage')->with($this->identicalTo($result))->willReturn('title is required');

		$this->assertSame('title is required', $this->writes->generateErrorMessage($result));
	}

	public function testReleaseRunLocksReturnsTheRegistryCount(): void {
		$this->runLocks->expects($this->once())->method('releaseRunLocks')->with('run-1')->willReturn(3);

		$this->assertSame(3, $this->writes->releaseRunLocks(runId: 'run-1'));
	}

	public function testSweepOrphanedRunLocksPassesTheClockAndLimitAndReturnsTheRegistryCount(): void {
		$now = new DateTime('2026-12-10 12:00:00');
		$this->runLocks->expects($this->once())->method('sweepOrphaned')->with($now, 25)->willReturn(4);

		$this->assertSame(4, $this->writes->sweepOrphanedRunLocks(now: $now, limit: 25));
	}

	public function testSweepOrphanedRunLocksKeepsTheRegistryDefaultLimit(): void {
		$this->runLocks->expects($this->once())->method('sweepOrphaned')->with($this->isInstanceOf(DateTime::class), 100)->willReturn(0);

		$this->assertSame(0, $this->writes->sweepOrphanedRunLocks(now: new DateTime()));
	}

	public function testASweepFailureReachesTheCallerUnchanged(): void {
		$this->runLocks->method('sweepOrphaned')->willThrowException(new RuntimeException('lock table locked'));

		$this->expectExceptionMessage('lock table locked');
		$this->writes->sweepOrphanedRunLocks(now: new DateTime());
	}

	public function testRecomputeMasterRecomputesThatMaster(): void {
		$this->masters->expects($this->once())->method('recompute')->with('uuid-1');

		$this->writes->recomputeMaster(objectUuid: 'uuid-1');
	}

	protected function setUp(): void {
		$this->mapper    = $this->createMock(MagicObjectWriterInterface::class);
		$this->saver     = $this->createMock(SaveObjectWriterInterface::class);
		$this->validator = $this->createMock(ObjectValidatorInterface::class);
		$this->runLocks  = $this->createMock(RunLockReleaseInterface::class);
		$this->masters   = $this->createMock(MasterRecomputeInterface::class);
		$this->writes    = new ObjectWrites(
mapper: $this->mapper,
saver: $this->saver,
checks: new ObjectWriteChecks(validator: $this->validator),
runState: new ObjectWriteRunState(runLocks: $this->runLocks, masters: $this->masters)
);
	}
}

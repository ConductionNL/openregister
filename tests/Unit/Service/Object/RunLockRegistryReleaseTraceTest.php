<?php

/**
 * What a released (or unreleasable) run lock leaves behind: the audit entry and the log lines.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RunObjectLock;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RunObjectLockMapperInterface;
use OCA\OpenRegister\Service\Object\ObjectChangeRecording;
use OCA\OpenRegister\Service\Object\RunLockRegistry;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\RegisterSchema;

#[CoversClass(\OCA\OpenRegister\Service\Object\RunLockRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\RunObjectLock::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectChangeRecording::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
final class RunLockRegistryReleaseTraceTest extends TestCase {

	/**
	 * @var RunObjectLockMapperInterface&MockObject
	 */
	private RunObjectLockMapperInterface $registry;

	/**
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface $magic;

	/**
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface $audit;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registry = $this->createMock(RunObjectLockMapperInterface::class);
		$this->magic    = $this->createMock(MagicMapperInterface::class);
		$this->audit    = $this->createMock(AuditTrailMapperInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The subject.
	 *
	 * @return RunLockRegistry
	 */
	private function locks(): RunLockRegistry {
		return new RunLockRegistry(
			registry: $this->registry,
			recording: new ObjectChangeRecording($this->magic, $this->audit, $this->logger, $this->createStub(IEventDispatcher::class))
		);
	}//end locks()

	/**
	 * One padded row of run r-1 on object o-1.
	 *
	 * @return void
	 */
	private function oneRow(): void {
		$row = new RunObjectLock();
		$row->setRunUuid(' r-1 ');
		$row->setObjectUuid(' o-1 ');
		$this->registry->method('findByRun')->with('r-1')->willReturn([$row]);
	}//end oneRow()

	/**
	 * A release reads unscoped by the trimmed uuid, breaks the lock, audits an unlock and logs the ids.
	 *
	 * @return void
	 */
	public function testAReleaseIsAuditedAndLogged(): void {
		$this->oneRow();
		$object = $this->getMockBuilder(ObjectEntity::class)->onlyMethods(['getLockedByRun'])->getMock();
		$object->method('getLockedByRun')->willReturn('r-1');
		$register = new Register();
		$schema   = new Schema();
		$after    = new ObjectEntity();
		$this->magic->expects($this->once())->method('findAcross')
			->with($this->callback(static fn (MagicIdentifierFind $find): bool => $find->identifier === 'o-1' && $find->includeDeleted === true), false, false)
			->willReturn(['object' => $object, 'register' => $register, 'schema' => $schema]);
		$this->magic->expects($this->once())->method('unlockIn')
			->with(new RegisterSchema($register, $schema), new MagicObjectUnlock($object, null, true))
			->willReturn($after);
		$this->audit->expects($this->once())->method('recordChange')->with(
			$this->callback(
				static fn (AuditedChange $change): bool => $change->old === $object && $change->new === $after && $change->action === 'unlock'
			)
		);
		$this->logger->expects($this->once())->method('info')->with(
			'[RunLockRegistry] Released a run lock',
			$this->callback(
				static fn (array $context): bool => array_keys($context) === ['file', 'line', 'runUuid', 'objectUuid']
					&& $context['runUuid'] === 'r-1' && $context['objectUuid'] === 'o-1'
			)
		);

		$this->assertSame(1, $this->locks()->releaseRunLocks(runUuid: 'r-1'));
	}//end testAReleaseIsAuditedAndLogged()

	/**
	 * A failed release logs the ids and the error, in that order.
	 *
	 * @return void
	 */
	public function testAFailedReleaseLogsTheIdsAndTheError(): void {
		$this->oneRow();
		$this->magic->method('findAcross')->willThrowException(new RuntimeException('no table'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[RunLockRegistry] Could not release a run lock',
			$this->callback(
				static fn (array $context): bool => array_keys($context) === ['file', 'line', 'runUuid', 'objectUuid', 'error']
					&& $context['runUuid'] === 'r-1' && $context['objectUuid'] === 'o-1' && $context['error'] === 'no table'
			)
		);

		$this->assertSame(0, $this->locks()->releaseRunLocks(runUuid: 'r-1'));
	}//end testAFailedReleaseLogsTheIdsAndTheError()
}//end class

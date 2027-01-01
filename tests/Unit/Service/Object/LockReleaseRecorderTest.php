<?php

/**
 * Lock Release Recorder Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Service\Object\AdvisoryLockStore;
use OCA\OpenRegister\Service\Object\LockReleaseRecorder;
use OCA\OpenRegister\Service\Object\LockStores;
use OCA\OpenRegister\Service\Object\RunLockRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A release is recorded in order: the displaced run is forgotten, a break is
 * written under its own action, and the unlock row and log always follow.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\LockReleaseRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LockStores::class)]
class LockReleaseRecorderTest extends TestCase {
	/** @var AuditTrailMapperInterface&MockObject */
	private AuditTrailMapperInterface $audit;

	/** @var RunLockRegistry&MockObject */
	private RunLockRegistry $runLocks;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var list<string> */
	private array $events = [];

	/**
	 * Mocks that note the order of their calls.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->events = [];
		$this->audit  = $this->createMock(type: AuditTrailMapperInterface::class);
		$this->audit->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry): void {
				$this->events[] = 'event:' . $entry->action;
			}
		);
		$this->audit->method('recordChange')->willReturnCallback(
			function (AuditedChange $change): AuditTrail {
				$this->events[] = 'change:' . $change->action;

				return new AuditTrail();
			}
		);
		$this->runLocks = $this->createMock(type: RunLockRegistry::class);
		$this->runLocks->method('forget')->willReturnCallback(
			function (string $runUuid, string $objectUuid): void {
				$this->events[] = 'forget:' . $runUuid . ':' . $objectUuid;
			}
		);
		$this->logger = $this->createMock(type: LoggerInterface::class);
		$this->logger->method('info')->willReturnCallback(
			function (string $message): void {
				$this->events[] = 'info:' . $message;
			}
		);
	}//end setUp()

	/**
	 * The recorder over the mocks, with or without the run registry.
	 *
	 * @param bool $withRunLocks Whether the stores carry a run-lock registry.
	 *
	 * @return LockReleaseRecorder
	 */
	private function recorder(bool $withRunLocks=true): LockReleaseRecorder {
		$runLocks = null;
		if ($withRunLocks === true) {
			$runLocks = $this->runLocks;
		}

		$stores = new LockStores(
			magicMapper: $this->createMock(type: MagicMapperInterface::class),
			auditTrailMapper: $this->audit,
			advisory: $this->createMock(type: AdvisoryLockStore::class),
			runLocks: $runLocks
		);

		return new LockReleaseRecorder(stores: $stores, logger: $this->logger);
	}//end recorder()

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
	 * A break forgets the run first, then writes the break event, then the unlock row and log.
	 *
	 * @return void
	 */
	public function testABreakIsRecordedInOrder(): void {
		$this->recorder()->record(
			before: $this->object(),
			after: $this->object(),
			displaced: ['displacedHolder' => 'alice', 'displacedRun' => 'run-9'],
			isBreak: true
		);

		$this->assertSame(
			expected: ['forget:run-9:obj-1', 'event:lock.broken', 'change:unlock', 'info:[LockHandler] Object unlocked successfully'],
			actual: $this->events
		);
	}//end testABreakIsRecordedInOrder()

	/**
	 * A plain release with no run writes only the unlock row and log.
	 *
	 * @return void
	 */
	public function testAPlainReleaseWritesOnlyTheUnlockRow(): void {
		$this->recorder()->record(
			before: $this->object(),
			after: $this->object(),
			displaced: ['displacedHolder' => 'alice', 'displacedRun' => null],
			isBreak: false
		);

		$this->assertSame(expected: ['change:unlock', 'info:[LockHandler] Object unlocked successfully'], actual: $this->events);
	}//end testAPlainReleaseWritesOnlyTheUnlockRow()

	/**
	 * Without a run-lock registry a displaced run is not an error.
	 *
	 * @return void
	 */
	public function testNoRunRegistryMeansNothingToForget(): void {
		$this->recorder(withRunLocks: false)->record(
			before: $this->object(),
			after: $this->object(),
			displaced: ['displacedHolder' => 'alice', 'displacedRun' => 'run-9'],
			isBreak: false
		);

		$this->assertSame(expected: ['change:unlock', 'info:[LockHandler] Object unlocked successfully'], actual: $this->events);
	}//end testNoRunRegistryMeansNothingToForget()
}//end class

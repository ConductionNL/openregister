<?php

/**
 * The guards of RelatedRetentionRecalculationListener that no test executed (unit-test-coverage,
 * error branches): events it does not handle, objects it cannot key a job on, and a schema read
 * that fails after the save already succeeded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\RelatedRetentionRecalculationListener;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface;
use OCP\BackgroundJob\IJobList;
use OCP\DB\Exception as DbException;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Listener\RelatedRetentionRecalculationListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
class RelatedRetentionRecalculationListenerGuardsTest extends TestCase {

	/**
	 * An object with a uuid and a schema, the shape the listener keys a job on.
	 *
	 * @param string|null $uuid   The uuid, or null for an object not stored yet.
	 * @param string      $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private static function object(?string $uuid, string $schema): ObjectEntity {
		$object = new ObjectEntity();
		if ($uuid !== null) {
			$object->setUuid($uuid);
		}

		$object->setSchema($schema);
		$object->setObject(['startdatum' => '2026-01-01']);
		return $object;
	}//end object()

	/**
	 * The listener with a schema mapper, job list and logger the test sets expectations on.
	 *
	 * @return array{0: RelatedRetentionRecalculationListener, 1: SchemaMapperInterface&\PHPUnit\Framework\MockObject\MockObject, 2: IJobList&\PHPUnit\Framework\MockObject\MockObject, 3: LoggerInterface&\PHPUnit\Framework\MockObject\MockObject}
	 */
	private function listener(): array {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$jobs = $this->createMock(IJobList::class);
		$logger = $this->createMock(LoggerInterface::class);
		$listener = new RelatedRetentionRecalculationListener(
			$schemas,
			$this->createStub(DependantRetentionIndexInterface::class),
			$jobs,
			$logger
		);
		return [$listener, $schemas, $jobs, $logger];
	}//end listener()

	public function testAnEventOtherThanAnUpdateReadsAndQueuesNothing(): void {
		[$listener, $schemas, $jobs, $logger] = $this->listener();
		$schemas->expects($this->never())->method('find');
		$jobs->expects($this->never())->method('add');
		$logger->expects($this->never())->method('warning');

		$listener->handle(new ObjectCreatedEvent(self::object('8f1c3a52-0d4e-4b7a-9a61-2c5e7d9b1f30', '5')));
		$listener->handle(new Event());
	}//end testAnEventOtherThanAnUpdateReadsAndQueuesNothing()

	public function testAnObjectWithoutAUuidQueuesNothing(): void {
		[$listener, $schemas, $jobs, $logger] = $this->listener();
		$schemas->expects($this->never())->method('find');
		$jobs->expects($this->never())->method('add');
		$logger->expects($this->never())->method('warning');

		$listener->handle(new ObjectUpdatedEvent(self::object(null, '5'), self::object(null, '5')));
	}//end testAnObjectWithoutAUuidQueuesNothing()

	public function testAnObjectWithoutASchemaQueuesNothing(): void {
		[$listener, $schemas, $jobs, $logger] = $this->listener();
		$schemas->expects($this->never())->method('find');
		$jobs->expects($this->never())->method('add');
		$logger->expects($this->never())->method('warning');

		$uuid = '8f1c3a52-0d4e-4b7a-9a61-2c5e7d9b1f30';
		$listener->handle(new ObjectUpdatedEvent(self::object($uuid, ''), self::object($uuid, '')));
	}//end testAnObjectWithoutASchemaQueuesNothing()

	public function testASchemaThatCannotBeReadIsLoggedAndTheSaveStands(): void {
		[$listener, $schemas, $jobs, $logger] = $this->listener();
		$schemas->expects($this->once())->method('find')->willThrowException(new DbException('connection lost'));
		$jobs->expects($this->never())->method('add');
		$logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd(
				$this->stringContains('8f1c3a52-0d4e-4b7a-9a61-2c5e7d9b1f30'),
				$this->stringContains('connection lost')
			)
		);

		$uuid = '8f1c3a52-0d4e-4b7a-9a61-2c5e7d9b1f30';
		$listener->handle(new ObjectUpdatedEvent(self::object($uuid, '5'), self::object($uuid, '5')));
	}//end testASchemaThatCannotBeReadIsLoggedAndTheSaveStands()
}//end class

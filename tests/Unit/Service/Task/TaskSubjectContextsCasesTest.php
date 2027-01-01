<?php

/**
 * Direct tests for TaskSubjectContexts: the subject context and delivery state of inbox tasks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\PortalTaskDelivery;
use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Task\TaskInboxSubjectSources;
use OCA\OpenRegister\Service\Task\TaskSubjectContexts;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Which subjects are read, how a context row is built, and what a failing source gives back.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSubjectContexts::class)]
#[UsesClass(\OCA\OpenRegister\Db\PortalTaskDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
final class TaskSubjectContextsCasesTest extends TestCase {

	/**
	 * A task on the given subject.
	 *
	 * @param string|null $objectUuid The subject's uuid.
	 * @param string      $uuid       The task's own uuid.
	 *
	 * @return Task
	 */
	private static function task(?string $objectUuid, string $uuid='task-1'): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setObjectUuid($objectUuid);

		return $task;
	}//end task()

	/**
	 * An object whose jsonSerialize() gives the array.
	 *
	 * @param array<string, mixed> $serialised The serialised form.
	 *
	 * @return \JsonSerializable
	 */
	private static function object(array $serialised): \JsonSerializable {
		return new class ($serialised) implements \JsonSerializable {

			/**
			 * @param array<string, mixed> $serialised The serialised form.
			 */
			public function __construct(private readonly array $serialised) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->serialised;
			}
		};
	}//end object()

	/**
	 * Tasks without a subject, or a service without an object reader, give no contexts and read nothing.
	 *
	 * @return void
	 */
	public function testNoSubjectOrNoReaderGivesNoContexts(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->never())->method('findMultiple');
		$withReader = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(objects: $reader), logger: $this->createMock(LoggerInterface::class));

		$this->assertSame([], $withReader->contextsFor(tasks: [self::task(null), self::task('  ')]));

		$withoutReader = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(), logger: $this->createMock(LoggerInterface::class));
		$this->assertSame([], $withoutReader->contextsFor(tasks: [self::task('uuid-1')]));
	}//end testNoSubjectOrNoReaderGivesNoContexts()

	/**
	 * Each subject is read once; a row takes @self first, then the top-level fields, and a trimmed identifier.
	 *
	 * @return void
	 */
	public function testEachSubjectIsReadOnceAndItsRowPrefersSelf(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->once())->method('findMultiple')->with(['uuid-1', 'uuid-2'])->willReturn(
			[
				self::object(
					['@self' => ['id' => 'uuid-1', 'register' => 3, 'schema' => 12, 'name' => 'Kapvergunning'], 'name' => 'ignored', 'identifier' => ' Z-2026-1 ']
				),
				self::object(['id' => 'uuid-2', 'register' => 4, 'schema' => 13, 'title' => 'Melding', 'identifier' => 77]),
			]
		);
		$contexts = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(objects: $reader), logger: $this->createMock(LoggerInterface::class));

		$rows = $contexts->contextsFor(tasks: [self::task(' uuid-1 '), self::task('uuid-2', 'task-2'), self::task('uuid-1', 'task-3')]);

		$this->assertSame(
			[
				'uuid-1' => ['uuid' => 'uuid-1', 'register' => 3, 'schema' => 12, 'title' => 'Kapvergunning', 'identifier' => 'Z-2026-1'],
				'uuid-2' => ['uuid' => 'uuid-2', 'register' => 4, 'schema' => 13, 'title' => 'Melding', 'identifier' => '77'],
			],
			$rows
		);
	}//end testEachSubjectIsReadOnceAndItsRowPrefersSelf()

	/**
	 * An object without an id gives no row, and an identifier that is blank or no string or number is null.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAnIdIsLeftOutAndABadIdentifierIsNull(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->method('findMultiple')->willReturn(
			[
				self::object(['name' => 'Zonder id']),
				self::object(['uuid' => 'uuid-9', 'identifier' => '   ']),
				self::object(['uuid' => 'uuid-8', 'identifier' => ['Z-1']]),
				new \stdClass(),
			]
		);
		$contexts = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(objects: $reader), logger: $this->createMock(LoggerInterface::class));

		$rows = $contexts->contextsFor(tasks: [self::task('uuid-9')]);

		$this->assertSame(['uuid-9', 'uuid-8'], array_keys($rows));
		$this->assertNull($rows['uuid-9']['identifier']);
		$this->assertNull($rows['uuid-8']['identifier']);
		$this->assertNull($rows['uuid-9']['title']);
	}//end testAnObjectWithoutAnIdIsLeftOutAndABadIdentifierIsNull()

	/**
	 * The locator's objects are used first, and only the subjects it did not find are read by uuid.
	 *
	 * @return void
	 */
	public function testTheReaderOnlyReadsWhatTheLocatorDidNotFind(): void {
		$tasks   = [self::task('uuid-1'), self::task('uuid-2', 'task-2')];
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->method('readLocated')->with($tasks)->willReturn(['uuid-1' => self::object(['id' => 'uuid-1', 'name' => 'Gevonden'])]);
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->once())->method('findMultiple')->with(['uuid-2'])->willReturn([self::object(['id' => 'uuid-2', 'name' => 'Gelezen'])]);
		$contexts = new TaskSubjectContexts(
			subjects: new TaskInboxSubjectSources(objects: $reader, locator: $locator),
			logger: $this->createMock(LoggerInterface::class)
		);

		$rows = $contexts->contextsFor(tasks: $tasks);

		$this->assertSame(['Gevonden', 'Gelezen'], array_column($rows, 'title'));
	}//end testTheReaderOnlyReadsWhatTheLocatorDidNotFind()

	/**
	 * When the locator found every subject the reader is not asked.
	 *
	 * @return void
	 */
	public function testALocatorThatFoundEverythingLeavesTheReaderAlone(): void {
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->method('readLocated')->willReturn(['uuid-1' => self::object(['id' => 'uuid-1'])]);
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->never())->method('findMultiple');
		$contexts = new TaskSubjectContexts(
			subjects: new TaskInboxSubjectSources(objects: $reader, locator: $locator),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(['uuid-1'], array_keys($contexts->contextsFor(tasks: [self::task('uuid-1')])));
	}//end testALocatorThatFoundEverythingLeavesTheReaderAlone()

	/**
	 * A failing read is a debug line, and the subjects the locator found are still returned.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndKeepsTheLocatedSubjects(): void {
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->method('readLocated')->willReturn(['uuid-1' => self::object(['id' => 'uuid-1'])]);
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->method('findMultiple')->willThrowException(new RuntimeException('table gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('[TaskInboxService] Could not resolve subject objects: table gone', ['count' => 1]);
		$contexts = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(objects: $reader, locator: $locator), logger: $logger);

		$rows = $contexts->contextsFor(tasks: [self::task('uuid-1'), self::task('uuid-2', 'task-2')]);

		$this->assertSame(['uuid-1'], array_keys($rows));
	}//end testAFailingReadIsLoggedAndKeepsTheLocatedSubjects()

	/**
	 * Without a delivery mapper, or when it fails, the state is "not recorded" with no channels or instants.
	 *
	 * @return void
	 */
	public function testWithoutReadableDeliveriesTheStateIsNotRecorded(): void {
		$notRecorded = ['state' => PortalTaskDelivery::STATE_NOT_RECORDED, 'channels' => [], 'requestedAt' => null, 'deliveredAt' => null];
		$plain = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(), logger: $this->createMock(LoggerInterface::class));
		$this->assertSame($notRecorded, $plain->deliveryState(task: self::task('uuid-1')));

		$deliveries = $this->createMock(PortalTaskDeliveryMapper::class);
		$deliveries->method('findForTask')->willThrowException(new RuntimeException('no table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('[TaskInboxService] Could not read delivery state: no table', ['task' => 'task-7']);
		$failing = new TaskSubjectContexts(subjects: new TaskInboxSubjectSources(deliveries: $deliveries), logger: $logger);

		$this->assertSame($notRecorded, $failing->deliveryState(task: self::task('uuid-1', 'task-7')));
	}//end testWithoutReadableDeliveriesTheStateIsNotRecorded()

	/**
	 * The task's delivery rows, read by its uuid, are summarised: a portal-inbox row that was delivered makes the task
	 * delivered.
	 *
	 * @return void
	 */
	public function testTheTasksDeliveryRowsAreSummarised(): void {
		$row = new PortalTaskDelivery();
		$row->setChannel(PortalTaskDelivery::CHANNEL_PORTAL_INBOX);
		$row->setState(PortalTaskDelivery::STATE_DELIVERED);
		$row->setRequestedAt(new \DateTime('2026-12-01T09:00:00+00:00'));
		$row->setDeliveredAt(new \DateTime('2026-12-01T09:05:00+00:00'));
		$deliveries = $this->createMock(PortalTaskDeliveryMapper::class);
		$deliveries->expects($this->once())->method('findForTask')->with('task-7')->willReturn([$row]);
		$contexts = new TaskSubjectContexts(
			subjects: new TaskInboxSubjectSources(deliveries: $deliveries),
			logger: $this->createMock(LoggerInterface::class)
		);

		$state = $contexts->deliveryState(task: self::task('uuid-1', 'task-7'));

		$this->assertSame(PortalTaskDelivery::summarise(rows: [$row]), $state);
		$this->assertSame(PortalTaskDelivery::STATE_DELIVERED, $state['state']);
		$this->assertSame([PortalTaskDelivery::CHANNEL_PORTAL_INBOX], array_keys($state['channels']));
		$this->assertSame('2026-12-01T09:05:00+00:00', $state['deliveredAt']);
	}//end testTheTasksDeliveryRowsAreSummarised()
}//end class

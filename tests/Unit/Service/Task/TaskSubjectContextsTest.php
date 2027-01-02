<?php

/**
 * TaskSubjectContexts: the inbox's subject rows and portal delivery state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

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

#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
#[UsesClass(\OCA\OpenRegister\Db\PortalTaskDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSubjectContexts::class)]
final class TaskSubjectContextsTest extends TestCase {

	/**
	 * A task about the given object.
	 *
	 * @param string|null $objectUuid The subject uuid.
	 *
	 * @return Task
	 */
	private function task(?string $objectUuid): Task {
		$task = new Task();
		$task->setUuid('task-1');
		$task->setObjectUuid($objectUuid);

		return $task;
	}//end task()

	/**
	 * An object stand-in that serialises to the given array.
	 *
	 * @param array<string, mixed> $data The serialised form.
	 *
	 * @return object
	 */
	private function object(array $data): object {
		return new class($data) implements \JsonSerializable {
			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(
				private readonly array $data,
			) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end object()

	/**
	 * Tasks without a subject, or no object reader, give no contexts.
	 *
	 * @return void
	 */
	public function testNoSubjectsOrNoReaderGiveNoContexts(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');
		$withReader = new TaskSubjectContexts(new TaskInboxSubjectSources(objects: $objects), $this->createMock(LoggerInterface::class));
		$this->assertSame([], $withReader->contextsFor([$this->task(null), $this->task('  ')]));

		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->expects($this->never())->method('readLocated');
		$withoutReader = new TaskSubjectContexts(new TaskInboxSubjectSources(locator: $locator), $this->createMock(LoggerInterface::class));
		$this->assertSame([], $withoutReader->contextsFor([$this->task('obj-1')]));
	}//end testNoSubjectsOrNoReaderGiveNoContexts()

	/**
	 * Located objects are used as they are; only the rest is read, once per uuid, and rows are keyed by uuid.
	 *
	 * @return void
	 */
	public function testLocatedObjectsAreKeptAndTheRestIsReadOnce(): void {
		$tasks = [$this->task('obj-1'), $this->task(' obj-2 '), $this->task('obj-2')];
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->expects($this->once())->method('readLocated')->with($tasks)->willReturn([
			'obj-1' => $this->object(['@self' => ['id' => 'obj-1', 'register' => 3, 'schema' => 7, 'name' => 'Located'], 'identifier' => 42]),
		]);
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->with(['obj-2'])->willReturn([
			$this->object(['uuid' => 'obj-2', 'register' => 4, 'schema' => 8, 'title' => 'Read', 'identifier' => '  ']),
			$this->object(['title' => 'no id at all']),
			new \stdClass(),
		]);

		$contexts = (new TaskSubjectContexts(
			new TaskInboxSubjectSources(objects: $objects, locator: $locator),
			$this->createMock(LoggerInterface::class)
		))->contextsFor($tasks);

		$this->assertSame(
			[
				'obj-1' => ['uuid' => 'obj-1', 'register' => 3, 'schema' => 7, 'title' => 'Located', 'identifier' => '42'],
				'obj-2' => ['uuid' => 'obj-2', 'register' => 4, 'schema' => 8, 'title' => 'Read', 'identifier' => null],
			],
			$contexts
		);
	}//end testLocatedObjectsAreKeptAndTheRestIsReadOnce()

	/**
	 * The top-level id and name are used when @self carries none; a non-scalar identifier is dropped.
	 *
	 * @return void
	 */
	public function testTopLevelFieldsAreTheFallback(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn([
			$this->object(['@self' => 'not an array', 'id' => 'obj-3', 'name' => 'Named', 'title' => 'Titled', 'identifier' => ['x']]),
		]);

		$contexts = (new TaskSubjectContexts(new TaskInboxSubjectSources(objects: $objects), $this->createMock(LoggerInterface::class)))
			->contextsFor([$this->task('obj-3')]);

		$this->assertSame(['uuid' => 'obj-3', 'register' => null, 'schema' => null, 'title' => 'Named', 'identifier' => null], $contexts['obj-3']);
	}//end testTopLevelFieldsAreTheFallback()

	/**
	 * A failing object read is logged at debug level and the located objects are still returned.
	 *
	 * @return void
	 */
	public function testAFailingReadKeepsTheLocatedObjects(): void {
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->method('readLocated')->willReturn(['obj-1' => $this->object(['id' => 'obj-1'])]);
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('db down'), ['count' => 1]);

		$contexts = (new TaskSubjectContexts(new TaskInboxSubjectSources(objects: $objects, locator: $locator), $logger))
			->contextsFor([$this->task('obj-1'), $this->task('obj-2')]);

		$this->assertSame(['obj-1'], array_keys($contexts));
	}//end testAFailingReadKeepsTheLocatedObjects()

	/**
	 * When every subject was located, the reader is not asked.
	 *
	 * @return void
	 */
	public function testEveryLocatedSubjectSkipsTheReader(): void {
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->method('readLocated')->willReturn(['obj-1' => $this->object(['id' => 'obj-1'])]);
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');

		$contexts = (new TaskSubjectContexts(new TaskInboxSubjectSources(objects: $objects, locator: $locator), $this->createMock(LoggerInterface::class)))
			->contextsFor([$this->task('obj-1')]);

		$this->assertSame('obj-1', $contexts['obj-1']['uuid']);
	}//end testEveryLocatedSubjectSkipsTheReader()

	/**
	 * Without a delivery mapper, or when it fails, the state is not recorded.
	 *
	 * @return void
	 */
	public function testDeliveryStateIsNotRecordedWithoutRows(): void {
		$notRecorded = ['state' => PortalTaskDelivery::STATE_NOT_RECORDED, 'channels' => [], 'requestedAt' => null, 'deliveredAt' => null];
		$none = new TaskSubjectContexts(new TaskInboxSubjectSources(), $this->createMock(LoggerInterface::class));
		$this->assertSame($notRecorded, $none->deliveryState($this->task('obj-1')));

		$deliveries = $this->createMock(PortalTaskDeliveryMapper::class);
		$deliveries->method('findForTask')->willThrowException(new RuntimeException('no table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('no table'), ['task' => 'task-1']);
		$failing = new TaskSubjectContexts(new TaskInboxSubjectSources(deliveries: $deliveries), $logger);
		$this->assertSame($notRecorded, $failing->deliveryState($this->task('obj-1')));
	}//end testDeliveryStateIsNotRecordedWithoutRows()

	/**
	 * The task's delivery rows are read by its uuid and summarised.
	 *
	 * @return void
	 */
	public function testDeliveryStateSummarisesTheTasksRows(): void {
		$row = new PortalTaskDelivery();
		$row->setChannel('mail');
		$row->setState(PortalTaskDelivery::STATE_FAILED);
		$deliveries = $this->createMock(PortalTaskDeliveryMapper::class);
		$deliveries->expects($this->once())->method('findForTask')->with('task-1')->willReturn([$row]);

		$state = (new TaskSubjectContexts(new TaskInboxSubjectSources(deliveries: $deliveries), $this->createMock(LoggerInterface::class)))
			->deliveryState($this->task('obj-1'));

		$this->assertSame(PortalTaskDelivery::STATE_FAILED, $state['state']);
		$this->assertSame(['mail'], array_keys($state['channels']));
	}//end testDeliveryStateSummarisesTheTasksRows()
}//end class

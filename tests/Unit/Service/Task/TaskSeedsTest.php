<?php

/**
 * Unit tests for TaskSeeds, the task engine's seed port.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\TaskCalendarCopyRemoverInterface;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCA\OpenRegister\Service\Task\TaskImport;
use OCA\OpenRegister\Service\Task\TaskSeeds;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskState;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSeedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class TaskSeedsTest extends TestCase {

	/**
	 * @var TaskServiceInterface&MockObject
	 */
	private TaskServiceInterface $tasks;

	/**
	 * @var TaskMapper&MockObject
	 */
	private TaskMapper $mapper;

	/**
	 * @var TaskAuditMapperInterface&MockObject
	 */
	private TaskAuditMapperInterface $audit;

	/**
	 * @var TaskCalendarCopyRemoverInterface&MockObject
	 */
	private TaskCalendarCopyRemoverInterface $calendar;

	/**
	 * @var FlowRunMapperInterface&MockObject
	 */
	private FlowRunMapperInterface $runs;

	/**
	 * The port under test.
	 *
	 * @var TaskSeeds
	 */
	private TaskSeeds $seeds;

	/**
	 * Build the port over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks    = $this->createMock(TaskServiceInterface::class);
		$this->mapper   = $this->createMock(TaskMapper::class);
		$this->audit    = $this->createMock(TaskAuditMapperInterface::class);
		$this->calendar = $this->createMock(TaskCalendarCopyRemoverInterface::class);
		$this->runs     = $this->createMock(FlowRunMapperInterface::class);
		$runSeeds       = new FlowRunSeeds(runs: $this->runs, flows: $this->createMock(FlowMapperInterface::class));
		$this->seeds    = new TaskSeeds(tasks: $this->tasks, rows: new \OCA\OpenRegister\Service\Task\TaskSeedRows(mapper: $this->mapper, audit: $this->audit, calendar: $this->calendar), runs: $runSeeds);
	}//end setUp()

	/**
	 * A task with a uuid and a terminal flag.
	 *
	 * @param bool $terminal Whether it is terminal.
	 *
	 * @return Task
	 */
	private static function task(bool $terminal): Task {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('task-1');
		$task->setIsTerminal($terminal);
		$task->setState('completed');
		$task->setPerformerType('user');

		return $task;
	}//end task()

	/**
	 * Seed imports the fields as the actor at the declared moment, and completes a terminal task.
	 *
	 * @return void
	 */
	public function testSeedImportsAndCompletesATerminalTask(): void {
		$task = self::task(terminal: true);
		$this->tasks->expects($this->once())->method('importTask')->with(
			$this->callback(
				static fn (TaskImport $import): bool => $import->data === ['title' => 'Check'] && $import->actor === 'alice'
					&& $import->createdAt?->format('Y-m-d') === '2026-01-02'
			)
		)->willReturn($task);
		$this->mapper->expects($this->once())->method('update')->with($task)->willReturn($task);
		$this->runs->expects($this->never())->method('findByUuid');

		$seeded = $this->seeds->seed(
			row: [
				'fields'      => ['title' => 'Check'],
				'actor'       => 'alice',
				'createdAt'   => new DateTimeImmutable('2026-01-02'),
				'completedAt' => new DateTimeImmutable('2026-01-03'),
				'completedBy' => 'bob',
			]
		);

		$this->assertSame($task, $seeded);
		$this->assertSame('2026-01-03', $task->getCompletedAt()?->format('Y-m-d'));
		$this->assertSame('bob', $task->getCompletedBy());
	}//end testSeedImportsAndCompletesATerminalTask()

	/**
	 * An open task is not completed, whatever the row says.
	 *
	 * @return void
	 */
	public function testSeedLeavesAnOpenTaskOpen(): void {
		$this->tasks->method('importTask')->willReturn(self::task(terminal: false));
		$this->mapper->expects($this->never())->method('update');

		$this->seeds->seed(row: ['fields' => [], 'actor' => 'app', 'completedAt' => new DateTimeImmutable()]);
	}//end testSeedLeavesAnOpenTaskOpen()

	/**
	 * Find answers null for a task that is not there.
	 *
	 * @return void
	 */
	public function testFindIsNullForAMissingTask(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull($this->seeds->find(uuid: 'nope'));
	}//end testFindIsNullForAMissingTask()

	/**
	 * A claim is appended to the task's audit, dated as given.
	 *
	 * @return void
	 */
	public function testRecordClaimAppendsTheClaim(): void {
		$this->mapper->method('findByUuid')->with('task-1')->willReturn(self::task(terminal: false));
		$this->audit->expects($this->once())->method('insert')->with(
			$this->callback(
				static fn (TaskAudit $entry): bool => $entry->getTaskId() === 7 && $entry->getAction() === 'claim'
					&& $entry->getActor() === 'alice' && $entry->getStateAfter() === 'completed'
					&& $entry->getPerformerType() === 'user' && $entry->getAuthorized() === true
					&& $entry->getCreated()?->format('Y-m-d') === '2026-02-03'
			)
		)->willReturnArgument(0);

		$this->seeds->recordClaim(taskUuid: 'task-1', actor: 'alice', claimedAt: new DateTimeImmutable('2026-02-03'));
	}//end testRecordClaimAppendsTheClaim()

	/**
	 * Unseed removes the calendar copy before the row, and counts a missing task as gone.
	 *
	 * @return void
	 */
	public function testUnseedRemovesTheCalendarCopyFirst(): void {
		$task  = self::task(terminal: false);
		$order = [];
		$this->mapper->method('findByUuid')->willReturn($task);
		$this->calendar->method('remove')->willReturnCallback(static function () use (&$order): void {
			$order[] = 'calendar';
		});
		$this->mapper->method('delete')->willReturnCallback(static function (Task $gone) use (&$order): Task {
			$order[] = 'row';
			return $gone;
		});

		$this->assertTrue($this->seeds->unseed(uuid: 'task-1'));
		$this->assertSame(['calendar', 'row'], $order);
	}//end testUnseedRemovesTheCalendarCopyFirst()

	/**
	 * Unseed withdraws the notifications about the removed task, so a refresh that writes it again leaves one
	 * 'Aan jou toegewezen' in the bell, not two; a task whose delete failed keeps its notifications.
	 *
	 * @return void
	 */
	public function testUnseedWithdrawsTheTasksNotifications(): void {
		$bell         = $this->createMock(INotificationManager::class);
		$notification = $this->createMock(INotification::class);
		$runSeeds     = new FlowRunSeeds(runs: $this->runs, flows: $this->createMock(FlowMapperInterface::class));
		$seeds        = new TaskSeeds(tasks: $this->tasks, rows: new \OCA\OpenRegister\Service\Task\TaskSeedRows(mapper: $this->mapper, audit: $this->audit, calendar: $this->calendar, bell: $bell), runs: $runSeeds);
		$this->mapper->method('findByUuid')->willReturn(self::task(terminal: false));
		$bell->method('createNotification')->willReturn($notification);
		$notification->expects($this->once())->method('setApp')->with('openregister')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('object', 'task-1')->willReturnSelf();
		$bell->expects($this->once())->method('markProcessed')->with($notification);

		$this->assertTrue($seeds->unseed(uuid: 'task-1'));
	}//end testUnseedWithdrawsTheTasksNotifications()

	/**
	 * A failed delete withdraws nothing, and a failing withdrawal still reports the task removed.
	 *
	 * @return void
	 */
	public function testUnseedWithdrawsOnlyAfterTheDelete(): void {
		$bell     = $this->createMock(INotificationManager::class);
		$runSeeds = new FlowRunSeeds(runs: $this->runs, flows: $this->createMock(FlowMapperInterface::class));
		$seeds    = new TaskSeeds(tasks: $this->tasks, rows: new \OCA\OpenRegister\Service\Task\TaskSeedRows(mapper: $this->mapper, audit: $this->audit, calendar: $this->calendar, bell: $bell), runs: $runSeeds);
		$this->mapper->method('findByUuid')->willReturn(self::task(terminal: false));
		$this->mapper->method('delete')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('db')),
			self::task(terminal: false)
		);
		$bell->expects($this->once())->method('createNotification')->willThrowException(new RuntimeException('bell'));

		$this->assertFalse($seeds->unseed(uuid: 'task-1'));
		$this->assertTrue($seeds->unseed(uuid: 'task-1'));
	}//end testUnseedWithdrawsOnlyAfterTheDelete()

	/**
	 * Unseed answers true for a task already gone and false when the delete fails.
	 *
	 * @return void
	 */
	public function testUnseedReportsGoneAndFailed(): void {
		$this->mapper->method('findByUuid')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('gone')),
			self::task(terminal: false)
		);
		$this->mapper->method('delete')->willThrowException(new RuntimeException('db'));

		$this->assertTrue($this->seeds->unseed(uuid: 'gone'));
		$this->assertFalse($this->seeds->unseed(uuid: 'task-1'));
	}//end testUnseedReportsGoneAndFailed()

	/**
	 * The key holder is the first task holding the key, null when none does or the read fails.
	 *
	 * @return void
	 */
	public function testKeyHolderIsTheFirstHolderOrNull(): void {
		$this->mapper->method('findByKey')->willReturnCallback(static fn (string $key): array => match ($key) {
			'held'  => [self::task(terminal: false)],
			'free'  => [],
			default => throw new RuntimeException('db'),
		});

		$this->assertSame('task-1', $this->seeds->keyHolder(key: 'held'));
		$this->assertNull($this->seeds->keyHolder(key: 'free'));
		$this->assertNull($this->seeds->keyHolder(key: 'broken'));
	}//end testKeyHolderIsTheFirstHolderOrNull()

	/**
	 * A state TaskState maps is accepted; an unmapped one is refused with TaskState's own message.
	 *
	 * @return void
	 */
	public function testStateRefusalIsTaskStatesOwnAnswer(): void {
		$this->assertSame('', $this->seeds->stateRefusal(state: Task::STATE_AVAILABLE));

		$expected = '';
		try {
			TaskState::normalise(value: 'nonsense');
		} catch (\Throwable $e) {
			$expected = $e->getMessage();
		}

		$this->assertNotSame('', $expected);
		$this->assertSame($expected, $this->seeds->stateRefusal(state: 'nonsense'));
	}//end testStateRefusalIsTaskStatesOwnAnswer()
}//end class

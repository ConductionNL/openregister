<?php

/**
 * TaskSeedRows: completing, auditing, removing and looking up seeded task rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\TaskCalendarCopyRemoverInterface;
use OCA\OpenRegister\Service\Task\TaskSeedRows;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSeedRows::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
class TaskSeedRowsTest extends TestCase {

	/**
	 * The task rows.
	 *
	 * @var TaskMapper&MockObject
	 */
	private TaskMapper&MockObject $mapper;

	/**
	 * The task audit trail.
	 *
	 * @var TaskAuditMapperInterface&MockObject
	 */
	private TaskAuditMapperInterface&MockObject $audit;

	/**
	 * The calendar copies.
	 *
	 * @var TaskCalendarCopyRemoverInterface&MockObject
	 */
	private TaskCalendarCopyRemoverInterface&MockObject $calendar;

	/**
	 * Set up the mocked rows, audit trail and calendar.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(TaskMapper::class);
		$this->audit = $this->createMock(TaskAuditMapperInterface::class);
		$this->calendar = $this->createMock(TaskCalendarCopyRemoverInterface::class);
	}//end setUp()

	/**
	 * The rows under test, with or without a notification manager.
	 *
	 * @param IManager|null $bell The notification manager.
	 *
	 * @return TaskSeedRows
	 */
	private function rows(?IManager $bell=null): TaskSeedRows {
		return new TaskSeedRows($this->mapper, $this->audit, $this->calendar, $bell);
	}//end rows()

	/**
	 * A task with the given uuid, state and terminal flag.
	 *
	 * @param string $uuid     The uuid.
	 * @param bool   $terminal Whether the task is in a terminal state.
	 *
	 * @return Task
	 */
	private static function task(string $uuid, bool $terminal=false): Task {
		$task = new Task();
		$task->setId(42);
		$task->setUuid($uuid);
		$task->setState(Task::STATE_ACTIVE);
		$task->setPerformerType('user');
		$task->setIsTerminal($terminal);

		return $task;
	}//end task()

	/**
	 * A terminal task with a completion moment is completed and saved; any other row is left alone.
	 *
	 * @return void
	 */
	public function testOnlyATerminalTaskWithAMomentIsCompleted(): void {
		$done = self::task('t-1', terminal: true);
		$open = self::task('t-2');
		$this->mapper->expects($this->once())->method('update')->with($done);

		$rows = $this->rows();
		$rows->complete($done, ['completedAt' => new DateTimeImmutable('2026-12-01 10:00:00'), 'completedBy' => 'anna']);
		$rows->complete($open, ['completedAt' => new DateTimeImmutable('2026-12-01 10:00:00')]);
		$rows->complete(self::task('t-3', terminal: true), ['completedAt' => '2026-12-01']);

		$this->assertSame('2026-12-01 10:00:00', $done->getCompletedAt()?->format('Y-m-d H:i:s'));
		$this->assertSame('anna', $done->getCompletedBy());
		$this->assertNull($open->getCompletedAt());
	}//end testOnlyATerminalTaskWithAMomentIsCompleted()

	/**
	 * A claim is written to the audit trail with the task's state, performer type, actor and moment.
	 *
	 * @return void
	 */
	public function testAClaimIsAudited(): void {
		$this->mapper->method('findByUuid')->with('t-1')->willReturn(self::task('t-1'));
		$entries = [];
		$this->audit->expects($this->exactly(2))->method('insert')->willReturnCallback(
			static function (TaskAudit $entry) use (&$entries): TaskAudit {
				$entries[] = $entry;
				return $entry;
			}
		);

		$this->rows()->recordClaim('t-1', 'anna', new DateTimeImmutable('2026-12-02 09:30:00'));
		$this->rows()->recordClaim('t-1', 'bram');

		$this->assertSame(
			[42, 'claim', Task::STATE_ACTIVE, 'anna', 'user', true, '2026-12-02 09:30:00'],
			[
				$entries[0]->getTaskId(), $entries[0]->getAction(), $entries[0]->getStateAfter(), $entries[0]->getActor(),
				$entries[0]->getPerformerType(), $entries[0]->getAuthorized(), $entries[0]->getCreated()?->format('Y-m-d H:i:s'),
			]
		);
		$this->assertSame('bram', $entries[1]->getActor());
		$this->assertInstanceOf(DateTime::class, $entries[1]->getCreated());
	}//end testAClaimIsAudited()

	/**
	 * Unseeding removes the calendar copy and the row and withdraws the task's notifications.
	 *
	 * @return void
	 */
	public function testUnseedingRemovesTheRowAndWithdrawsItsNotifications(): void {
		$task = self::task('t-1');
		$this->mapper->method('findByUuid')->willReturn($task);
		$this->calendar->expects($this->once())->method('remove')->with('t-1');
		$this->mapper->expects($this->once())->method('delete')->with($task);
		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setApp')->with('openregister')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('object', 't-1')->willReturnSelf();
		$bell = $this->createMock(IManager::class);
		$bell->method('createNotification')->willReturn($notification);
		$bell->expects($this->once())->method('markProcessed')->with($notification);

		$this->assertTrue($this->rows($bell)->unseed('t-1'));
	}//end testUnseedingRemovesTheRowAndWithdrawsItsNotifications()

	/**
	 * A task that is already gone counts as unseeded; one that cannot be removed does not; a failing bell does not matter.
	 *
	 * @return void
	 */
	public function testUnseedingAMissingOrStuckTask(): void {
		$this->mapper->method('findByUuid')->willReturnCallback(static function (string $uuid): Task {
			if ($uuid === 'gone') {
				throw new DoesNotExistException('No task');
			}

			return self::task($uuid);
		});
		$this->mapper->method('delete')->willReturnCallback(static function (Task $task): Task {
			if ($task->getUuid() === 'stuck') {
				throw new RuntimeException('locked');
			}

			return $task;
		});
		$bell = $this->createMock(IManager::class);
		$bell->method('createNotification')->willThrowException(new RuntimeException('no bell'));

		$this->assertTrue($this->rows($bell)->unseed('gone'));
		$this->assertFalse($this->rows($bell)->unseed('stuck'));
		$this->assertTrue($this->rows($bell)->unseed('t-1'));
		$this->assertTrue($this->rows()->unseed('t-2'));
	}//end testUnseedingAMissingOrStuckTask()

	/**
	 * The key holder is the first task with that key, or none when no task holds it or the lookup fails.
	 *
	 * @return void
	 */
	public function testTheKeyHolderIsTheFirstTaskWithThatKey(): void {
		$this->mapper->method('findByKey')->willReturnCallback(static function (string $key): array {
			return match ($key) {
				'held' => [self::task('t-7'), self::task('t-8')],
				'free' => [],
				default => throw new RuntimeException('database gone'),
			};
		});

		$this->assertSame('t-7', $this->rows()->keyHolder('held'));
		$this->assertNull($this->rows()->keyHolder('free'));
		$this->assertNull($this->rows()->keyHolder('broken'));
	}//end testTheKeyHolderIsTheFirstTaskWithThatKey()

	/**
	 * A known state has no refusal; an unknown one is refused with the vocabulary's message.
	 *
	 * @return void
	 */
	public function testAnUnknownStateIsRefused(): void {
		$this->assertSame('', $this->rows()->stateRefusal(Task::STATE_ACTIVE));
		$this->assertNotSame('', $this->rows()->stateRefusal('half-done'));
	}//end testAnUnknownStateIsRefused()

	/**
	 * A task is found by uuid, or not at all.
	 *
	 * @return void
	 */
	public function testFindReturnsTheTaskOrNothing(): void {
		$task = self::task('t-1');
		$this->mapper->method('findByUuid')->willReturnCallback(static function (string $uuid) use ($task): Task {
			if ($uuid !== 't-1') {
				throw new DoesNotExistException('No task');
			}

			return $task;
		});

		$this->assertSame($task, $this->rows()->find('t-1'));
		$this->assertNull($this->rows()->find('t-9'));
	}//end testFindReturnsTheTaskOrNothing()
}//end class

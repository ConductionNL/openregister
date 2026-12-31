<?php

/**
 * Unit tests for OverdueOpenTasks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OverdueTaskSourceInterface;
use OCA\OpenRegister\Service\Task\OverdueOpenTasks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Task\OverdueOpenTasks::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
final class OverdueOpenTasksTest extends TestCase {

	/**
	 * The query is the inbox's derived-overdue filter over open tasks, as an admin sweep, in creation order.
	 *
	 * @return void
	 */
	public function testItAsksTheInboxForOpenOverdueTasksAsAnAdminSweep(): void {
		$now      = new DateTime('2026-09-02T09:00:00+00:00');
		$page     = new ListQuery(limit: 200, offset: 400);
		$task     = new Task();
		$captured = null;
		$given    = null;

		$mapper = $this->createMock(TaskMapper::class);
		$mapper->expects(self::once())->method('findInbox')->willReturnCallback(
			static function (TaskInboxCriteria $criteria, ListQuery $listQuery) use (&$captured, &$given, $task): array {
				$captured = $criteria;
				$given    = $listQuery;
				return [$task];
			}
		);

		$source = new OverdueOpenTasks(tasks: $mapper);

		self::assertInstanceOf(OverdueTaskSourceInterface::class, $source);
		self::assertSame([$task], $source->overdueOpenTasks(now: $now, page: $page));
		self::assertSame($page, $given);
		self::assertSame(OverdueOpenTasks::SWEEP_UID, $captured->uid);
		self::assertSame('__openregister_task_sweep__', $captured->uid);
		self::assertTrue($captured->isAdmin);
		self::assertSame(TaskInboxCriteria::SCOPE_ALL, $captured->scope);
		self::assertFalse($captured->isTerminal);
		self::assertSame($now, $captured->overdueAt);
		self::assertSame(TaskInboxCriteria::SORT_CREATED, $captured->sort);
	}//end testItAsksTheInboxForOpenOverdueTasksAsAnAdminSweep()

	/**
	 * A failing query is not swallowed here: the sweep decides what a failure means.
	 *
	 * @return void
	 */
	public function testAFailingQueryReachesTheCaller(): void {
		$mapper = $this->createMock(TaskMapper::class);
		$mapper->method('findInbox')->willThrowException(new RuntimeException('db down'));

		$this->expectException(RuntimeException::class);

		(new OverdueOpenTasks(tasks: $mapper))->overdueOpenTasks(now: new DateTime(), page: new ListQuery(limit: 1, offset: 0));
	}//end testAFailingQueryReachesTheCaller()
}//end class

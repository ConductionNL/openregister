<?php

/**
 * TaskSubstitutionPages reads one batch after the watermark and requeues only after a full page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionPages;
use OCA\OpenRegister\BackgroundJob\TaskSubstitutionJob;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskSubstitutionPages::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class TaskSubstitutionPagesTest extends TestCase {

	/**
	 * A page is the holder's open tasks after the watermark, one batch at most.
	 *
	 * @return void
	 */
	public function testAPageIsOneBatchAfterTheWatermark(): void {
		$page  = [$this->task(id: 8)];
		$tasks = $this->createMock(TaskMapperInterface::class);
		$tasks->expects($this->once())
			->method('findOpenAssignedTo')
			->with('sanne', 7, TaskSubstitutionJob::BATCH)
			->willReturn($page);

		$pages = new TaskSubstitutionPages(tasks: $tasks, jobs: $this->createStub(IJobList::class));

		$this->assertSame($page, $pages->read(holder: 'sanne', after: 7));
	}//end testAPageIsOneBatchAfterTheWatermark()

	/**
	 * A full page queues the job again from its last id, keeping the other arguments.
	 *
	 * @return void
	 */
	public function testAFullPageQueuesTheNextRunFromItsLastId(): void {
		$page = [];
		for ($id = 1; $id <= TaskSubstitutionJob::BATCH; $id++) {
			$page[] = $this->task(id: $id);
		}

		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())
			->method('add')
			->with(TaskSubstitutionJob::class, ['mode' => 'start', 'uid' => 'sanne', 'after' => TaskSubstitutionJob::BATCH]);

		(new TaskSubstitutionPages(tasks: $this->createStub(TaskMapperInterface::class), jobs: $jobs))
			->continueAfter(page: $page, args: ['mode' => 'start', 'uid' => 'sanne', 'after' => 0]);
	}//end testAFullPageQueuesTheNextRunFromItsLastId()

	/**
	 * A page that is not full is the last one: nothing is queued.
	 *
	 * @return void
	 */
	public function testAShortPageQueuesNothing(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		(new TaskSubstitutionPages(tasks: $this->createStub(TaskMapperInterface::class), jobs: $jobs))
			->continueAfter(page: [$this->task(id: 3)], args: ['after' => 0]);
	}//end testAShortPageQueuesNothing()

	/**
	 * A task with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Task The task.
	 */
	private function task(int $id): Task {
		$task = new Task();
		$task->setId($id);

		return $task;
	}//end task()
}//end class

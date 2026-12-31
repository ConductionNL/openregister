<?php

/**
 * TaskService paths that change nothing: no subject locator, no stand-in to return from, no absence to route.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskRelationMapperInterface;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class TaskServiceNoOpPathsTest extends TestCase {

	/**
	 * A service whose task table answers the given task, with no subject locator and no substitution.
	 *
	 * @param Task|null               $task    The task findByUuid answers
	 * @param TaskSubjectLocator|null $locator The subject locator
	 *
	 * @return TaskService
	 */
	private function service(?Task $task=null, ?TaskSubjectLocator $locator=null): TaskService {
		$tasks = $this->createMock(TaskMapper::class);
		if ($task !== null) {
			$tasks->method('findByUuid')->willReturn($task);
		}

		$audits = $this->createMock(TaskAuditMapperInterface::class);
		$audits->expects($this->never())->method('findForTask');

		$services = new TaskLifecycleServices(
			new TaskTables($tasks, $this->createMock(TaskCandidateMapperInterface::class), $this->createMock(TaskRelationMapperInterface::class), $audits),
			new TaskCommit($this->createMock(IDBConnection::class), new NullLogger()),
			new TaskIntake($this->createMock(TaskBuilder::class), null, $locator),
			$this->createMock(TaskPerformerResolver::class)
		);

		$service = (new \ReflectionClass(TaskService::class))->newInstanceWithoutConstructor();
		(function (TaskLifecycleServices $services): void {
			$this->services     = $services;
			$this->substitution = null;
		})->call($service, $services);

		return $service;
	}//end service()

	/**
	 * Without a subject locator the task fields are kept as given.
	 *
	 * @return void
	 */
	public function testWithoutALocatorTheFieldsAreKept(): void {
		$data = ['title' => 'Beoordelen', 'objectUuid' => 'o-1'];

		$this->assertSame($data, (new \ReflectionMethod(TaskService::class, 'locate'))->invoke($this->service(), $data));
	}//end testWithoutALocatorTheFieldsAreKept()

	/**
	 * With a subject locator the task fields are located.
	 *
	 * @return void
	 */
	public function testALocatorLocatesTheFields(): void {
		$locator = $this->createMock(TaskSubjectLocator::class);
		$locator->expects($this->once())->method('withLocation')->with(['title' => 'x'])->willReturn(['title' => 'x', 'location' => 'Utrecht']);

		$located = (new \ReflectionMethod(TaskService::class, 'locate'))->invoke($this->service(null, $locator), ['title' => 'x']);

		$this->assertSame(['title' => 'x', 'location' => 'Utrecht'], $located);
	}//end testALocatorLocatesTheFields()

	/**
	 * A task not held on behalf of anybody has no stand-in to return from.
	 *
	 * @return void
	 */
	public function testATaskWithoutAnAbsentAssigneeStays(): void {
		$task = new Task();
		$task->setState('open');
		$task->setAssignee('bob');

		$this->assertNull($this->service($task)->returnFromStandIn('t-1', 'abs-1'));
	}//end testATaskWithoutAnAbsentAssigneeStays()

	/**
	 * Without a substitution router an open assigned task is not routed.
	 *
	 * @return void
	 */
	public function testWithoutARouterNothingIsSubstituted(): void {
		$task = new Task();
		$task->setState('open');
		$task->setAssignee('alice');

		$this->assertNull($this->service($task)->substituteForAbsence('t-1'));
	}//end testWithoutARouterNothingIsSubstituted()
}//end class

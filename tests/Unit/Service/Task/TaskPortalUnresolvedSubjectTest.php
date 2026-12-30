<?php

/**
 * A portal completion whose acting subject cannot be resolved is denied, and the denial is on the task audit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-portal-task/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskCandidateMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Service\Portal\PortalSubject;
use OCA\OpenRegister\Service\Task\TaskAct;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The step a portal completion takes first (PortalTaskService::completeTask opens the task for the subject's actor),
 * with the real authorization rules and the real audit path.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskAuthorizationService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Portal\PortalSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
class TaskPortalUnresolvedSubjectTest extends TestCase {

	/**
	 * Every audit row written.
	 *
	 * @var array<int, TaskAudit>
	 */
	private array $audited = [];

	/**
	 * The task service over an open external task matched to party bsn-1.
	 *
	 * @param Task $task The task the mapper finds.
	 */
	private function service(Task $task): TaskService {
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByUuid')->willReturn($task);
		$tasks->expects($this->never())->method('updateIfOpen');

		$audits = $this->createMock(TaskAuditMapper::class);
		$audits->method('insert')->willReturnCallback(
			function (TaskAudit $entry): TaskAudit {
				$this->audited[] = $entry;

				return $entry;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		return new TaskService(
			authorization: new TaskAuthorizationService(groupManager: $groups),
			services: new TaskLifecycleServices(
				tables: new TaskTables(
					tasks: $tasks,
					candidates: $this->createMock(TaskCandidateMapper::class),
					relations: $this->createMock(TaskRelationMapper::class),
					audits: $audits
				),
				commit: new TaskCommit(db: $this->createMock(IDBConnection::class), logger: new NullLogger()),
				intake: new TaskIntake(builder: new TaskBuilder()),
				resolver: $this->createMock(TaskPerformerResolver::class)
			)
		);
	}//end service()

	/**
	 * An open portal task matched to party bsn-1.
	 */
	private static function portalTask(): Task {
		$task = new Task();
		$task->setId(9);
		$task->setUuid('t-9');
		$task->setState(Task::STATE_ACTIVE);
		$task->setIsTerminal(false);
		$task->setPerformerType(Task::PERFORMER_EXTERNAL);
		$task->setAssignee(PortalSubject::partyReferenceFor('bsn-1'));

		return $task;
	}//end portalTask()

	/**
	 * Spec scenario: a completion whose acting subject cannot be resolved is denied with a reason, and the denial is on the task audit.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#scenario-an-unresolvable-subject-is-denied
	 */
	public function testAnUnresolvableSubjectIsDeniedAndTheDenialIsAudited(): void {
		$task = self::portalTask();

		try {
			$this->service(task: $task)->openFor(act: new TaskAct(verb: 'complete', actor: (new PortalSubject(subjectRef: '  '))->actor()), uuid: 't-9');
			$this->fail('A subject that resolves to nobody completed the task.');
		} catch (TaskAccessDeniedException $denied) {
			$this->assertStringContainsString('only the matched portal subject may answer', $denied->getMessage());
		}

		$this->assertCount(1, $this->audited);
		$this->assertFalse($this->audited[0]->getAuthorized(), 'the denial is recorded as a denial');
		$this->assertSame('complete', $this->audited[0]->getAction());
		$this->assertStringContainsString('only the matched portal subject may answer', (string)$this->audited[0]->getReason());
		$this->assertSame(Task::STATE_ACTIVE, $task->getState(), 'the task is unchanged');
	}//end testAnUnresolvableSubjectIsDeniedAndTheDenialIsAudited()

	/**
	 * Control: the matched subject passes the same step and nothing is denied.
	 */
	public function testTheMatchedSubjectIsLetThrough(): void {
		$task = self::portalTask();

		$opened = $this->service(task: $task)->openFor(act: new TaskAct(verb: 'complete', actor: (new PortalSubject(subjectRef: 'bsn-1'))->actor()), uuid: 't-9');

		$this->assertSame($task, $opened);
		$this->assertSame([], array_filter($this->audited, static fn (TaskAudit $entry): bool => $entry->getAuthorized() === false));
	}//end testTheMatchedSubjectIsLetThrough()
}//end class

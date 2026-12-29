<?php

/**
 * A notification's decision action carries no authority of its own: a caller who left the pool is denied, audited, and the task is unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-projections/spec.md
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
 * The claim a pool notification offers, through the real TaskService and TaskAuthorizationService.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskAuthorizationService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
class TaskDecisionActionAuthorityTest extends TestCase {

	/**
	 * Every audit row written.
	 *
	 * @var array<int, TaskAudit>
	 */
	private array $audited = [];

	/**
	 * Who is in the `vergunningen` group now.
	 *
	 * @var array<int, string>
	 */
	private array $members = ['alice'];

	/**
	 * The task service over one pooled task, with the real authorization rules.
	 *
	 * @param Task $task The task the mapper finds.
	 */
	private function service(Task $task): TaskService {
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByUuid')->willReturn($task);
		$tasks->method('claim')->willReturn(true);

		$audits = $this->createMock(TaskAuditMapper::class);
		$audits->method('insert')->willReturnCallback(
			function (TaskAudit $entry): TaskAudit {
				$this->audited[] = $entry;

				return $entry;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $groupId): bool => $groupId === 'vergunningen' && in_array($uid, $this->members, true)
		);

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
	 * A pooled task offered to the `vergunningen` group, as its notification announced it.
	 */
	private static function pooledTask(): Task {
		$task = new Task();
		$task->setId(11);
		$task->setUuid('t-11');
		$task->setState(Task::STATE_ENABLED);
		$task->setIsTerminal(false);
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setCandidateGroups(['vergunningen']);
		$task->setRequester('rita');

		return $task;
	}//end pooledTask()

	/**
	 * Spec scenario: a decision action confers no authority. bob was notified, then left the pool; his claim is denied, audited, and the task is unchanged.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#scenario-a-decision-action-confers-no-authority
	 */
	public function testACallerRemovedFromThePoolIsDeniedAndAudited(): void {
		$task = self::pooledTask();
		$this->members = ['alice'];

		try {
			$this->service(task: $task)->claim(uuid: 't-11', actor: 'bob');
			$this->fail('A caller outside the pool claimed the task through the notification action.');
		} catch (TaskAccessDeniedException $denied) {
			$this->assertStringContainsString('not in the task\'s candidate pool', $denied->getMessage());
		}

		$this->assertNull($task->getAssignee(), 'the task is unchanged');
		$this->assertSame(Task::STATE_ENABLED, $task->getState());
		$this->assertCount(1, $this->audited);
		$this->assertFalse($this->audited[0]->getAuthorized());
		$this->assertSame('bob', $this->audited[0]->getActor());
		$this->assertSame('claim', $this->audited[0]->getAction());
	}//end testACallerRemovedFromThePoolIsDeniedAndAudited()

	/**
	 * Control: while bob is still in the pool, the same action goes through.
	 */
	public function testAPoolMemberMayStillClaim(): void {
		$this->members = ['alice', 'bob'];

		$this->service(task: self::pooledTask())->claim(uuid: 't-11', actor: 'bob');

		$this->assertSame([], array_values(array_filter($this->audited, static fn (TaskAudit $entry): bool => $entry->getAuthorized() === false)), 'nothing was denied');
		$this->assertContains('claim', array_map(static fn (TaskAudit $entry): string => (string)$entry->getAction(), $this->audited));
	}//end testAPoolMemberMayStillClaim()
}//end class

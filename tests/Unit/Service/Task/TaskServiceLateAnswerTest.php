<?php

/**
 * A task that ended `expired` accepts a late answer: it is reopened and
 * completed as `received`, the trail shows all three steps, and every other
 * terminal task stays closed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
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
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskSeparationOfDutiesException;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskDecisionGuards;
use OCA\OpenRegister\Service\Task\TaskGuards;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskClosing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskGuards::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskSeparationOfDutiesException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskDecisionGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskSeparationOfDutiesException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskDecisionGuards::class)]
class TaskServiceLateAnswerTest extends TestCase {

	private TaskMapper&MockObject $tasks;

	private TaskAuditMapper&MockObject $audits;

	private TaskAuthorizationService&MockObject $authorization;

	/**
	 * @var array<int, TaskAudit>
	 */
	private array $audited = [];

	protected function setUp(): void {
		parent::setUp();
		$this->tasks = $this->createMock(type: TaskMapper::class);
		$this->audits = $this->createMock(type: TaskAuditMapper::class);
		$this->authorization = $this->createMock(type: TaskAuthorizationService::class);
		$this->audits->method('insert')->willReturnCallback(function (TaskAudit $entry): TaskAudit {
			$this->audited[] = $entry;

			return $entry;
		});
	}//end setUp()

	private function service(?TaskGuards $guards=null): TaskService {
		return new TaskService(
			authorization: $this->authorization,
			services: new TaskLifecycleServices(
				tables: new TaskTables(
					tasks: $this->tasks,
					candidates: $this->createMock(type: TaskCandidateMapper::class),
					relations: $this->createMock(type: TaskRelationMapper::class),
					audits: $this->audits
				),
				commit: new TaskCommit(
					db: $this->createMock(type: IDBConnection::class),
					logger: new NullLogger()
				),
				intake: new TaskIntake(
					builder: new TaskBuilder()
				),
				resolver: $this->createMock(type: TaskPerformerResolver::class)
			),
			guards: $guards
		);
	}//end service()

	private function endedTask(string $state, string $outcome): Task {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-1');
		$task->setState($state);
		$task->setIsTerminal(true);
		$task->setOutcome($outcome);
		$task->setPerformerType(Task::PERFORMER_USER);
		$task->setAssignee('alice');

		return $task;
	}//end endedTask()

	public function testALateAnswerReopensAndCompletesAnExpiredTaskAsReceived(): void {
		$task = $this->endedTask(state: Task::STATE_TERMINATED, outcome: 'expired');
		$this->tasks->method('findByUuid')->willReturn($task);
		$this->tasks->expects(self::once())->method('reopenIfExpired')->willReturn(true);
		$this->tasks->expects(self::once())->method('updateIfOpen')->willReturn(true);

		$result = $this->service()->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'alice'), answer: new TaskAnswer(outcome: 'done', resultText: 'Here it is', comment: 'Sorry, late'));

		self::assertSame(expected: Task::STATE_COMPLETED, actual: $result->getState());
		self::assertSame(expected: 'received', actual: $result->getOutcome());
		self::assertTrue(condition: $result->getIsTerminal());
		self::assertSame(expected: 'Here it is', actual: $result->getResultText());
		self::assertSame(expected: 'alice', actual: $result->getCompletedBy());
		self::assertSame(expected: ['reopen', 'complete'], actual: array_map(static fn (TaskAudit $a): string => (string)$a->getAction(), $this->audited));
		self::assertSame(expected: Task::STATE_ACTIVE, actual: $this->audited[0]->getStateAfter());
		self::assertSame(expected: Task::STATE_COMPLETED, actual: $this->audited[1]->getStateAfter());
	}//end testALateAnswerReopensAndCompletesAnExpiredTaskAsReceived()

	public function testEveryOtherTerminalOutcomeStaysClosed(): void {
		foreach ([[Task::STATE_COMPLETED, 'received'], [Task::STATE_TERMINATED, 'cancelled'], [Task::STATE_COMPLETED, 'rejected']] as [$state, $outcome]) {
			$tasks = $this->createMock(type: TaskMapper::class);
			$tasks->method('findByUuid')->willReturn($this->endedTask(state: $state, outcome: $outcome));
			$tasks->expects(self::never())->method('reopenIfExpired');
			$this->tasks = $tasks;

			try {
				$this->service()->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'alice'), answer: new TaskAnswer(outcome: 'done'));
				self::fail(message: 'reopened a task that ended ' . $outcome);
			} catch (TaskConflictException $refused) {
				self::assertStringContainsString(needle: $outcome, haystack: $refused->getMessage());
			}
		}

		self::assertSame(expected: [], actual: $this->audited);
	}//end testEveryOtherTerminalOutcomeStaysClosed()

	public function testAnOpenTaskIsNotAcceptedAsALateAnswer(): void {
		$open = $this->endedTask(state: Task::STATE_ACTIVE, outcome: 'expired');
		$open->setIsTerminal(false);
		$this->tasks->method('findByUuid')->willReturn($open);
		$this->tasks->expects(self::never())->method('reopenIfExpired');

		$this->expectException(exception: TaskConflictException::class);
		$this->service()->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'alice'), answer: new TaskAnswer(outcome: 'done'));
	}//end testAnOpenTaskIsNotAcceptedAsALateAnswer()

	public function testACallerWithoutRightsIsRefusedBeforeAnythingChanges(): void {
		$this->tasks->method('findByUuid')->willReturn($this->endedTask(state: Task::STATE_TERMINATED, outcome: 'expired'));
		$this->authorization->method('assertMay')->willThrowException(new TaskAccessDeniedException(message: 'not yours'));
		$this->tasks->expects(self::never())->method('reopenIfExpired');

		try {
			$this->service()->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'mallory'), answer: new TaskAnswer(outcome: 'done'));
			self::fail(message: 'a stranger answered late');
		} catch (TaskAccessDeniedException $denied) {
			self::assertSame(expected: 'not yours', actual: $denied->getMessage());
		}

		self::assertCount(expectedCount: 1, haystack: $this->audited, message: 'the denial is audited');
		self::assertFalse(condition: $this->audited[0]->getAuthorized());
	}//end testACallerWithoutRightsIsRefusedBeforeAnythingChanges()

	public function testALostReopeningRaceIsAConflict(): void {
		$this->tasks->method('findByUuid')->willReturn($this->endedTask(state: Task::STATE_TERMINATED, outcome: 'expired'));
		$this->tasks->method('reopenIfExpired')->willReturn(false);
		$this->tasks->expects(self::never())->method('updateIfOpen');

		$this->expectException(exception: TaskConflictException::class);
		$this->service()->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'alice'), answer: new TaskAnswer(outcome: 'done'));
	}//end testALostReopeningRaceIsAConflict()

	public function testTheRequesterOfAnApprovalCannotAnswerItLate(): void {
		$this->tasks->method('findByUuid')->willReturn($this->endedTask(state: Task::STATE_TERMINATED, outcome: 'expired'));
		$this->tasks->expects(self::never())->method('reopenIfExpired');
		$sequence = $this->createMock(type: TaskSequenceDecisionGuard::class);
		$sequence->expects(self::once())->method('assertDecidable')->with(self::anything(), 'alice')
			->willThrowException(new TaskSeparationOfDutiesException(message: 'alice requested this approval'));

		try {
			$this->service(guards: new TaskGuards(decisions: new TaskDecisionGuards(sequenceGuard: $sequence)))
				->completeLate(ref: new TaskActorRef(uuid: 't-1', actor: 'alice'), answer: new TaskAnswer(outcome: 'done'));
			self::fail(message: 'the requester answered their own approval late');
		} catch (TaskSeparationOfDutiesException $refused) {
			self::assertSame(expected: 'alice requested this approval', actual: $refused->getMessage());
		}

		self::assertSame(expected: [], actual: $this->audited, message: 'nothing was reopened or completed');
	}//end testTheRequesterOfAnApprovalCannotAnswerItLate()
}//end class

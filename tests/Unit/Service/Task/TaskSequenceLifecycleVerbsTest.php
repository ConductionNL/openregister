<?php

/**
 * The sequence's lifecycle verbs on TaskService: enable, consume, and the
 * separation-of-duties guard running BEFORE the performer check
 * (flow-approval-consolidation tasks 2.1, 2.2 and the HITL consumedAt home).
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
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskCandidateMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapper;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskSeparationOfDutiesException;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard;
use OCA\OpenRegister\Service\Task\TaskDecisionGuards;
use OCA\OpenRegister\Service\Task\TaskGuards;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\ApprovingOutcomeSet::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskConflictException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskSeparationOfDutiesException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskDecisionGuards::class)]
class TaskSequenceLifecycleVerbsTest extends TestCase {

	private TaskMapper&MockObject $tasks;
	private TaskAuthorizationService&MockObject $authorization;
	private TaskSequenceMapper&MockObject $sequences;

	protected function setUp(): void {
		parent::setUp();
		$this->tasks = $this->createMock(TaskMapper::class);
		$this->tasks->method('update')->willReturnArgument(0);
		$this->tasks->method('updateIfOpen')->willReturn(true);
		$this->authorization = $this->createMock(TaskAuthorizationService::class);
		$this->sequences = $this->createMock(TaskSequenceMapper::class);
	}//end setUp()

	private function service(): TaskService {
		$audits = $this->createMock(TaskAuditMapper::class);
		$audits->method('insert')->willReturnArgument(0);

		return new TaskService(
			authorization: $this->authorization,
			services: new TaskLifecycleServices(
				tables: new TaskTables(
					tasks: $this->tasks,
					candidates: $this->createMock(TaskCandidateMapper::class),
					relations: $this->createMock(TaskRelationMapper::class),
					audits: $audits
				),
				commit: new TaskCommit(
					db: $this->createMock(IDBConnection::class),
					logger: new NullLogger(),
					dispatcher: null
				),
				intake: new TaskIntake(
					builder: new TaskBuilder()
				),
				resolver: $this->createMock(TaskPerformerResolver::class)
			),
			guards: new TaskGuards(decisions: new TaskDecisionGuards(sequenceGuard: new TaskSequenceDecisionGuard(sequences: $this->sequences)))
		);
	}//end service()

	private function task(string $state, ?string $outcome = null, ?array $metadata = null): Task {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-7');
		$task->setState($state);
		$task->setIsTerminal(in_array($state, Task::TERMINAL_STATES, true));
		$task->setOutcome($outcome);
		$task->setMetadata($metadata);
		$task->setPerformerType(Task::PERFORMER_GROUP);
		$task->setAssignee('alice');
		$task->setSequenceUuid('seq-1');

		return $task;
	}//end task()

	private function sequenceRequestedBy(?string $requester): void {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setRequesterId($requester);
		$sequence->setTemplateSnapshot(['name' => 'submit-approval']);
		$this->sequences->method('findByUuid')->willReturn($sequence);
	}//end sequenceRequestedBy()

	public function testEnableMovesAnAvailablePositionToEnabled(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_AVAILABLE));

		$enabled = $this->service()->enable(uuid: 't-7', trigger: new TaskTrigger(source: 'task-sequence:seq-1', reason: 'position 1 approved'));

		self::assertSame(Task::STATE_ENABLED, $enabled->getState());
		self::assertSame('enable', $enabled->getLastAction());
	}//end testEnableMovesAnAvailablePositionToEnabled()

	public function testEnableIsIdempotentOnAnEnabledTask(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_ENABLED));
		$this->tasks->expects(self::never())->method('updateIfOpen');

		$enabled = $this->service()->enable(uuid: 't-7', trigger: new TaskTrigger(source: 's', reason: 'again'));

		self::assertSame(Task::STATE_ENABLED, $enabled->getState());
	}//end testEnableIsIdempotentOnAnEnabledTask()

	public function testEnableRefusesATerminalTaskNamingItsState(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_TERMINATED, 'cancelled'));

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage("terminal state 'terminated'");
		$this->service()->enable(uuid: 't-7', trigger: new TaskTrigger(source: 's', reason: 'r'));
	}//end testEnableRefusesATerminalTaskNamingItsState()

	/**
	 * A task already completed with an approving outcome (as a migrated
	 * approval is) cannot be decided again: the refusal names the terminal
	 * state, and the recorded decision, actor and time stay as they were.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-a-migrated-approval-decided-once-cannot-be-decided-again
	 */
	public function testDecidingAnAlreadyTerminalTaskIsRefusedNamingTheState(): void {
		$this->sequenceRequestedBy(requester: null);
		$task = $this->task(Task::STATE_COMPLETED, 'approved');
		$decidedAt = new \DateTime('2026-11-03T10:00:00+00:00');
		$task->setCompletedBy('carol');
		$task->setCompletedAt($decidedAt);
		$this->tasks->method('findByUuid')->willReturn($task);
		$this->tasks->expects(self::never())->method('updateIfOpen');
		$this->tasks->expects(self::never())->method('update');

		try {
			$this->service()->completeWithAnswer(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: 'again'), actor: 'bob');
			self::fail('a terminal task must not be decided again');
		} catch (TaskConflictException $refusal) {
			self::assertStringContainsString("terminal state 'completed'", $refusal->getMessage());
		}

		self::assertSame('approved', $task->getOutcome());
		self::assertSame('carol', $task->getCompletedBy());
		self::assertEquals($decidedAt, $task->getCompletedAt());
	}//end testDecidingAnAlreadyTerminalTaskIsRefusedNamingTheState()

	public function testTheRequesterIsRefusedBeforeThePerformerCheck(): void {
		$this->sequenceRequestedBy(requester: 'alice');
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_ENABLED));

		// The performer check must never run: the SoD refusal comes first so
		// the reason is honest even for a fully authorized requester.
		$this->authorization->expects(self::never())->method('assertMay');

		$this->expectException(TaskSeparationOfDutiesException::class);
		$this->service()->completeWithAnswer(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved'), actor: 'alice');
	}//end testTheRequesterIsRefusedBeforeThePerformerCheck()

	public function testANonRequesterPassesTheGuardAndCompletes(): void {
		$this->sequenceRequestedBy(requester: 'alice');
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_ENABLED));

		$completed = $this->service()->completeWithAnswer(uuid: 't-7', answer: new TaskAnswer(outcome: 'approved'), actor: 'bob');

		self::assertSame(Task::STATE_COMPLETED, $completed->getState());
		self::assertSame('approved', $completed->getOutcome());
	}//end testANonRequesterPassesTheGuardAndCompletes()

	/**
	 * A rejecting outcome with a blank comment is refused, and the task stays
	 * enabled: nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-a-rejection-without-a-comment-is-refused
	 */
	public function testARejectionWithoutACommentIsRefused(): void {
		$this->sequenceRequestedBy(requester: 'alice');
		$task = $this->task(Task::STATE_ENABLED);
		$this->tasks->method('findByUuid')->willReturn($task);
		$this->tasks->expects(self::never())->method('updateIfOpen');
		$this->tasks->expects(self::never())->method('update');

		try {
			$this->service()->completeWithAnswer(uuid: 't-7', answer: new TaskAnswer(outcome: 'rejected', comment: '  '), actor: 'bob');
			self::fail('a comment-less rejection must be refused');
		} catch (\OCA\OpenRegister\Exception\TaskValidationException $refusal) {
			self::assertStringContainsString('comment is mandatory', $refusal->getMessage());
		}

		self::assertSame(Task::STATE_ENABLED, $task->getState());
		self::assertNull($task->getOutcome());
	}//end testARejectionWithoutACommentIsRefused()

	public function testConsumeRecordsTheConsumptionOnce(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_COMPLETED, 'approved'));

		$consumed = $this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'batch 42 relied on it'));

		self::assertSame('sync-run:s-1', $consumed->getMetadata()['consumedBy']);
		self::assertNotSame('', (string)$consumed->getMetadata()['consumedAt']);
	}//end testConsumeRecordsTheConsumptionOnce()

	/**
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 */
	public function testAConsumedApprovalCannotAuthorizeTwice(): void {
		$this->tasks->method('findByUuid')->willReturn(
			$this->task(Task::STATE_COMPLETED, 'approved', metadata: ['consumedAt' => '2026-09-01T10:00:00+02:00', 'consumedBy' => 'sync-run:s-1'])
		);

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage('authorizes exactly once');
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-2', reason: 'a later run'));
	}//end testAConsumedApprovalCannotAuthorizeTwice()

	public function testConsumeRefusesARejectedDecision(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_COMPLETED, 'rejected'));

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage('not an approving decision');
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
	}//end testConsumeRefusesARejectedDecision()

	public function testConsumeRefusesAnOpenTask(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_ENABLED));

		$this->expectException(TaskConflictException::class);
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
	}//end testConsumeRefusesAnOpenTask()

	public function testConsumeRefusesAnOpenTaskThatStillCarriesAnApprovingOutcome(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_ENABLED, 'approved'));

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage("is not an approving decision (state 'enabled'");
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
	}//end testConsumeRefusesAnOpenTaskThatStillCarriesAnApprovingOutcome()

	/**
	 * Completed outcomes that neither approve nor reject.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function undecidedOutcomes(): array {
		return [
			'null' => [null],
			'empty' => [''],
			'resolved' => ['resolved'],
			'unknown' => ['looks-fine'],
		];
	}//end undecidedOutcomes()

	/**
	 * Consuming an empty, unknown or `resolved` completion is refused as
	 * undecided, naming the outcome, and records no consumption.
	 *
	 * @param string|null $outcome The completed outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-an-undecided-completion-cannot-be-consumed
	 */
	#[DataProvider('undecidedOutcomes')]
	public function testConsumeRefusesAnUndecidedCompletion(?string $outcome): void {
		$task = $this->task(Task::STATE_COMPLETED, $outcome);
		$this->tasks->method('findByUuid')->willReturn($task);
		$this->tasks->expects(self::never())->method('update');

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessageMatches('/is undecided: outcome \'' . preg_quote((string)$outcome, '/') . '\'/');
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
	}//end testConsumeRefusesAnUndecidedCompletion()

	public function testConsumeAcceptsDoneUnderTheDefaultSet(): void {
		$this->tasks->method('findByUuid')->willReturn($this->task(Task::STATE_COMPLETED, ' Done '));

		$consumed = $this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));

		self::assertSame('sync-run:s-1', $consumed->getMetadata()['consumedBy']);
	}//end testConsumeAcceptsDoneUnderTheDefaultSet()

	/**
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 */
	public function testADeclaredSetOnTheTaskReplacesTheDefault(): void {
		$task = $this->task(Task::STATE_COMPLETED, 'done');
		$task->setTemplateSnapshot(['order' => 1, 'role' => 'signers', 'approvingOutcomes' => ['approved']]);
		$this->tasks->method('findByUuid')->willReturn($task);

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage('is undecided');
		$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
	}//end testADeclaredSetOnTheTaskReplacesTheDefault()

	public function testADeclaredSetOnTheTaskApprovesItsOwnOutcome(): void {
		$task = $this->task(Task::STATE_COMPLETED, 'Signed');
		$task->setTemplateSnapshot(['approvingOutcomes' => [' signed ']]);
		$this->tasks->method('findByUuid')->willReturn($task);

		$consumed = $this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));

		self::assertSame('sync-run:s-1', $consumed->getMetadata()['consumedBy']);
	}//end testADeclaredSetOnTheTaskApprovesItsOwnOutcome()

	public function testARejectionIsNotReportedAsUndecided(): void {
		$task = $this->task(Task::STATE_COMPLETED, 'rejected');
		$task->setTemplateSnapshot(['approvingOutcomes' => ['rejected']]);
		$this->tasks->method('findByUuid')->willReturn($task);

		try {
			$this->service()->consume(uuid: 't-7', trigger: new TaskTrigger(source: 'sync-run:s-1', reason: 'r'));
			self::fail('a rejection must not be consumed');
		} catch (TaskConflictException $refused) {
			self::assertStringContainsString('not an approving decision', $refused->getMessage());
			self::assertStringNotContainsString('undecided', $refused->getMessage());
		}
	}//end testARejectionIsNotReportedAsUndecided()
}//end class

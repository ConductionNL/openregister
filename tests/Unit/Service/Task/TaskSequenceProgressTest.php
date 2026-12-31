<?php

/**
 * TaskSequenceProgress: a terminal task advances, completes, rejects or closes its sequence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapperInterface;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Event\TaskSequenceUndecidedEvent;
use OCA\OpenRegister\Service\Task\TaskSequenceProgress;
use OCA\OpenRegister\Service\Task\TaskSequenceServices;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSequenceCloser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSequenceServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\PositionAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceClosure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSequenceProgress::class)]
final class TaskSequenceProgressTest extends TestCase {

	/** @var TaskSequenceMapperInterface&MockObject */
	private TaskSequenceMapperInterface $sequences;

	/** @var TaskMapper&MockObject */
	private TaskMapper $taskReader;

	/** @var TaskServiceInterface&MockObject */
	private TaskServiceInterface $tasks;

	/** @var IEventDispatcher&MockObject */
	private IEventDispatcher $dispatcher;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sequences = $this->createMock(TaskSequenceMapperInterface::class);
		$this->taskReader = $this->createMock(TaskMapper::class);
		$this->tasks = $this->createMock(TaskServiceInterface::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return TaskSequenceProgress
	 */
	private function progress(): TaskSequenceProgress {
		return new TaskSequenceProgress(
			services: new TaskSequenceServices($this->sequences, $this->taskReader, $this->tasks, $this->dispatcher),
			logger: $this->logger
		);
	}//end progress()

	/**
	 * A task in a sequence.
	 *
	 * @param string $uuid The task uuid.
	 * @param int $position The sequence position.
	 * @param string $state The task state.
	 * @param string|null $outcome The outcome.
	 *
	 * @return Task
	 */
	private function task(string $uuid, int $position, string $state, ?string $outcome = null): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setSequenceUuid('seq-1');
		$task->setSequencePosition($position);
		$task->setState($state);
		$task->setOutcome($outcome);
		$task->setCompletedBy('alice');

		return $task;
	}//end task()

	/**
	 * A running sequence, found by its uuid.
	 *
	 * @param array<string, mixed>|null $snapshot The frozen template snapshot.
	 *
	 * @return TaskSequence
	 */
	private function runningSequence(?array $snapshot = null): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setStatus(TaskSequence::STATUS_RUNNING);
		$sequence->setTemplateSnapshot($snapshot);
		$this->sequences->method('findByUuid')->with('seq-1')->willReturn($sequence);
		$this->sequences->method('update')->willReturnArgument(0);

		return $sequence;
	}//end runningSequence()

	/**
	 * A task outside any sequence touches nothing.
	 *
	 * @return void
	 */
	public function testATaskOutsideASequenceIsIgnored(): void {
		$task = $this->task('t1', 1, Task::STATE_COMPLETED, 'approved');
		$task->setSequenceUuid('  ');
		$this->sequences->expects($this->never())->method('findByUuid');
		$this->tasks->expects($this->never())->method('enable');

		$this->progress()->onTaskTerminal($task);
	}//end testATaskOutsideASequenceIsIgnored()

	/**
	 * A sequence that does not resolve is logged with both uuids and nothing else happens.
	 *
	 * @return void
	 */
	public function testADanglingSequenceReferenceIsLoggedAndIgnored(): void {
		$this->sequences->method('findByUuid')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd($this->stringContains('t1'), $this->stringContains('seq-1'), $this->stringContains('gone'))
		);
		$this->sequences->expects($this->never())->method('update');

		$this->progress()->onTaskTerminal($this->task('t1', 1, Task::STATE_COMPLETED, 'approved'));
	}//end testADanglingSequenceReferenceIsLoggedAndIgnored()

	/**
	 * A sequence that already ended absorbs every further report.
	 *
	 * @return void
	 */
	public function testATerminalSequenceAbsorbsTheReport(): void {
		$sequence = $this->runningSequence();
		$sequence->setStatus(TaskSequence::STATUS_REJECTED);
		$this->sequences->expects($this->never())->method('update');
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->progress()->onTaskTerminal($this->task('t1', 1, Task::STATE_COMPLETED, 'approved'));
	}//end testATerminalSequenceAbsorbsTheReport()

	/**
	 * An approving completion enables the first later position that is still open (never one at its own position) and moves the cursor.
	 *
	 * @return void
	 */
	public function testAnApprovalEnablesTheNextOpenPosition(): void {
		$sequence = $this->runningSequence();
		$done = $this->task('t1', 1, Task::STATE_COMPLETED, 'approved');
		$this->taskReader->method('findBySequence')->with('seq-1')->willReturn([
			$done,
			$this->task('t1-twin', 1, Task::STATE_AVAILABLE),
			$this->task('t2', 2, Task::STATE_TERMINATED),
			$this->task('t3', 3, Task::STATE_AVAILABLE),
			$this->task('t4', 4, Task::STATE_AVAILABLE),
		]);
		$this->tasks->expects($this->once())->method('enable')->with(
			't3',
			$this->callback(static fn (TaskTrigger $trigger): bool => $trigger->source === 'task-sequence:seq-1'
				&& $trigger->reason === 'Position 1 approved; position 3 is now enabled.')
		);
		$this->sequences->expects($this->once())->method('update')->with($sequence);
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->progress()->onTaskTerminal($done);

		$this->assertSame(3, $sequence->getPositionCursor());
		$this->assertSame(TaskSequence::STATUS_RUNNING, $sequence->getStatus());
	}//end testAnApprovalEnablesTheNextOpenPosition()

	/**
	 * An approval at the last position completes the sequence and announces it.
	 *
	 * @return void
	 */
	public function testAnApprovalAtTheLastPositionCompletesTheSequence(): void {
		$sequence = $this->runningSequence();
		$done = $this->task('t2', 2, Task::STATE_COMPLETED, 'done');
		$this->taskReader->method('findBySequence')->willReturn([$this->task('t1', 1, Task::STATE_COMPLETED, 'approved'), $done]);
		$this->tasks->expects($this->never())->method('enable');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(static fn (object $event): bool => $event instanceof TaskSequenceCompletedEvent
				&& $event->getFinalTask() === $done && $event->getDecider() === 'alice')
		);

		$this->progress()->onTaskTerminal($done);

		$this->assertSame(TaskSequence::STATUS_COMPLETED, $sequence->getStatus());
	}//end testAnApprovalAtTheLastPositionCompletesTheSequence()

	/**
	 * A rejecting outcome closes the sequence as rejected.
	 *
	 * @return void
	 */
	public function testARejectionClosesTheSequenceAsRejected(): void {
		$sequence = $this->runningSequence();
		$this->taskReader->method('findBySequence')->willReturn([]);
		$this->tasks->expects($this->never())->method('enable');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(TaskSequenceRejectedEvent::class));

		$this->progress()->onTaskTerminal($this->task('t1', 1, Task::STATE_COMPLETED, 'rejected'));

		$this->assertSame(TaskSequence::STATUS_REJECTED, $sequence->getStatus());
	}//end testARejectionClosesTheSequenceAsRejected()

	/**
	 * An outcome outside the template's own approving set neither advances nor rejects.
	 *
	 * @return void
	 */
	public function testAnOutcomeOutsideTheDeclaredApprovingSetIsUndecided(): void {
		$sequence = $this->runningSequence(['approvingOutcomes' => ['granted']]);
		$this->taskReader->method('findBySequence')->willReturn([]);
		$this->tasks->expects($this->never())->method('enable');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(TaskSequenceUndecidedEvent::class));

		$this->progress()->onTaskTerminal($this->task('t1', 1, Task::STATE_COMPLETED, 'approved'));

		$this->assertSame(TaskSequence::STATUS_UNDECIDED, $sequence->getStatus());
	}//end testAnOutcomeOutsideTheDeclaredApprovingSetIsUndecided()

	/**
	 * The template's declared approving outcome advances the sequence.
	 *
	 * @return void
	 */
	public function testTheDeclaredApprovingOutcomeAdvances(): void {
		$sequence = $this->runningSequence(['approvingOutcomes' => ['granted']]);
		$done = $this->task('t1', 1, Task::STATE_COMPLETED, 'granted');
		$this->taskReader->method('findBySequence')->willReturn([$done, $this->task('t2', 2, Task::STATE_AVAILABLE)]);
		$this->tasks->expects($this->once())->method('enable')->with('t2', $this->anything());

		$this->progress()->onTaskTerminal($done);

		$this->assertSame(2, $sequence->getPositionCursor());
	}//end testTheDeclaredApprovingOutcomeAdvances()

	/**
	 * A task that ended without completing closes the sequence as terminated.
	 *
	 * @return void
	 */
	public function testATaskThatEndedWithoutCompletingTerminatesTheSequence(): void {
		$sequence = $this->runningSequence();
		$this->taskReader->method('findBySequence')->willReturn([]);
		$this->tasks->expects($this->never())->method('enable');
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->progress()->onTaskTerminal($this->task('t1', 1, Task::STATE_TERMINATED, 'approved'));

		$this->assertSame(TaskSequence::STATUS_TERMINATED, $sequence->getStatus());
		$this->assertSame('terminated', $sequence->getOutcome());
	}//end testATaskThatEndedWithoutCompletingTerminatesTheSequence()
}//end class

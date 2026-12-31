<?php

/**
 * TaskSequenceCloser: each ending stamps the sequence, terminates what it still owns and announces itself.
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
use OCA\OpenRegister\Service\Task\TaskSequenceCloser;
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

#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSequenceServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceClosure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSequenceCloser::class)]
final class TaskSequenceCloserTest extends TestCase {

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
		$this->sequences->method('update')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The closer under test.
	 *
	 * @return TaskSequenceCloser
	 */
	private function closer(): TaskSequenceCloser {
		return new TaskSequenceCloser(
			services: new TaskSequenceServices($this->sequences, $this->taskReader, $this->tasks, $this->dispatcher),
			logger: $this->logger
		);
	}//end closer()

	/**
	 * A task of the sequence.
	 *
	 * @param string $uuid The uuid.
	 * @param int $position The position.
	 * @param string $state The state.
	 * @param string|null $outcome The outcome.
	 *
	 * @return Task
	 */
	private function task(string $uuid, int $position, string $state, ?string $outcome = null): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setSequencePosition($position);
		$task->setState($state);
		$task->setOutcome($outcome);

		return $task;
	}//end task()

	/**
	 * A running sequence.
	 *
	 * @param array<string, mixed>|null $snapshot The template snapshot.
	 * @param array<string, mixed>|null $tier The resolved tier.
	 *
	 * @return TaskSequence
	 */
	private function sequence(?array $snapshot = null, ?array $tier = null): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-9');
		$sequence->setStatus(TaskSequence::STATUS_RUNNING);
		$sequence->setTemplateSnapshot($snapshot);
		$sequence->setResolvedTier($tier);

		return $sequence;
	}//end sequence()

	/**
	 * A terminated position closes the sequence and terminates only the open siblings, naming the state.
	 *
	 * @return void
	 */
	public function testCloseTerminatedTerminatesOnlyOpenSiblings(): void {
		$sequence = $this->sequence();
		$this->taskReader->method('findBySequence')->with('seq-9')->willReturn([
			$this->task('done', 1, Task::STATE_COMPLETED, 'approved'),
			$this->task('open', 2, Task::STATE_AVAILABLE),
		]);
		$this->tasks->expects($this->once())->method('terminateAsMoot')->with(
			'open',
			$this->callback(static fn (TaskTrigger $trigger): bool => $trigger->source === 'task-sequence:seq-9'
				&& $trigger->reason === "Position 3 ended as 'disabled' without a decision.")
		);
		$this->sequences->expects($this->once())->method('update')->with($sequence);
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->closer()->closeTerminated($sequence, $this->task('t3', 3, Task::STATE_DISABLED));

		$this->assertSame(TaskSequence::STATUS_TERMINATED, $sequence->getStatus());
		$this->assertSame('terminated', $sequence->getOutcome());
		$this->assertNotNull($sequence->getClosedAt());
	}//end testCloseTerminatedTerminatesOnlyOpenSiblings()

	/**
	 * A sibling that cannot be terminated is logged and the others still are.
	 *
	 * @return void
	 */
	public function testASiblingThatCannotBeTerminatedIsLogged(): void {
		$sequence = $this->sequence();
		$this->taskReader->method('findBySequence')->willReturn([
			$this->task('a', 2, Task::STATE_AVAILABLE),
			$this->task('b', 3, Task::STATE_AVAILABLE),
		]);
		$this->tasks->expects($this->exactly(2))->method('terminateAsMoot')->willReturnCallback(
			static function (string $uuid): Task {
				if ($uuid === 'a') {
					throw new RuntimeException('locked');
				}

				return new Task();
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			$this->logicalAnd($this->stringContains('task a'), $this->stringContains('seq-9'), $this->stringContains('locked'))
		);

		$this->closer()->closeTerminated($sequence, $this->task('t1', 1, Task::STATE_TERMINATED));
	}//end testASiblingThatCannotBeTerminatedIsLogged()

	/**
	 * A rejection uses the position's declared statusOnReject from the resolved tier and names the decider.
	 *
	 * @return void
	 */
	public function testCloseRejectedUsesTheDeclaredStatusAndAnnounces(): void {
		$sequence = $this->sequence(
			['positions' => [['order' => 2, 'statusOnReject' => 'from-snapshot']]],
			['positions' => [['order' => 1, 'statusOnReject' => 'other'], 'junk', ['order' => 2, 'statusOnReject' => '  '], ['order' => 2, 'statusOnReject' => ' afgewezen ']]]
		);
		$this->taskReader->method('findBySequence')->willReturn([$this->task('open', 3, Task::STATE_AVAILABLE)]);
		$this->tasks->expects($this->once())->method('terminateAsMoot')->with(
			'open',
			$this->callback(static fn (TaskTrigger $trigger): bool => $trigger->reason === 'Rejected at position 2 by bob.')
		);
		$task = $this->task('t2', 2, Task::STATE_COMPLETED, 'rejected');
		$task->setCompletedBy('bob');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(static fn (object $event): bool => $event instanceof TaskSequenceRejectedEvent && $event->getTask() === $task)
		);

		$this->closer()->closeRejected($sequence, $task);

		$this->assertSame(TaskSequence::STATUS_REJECTED, $sequence->getStatus());
		$this->assertSame('afgewezen', $sequence->getOutcome());
	}//end testCloseRejectedUsesTheDeclaredStatusAndAnnounces()

	/**
	 * Without a declaration a rejection's outcome is "rejected" and an unnamed decider is said so.
	 *
	 * @return void
	 */
	public function testCloseRejectedDefaultsWithoutADeclaration(): void {
		$sequence = $this->sequence();
		$this->taskReader->method('findBySequence')->willReturn([$this->task('open', 2, Task::STATE_AVAILABLE)]);
		$this->tasks->expects($this->once())->method('terminateAsMoot')->with(
			'open',
			$this->callback(static fn (TaskTrigger $trigger): bool => $trigger->reason === 'Rejected at position 1 by an unnamed decider.')
		);

		$this->closer()->closeRejected($sequence, $this->task('t1', 1, Task::STATE_COMPLETED, 'denied'));

		$this->assertSame('rejected', $sequence->getOutcome());
	}//end testCloseRejectedDefaultsWithoutADeclaration()

	/**
	 * Completion reads statusOnApprove from the snapshot when no tier is resolved, and dispatches it with the persisted row.
	 *
	 * @return void
	 */
	public function testCompleteSequenceUsesTheSnapshotStatusOnApprove(): void {
		$sequence = $this->sequence(['positions' => [['order' => 2, 'statusOnApprove' => 'goedgekeurd']]]);
		$completed = $this->task('t2', 2, Task::STATE_COMPLETED, 'approved');
		$completed->setCompletedBy('carol');
		$persisted = new TaskSequence();
		$this->sequences = $this->createMock(TaskSequenceMapperInterface::class);
		$this->sequences->expects($this->once())->method('update')->with($sequence)->willReturn($persisted);
		$this->tasks->expects($this->never())->method('terminateAsMoot');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(static fn (object $event): bool => $event instanceof TaskSequenceCompletedEvent
				&& $event->getStatusOnApprove() === 'goedgekeurd'
				&& $event->getDecider() === 'carol'
				&& $event->getFinalTask() === $completed
				&& $event->getSequence() === $persisted)
		);

		$this->closer()->completeSequence($sequence, $completed);

		$this->assertSame(TaskSequence::STATUS_COMPLETED, $sequence->getStatus());
		$this->assertSame('goedgekeurd', $sequence->getOutcome());
	}//end testCompleteSequenceUsesTheSnapshotStatusOnApprove()

	/**
	 * Without a declaration completion's outcome is "approved".
	 *
	 * @return void
	 */
	public function testCompleteSequenceDefaultsToApproved(): void {
		$sequence = $this->sequence(['positions' => [['order' => 5, 'statusOnApprove' => 'elsewhere']]]);

		$this->closer()->completeSequence($sequence, $this->task('t1', 1, Task::STATE_COMPLETED, 'approved'));

		$this->assertSame('approved', $sequence->getOutcome());
	}//end testCompleteSequenceDefaultsToApproved()

	/**
	 * An undecided close names the outcome, terminates the remainder and announces itself.
	 *
	 * @return void
	 */
	public function testCloseUndecidedNamesTheOutcomeAndAnnounces(): void {
		$sequence = $this->sequence();
		$this->taskReader->method('findBySequence')->willReturn([$this->task('open', 2, Task::STATE_ENABLED)]);
		$this->tasks->expects($this->once())->method('terminateAsMoot')->with(
			'open',
			$this->callback(static fn (TaskTrigger $trigger): bool => $trigger->reason === "Position 1 completed with outcome 'maybe', which neither approves nor rejects.")
		);
		$task = $this->task('t1', 1, Task::STATE_COMPLETED, 'maybe');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(static fn (object $event): bool => $event instanceof TaskSequenceUndecidedEvent && $event->getTask() === $task)
		);

		$this->closer()->closeUndecided($sequence, $task);

		$this->assertSame(TaskSequence::STATUS_UNDECIDED, $sequence->getStatus());
		$this->assertSame(TaskSequence::STATUS_UNDECIDED, $sequence->getOutcome());
	}//end testCloseUndecidedNamesTheOutcomeAndAnnounces()
}//end class

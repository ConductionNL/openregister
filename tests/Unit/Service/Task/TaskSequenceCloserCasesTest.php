<?php

/**
 * Direct tests for TaskSequenceCloser: how an approval sequence is closed and what it tells its listeners.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The status and outcome each close writes, the siblings it ends as moot, and the event it dispatches.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSequenceCloser::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSequenceServices::class)]
final class TaskSequenceCloserCasesTest extends TestCase {

	/**
	 * Sequences written, in order.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $updated = [];

	/**
	 * Events dispatched, in order.
	 *
	 * @var list<Event>
	 */
	private array $events = [];

	/**
	 * Moot terminations asked for: uuid, source, reason.
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $mooted = [];

	/**
	 * A closer over the given siblings, recording what it writes, dispatches and terminates.
	 *
	 * @param list<Task>           $siblings The sequence's tasks.
	 * @param LoggerInterface|null $logger   The logger.
	 * @param bool                 $failMoot Whether terminating a sibling fails.
	 *
	 * @return TaskSequenceCloser
	 */
	private function closer(array $siblings=[], ?LoggerInterface $logger=null, bool $failMoot=false): TaskSequenceCloser {
		$sequences = $this->createMock(TaskSequenceMapperInterface::class);
		$sequences->method('update')->willReturnCallback(
			function (TaskSequence $sequence): TaskSequence {
				$this->updated[] = [(string)$sequence->getStatus(), (string)$sequence->getOutcome()];
				return $sequence;
			}
		);
		$reader = $this->createMock(TaskMapper::class);
		$reader->method('findBySequence')->with('seq-1')->willReturn($siblings);
		$tasks = $this->createMock(TaskServiceInterface::class);
		$tasks->method('terminateAsMoot')->willReturnCallback(
			function (string $uuid, TaskTrigger $trigger) use ($failMoot): Task {
				if ($failMoot === true) {
					throw new RuntimeException('locked');
				}

				$this->mooted[] = [$uuid, $trigger->source, $trigger->reason];
				return new Task();
			}
		);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->events[] = $event;
			}
		);

		return new TaskSequenceCloser(
			services: new TaskSequenceServices(sequences: $sequences, taskReader: $reader, tasks: $tasks, dispatcher: $dispatcher),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end closer()

	/**
	 * A sequence whose position 2 declares its own approve and reject statuses.
	 *
	 * @param array<string, mixed>|null $tier The resolved tier, which wins over the template snapshot.
	 *
	 * @return TaskSequence
	 */
	private static function sequence(?array $tier=null): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setTemplateSnapshot(
			['positions' => [['order' => 1, 'statusOnApprove' => 'eerste'], ['order' => 2, 'statusOnApprove' => ' vergund ', 'statusOnReject' => 'geweigerd']]]
		);
		$sequence->setResolvedTier($tier);

		return $sequence;
	}//end sequence()

	/**
	 * A task at a position, in a state, decided by someone.
	 *
	 * @param string      $uuid     The task uuid.
	 * @param int         $position The sequence position.
	 * @param string      $state    The task state.
	 * @param string|null $by       Who completed it.
	 *
	 * @return Task
	 */
	private static function task(string $uuid, int $position, string $state, ?string $by=null): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setSequencePosition($position);
		$task->setState($state);
		$task->setCompletedBy($by);

		return $task;
	}//end task()

	/**
	 * Completing takes the position's declared approve status, trimmed, and announces the decider.
	 *
	 * @return void
	 */
	public function testCompletingUsesThePositionsApproveStatus(): void {
		$sequence = self::sequence();

		$this->closer()->completeSequence(sequence: $sequence, completed: self::task('t-2', 2, Task::STATE_COMPLETED, 'anna'));

		$this->assertSame([[TaskSequence::STATUS_COMPLETED, 'vergund']], $this->updated);
		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(TaskSequenceCompletedEvent::class, $this->events[0]);
		$event = $this->events[0];
		$this->assertSame(['anna', 'vergund', 't-2'], [$event->getDecider(), $event->getStatusOnApprove(), $event->getFinalTask()->getUuid()]);
	}//end testCompletingUsesThePositionsApproveStatus()

	/**
	 * A position without a declared status falls back to "approved"; a resolved tier wins over the template.
	 *
	 * @return void
	 */
	public function testApproveFallsBackAndTheResolvedTierWins(): void {
		$this->closer()->completeSequence(sequence: self::sequence(), completed: self::task('t-3', 3, Task::STATE_COMPLETED));
		$this->closer()->completeSequence(
			sequence: self::sequence(tier: ['positions' => [['order' => 2, 'statusOnApprove' => 'tier-akkoord']]]),
			completed: self::task('t-2', 2, Task::STATE_COMPLETED)
		);

		$this->assertSame([[TaskSequence::STATUS_COMPLETED, 'approved'], [TaskSequence::STATUS_COMPLETED, 'tier-akkoord']], $this->updated);
	}//end testApproveFallsBackAndTheResolvedTierWins()

	/**
	 * Rejecting writes the position's reject status, ends every open sibling as moot naming the decider, leaves a
	 * finished sibling alone, and announces the rejection after the close.
	 *
	 * @return void
	 */
	public function testRejectingClosesEndsOpenSiblingsAndAnnounces(): void {
		$siblings = [self::task('t-1', 1, Task::STATE_COMPLETED), self::task('t-3', 3, Task::STATE_ACTIVE), self::task('t-4', 4, Task::STATE_ENABLED)];

		$this->closer(siblings: $siblings)->closeRejected(sequence: self::sequence(), task: self::task('t-2', 2, Task::STATE_COMPLETED, 'bert'));

		$this->assertSame([[TaskSequence::STATUS_REJECTED, 'geweigerd']], $this->updated);
		$this->assertSame(
			[
				['t-3', 'task-sequence:seq-1', 'Rejected at position 2 by bert.'],
				['t-4', 'task-sequence:seq-1', 'Rejected at position 2 by bert.'],
			],
			$this->mooted
		);
		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(TaskSequenceRejectedEvent::class, $this->events[0]);
	}//end testRejectingClosesEndsOpenSiblingsAndAnnounces()

	/**
	 * A rejection without a declared status or a decider is "rejected" by "an unnamed decider".
	 *
	 * @return void
	 */
	public function testARejectionWithoutDeclarationsFallsBack(): void {
		$closer = $this->closer(siblings: [self::task('t-9', 9, Task::STATE_ACTIVE)]);
		$closer->closeRejected(sequence: self::sequence(), task: self::task('t-1', 1, Task::STATE_COMPLETED));

		$this->assertSame([[TaskSequence::STATUS_REJECTED, 'rejected']], $this->updated);
		$this->assertSame('Rejected at position 1 by an unnamed decider.', $this->mooted[0][2]);
	}//end testARejectionWithoutDeclarationsFallsBack()

	/**
	 * A terminated position closes the sequence as terminated, naming the position and the state; no event is sent.
	 *
	 * @return void
	 */
	public function testATerminatedPositionClosesTheSequenceQuietly(): void {
		$closer = $this->closer(siblings: [self::task('t-3', 3, Task::STATE_ENABLED)]);
		$closer->closeTerminated(sequence: self::sequence(), task: self::task('t-2', 2, Task::STATE_TERMINATED));

		$this->assertSame([[TaskSequence::STATUS_TERMINATED, 'terminated']], $this->updated);
		$this->assertSame("Position 2 ended as 'terminated' without a decision.", $this->mooted[0][2]);
		$this->assertSame([], $this->events);
	}//end testATerminatedPositionClosesTheSequenceQuietly()

	/**
	 * An outcome that neither approves nor rejects closes the sequence as undecided and announces it.
	 *
	 * @return void
	 */
	public function testAnUndecidedOutcomeClosesAndAnnounces(): void {
		$task = self::task('t-2', 2, Task::STATE_COMPLETED);
		$task->setOutcome('misschien');

		$this->closer(siblings: [self::task('t-3', 3, Task::STATE_ENABLED)])->closeUndecided(sequence: self::sequence(), task: $task);

		$this->assertSame([[TaskSequence::STATUS_UNDECIDED, TaskSequence::STATUS_UNDECIDED]], $this->updated);
		$this->assertSame("Position 2 completed with outcome 'misschien', which neither approves nor rejects.", $this->mooted[0][2]);
		$this->assertInstanceOf(TaskSequenceUndecidedEvent::class, $this->events[0]);
	}//end testAnUndecidedOutcomeClosesAndAnnounces()

	/**
	 * A sibling that cannot be terminated is logged as an error and does not stop the close or the announcement.
	 *
	 * @return void
	 */
	public function testASiblingThatCannotBeEndedIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error')->with($this->stringContains('of closed sequence seq-1: locked'));

		$siblings = [self::task('t-3', 3, Task::STATE_ACTIVE), self::task('t-4', 4, Task::STATE_ACTIVE)];
		$closer   = $this->closer(siblings: $siblings, logger: $logger, failMoot: true);
		$closer->closeRejected(sequence: self::sequence(), task: self::task('t-2', 2, Task::STATE_COMPLETED));

		$this->assertSame([[TaskSequence::STATUS_REJECTED, 'geweigerd']], $this->updated);
		$this->assertInstanceOf(TaskSequenceRejectedEvent::class, $this->events[0]);
	}//end testASiblingThatCannotBeEndedIsLogged()
}//end class

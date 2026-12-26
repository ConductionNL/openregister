<?php

declare(strict_types=1);

/**
 * TaskOutcomeFields Unit Tests.
 *
 * The outcome shown for a task, its completion fields, the firings an advance budget allows
 * and the live stream standing on a node or one of its joins.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowAdvanceBudget;
use OCA\OpenRegister\Service\Flow\TaskOutcomeFields;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TaskOutcomeFields.
 */
class TaskOutcomeFieldsTest extends TestCase {

	/**
	 * A task in the given state with the given outcome.
	 *
	 * @param string      $state   The task state.
	 * @param string|null $outcome The outcome.
	 *
	 * @return Task
	 */
	private function task(string $state, ?string $outcome): Task {
		$task = new Task();
		$task->setState($state);
		$task->setOutcome($outcome);
		return $task;
	}//end task()

	/**
	 * A stream with the given id, place and status.
	 *
	 * @param string $id     The stream id.
	 * @param string $place  Where it stands.
	 * @param string $status Its status.
	 *
	 * @return FlowStream
	 */
	private function stream(string $id, string $place, string $status=FlowRun::STATUS_RUNNING): FlowStream {
		$stream = new FlowStream();
		$stream->setStreamId($id);
		$stream->setPlace($place);
		$stream->setStatus($status);
		return $stream;
	}//end stream()

	/**
	 * An undecided task without an outcome shows its state; a blank outcome counts as none.
	 *
	 * @return void
	 */
	public function testUndecidedTaskWithoutOutcomeShowsItsState(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(Task::STATE_ACTIVE, $fields->shownOutcome($this->task(Task::STATE_ACTIVE, null)));
		$this->assertSame(Task::STATE_TERMINATED, $fields->shownOutcome($this->task(Task::STATE_TERMINATED, '  ')));
	}//end testUndecidedTaskWithoutOutcomeShowsItsState()

	/**
	 * A task with an outcome shows it, and a completed task shows its outcome even when it has none.
	 *
	 * @return void
	 */
	public function testOutcomeIsShownWhenSetOrCompleted(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame('approved', $fields->shownOutcome($this->task(Task::STATE_ACTIVE, 'approved')));
		$this->assertSame('approved', $fields->shownOutcome($this->task(Task::STATE_COMPLETED, 'approved')));
		$this->assertNull($fields->shownOutcome($this->task(Task::STATE_COMPLETED, null)));
	}//end testOutcomeIsShownWhenSetOrCompleted()

	/**
	 * The completion fields carry who, when (ISO 8601), the performer type, assignee, principal and mandate.
	 *
	 * @return void
	 */
	public function testCompletionFields(): void {
		$task = new Task();
		$task->setCompletedBy('alice');
		$task->setCompletedAt(new DateTime('2026-12-24T10:00:00+00:00'));
		$task->setPerformerType('user');
		$task->setAssignee('bob');
		$task->setOnBehalfOf('carol');
		$task->setMandate('sign');

		$this->assertSame(
			[
				'completedBy'   => 'alice',
				'completedAt'   => '2026-12-24T10:00:00+00:00',
				'performerType' => 'user',
				'assignee'      => 'bob',
				'onBehalfOf'    => 'carol',
				'mandate'       => 'sign',
			],
			(new TaskOutcomeFields())->completionFields($task)
		);
	}//end testCompletionFields()

	/**
	 * An open task has no completion moment.
	 *
	 * @return void
	 */
	public function testOpenTaskHasNoCompletionMoment(): void {
		$this->assertNull((new TaskOutcomeFields())->completionFields(new Task())['completedAt']);
	}//end testOpenTaskHasNoCompletionMoment()

	/**
	 * N transitions are N + 1 firings (the node's own re-entry is the first); "all" passes through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	public function testFiringsForBudget(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(1, $fields->firingsFor(FlowAdvanceBudget::fromValue(0)));
		$this->assertSame(4, $fields->firingsFor(FlowAdvanceBudget::fromValue(3)));
		$this->assertSame('all', $fields->firingsFor(FlowAdvanceBudget::fromValue('all')));
	}//end testFiringsForBudget()

	/**
	 * The first non-terminal stream on the node itself or on one of its joins is found.
	 *
	 * @return void
	 */
	public function testLiveStreamOnNodeOrJoin(): void {
		$fields = new TaskOutcomeFields();

		$streams = [
			$this->stream('s1', 'review', FlowRun::STATUS_COMPLETED),
			$this->stream('s2', 'other'),
			$this->stream('s3', 'review#edge-1'),
			$this->stream('s4', 'review'),
		];
		$this->assertSame('s3', $fields->liveStreamOn($streams, 'review'));
		$this->assertSame('s4', $fields->liveStreamOn([$streams[3]], 'review'));
	}//end testLiveStreamOnNodeOrJoin()

	/**
	 * No stream is found when only terminal streams, or streams on another node, stand there.
	 *
	 * @return void
	 */
	public function testNoLiveStream(): void {
		$fields = new TaskOutcomeFields();

		$this->assertNull($fields->liveStreamOn([], 'review'));
		$this->assertNull(
			$fields->liveStreamOn(
				[
					$this->stream('s1', 'review', FlowRun::STATUS_FAILED),
					$this->stream('s2', 'reviewer'),
				],
				'review'
			)
		);
	}//end testNoLiveStream()
}//end class

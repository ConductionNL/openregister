<?php

/**
 * Task Outcome Fields Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowAdvanceBudget;
use OCA\OpenRegister\Service\Flow\TaskOutcomeFields;
use PHPUnit\Framework\TestCase;

/**
 * What a task shows as its outcome, who completed it, how many firings a budget
 * allows and which live stream stands on the node.
 *
 * @covers \OCA\OpenRegister\Service\Flow\TaskOutcomeFields
 */
class TaskOutcomeFieldsTest extends TestCase {
	/**
	 * A task in a state with an outcome.
	 *
	 * @param string      $state   The state.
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
	 * A stream at a place with a status.
	 *
	 * @param string $id     The stream id.
	 * @param string $place  The place.
	 * @param string $status The status.
	 *
	 * @return FlowStream
	 */
	private function stream(string $id, string $place, string $status): FlowStream {
		$stream = new FlowStream();
		$stream->setStreamId($id);
		$stream->setPlace($place);
		$stream->setStatus($status);

		return $stream;
	}//end stream()

	/**
	 * An undecided task with no or a blank outcome shows its state; a decided one, or one with an outcome, shows the outcome.
	 *
	 * @return void
	 */
	public function testAnUndecidedTaskWithoutAnOutcomeShowsItsState(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(Task::STATE_ACTIVE, $fields->shownOutcome(task: $this->task(state: Task::STATE_ACTIVE, outcome: null)));
		$this->assertSame(Task::STATE_ACTIVE, $fields->shownOutcome(task: $this->task(state: Task::STATE_ACTIVE, outcome: '  ')));
		$this->assertSame('approved', $fields->shownOutcome(task: $this->task(state: Task::STATE_ACTIVE, outcome: 'approved')));
		$this->assertSame('rejected', $fields->shownOutcome(task: $this->task(state: Task::STATE_COMPLETED, outcome: 'rejected')));
		$this->assertNull($fields->shownOutcome(task: $this->task(state: Task::STATE_COMPLETED, outcome: null)));
	}//end testAnUndecidedTaskWithoutAnOutcomeShowsItsState()

	/**
	 * The completion fields carry who, when (ISO 8601) and on whose behalf.
	 *
	 * @return void
	 */
	public function testCompletionFieldsNameWhoWhenAndOnWhoseBehalf(): void {
		$task = $this->task(state: Task::STATE_COMPLETED, outcome: 'approved');
		$task->setCompletedBy('alice');
		$task->setCompletedAt(new DateTime('2026-12-01T10:30:00+00:00'));
		$task->setPerformerType('user');
		$task->setAssignee('bob');
		$task->setOnBehalfOf('carol');
		$task->setMandate('mandate-1');

		$this->assertSame(
			[
				'completedBy' => 'alice',
				'completedAt' => '2026-12-01T10:30:00+00:00',
				'performerType' => 'user',
				'assignee' => 'bob',
				'onBehalfOf' => 'carol',
				'mandate' => 'mandate-1',
			],
			(new TaskOutcomeFields())->completionFields(task: $task)
		);

		$open = (new TaskOutcomeFields())->completionFields(task: new Task());
		$this->assertNull($open['completedAt']);
		$this->assertNull($open['completedBy']);
	}//end testCompletionFieldsNameWhoWhenAndOnWhoseBehalf()

	/**
	 * A budget of N transitions is N + 1 firings, because the re-entry is the first firing; "all" is passed through.
	 *
	 * @return void
	 */
	public function testABudgetOfNTransitionsIsNPlusOneFirings(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(1, $fields->firingsFor(budget: FlowAdvanceBudget::none()));
		$this->assertSame(4, $fields->firingsFor(budget: FlowAdvanceBudget::fromValue(value: 3)));
		$this->assertSame(FlowAdvanceBudget::ALL, $fields->firingsFor(budget: FlowAdvanceBudget::fromValue(value: 'all')));
	}//end testABudgetOfNTransitionsIsNPlusOneFirings()

	/**
	 * The first live stream on the node or on one of its joins is found; terminal streams and other places are skipped.
	 *
	 * @return void
	 */
	public function testTheFirstLiveStreamOnTheNodeOrItsJoinsIsFound(): void {
		$fields  = new TaskOutcomeFields();
		$streams = [
			$this->stream(id: 's-done', place: 'review', status: FlowRun::STATUS_COMPLETED),
			$this->stream(id: 's-other', place: 'intake', status: FlowRun::STATUS_RUNNING),
			$this->stream(id: 's-join', place: 'review#join-1', status: FlowRun::STATUS_RUNNING),
			$this->stream(id: 's-node', place: 'review', status: FlowRun::STATUS_RUNNING),
		];

		$this->assertSame('s-join', $fields->liveStreamOn(streams: $streams, nodeId: 'review'));
		$this->assertSame('s-node', $fields->liveStreamOn(streams: array_slice($streams, 3), nodeId: 'review'));
		$this->assertNull($fields->liveStreamOn(streams: $streams, nodeId: 'approve'));
		$this->assertNull($fields->liveStreamOn(streams: [], nodeId: 'review'));
	}//end testTheFirstLiveStreamOnTheNodeOrItsJoinsIsFound()
}//end class

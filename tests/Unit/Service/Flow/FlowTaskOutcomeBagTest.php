<?php

/**
 * Tests for FlowTaskOutcomeBag.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowTaskBridge;
use OCA\OpenRegister\Service\Flow\FlowTaskOutcomeBag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTaskOutcomeBag::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
final class FlowTaskOutcomeBagTest extends TestCase {

	/**
	 * A terminal task, completed with an outcome.
	 *
	 * @param string      $state   The task's state.
	 * @param string|null $outcome The task's outcome.
	 *
	 * @return Task
	 */
	private function task(string $state=Task::STATE_COMPLETED, ?string $outcome='approved'): Task {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setRunUuid('run-1');
		$task->setNodeId('ask');
		$task->setState($state);
		$task->setIsTerminal(true);
		$task->setOutcome($outcome);

		return $task;
	}//end task()

	/**
	 * A completed task is a decision; its outcome, comment and uuid are in the bag.
	 *
	 * @return void
	 */
	public function testACompletedTaskIsADecision(): void {
		$task = $this->task(outcome: 'rejected');
		$task->setComment('no');

		$bag = FlowTaskOutcomeBag::of(task: $task);

		$this->assertSame(expected: 't-1', actual: $bag['taskUuid']);
		$this->assertSame(expected: Task::STATE_COMPLETED, actual: $bag['state']);
		$this->assertTrue(condition: $bag['decided']);
		$this->assertSame(expected: 'rejected', actual: $bag['outcome']);
		$this->assertTrue(condition: $bag['rejected']);
		$this->assertSame(expected: 'no', actual: $bag['comment']);
	}//end testACompletedTaskIsADecision()

	/**
	 * A terminated task is an ending, not a decision, and never reads as rejected.
	 *
	 * @return void
	 */
	public function testATerminatedTaskIsAnEnding(): void {
		$bag = FlowTaskOutcomeBag::of(task: $this->task(state: Task::STATE_TERMINATED, outcome: null));

		$this->assertFalse(condition: $bag['decided']);
		$this->assertFalse(condition: $bag['rejected']);
		$this->assertSame(expected: Task::STATE_TERMINATED, actual: $bag['outcome']);
	}//end testATerminatedTaskIsAnEnding()

	/**
	 * The answers key is always there, empty when the task has no form responses.
	 *
	 * @return void
	 */
	public function testAnswersAreAlwaysPresent(): void {
		$bag = FlowTaskOutcomeBag::of(task: $this->task());

		$this->assertArrayHasKey(key: 'answers', array: $bag);
		$this->assertSame(expected: [], actual: $bag['answers']);
	}//end testAnswersAreAlwaysPresent()

	/**
	 * The bridge's own outcomeBagFor gives the same bag, so the nodes and the bridge cannot drift apart.
	 *
	 * @return void
	 */
	public function testTheBridgeDelegatesToTheBag(): void {
		$task = $this->task();

		$this->assertSame(expected: FlowTaskOutcomeBag::of(task: $task), actual: FlowTaskBridge::outcomeBagFor(task: $task));
	}//end testTheBridgeDelegatesToTheBag()
}//end class

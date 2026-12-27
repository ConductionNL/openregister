<?php

/**
 * The task outcome fields: what a task shows as its outcome, what completion records, and which stream is still live on a node.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowAdvanceBudget;
use OCA\OpenRegister\Service\Flow\FlowGraph;
use OCA\OpenRegister\Service\Flow\TaskOutcomeFields;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\TaskOutcomeFields
 * @uses   \OCA\OpenRegister\Service\Flow\FlowAdvanceBudget
 * @uses   \OCA\OpenRegister\Db\FlowStream
 * @uses   \OCA\OpenRegister\Db\Task
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class TaskOutcomeFieldsTest extends TestCase {

	private static function task(?string $state, ?string $outcome): Task {
		$task = new Task();
		$task->setState($state);
		$task->setOutcome($outcome);

		return $task;
	}

	private static function stream(string $id, string $place, string $status): FlowStream {
		$stream = new FlowStream();
		$stream->setStreamId($id);
		$stream->setPlace($place);
		$stream->setStatus($status);

		return $stream;
	}

	public function testATaskStillOpenShowsItsStateWhenNoOutcomeIsSet(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(Task::STATE_ACTIVE, $fields->shownOutcome(self::task(Task::STATE_ACTIVE, null)));
		$this->assertSame(Task::STATE_ACTIVE, $fields->shownOutcome(self::task(Task::STATE_ACTIVE, '  ')));
	}

	public function testAnOutcomeThatIsSetWinsOverTheState(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame('approved', $fields->shownOutcome(self::task(Task::STATE_ACTIVE, 'approved')));
		$this->assertSame('approved', $fields->shownOutcome(self::task(Task::STATE_COMPLETED, 'approved')));
	}

	public function testACompletedTaskShowsItsOutcomeEvenWhenEmpty(): void {
		$fields = new TaskOutcomeFields();

		$this->assertNull($fields->shownOutcome(self::task(Task::STATE_COMPLETED, null)));
		$this->assertSame('', $fields->shownOutcome(self::task(Task::STATE_COMPLETED, '')));
	}

	public function testCompletionRecordsWhoDidItAndWhen(): void {
		$task = new Task();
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
			(new TaskOutcomeFields())->completionFields($task)
		);
	}

	public function testCompletionOfAnUntouchedTaskIsAllNulls(): void {
		$this->assertSame(
			['completedBy' => null, 'completedAt' => null, 'performerType' => null, 'assignee' => null, 'onBehalfOf' => null, 'mandate' => null],
			(new TaskOutcomeFields())->completionFields(new Task())
		);
	}

	public function testALimitedBudgetFiresOneMoreThanItsTransitions(): void {
		$fields = new TaskOutcomeFields();

		$this->assertSame(1, $fields->firingsFor(FlowAdvanceBudget::none()));
		$this->assertSame(4, $fields->firingsFor(FlowAdvanceBudget::fromValue(3)));
	}

	public function testAnUnlimitedBudgetIsStoredAsAll(): void {
		$this->assertSame('all', (new TaskOutcomeFields())->firingsFor(FlowAdvanceBudget::fromValue('all')));
	}

	public function testTheLiveStreamOnANodeIsFoundByPlaceOrJoinPlace(): void {
		$fields = new TaskOutcomeFields();
		$streams = [
			self::stream('s-other', 'other', FlowRun::STATUS_RUNNING),
			self::stream('s-join', 'review' . FlowGraph::PLACE_JOIN . 'left', FlowRun::STATUS_RUNNING),
		];

		$this->assertSame('s-join', $fields->liveStreamOn($streams, 'review'));
		$this->assertNull($fields->liveStreamOn($streams, 'missing'));
		$this->assertNull($fields->liveStreamOn([], 'review'));
	}

	public function testAFinishedStreamOnTheNodeIsSkipped(): void {
		$fields = new TaskOutcomeFields();
		$streams = [
			self::stream('s-done', 'review', FlowRun::STATUS_COMPLETED),
			self::stream('s-live', 'review', FlowRun::STATUS_RUNNING),
		];

		$this->assertSame('s-live', $fields->liveStreamOn($streams, 'review'));
		$this->assertNull($fields->liveStreamOn([$streams[0]], 'review'));
	}
}

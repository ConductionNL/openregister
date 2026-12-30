<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The legacy mapping TaskState reads from task-state-legacy.json, held to the
 * Task::STATE_* constants entry for entry and in order.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
class TaskStateLegacyFileTest extends TestCase {

	public function testTheMappingIsTheTwentyFourPublishedValuesInOrder(): void {
		$this->assertSame(
			[
				Task::STATE_AVAILABLE  => [Task::STATE_AVAILABLE, null],
				Task::STATE_ENABLED    => [Task::STATE_ENABLED, null],
				Task::STATE_ACTIVE     => [Task::STATE_ACTIVE, null],
				Task::STATE_COMPLETED  => [Task::STATE_COMPLETED, null],
				Task::STATE_TERMINATED => [Task::STATE_TERMINATED, null],
				Task::STATE_DISABLED   => [Task::STATE_DISABLED, null],
				'open'                 => [Task::STATE_ENABLED, null],
				'pending'              => [Task::STATE_AVAILABLE, null],
				'todo'                 => [Task::STATE_ENABLED, null],
				'reopen'               => [Task::STATE_ENABLED, 'reopened'],
				'in_progress'          => [Task::STATE_ACTIVE, null],
				'in-progress'          => [Task::STATE_ACTIVE, null],
				'in-execution'         => [Task::STATE_ACTIVE, null],
				'blocked'              => [Task::STATE_ACTIVE, 'blocked'],
				'done'                 => [Task::STATE_COMPLETED, 'done'],
				'resolved'             => [Task::STATE_COMPLETED, 'resolved'],
				'approved'             => [Task::STATE_COMPLETED, 'approved'],
				'rejected'             => [Task::STATE_COMPLETED, 'rejected'],
				'waived'               => [Task::STATE_DISABLED, 'waived'],
				'skipped'              => [Task::STATE_DISABLED, 'skipped'],
				'cancelled'            => [Task::STATE_TERMINATED, 'cancelled'],
				'expired'              => [Task::STATE_TERMINATED, 'expired'],
				'error'                => [Task::STATE_TERMINATED, 'error'],
				'dead_letter'          => [Task::STATE_TERMINATED, 'dead_letter'],
			],
			TaskState::mapping()
		);
	}

	public function testEveryMappedStateIsALifecycleState(): void {
		foreach (TaskState::mapping() as $value => [$state]) {
			$this->assertContains($state, Task::STATES, $value);
		}
	}
}

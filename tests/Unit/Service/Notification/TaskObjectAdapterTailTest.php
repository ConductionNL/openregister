<?php

/**
 * Tail tests for TaskObjectAdapter: outcomes metadata that is not a list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Notifications\Service\Notification\TaskObjectAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A scalar `outcomes` metadata entry offers no outcomes.
 */
#[CoversClass(TaskObjectAdapter::class)]
#[UsesClass(Task::class)]
final class TaskObjectAdapterTailTest extends TestCase {

	/**
	 * The payload's outcomes are empty when the metadata names them as a string.
	 *
	 * @return void
	 */
	public function testScalarOutcomesMetadataOffersNoOutcomes(): void {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setMetadata(['outcomes' => 'approved']);

		$payload = TaskObjectAdapter::payload($task);

		$this->assertSame([], $payload['outcomes']);
		$this->assertSame('t-1', $payload['taskUuid']);
	}//end testScalarOutcomesMetadataOffersNoOutcomes()
}//end class

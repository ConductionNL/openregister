<?php

/**
 * The status mapping TaskState reads from task-state-mapping.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskState;
use PHPUnit\Framework\TestCase;

/**
 * The published mapping read from the file is the one the class held as a constant, entry for
 * entry, and every canonical state passes through unchanged.
 *
 * @covers \OCA\OpenRegister\Service\Task\TaskState
 */
class TaskStateMappingFileTest extends TestCase {
	public function testTheMappingIsThePublishedOne(): void {
		$expected = [
			'available' => ['available', null],
			'enabled' => ['enabled', null],
			'active' => ['active', null],
			'completed' => ['completed', null],
			'terminated' => ['terminated', null],
			'disabled' => ['disabled', null],
			'open' => ['enabled', null],
			'pending' => ['available', null],
			'todo' => ['enabled', null],
			'reopen' => ['enabled', 'reopened'],
			'in_progress' => ['active', null],
			'in-progress' => ['active', null],
			'in-execution' => ['active', null],
			'blocked' => ['active', 'blocked'],
			'done' => ['completed', 'done'],
			'resolved' => ['completed', 'resolved'],
			'approved' => ['completed', 'approved'],
			'rejected' => ['completed', 'rejected'],
			'waived' => ['disabled', 'waived'],
			'skipped' => ['disabled', 'skipped'],
			'cancelled' => ['terminated', 'cancelled'],
			'expired' => ['terminated', 'expired'],
			'error' => ['terminated', 'error'],
			'dead_letter' => ['terminated', 'dead_letter'],
		];
		$this->assertSame($expected, TaskState::mapping());
	}

	public function testEveryCanonicalStatePassesThrough(): void {
		foreach (Task::STATES as $state) {
			$this->assertSame([$state, null], TaskState::mapping()[$state], $state);
		}
	}
}

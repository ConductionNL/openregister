<?php

/**
 * The audit reason of an approval position advance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\PositionAdvance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(PositionAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
class PositionAdvanceTest extends TestCase {

	private function task(?int $position): Task {
		$task = new Task();
		$task->setSequencePosition($position);

		return $task;
	}

	public function testTheReasonNamesBothPositions(): void {
		$advance = new PositionAdvance(completed: $this->task(2), next: $this->task(3));

		$this->assertSame('Position 2 approved; position 3 is now enabled.', $advance->reason());
	}

	public function testAPositionWithoutANumberReadsAsZero(): void {
		$advance = new PositionAdvance(completed: $this->task(null), next: $this->task(1));

		$this->assertSame('Position 0 approved; position 1 is now enabled.', $advance->reason());
	}

	public function testTheAdvanceKeepsTheTwoTasks(): void {
		$done = $this->task(1);
		$next = $this->task(2);
		$advance = new PositionAdvance(completed: $done, next: $next);

		$this->assertSame($done, $advance->completed);
		$this->assertSame($next, $advance->next);
	}
}

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Flow\FlowProgressTaskReads;
use PHPUnit\Framework\TestCase;

/**
 * FlowProgressTaskReads::openTasks called directly: the progress report reads every open
 * task across all users (admin, scope all, not terminal, blocked ones left out), anchored
 * on the flow when one is named and limited to the overdue ones when a moment is given.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowProgressOpenTasksDirectTest extends TestCase {

	public function testOpenTasksOfOneFlowOverdueAtAMoment(): void {
		$at = new DateTime('2026-12-06T12:00:00+00:00');
		$criteria = (new FlowProgressTaskReads())->openTasks('flow-7', $at);

		$this->assertSame('', $criteria->uid);
		$this->assertSame([], $criteria->groupIds);
		$this->assertTrue($criteria->isAdmin);
		$this->assertSame(TaskInboxCriteria::SCOPE_ALL, $criteria->scope);
		$this->assertFalse($criteria->isTerminal);
		$this->assertSame('flow-7', $criteria->flowId);
		$this->assertSame($at, $criteria->overdueAt);
		$this->assertFalse($criteria->includeBlocked);
		$this->assertNull($criteria->objectUuid);
		$this->assertNull($criteria->runUuid);
		$this->assertNull($criteria->dueAfter);
		$this->assertNull($criteria->dueBefore);
	}//end testOpenTasksOfOneFlowOverdueAtAMoment()

	public function testWithoutAFlowOrMomentEveryOpenTaskIsRead(): void {
		$criteria = (new FlowProgressTaskReads())->openTasks(null, null);

		$this->assertNull($criteria->flowId);
		$this->assertNull($criteria->overdueAt);
		$this->assertFalse($criteria->isTerminal);
		$this->assertSame(TaskInboxCriteria::SCOPE_ALL, $criteria->scope);
	}//end testWithoutAFlowOrMomentEveryOpenTaskIsRead()
}//end class

<?php

/**
 * Unit tests for ApprovalTaskAuditTrail.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Repair\MigrateApprovalChainsToTasks;
use OCA\OpenRegister\Repair\Support\ApprovalTaskAuditTrail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApprovalTaskAuditTrail::class)]
#[UsesClass(Task::class)]
#[UsesClass(TaskAudit::class)]
final class ApprovalTaskAuditTrailTest extends TestCase {

	/**
	 * The audit entries the trail inserted.
	 *
	 * @var list<TaskAudit>
	 */
	private array $inserted = [];

	/**
	 * A trail whose audit store records what it is given.
	 *
	 * @param TaskCandidateMapperInterface|null $candidates The candidate index, a stub when null.
	 *
	 * @return ApprovalTaskAuditTrail The trail.
	 */
	private function trail(?TaskCandidateMapperInterface $candidates=null): ApprovalTaskAuditTrail {
		$audits = $this->createMock(TaskAuditMapperInterface::class);
		$audits->method('insert')->willReturnCallback(function (TaskAudit $entry): TaskAudit {
			$this->inserted[] = $entry;
			return $entry;
		});

		return new ApprovalTaskAuditTrail(candidates: ($candidates ?? $this->createStub(TaskCandidateMapperInterface::class)), audits: $audits);
	}//end trail()

	/**
	 * A persisted task in a state.
	 *
	 * @param string $state The task state.
	 *
	 * @return Task The task.
	 */
	private function task(string $state): Task {
		$task = new Task();
		$task->setId(42);
		$task->setState($state);
		$task->setCreated(new DateTime('2026-03-01 10:00:00'));
		$task->setCompletedAt(new DateTime('2026-03-02 11:00:00'));

		return $task;
	}//end task()

	public function testEachCandidateGroupBecomesAnIndexRow(): void {
		$candidates = $this->createMock(TaskCandidateMapperInterface::class);
		$candidates->expects($this->once())->method('replaceForTask')->with(42, [['kind' => 'group', 'ref' => 'managers'], ['kind' => 'group', 'ref' => 'directors']]);

		$task = $this->task(Task::STATE_ENABLED);
		$task->setCandidateGroups(['managers', 'directors']);
		$this->trail($candidates)->indexCandidates(task: $task);
	}//end testEachCandidateGroupBecomesAnIndexRow()

	public function testATaskWithoutGroupsWritesNoIndexRows(): void {
		$candidates = $this->createMock(TaskCandidateMapperInterface::class);
		$candidates->expects($this->never())->method('replaceForTask');

		$this->trail($candidates)->indexCandidates(task: $this->task(Task::STATE_ENABLED));
	}//end testATaskWithoutGroupsWritesNoIndexRows()

	public function testTheMigrationIsAuditedByTheMigrationAtTheTaskCreation(): void {
		$this->trail()->auditMigration(task: $this->task(Task::STATE_ENABLED), step: ['id' => 11]);

		$this->assertCount(1, $this->inserted);
		$entry = $this->inserted[0];
		$this->assertSame(42, $entry->getTaskId());
		$this->assertSame('create', $entry->getAction());
		$this->assertSame(MigrateApprovalChainsToTasks::ACTOR, $entry->getActor());
		$this->assertSame('Migrated from approval step 11.', $entry->getReason());
		$this->assertSame('2026-03-01 10:00:00', $entry->getCreated()->format('Y-m-d H:i:s'));
		$this->assertSame(Task::PERFORMER_GROUP, $entry->getPerformerType());
		$this->assertTrue((bool)$entry->getAuthorized());
	}//end testTheMigrationIsAuditedByTheMigrationAtTheTaskCreation()

	public function testADecisionKeepsItsDeciderAndComment(): void {
		$this->trail()->auditDecision(task: $this->task('approved'), step: ['id' => 11, 'decided_by' => 'alice', 'comment' => 'ok']);

		$entry = $this->inserted[0];
		$this->assertSame('complete', $entry->getAction());
		$this->assertSame('alice', $entry->getActor());
		$this->assertSame('[migrated decision] ok', $entry->getReason());
		$this->assertSame('approved', $entry->getStateAfter());
		$this->assertSame('2026-03-02 11:00:00', $entry->getCreated()->format('Y-m-d H:i:s'));
	}//end testADecisionKeepsItsDeciderAndComment()

	public function testADecisionWithoutADeciderIsTheMigrations(): void {
		$this->trail()->auditDecision(task: $this->task('rejected'), step: ['id' => 11]);

		$this->assertSame(MigrateApprovalChainsToTasks::ACTOR, $this->inserted[0]->getActor());
		$this->assertSame('[migrated decision]', $this->inserted[0]->getReason());
	}//end testADecisionWithoutADeciderIsTheMigrations()
}//end class

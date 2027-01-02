<?php

/**
 * ApprovalTaskAuditTrail: the candidate index and audit entries of a migrated approval task.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Repair\MigrateApprovalChainsToTasks;

/**
 * Writes what a migrated approval task carries besides itself: its
 * candidate-group index rows, the audit entry that it was migrated, and for a
 * decided step the original decision, attributed to the original decider.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
 */
final class ApprovalTaskAuditTrail {

	/**
	 * Constructor.
	 *
	 * @param TaskCandidateMapperInterface $candidates The candidate index.
	 * @param TaskAuditMapperInterface     $audits     The task audit.
	 */
	public function __construct(
		private readonly TaskCandidateMapperInterface $candidates,
		private readonly TaskAuditMapperInterface $audits,
	) {
	}//end __construct()

	/**
	 * Rebuild the candidate index rows for a migrated task.
	 *
	 * @param Task $task The persisted task.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
	 */
	public function indexCandidates(Task $task): void {
		$rows = [];
		foreach (($task->getCandidateGroups() ?? []) as $groupId) {
			$rows[] = [
				'kind' => 'group',
				'ref' => (string)$groupId,
			];
		}

		if ($rows !== []) {
			$this->candidates->replaceForTask(taskId: (int)$task->getId(), candidates: $rows);
		}
	}//end indexCandidates()

	/**
	 * Append the audit entry recording that a step was migrated onto a task.
	 *
	 * @param Task                 $task The persisted task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
	 */
	public function auditMigration(Task $task, array $step): void {
		$entry = $this->auditEntry(task: $task, action: 'create');
		$entry->setActor(MigrateApprovalChainsToTasks::ACTOR);
		$entry->setReason(sprintf('Migrated from approval step %d.', (int)$step['id']));
		$entry->setCreated($task->getCreated());
		$this->audits->insert($entry);
	}//end auditMigration()

	/**
	 * Append the audit entry carrying a decided step's original decision.
	 *
	 * The decider is the actor when one was recorded, the migration otherwise.
	 *
	 * @param Task                 $task The persisted, terminal task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
	 */
	public function auditDecision(Task $task, array $step): void {
		$actor = MigrateApprovalChainsToTasks::ACTOR;
		if ((string)($step['decided_by'] ?? '') !== '') {
			$actor = (string)$step['decided_by'];
		}

		$entry = $this->auditEntry(task: $task, action: 'complete');
		$entry->setActor($actor);
		$entry->setReason(trim(sprintf('[migrated decision] %s', (string)($step['comment'] ?? ''))));
		$entry->setCreated($task->getCompletedAt());
		$this->audits->insert($entry);
	}//end auditDecision()

	/**
	 * An authorised group-performer audit entry for a task, before actor, reason and time.
	 *
	 * @param Task   $task   The persisted task.
	 * @param string $action The audited action.
	 *
	 * @return TaskAudit The entry.
	 */
	private function auditEntry(Task $task, string $action): TaskAudit {
		$entry = new TaskAudit();
		$entry->setTaskId((int)$task->getId());
		$entry->setAction($action);
		$entry->setStateAfter((string)$task->getState());
		$entry->setPerformerType(Task::PERFORMER_GROUP);
		$entry->setAuthorized(true);

		return $entry;
	}//end auditEntry()
}//end class

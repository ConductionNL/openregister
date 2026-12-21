<?php

/**
 * OpenRegister MigratedTaskRecords
 *
 * Indexes a migrated task's candidates and writes its audit entries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Repair\MigrateApprovalChainsToTasks;

/**
 * The records a migrated approval step leaves: candidate index rows and the migration and decision audit entries.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
 */
final class MigratedTaskRecords {

	/**
	 * Constructor.
	 *
	 * @param TaskCandidateMapperInterface $candidates Indexes a task's candidate groups.
	 * @param TaskAuditMapperInterface     $audits     Stores the task's audit entries.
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
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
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
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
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
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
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

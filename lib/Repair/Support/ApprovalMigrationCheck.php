<?php

/**
 * OpenRegister ApprovalMigrationCheck
 *
 * Checks the migrated tasks against the approval steps after the approval chain migration.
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
use OCA\OpenRegister\Db\TaskMapper;
use OCP\IDBConnection;
use RuntimeException;
use Throwable;

/**
 * The verification of MigrateApprovalChainsToTasks.
 *
 * Every step maps to its task, with the right ordinal and state, one running
 * sequence each and the expected enabled count; a mismatch throws.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
 */
final class ApprovalMigrationCheck {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db    Reads the approval steps and the task table.
	 * @param TaskMapper    $tasks Finds a migrated task by uuid.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly TaskMapper $tasks,
	) {
	}//end __construct()

	/**
	 * Verify the migration reconciles, or STOP naming the failure.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	public function run(): void {
		$steps = $this->rows(sql: 'SELECT * FROM `*PREFIX*openregister_approval_steps`');

		$enabledExpected = 0;
		foreach ($steps as $step) {
			$enabledExpected += $this->verifyStep(step: $step);
		}

		$this->verifySingleRunningSequences();
		$this->verifyEnabledCount(expected: $enabledExpected);
	}//end run()

	/**
	 * Verify ONE step's reconciliation, or STOP naming it.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return int One when the step was `pending` (it must be the enabled
	 *             task), zero otherwise.
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	public function verifyStep(array $step): int {
		$task = $this->migratedTask(step: $step);
		self::assertSameOrdinal(task: $task, step: $step);
		self::assertOpenStepIsNotTerminal(task: $task, step: $step);

		if ((string)$step['status'] !== 'pending') {
			return 0;
		}

		self::assertPendingStepIsEnabled(task: $task, step: $step);

		return 1;
	}//end verifyStep()

	/**
	 * The step's place, as every reconciliation failure names it.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return string The chain, object and step.
	 */
	private static function stepLabel(array $step): string {
		return sprintf(
			'chain %d, object %s, step %d',
			(int)$step['chain_id'],
			(string)$step['object_uuid'],
			(int)$step['id']
		);
	}//end stepLabel()

	/**
	 * The task the step was migrated onto, or STOP when none is recorded or it is gone.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return Task The migrated task.
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 */
	private function migratedTask(array $step): Task {
		$taskUuid = self::migratedTaskUuid(step: $step);

		try {
			return $this->tasks->findByUuid(uuid: $taskUuid);
		} catch (Throwable $gone) {
			throw new RuntimeException(
				'Approval migration failed: migrated task ' . $taskUuid . ' for ' . self::stepLabel(step: $step)
				. ' does not exist. The migration did NOT succeed.'
			);
		}
	}//end migratedTask()

	/**
	 * The uuid of the task a step was migrated into.
	 *
	 * @param array $step The approval_steps row.
	 *
	 * @return string The recorded task uuid.
	 *
	 * @throws RuntimeException When the step records no migrated task.
	 */
	private static function migratedTaskUuid(array $step): string {
		$taskUuid = trim((string)($step['migrated_task_uuid'] ?? ''));
		if ($taskUuid === '') {
			throw new RuntimeException(
				'Approval migration failed: no migrated task recorded for ' . self::stepLabel(step: $step) . '. The migration did NOT succeed.'
			);
		}

		return $taskUuid;
	}//end migratedTaskUuid()

	/**
	 * STOP when the task does not sit at its step's ordinal.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the task, both ordinals and the step.
	 */
	private static function assertSameOrdinal(Task $task, array $step): void {
		if ((int)$task->getSequencePosition() === (int)$step['step_order']) {
			return;
		}

		throw new RuntimeException(sprintf(
			'Approval migration failed: task %s sits at ordinal %d while its step holds %d (%s). The migration did NOT succeed.',
			trim((string)($step['migrated_task_uuid'] ?? '')),
			(int)$task->getSequencePosition(),
			(int)$step['step_order'],
			self::stepLabel(step: $step)
		));
	}//end assertSameOrdinal()

	/**
	 * STOP when a pending or waiting step maps to a terminal task.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the step and the task.
	 */
	private static function assertOpenStepIsNotTerminal(Task $task, array $step): void {
		$status = (string)$step['status'];
		$openStep = ($status === 'pending' || $status === 'waiting');
		if ($openStep === true && $task->isInTerminalState() === true) {
			throw new RuntimeException(
				'Approval migration failed: non-terminal ' . self::stepLabel(step: $step) . ' maps to terminal task '
				. trim((string)($step['migrated_task_uuid'] ?? '')) . '. The migration did NOT succeed.'
			);
		}
	}//end assertOpenStepIsNotTerminal()

	/**
	 * STOP when a pending step's task is not the enabled one.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the step.
	 */
	private static function assertPendingStepIsEnabled(Task $task, array $step): void {
		if ((string)$task->getState() !== Task::STATE_ENABLED) {
			throw new RuntimeException(
				'Approval migration failed: pending ' . self::stepLabel(step: $step) . ' maps to a task that is not enabled. The migration did NOT succeed.'
			);
		}
	}//end assertPendingStepIsEnabled()

	/**
	 * No (anchor, template) may hold two running sequences.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the anchor and template.
	 */
	private function verifySingleRunningSequences(): void {
		$rows = $this->rows(
			sql: 'SELECT `anchor_object_uuid`, `template_id`, COUNT(*) AS `n` FROM `*PREFIX*openregister_task_sequences`'
				. " WHERE `status` = 'running' GROUP BY `anchor_object_uuid`, `template_id` HAVING COUNT(*) > 1"
		);
		if ($rows !== []) {
			throw new RuntimeException(sprintf(
				'Approval migration failed: object %s holds %d running sequences for template %s. The migration did NOT succeed.',
				(string)$rows[0]['anchor_object_uuid'],
				(int)$rows[0]['n'],
				(string)$rows[0]['template_id']
			));
		}
	}//end verifySingleRunningSequences()

	/**
	 * The enabled migrated-task count must equal the pending step count.
	 *
	 * @param int $expected The number of steps that were `pending`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming both counts.
	 */
	private function verifyEnabledCount(int $expected): void {
		$rows = $this->rows(
			sql: 'SELECT COUNT(*) AS `n` FROM `*PREFIX*openregister_tasks`'
				. " WHERE `legacy_step_id` IS NOT NULL AND `state` = 'enabled'"
		);
		$actual = (int)($rows[0]['n'] ?? 0);
		if ($actual !== $expected) {
			throw new RuntimeException(sprintf(
				'Approval migration failed: %d enabled migrated task(s) against %d pending step(s). The migration did NOT succeed.',
				$actual,
				$expected
			));
		}
	}//end verifyEnabledCount()

	/**
	 * Run a read query and fetch every row.
	 *
	 * @param string            $sql    The statement.
	 * @param array<int, mixed> $params Positional parameters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(string $sql, array $params = []): array {
		$result = $this->db->executeQuery($sql, $params);
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rows()
}//end class

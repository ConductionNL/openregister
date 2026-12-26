<?php
/**
 * TaskSeeds: the task engine's seed port over its own import path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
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

namespace OCA\OpenRegister\Service\Task;

use DateTimeInterface;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TaskSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskCalendarCopyRemoverInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCP\Notification\IManager as INotificationManager;

/**
 * Writes, reads, claims and removes seeded tasks for the areas above Processes.
 *
 * Composes the engine's import (TaskServiceInterface::importTask), the task rows
 * (TaskSeedRows) and the run slot a waiting run holds, in the order the example-set
 * task writer uses them.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */
class TaskSeeds implements TaskSeedInterface {

	/**
	 * The task rows: completion, claim audit, lookups and removal.
	 *
	 * @var TaskSeedRows
	 */
	private readonly TaskSeedRows $rows;

	/**
	 * Constructor.
	 *
	 * @param TaskServiceInterface             $tasks    Imports a task through the engine's trusted path.
	 * @param TaskMapperInterface              $mapper   Reads, completes and deletes task rows.
	 * @param TaskAuditMapperInterface         $audit    Appends the claim to a task's audit.
	 * @param TaskCalendarCopyRemoverInterface $calendar Removes the copy of a task in a user's calendar.
	 * @param FlowRunSeeds                     $runs     Puts a new task in the slot of the run that waits on it.
	 * @param INotificationManager|null        $bell     Withdraws the notifications about a removed task.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TaskServiceInterface $tasks,
		TaskMapperInterface $mapper,
		TaskAuditMapperInterface $audit,
		TaskCalendarCopyRemoverInterface $calendar,
		private readonly FlowRunSeeds $runs,
		?INotificationManager $bell=null,
	) {
		$this->rows = new TaskSeedRows(mapper: $mapper, audit: $audit, calendar: $calendar, bell: $bell);
	}//end __construct()

	/**
	 * Import a task, complete it when the row says so, and let it wait in its run.
	 *
	 * @param array<string, mixed> $row `fields`, `actor`, optional `createdAt`, `completedAt`, `completedBy`, `runUuid`, `nodeId`.
	 *
	 * @return TaskInterface
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	#[\Override]
	public function seed(array $row): TaskInterface {
		$task = $this->tasks->importTask(
			import: new TaskImport(
				data: (array) ($row['fields'] ?? []),
				actor: (string) ($row['actor'] ?? ''),
				createdAt: $this->rows->moment(value: ($row['createdAt'] ?? null))
			)
		);
		$this->rows->complete(task: $task, row: $row);
		$slot = ['run' => (string) ($row['runUuid'] ?? ''), 'node' => (string) ($row['nodeId'] ?? ''), 'task' => (string) $task->getUuid()];
		$this->runs->holdTask(slot: $slot);

		return $task;
	}//end seed()

	/**
	 * The task with this uuid, null when it is not there or cannot be read.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return TaskInterface|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	#[\Override]
	public function find(string $uuid): ?TaskInterface {
		return $this->rows->find(uuid: $uuid);
	}//end find()

	/**
	 * Append a claim to the task's audit.
	 *
	 * @param string                 $taskUuid  The task uuid.
	 * @param string                 $actor     Who claimed it.
	 * @param DateTimeInterface|null $claimedAt When, null for now.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function recordClaim(string $taskUuid, string $actor, ?DateTimeInterface $claimedAt = null): void {
		$this->rows->recordClaim(taskUuid: $taskUuid, actor: $actor, claimedAt: $claimedAt);
	}//end recordClaim()

	/**
	 * Delete a task: its calendar copy first, then the notifications about it.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return bool True when the task is gone, false when the delete failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-tasks-a-set-wrote
	 */
	#[\Override]
	public function unseed(string $uuid): bool {
		return $this->rows->unseed(uuid: $uuid);
	}//end unseed()

	/**
	 * The uuid of the first task that holds this engine key, null when none does or the read fails.
	 *
	 * @param string $key The engine task key.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	#[\Override]
	public function keyHolder(string $key): ?string {
		return $this->rows->keyHolder(key: $key);
	}//end keyHolder()

	/**
	 * Why TaskState refuses this state, '' when it maps.
	 *
	 * @param string $state The state as a row writes it.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	#[\Override]
	public function stateRefusal(string $state): string {
		return $this->rows->stateRefusal(state: $state);
	}//end stateRefusal()
}//end class

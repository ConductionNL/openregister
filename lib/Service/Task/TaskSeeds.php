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

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\Processes\TaskSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskCalendarCopyRemoverInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCP\Notification\IManager as INotificationManager;
use Throwable;

/**
 * Writes, reads, claims and removes seeded tasks for the areas above Processes.
 *
 * Composes the engine's import (TaskServiceInterface::importTask), the task and
 * task-audit tables, the calendar copy remover and the run slot a waiting run
 * holds, in the order the example-set task writer uses them.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */
class TaskSeeds implements TaskSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param TaskServiceInterface             $tasks    Imports a task through the engine's trusted path.
	 * @param TaskMapper                       $mapper   Reads, completes and deletes task rows.
	 * @param TaskAuditMapperInterface         $audit    Appends the claim to a task's audit.
	 * @param TaskCalendarCopyRemoverInterface $calendar Removes the copy of a task in a user's calendar.
	 * @param FlowRunSeeds                     $runs     Puts a new task in the slot of the run that waits on it.
	 * @param INotificationManager|null        $bell     Withdraws the notifications about a removed task.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TaskServiceInterface $tasks,
		private readonly TaskMapper $mapper,
		private readonly TaskAuditMapperInterface $audit,
		private readonly TaskCalendarCopyRemoverInterface $calendar,
		private readonly FlowRunSeeds $runs,
		private readonly ?INotificationManager $bell=null,
	) {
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
				createdAt: self::moment(value: ($row['createdAt'] ?? null))
			)
		);
		$this->complete(task: $task, row: $row);
		$slot = ['run' => (string) ($row['runUuid'] ?? ''), 'node' => (string) ($row['nodeId'] ?? ''), 'task' => (string) $task->getUuid()];
		$this->runs->holdTask(slot: $slot);

		return $task;
	}//end seed()

	/**
	 * Mark an imported terminal task completed when and by whom the row says.
	 *
	 * @param Task                 $task The imported task.
	 * @param array<string, mixed> $row  The task row.
	 *
	 * @return void
	 */
	private function complete(Task $task, array $row): void {
		$moment = self::moment(value: ($row['completedAt'] ?? null));
		if ($task->getIsTerminal() !== true || $moment === null) {
			return;
		}

		$task->setCompletedAt($moment);
		$task->setCompletedBy((string) ($row['completedBy'] ?? ''));
		$this->mapper->update($task);
	}//end complete()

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
		try {
			return $this->mapper->findByUuid($uuid);
		} catch (Throwable) {
			return null;
		}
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
		$task  = $this->mapper->findByUuid($taskUuid);
		$entry = new TaskAudit();
		$entry->setTaskId((int) $task->getId());
		$entry->setAction('claim');
		$entry->setStateAfter($task->getState());
		$entry->setActor($actor);
		$entry->setPerformerType($task->getPerformerType());
		$entry->setAuthorized(true);
		$entry->setCreated((self::moment(value: $claimedAt) ?? new DateTime()));
		$this->audit->insert($entry);
	}//end recordClaim()

	/**
	 * Delete a task: its calendar copy first, so a later seed does not put a second copy next to it, and then the
	 * notifications about it, so a set's daily refresh does not leave a second 'Aan jou toegewezen' in the bell
	 * whose buttons point at a task that is gone.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return bool True when the task is gone, false when the delete failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-tasks-a-set-wrote
	 */
	#[\Override]
	public function unseed(string $uuid): bool {
		try {
			$task = $this->mapper->findByUuid($uuid);
		} catch (Throwable) {
			return true;
		}

		try {
			$this->calendar->remove(taskUuid: (string) $task->getUuid());
			$this->mapper->delete($task);
		} catch (Throwable) {
			return false;
		}

		$this->withdraw(uuid: (string) $task->getUuid());

		return true;
	}//end unseed()

	/**
	 * Withdraw every notification about a removed task, for every recipient: the call the task notification
	 * listener makes when a task stops being actionable. A failure leaves the task removed.
	 *
	 * @param string $uuid The removed task's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-tasks-a-set-wrote
	 */
	private function withdraw(string $uuid): void {
		if ($this->bell === null || $uuid === '') {
			return;
		}

		try {
			$notification = $this->bell->createNotification();
			$notification->setApp('openregister')->setObject('object', $uuid);
			$this->bell->markProcessed($notification);
		} catch (Throwable) {
			return;
		}
	}//end withdraw()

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
		try {
			$held = $this->mapper->findByKey($key);
		} catch (Throwable) {
			return null;
		}

		if ($held === []) {
			return null;
		}

		return (string) $held[0]->getUuid();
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
		try {
			TaskState::normalise(value: $state);
		} catch (Throwable $e) {
			return $e->getMessage();
		}

		return '';
	}//end stateRefusal()

	/**
	 * A mutable copy of a moment, or null.
	 *
	 * @param mixed $value A DateTimeInterface, or anything else for none.
	 *
	 * @return DateTime|null
	 */
	private static function moment(mixed $value): ?DateTime {
		if ($value instanceof DateTimeInterface) {
			return DateTime::createFromInterface($value);
		}

		return null;
	}//end moment()
}//end class

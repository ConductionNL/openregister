<?php

/**
 * Closing a blocker releases the tasks that waited on it.
 *
 * Listens for the COMMITTED {@see TaskTerminalEvent}. For every open task
 * whose `blocked_by` names the closed task it appends an audit entry
 * `released` through {@see TaskService::record()}, which also announces the
 * task again, so its notification and calendar entry follow with nobody
 * editing it. The blocked flag itself needs no write: it is derived on read
 * from the blocker's terminality.
 *
 * Post-event work (ADR-078): the in-transaction dispatch is ignored, so
 * closing a task never waits on its dependants. A failure for one dependant
 * is logged and the rest still run; the blocker is closed either way.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskBlockerMapperInterface;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\TaskManagerInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskAuditEntry;

/**
 * Releases a closed task's dependants.
 *
 * @template-implements IEventListener<TaskTerminalEvent>
 */
class TaskBlockerReleaseListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param TaskBlockerMapperInterface $tasks Finds the dependants.
	 * @param TaskManagerInterface $service Records the release and announces it.
	 * @param LoggerInterface $logger Failure reporting.
	 */
	public function __construct(
		private readonly TaskBlockerMapperInterface $tasks,
		private readonly TaskManagerInterface $service,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Handle the event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof TaskTerminalEvent === false || $event->isCommitted() === false) {
			return;
		}

		$dependants = $this->dependantsOf(blocker: $event->getTaskUuid());
		if ($dependants === null) {
			return;
		}

		foreach ($dependants as $dependant) {
			$this->recordRelease(event: $event, dependant: $dependant);
		}
	}//end handle()

	/**
	 * The open tasks waiting on a blocker, or null when they could not be read (logged).
	 *
	 * @param string $blocker The UUID of the task that reached a terminal state.
	 *
	 * @return array<int, Task>|null The open dependants, or null on a lookup failure.
	 */
	private function dependantsOf(string $blocker): ?array {
		try {
			return $this->tasks->findOpenBlockedBy(blockerUuid: $blocker);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[TaskBlockerReleaseListener] Could not find the tasks waiting on a closed task: ' . $failure->getMessage(),
				['blocker' => $blocker]
			);

			return null;
		}
	}//end dependantsOf()

	/**
	 * Record on one dependant that its blocker closed; a failure is logged, never thrown.
	 *
	 * @param TaskTerminalEvent $event     The terminal event of the blocker.
	 * @param Task              $dependant The task that waited on it.
	 *
	 * @return void
	 */
	private function recordRelease(TaskTerminalEvent $event, Task $dependant): void {
		try {
			$this->service->record(entry: self::releaseEntry(event: $event, dependant: $dependant));
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[TaskBlockerReleaseListener] Could not record a release: ' . $failure->getMessage(),
				['blocker' => $event->getTaskUuid(), 'task' => $dependant->getUuid()]
			);
		}
	}//end recordRelease()

	/**
	 * The audit entry that releases a dependant: its blocker reached a terminal state.
	 *
	 * @param TaskTerminalEvent $event     The terminal event of the blocker.
	 * @param Task              $dependant The task that waited on it.
	 *
	 * @return TaskAuditEntry
	 */
	private static function releaseEntry(TaskTerminalEvent $event, Task $dependant): TaskAuditEntry {
		return new TaskAuditEntry(
			uuid: (string)$dependant->getUuid(),
			action: 'released',
			actor: null,
			reason: sprintf("Task '%s' it waited on reached state '%s'.", $event->getTaskUuid(), $event->getState())
		);
	}//end releaseEntry()
}//end class

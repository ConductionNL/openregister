<?php

/**
 * Who an engine task is projected for, and into which of their calendars.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-assigned-task-appears-in-the-assignees-own-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskProjectionState;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The individual assignee a task is projected for, and their VTODO-capable
 * calendar (a task list is made for one who has none).
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-assigned-task-appears-in-the-assignees-own-calendar
 */
final class TaskAssigneeCalendar {

	/**
	 * The name of the task list made for an assignee who has none.
	 */
	private const TASK_LIST_NAME = 'Tasks';

	/**
	 * Constructor.
	 *
	 * @param VtodoCalendarLocator $calendars Finds or makes an assignee's VTODO-capable calendar.
	 * @param LoggerInterface      $logger    Logs a skipped projection.
	 */
	public function __construct(
		private readonly VtodoCalendarLocator $calendars,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uid a task is projected for: an individual assignee, or nobody.
	 *
	 * A pooled task has no such person yet; projecting it into an arbitrary
	 * member's calendar would assert an assignment the engine has not made.
	 *
	 * @param Task $task The task.
	 *
	 * @return string|null The assignee uid, or null.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-assigned-task-appears-in-the-assignees-own-calendar
	 */
	public function assigneeOf(Task $task): ?string {
		if ((string)$task->getPerformerType() !== Task::PERFORMER_USER) {
			return null;
		}

		$assignee = trim((string)$task->getAssignee());
		if ($assignee === '') {
			return null;
		}

		return $assignee;
	}//end assigneeOf()

	/**
	 * The calendar an assigned task is projected into, or null when it is not.
	 *
	 * A terminal task that was never projected does not become a calendar
	 * entry now: there is nothing outstanding to show.
	 *
	 * @param Task $task The task, assigned to an individual.
	 * @param TaskProjectionState|null $state The current projection, if any.
	 *
	 * @return int|null The calendar id.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-assigned-task-appears-in-the-assignees-own-calendar
	 */
	public function targetFor(Task $task, ?TaskProjectionState $state): ?int {
		if ($state === null && $task->isInTerminalState() === true) {
			return null;
		}

		return $this->calendarIdFor(task: $task, assignee: (string)$this->assigneeOf(task: $task));
	}//end targetFor()

	/**
	 * The assignee's VTODO-capable calendar id, making a task list when there is none.
	 *
	 * Nextcloud 34 creates a person's `personal` calendar for events only, so
	 * without a list of their own an assigned task never reached anyone's
	 * calendar. A person with no VTODO-capable calendar gets a tasks-only list
	 * (the locator's ensureForUser, as the task-list endpoint makes one). Only
	 * when that fails too is the projection skipped (logged, task unaffected).
	 *
	 * @param Task $task The task.
	 * @param string $assignee The assignee uid.
	 *
	 * @return int|null The calendar id.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-assigned-task-appears-in-the-assignees-own-calendar
	 */
	private function calendarIdFor(Task $task, string $assignee): ?int {
		try {
			return $this->calendars->forUser(uid: $assignee)['id'];
		} catch (NoVtodoCalendarException) {
			// None yet: make the person a task list below.
		}

		try {
			return (int)$this->calendars->ensureForUser(uid: $assignee, name: self::TASK_LIST_NAME)['id'];
		} catch (Throwable $missing) {
			$this->logger->info(
				'[TaskCalendarProjector] Assignee has no VTODO-capable calendar; projection skipped, task unaffected: ' . $missing->getMessage(),
				['task' => (string)$task->getUuid(), 'assignee' => $assignee, 'surface' => TaskProjectionState::SURFACE_CALDAV]
			);

			return null;
		}
	}//end calendarIdFor()
}//end class

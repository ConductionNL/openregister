<?php

/**
 * Books a captured stretch of work onto the TimeManager task linked to an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Db\TimeTrackerLinkMapperInterface;
use OCP\IUserSession;

/**
 * Writes a time entry onto the task linked to an object, creating and linking that task when there is none.
 *
 * The task is the first task linked to the object that is the caller's own
 * and not deleted. Without one, a task named after the object is created
 * under the caller's project {@see CapturedTime::$projectName} of the client
 * linked to the object (the project is created when missing) and linked to
 * the object. An object with neither a usable task nor a usable client is
 * refused: TimeManager has nowhere to put the time. The time entry is then
 * written and linked to the object, all in one transaction.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
class TimeEntryCaptureService {

	/**
	 * Constructor.
	 *
	 * @param TimeTrackerLinkMapperInterface  $links       The object's links to TimeManager entries.
	 * @param TimeTrackerLinkServiceInterface $linkService Whether TimeManager is available.
	 * @param TimeManagerRows                 $rows        TimeManager's own rows, and the transaction the whole capture runs in.
	 * @param IUserSession                    $userSession The caller.
	 */
	public function __construct(
		private readonly TimeTrackerLinkMapperInterface $links,
		private readonly TimeTrackerLinkServiceInterface $linkService,
		private readonly TimeManagerRows $rows,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Book the time onto the object's task and link the new time entry to the object.
	 *
	 * @param LinkTarget   $target The object.
	 * @param CapturedTime $time   The work.
	 *
	 * @return TimeTrackerLink The link of the new time entry.
	 *
	 * @throws Exception 401 without a user, 503 without TimeManager, 409 when the object has no task and no client.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function capture(LinkTarget $target, CapturedTime $time): TimeTrackerLink {
		$uid = $this->capturingUser();

		return $this->rows->transactional(
			function () use ($target, $time, $uid): TimeTrackerLink {
				$capture = new TimeCapture(target: $target, time: $time, owner: [$uid, $this->rows->newCommit(uid: $uid)]);
				return $this->book(capture: $capture);
			}
		);
	}//end capture()

	/**
	 * The signed-in caller, once TimeManager is known to be there to book on.
	 *
	 * @return string The caller's uid.
	 *
	 * @throws Exception 401 without a user, 503 without TimeManager.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	private function capturingUser(): string {
		$uid = $this->userSession->getUser()?->getUID() ?? throw new Exception('Authentication required', 401);
		if ($this->linkService->isTimeManagerAvailable() === false) {
			throw new Exception('NC TimeManager is not available', 503);
		}

		return $uid;
	}//end capturingUser()

	/**
	 * The writes of one capture.
	 *
	 * @param TimeCapture $capture The object, the work, the caller and the commit.
	 *
	 * @return TimeTrackerLink The link of the new time entry.
	 *
	 * @throws Exception 409 when the object has no task and no client.
	 */
	private function book(TimeCapture $capture): TimeTrackerLink {
		$linked = $this->links->findByObjectUuid($capture->target->objectUuid);

		$taskUuid = $this->linkedTask(linked: $linked, uid: $capture->uid()) ?? $this->newTask(capture: $capture, linked: $linked);

		$timeUuid = $this->insertTime(capture: $capture, taskUuid: $taskUuid);

		return $this->links->insert($this->timeLink(capture: $capture, timeUuid: $timeUuid));
	}//end book()

	/**
	 * The link of a new time entry, named after its note or else its task.
	 *
	 * @param TimeCapture $capture  The object, the work, the caller and the commit.
	 * @param string      $timeUuid The time row's uuid.
	 *
	 * @return TimeTrackerLink The link, not yet stored.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	private function timeLink(TimeCapture $capture, string $timeUuid): TimeTrackerLink {
		$time = $capture->time;
		$name = $time->note;
		if ($name === '') {
			$name = $time->taskName;
		}

		$link = $capture->newLink(type: 'time', name: $name);
		// Only the time id: unlinking the task by its id must not take this link with it.
		$link->setTimeId($timeUuid);
		$link->setDuration($time->durationMinutes);
		$link->setStartedAt(new DateTime('@' . $time->start->getTimestamp()));

		return $link;
	}//end timeLink()

	/**
	 * The TimeManager time row of one capture, booked on the given task.
	 *
	 * @param TimeCapture $capture  The object, the work, the caller and the commit.
	 * @param string      $taskUuid The task the time is booked on.
	 *
	 * @return string The time row's uuid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TimeManagerRows::stamp is a pure format of a moment.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	private function insertTime(TimeCapture $capture, string $taskUuid): string {
		$time = $capture->time;

		return $this->rows->insert(
			row: new TimeManagerNewRow(
				table: TimeManagerTables::TIMES,
				values: [
					'start' => TimeManagerRows::stamp(moment: $time->start),
					'end' => TimeManagerRows::stamp(moment: $time->end()),
					'task_uuid' => $taskUuid,
					'note' => $time->note,
				]
			),
			owner: $capture->owner
		);
	}//end insertTime()

	/**
	 * The first task linked to the object that is the caller's and not deleted.
	 *
	 * @param TimeTrackerLink[] $linked The object's links.
	 * @param string            $uid    The caller.
	 *
	 * @return string|null The task's uuid.
	 */
	private function linkedTask(array $linked, string $uid): string|null {
		foreach ($linked as $link) {
			$taskUuid = (string)$link->getTaskId();
			$owned    = new TimeManagerOwnedRow(uuid: $taskUuid, uid: $uid);
			$isTask = $link->getEntryType() === 'task' && $taskUuid !== '';
			if ($isTask === true && $this->rows->isLive(table: TimeManagerTables::TASKS, row: $owned) === true) {
				return $taskUuid;
			}
		}

		return null;
	}//end linkedTask()

	/**
	 * A task named after the object under the project of its linked client, linked to the object.
	 *
	 * @param TimeCapture       $capture The object, the work with the task and project names, the caller and the commit.
	 * @param TimeTrackerLink[] $linked  The object's links.
	 *
	 * @return string The task's uuid.
	 *
	 * @throws Exception 409 when no client the caller owns is linked to the object.
	 */
	private function newTask(TimeCapture $capture, array $linked): string {
		$clientUuid = $this->linkedClient(linked: $linked, uid: $capture->uid())
			?? throw new Exception('Link a TimeManager client or task to this object before booking time on it', 409);

		$taskUuid = $this->insertTask(capture: $capture, projectUuid: $this->projectFor(capture: $capture, clientUuid: $clientUuid));

		$link = $capture->newLink(type: 'task', name: $capture->time->taskName);
		$link->setTaskId($taskUuid);
		$this->links->insert($link);

		return $taskUuid;
	}//end newTask()

	/**
	 * The TimeManager task row named after the capture's task name, under the given project.
	 *
	 * @param TimeCapture $capture     The work with the task name, the caller and the commit.
	 * @param string      $projectUuid The project the task goes under.
	 *
	 * @return string The task's uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	private function insertTask(TimeCapture $capture, string $projectUuid): string {
		return $this->rows->insert(
			row: new TimeManagerNewRow(
				table: TimeManagerTables::TASKS,
				values: ['name' => $capture->time->taskName, 'project_uuid' => $projectUuid, 'billable' => true]
			),
			owner: $capture->owner
		);
	}//end insertTask()

	/**
	 * The caller's project of the capture's project name under the client, created when it is not there yet.
	 *
	 * @param TimeCapture $capture    The work with the project name, the caller and the commit.
	 * @param string      $clientUuid The client linked to the object.
	 *
	 * @return string The project's uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	private function projectFor(TimeCapture $capture, string $clientUuid): string {
		$name = $capture->time->projectName;

		return $this->rows->projectNamed(client: new TimeManagerOwnedRow(uuid: $clientUuid, uid: $capture->uid()), name: $name)
			?? $this->rows->insert(
				row: new TimeManagerNewRow(
					table: TimeManagerTables::PROJECTS,
					values: ['name' => $name, 'client_uuid' => $clientUuid, 'billable' => true]
				),
				owner: $capture->owner
			);
	}//end projectFor()

	/**
	 * The first client linked to the object that is the caller's and not deleted.
	 *
	 * @param TimeTrackerLink[] $linked The object's links.
	 * @param string            $uid    The caller.
	 *
	 * @return string|null The client's uuid.
	 */
	private function linkedClient(array $linked, string $uid): string|null {
		foreach ($linked as $link) {
			$clientUuid = (string)$link->getClientId();
			$owned      = new TimeManagerOwnedRow(uuid: $clientUuid, uid: $uid);
			$isClient = $link->getEntryType() === 'client' && $clientUuid !== '';
			if ($isClient === true && $this->rows->isLive(table: TimeManagerTables::CLIENTS, row: $owned) === true) {
				return $clientUuid;
			}
		}

		return null;
	}//end linkedClient()
}//end class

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
use OCP\IDBConnection;
use OCP\IUserSession;
use Throwable;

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
	 * @param TimeManagerRows                 $rows        TimeManager's own rows.
	 * @param IDBConnection                   $db          The transaction the whole capture runs in.
	 * @param IUserSession                    $userSession The caller.
	 */
	public function __construct(
		private readonly TimeTrackerLinkMapperInterface $links,
		private readonly TimeTrackerLinkServiceInterface $linkService,
		private readonly TimeManagerRows $rows,
		private readonly IDBConnection $db,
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
		$uid = $this->userSession->getUser()?->getUID() ?? throw new Exception('Authentication required', 401);
		if ($this->linkService->isTimeManagerAvailable() === false) {
			throw new Exception('NC TimeManager is not available', 503);
		}

		$this->db->beginTransaction();
		try {
			$capture = new TimeCapture(target: $target, time: $time, owner: [$uid, $this->rows->newCommit(uid: $uid)]);
			$link    = $this->book(capture: $capture);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $link;
	}//end capture()

	/**
	 * The writes of one capture.
	 *
	 * @param TimeCapture $capture The object, the work, the caller and the commit.
	 *
	 * @return TimeTrackerLink The link of the new time entry.
	 *
	 * @throws Exception 409 when the object has no task and no client.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TimeManagerRows::stamp is a pure format of a moment.
	 */
	private function book(TimeCapture $capture): TimeTrackerLink {
		$time   = $capture->time;
		$linked = $this->links->findByObjectUuid($capture->target->objectUuid);

		$taskUuid = $this->linkedTask(linked: $linked, uid: $capture->uid()) ?? $this->newTask(capture: $capture, linked: $linked);

		$timeUuid = $this->rows->insert(
			table: TimeManagerRows::TIMES,
			values: [
				'start' => TimeManagerRows::stamp(moment: $time->start),
				'end' => TimeManagerRows::stamp(moment: $time->end()),
				'task_uuid' => $taskUuid,
				'note' => $time->note,
			],
			owner: $capture->owner
		);

		$name = $time->note;
		if ($name === '') {
			$name = $time->taskName;
		}

		$link = $capture->newLink(type: 'time', name: $name);
		// Only the time id: unlinking the task by its id must not take this link with it.
		$link->setTimeId($timeUuid);
		$link->setDuration($time->durationMinutes);
		$link->setStartedAt(new DateTime('@' . $time->start->getTimestamp()));

		return $this->links->insert($link);
	}//end book()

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
			$isTask = $link->getEntryType() === 'task' && $taskUuid !== '';
			if ($isTask === true && $this->rows->isLive(table: TimeManagerRows::TASKS, uuid: $taskUuid, uid: $uid) === true) {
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
		$uid   = $capture->uid();
		$time  = $capture->time;
		$owner = $capture->owner;
		$clientUuid = $this->linkedClient(linked: $linked, uid: $uid)
			?? throw new Exception('Link a TimeManager client or task to this object before booking time on it', 409);

		$projectUuid = $this->rows->projectNamed(clientUuid: $clientUuid, name: $time->projectName, uid: $uid)
			?? $this->rows->insert(
				table: TimeManagerRows::PROJECTS,
				values: ['name' => $time->projectName, 'client_uuid' => $clientUuid, 'billable' => true],
				owner: $owner
			);

		$taskUuid = $this->rows->insert(
			table: TimeManagerRows::TASKS,
			values: ['name' => $time->taskName, 'project_uuid' => $projectUuid, 'billable' => true],
			owner: $owner
		);

		$link = $capture->newLink(type: 'task', name: $time->taskName);
		$link->setTaskId($taskUuid);
		$this->links->insert($link);

		return $taskUuid;
	}//end newTask()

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
			$isClient = $link->getEntryType() === 'client' && $clientUuid !== '';
			if ($isClient === true && $this->rows->isLive(table: TimeManagerRows::CLIENTS, uuid: $clientUuid, uid: $uid) === true) {
				return $clientUuid;
			}
		}

		return null;
	}//end linkedClient()
}//end class

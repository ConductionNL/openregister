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
 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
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
 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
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
	 * @spec openspec/changes/time-entry-capture-on-an-object/specs/integration-time-tracker/spec.md
	 */
	public function capture(LinkTarget $target, CapturedTime $time): TimeTrackerLink {
		$uid = $this->userSession->getUser()?->getUID() ?? throw new Exception('Authentication required', 401);
		if ($this->linkService->isTimeManagerAvailable() === false) {
			throw new Exception('NC TimeManager is not available', 503);
		}

		$this->db->beginTransaction();
		try {
			$link = $this->book(target: $target, time: $time, uid: $uid);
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
	 * @param LinkTarget   $target The object.
	 * @param CapturedTime $time   The work.
	 * @param string       $uid    The caller.
	 *
	 * @return TimeTrackerLink The link of the new time entry.
	 *
	 * @throws Exception 409 when the object has no task and no client.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TimeManagerRows::stamp is a pure format of a moment.
	 */
	private function book(LinkTarget $target, CapturedTime $time, string $uid): TimeTrackerLink {
		$linked = $this->links->findByObjectUuid($target->objectUuid);
		$commit = $this->rows->newCommit(uid: $uid);
		$owner = [$uid, $commit];

		$taskUuid = $this->linkedTask(linked: $linked, uid: $uid) ?? $this->newTask(target: $target, linked: $linked, time: $time, owner: $owner);

		$timeUuid = $this->rows->insert(
			table: TimeManagerRows::TIMES,
			values: [
				'start' => TimeManagerRows::stamp(moment: $time->start),
				'end' => TimeManagerRows::stamp(moment: $time->end()),
				'task_uuid' => $taskUuid,
				'note' => $time->note,
			],
			owner: $owner
		);

		$name = $time->note;
		if ($name === '') {
			$name = $time->taskName;
		}

		$link = $this->linkOf(target: $target, type: 'time', name: $name, uid: $uid);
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
	private function linkedTask(array $linked, string $uid): ?string {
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
	 * @param LinkTarget                  $target The object.
	 * @param TimeTrackerLink[]           $linked The object's links.
	 * @param CapturedTime                $time   The work, with the task and project names.
	 * @param array{0: string, 1: string} $owner  The caller and the commit uuid.
	 *
	 * @return string The task's uuid.
	 *
	 * @throws Exception 409 when no client the caller owns is linked to the object.
	 */
	private function newTask(LinkTarget $target, array $linked, CapturedTime $time, array $owner): string {
		$uid = $owner[0];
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

		$link = $this->linkOf(target: $target, type: 'task', name: $time->taskName, uid: $uid);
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
	private function linkedClient(array $linked, string $uid): ?string {
		foreach ($linked as $link) {
			$clientUuid = (string)$link->getClientId();
			$isClient = $link->getEntryType() === 'client' && $clientUuid !== '';
			if ($isClient === true && $this->rows->isLive(table: TimeManagerRows::CLIENTS, uuid: $clientUuid, uid: $uid) === true) {
				return $clientUuid;
			}
		}

		return null;
	}//end linkedClient()

	/**
	 * A new link row of one entry kind, stamped for the object and the caller.
	 *
	 * @param LinkTarget $target The object.
	 * @param string     $type   `task` or `time`.
	 * @param string     $name   The name the link shows.
	 * @param string     $uid    The caller.
	 *
	 * @return TimeTrackerLink The unsaved link.
	 */
	private function linkOf(LinkTarget $target, string $type, string $name, string $uid): TimeTrackerLink {
		$link = new TimeTrackerLink();
		$link->setEntryType($type);
		$link->setName($name);
		$target->stamp(link: $link, linkedBy: $uid);

		return $link;
	}//end linkOf()
}//end class

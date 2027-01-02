<?php

/**
 * TimeTrackerLinkShapes: the pure shapes of a stored time-tracker link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TimeTracker;

use DateTime;
use OCA\OpenRegister\Db\TimeTrackerLink;

/**
 * The pure shapes of a stored time-tracker link: the row the API returns, the entry id and deep link it names,
 * whether its cached metadata is stale, and how fresh metadata is copied onto it.
 *
 * Lifted out of TimeTrackerLinkService, which builds it.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeTrackerLinkShapes {

	/**
	 * A task entry.
	 *
	 * @var string
	 */
	private const ENTRY_TASK = 'task';

	/**
	 * A time entry.
	 *
	 * @var string
	 */
	private const ENTRY_TIME = 'time';

	/**
	 * How long cached metadata stays fresh, in seconds (24 hours).
	 *
	 * @var int
	 */
	private const STALE_AFTER = 86400;

	/**
	 * Convert a TimeTrackerLink into the registry leaf-row shape (the
	 * three-kind shape the bespoke tab + TimeProvider share).
	 *
	 * @param TimeTrackerLink $link Link row.
	 *
	 * @return array<string,mixed>
	 */
	public function rowFromLink(TimeTrackerLink $link): array {
		$entryType = (string)$link->getEntryType();
		$id        = $this->entryId(link: $link);
		$name      = (string)$link->getName();

		$row         = ['id' => $id, 'kind' => $entryType, 'type' => $entryType, 'title' => $name, 'name' => $name];
		$row         = array_merge($row, $this->cachedColumns(link: $link));
		$row['url']  = $this->entryDeepLink(entryType: $entryType, id: $id);
		$row['data'] = $link->jsonSerialize();

		return $row;
	}//end rowFromLink()

	/**
	 * The id columns and cached metadata of a link, in leaf-row form.
	 *
	 * @param TimeTrackerLink $link Link row.
	 *
	 * @return array<string,mixed>
	 */
	public function cachedColumns(TimeTrackerLink $link): array {
		return [
			'clientId' => $link->getClientId(),
			'taskId' => $link->getTaskId(),
			'timeId' => $link->getTimeId(),
			'duration' => $link->getDuration(),
			'billable' => $link->getBillable(),
			'startedAt' => $link->getStartedAt()?->format(DateTime::ATOM),
		];
	}//end cachedColumns()

	/**
	 * The upstream entry id carried by the link, per entry type.
	 *
	 * @param TimeTrackerLink $link Link row.
	 *
	 * @return string
	 */
	public function entryId(TimeTrackerLink $link): string {
		switch ((string)$link->getEntryType()) {
			case self::ENTRY_TASK:
				return (string)$link->getTaskId();
			case self::ENTRY_TIME:
				return (string)$link->getTimeId();
			default:
				return (string)$link->getClientId();
		}
	}//end entryId()

	/**
	 * Build the NC TimeManager deep link for an entry.
	 *
	 * @param string $entryType Entry kind.
	 * @param string $id Upstream entry uuid.
	 *
	 * @return string
	 */
	public function entryDeepLink(string $entryType, string $id): string {
		switch ($entryType) {
			case self::ENTRY_TASK:
				return '/index.php/apps/timemanager/tasks/' . $id;
			case self::ENTRY_TIME:
				return '/index.php/apps/timemanager/times/' . $id;
			default:
				return '/index.php/apps/timemanager/clients/' . $id;
		}
	}//end entryDeepLink()

	/**
	 * Overwrite the cached metadata with upstream info; a missing name or value keeps the cached one.
	 *
	 * @param TimeTrackerLink     $link The link row.
	 * @param array<string,mixed> $info Normalised upstream info.
	 *
	 * @return void
	 */
	public function applyCachedInfo(TimeTrackerLink $link, array $info): void {
		if (($info['name'] ?? '') !== '') {
			$link->setName((string)$info['name']);
		}

		$link->setDuration($info['duration'] ?? $link->getDuration());
		$link->setBillable($info['billable'] ?? $link->getBillable());
		$link->setStartedAt($info['startedAt'] ?? $link->getStartedAt());
	}//end applyCachedInfo()

	/**
	 * Whether a link row's cache is older than the stale window.
	 *
	 * @param TimeTrackerLink $link The link row.
	 *
	 * @return bool
	 */
	public function isStale(TimeTrackerLink $link): bool {
		$linkedAt = $link->getLinkedAt();

		return $linkedAt === null || (time() - $linkedAt->getTimestamp()) > self::STALE_AFTER;
	}//end isStale()
}//end class

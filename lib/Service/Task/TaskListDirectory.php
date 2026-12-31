<?php

/**
 * The task lists (VTODO calendars) of one user that the caller may write to.
 *
 * The mail panel's task dialog lets the caller put a task in another person's
 * list. Only a list of that person which is shared with the caller with write
 * access qualifies; the caller's own lists always do. Everything is read from
 * the CALLER's calendar home, because that is where CalDAV lists the shares
 * the caller received, each with its owner and its read-only flag, so no list
 * the caller cannot reach is ever named.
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
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\DAV\CalDAV\CalDavBackend;

/**
 * Lists the VTODO calendars of an owner that a caller may write to.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TaskListDirectory {

	/**
	 * The CalDAV property naming a calendar's owner principal.
	 */
	private const OWNER = '{http://owncloud.org/ns}owner-principal';

	/**
	 * The CalDAV property that marks a share the caller may only read.
	 */
	private const READ_ONLY = '{http://owncloud.org/ns}read-only';

	/**
	 * The CalDAV property naming a calendar's supported component set.
	 */
	private const COMPONENT_SET = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';

	/**
	 * The principal prefix of a user.
	 */
	private const USER_PRINCIPAL = 'principals/users/';

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend        $calDavBackend The calendar store.
	 * @param VtodoCalendarLocator $locator       What "supports VTODO" means, shared with the other callers.
	 */
	public function __construct(
		private readonly CalDavBackend $calDavBackend,
		private readonly VtodoCalendarLocator $locator,
	) {

	}//end __construct()

	/**
	 * The task lists of `$owner` that `$caller` may write to, in CalDAV order.
	 *
	 * For `$owner === $caller` that is every own VTODO list; for another owner
	 * only the lists that owner shared with the caller without the read-only flag.
	 *
	 * @param string $caller The signed-in user.
	 * @param string $owner  Whose lists.
	 *
	 * @return list<array{id: int, uri: string, displayName: string, color: string|null, owner: string, shared: bool}> The lists.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function writableLists(string $caller, string $owner): array {
		$lists = [];
		foreach ($this->calDavBackend->getCalendarsForUser(self::USER_PRINCIPAL . $caller) as $calendar) {
			$list = $this->writableListOf(calendar: $calendar, caller: $caller);
			if ($list !== null && $list['owner'] === $owner) {
				$lists[] = $list;
			}
		}

		return $lists;
	}//end writableLists()

	/**
	 * The ids of every VTODO calendar in the caller's home that the caller may write to, whoever owns it.
	 *
	 * The caller's own lists and the lists shared with them with write access;
	 * a list shared read-only is left out, because a write through the CalDAV
	 * backend passes no Sabre ACL and would change another person's task.
	 *
	 * @param string $caller The signed-in user.
	 *
	 * @return list<int> The calendar ids.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-the-session-user-updates-one-of-their-own-tasks-by-uid
	 */
	public function writableCalendarIds(string $caller): array {
		$ids = [];
		foreach ($this->calDavBackend->getCalendarsForUser(self::USER_PRINCIPAL . $caller) as $calendar) {
			$list = $this->writableListOf(calendar: $calendar, caller: $caller);
			if ($list !== null) {
				$ids[] = $list['id'];
			}
		}

		return $ids;
	}//end writableCalendarIds()

	/**
	 * One calendar of the caller's home as a list entry, or null when it holds no tasks or the caller may only read it.
	 *
	 * @param array  $calendar The calendar row the backend returned.
	 * @param string $caller   The signed-in user.
	 *
	 * @return array{id: int, uri: string, displayName: string, color: string|null, owner: string, shared: bool}|null The entry.
	 */
	private function writableListOf(array $calendar, string $caller): array|null {
		if ($this->locator->supportsVtodo(components: ($calendar[self::COMPONENT_SET] ?? null)) === false) {
			return null;
		}

		$owner = $this->ownerOf(calendar: $calendar, caller: $caller);
		$shared = ($owner !== $caller);
		if ($shared === true && (bool)($calendar[self::READ_ONLY] ?? false) === true) {
			return null;
		}

		return self::entryOf(calendar: $calendar, ownership: ['owner' => $owner, 'shared' => $shared]);
	}//end writableListOf()

	/**
	 * The list entry for a calendar: its id, uri, display name and color, then who owns it.
	 *
	 * @param array                              $calendar  The calendar row the backend returned.
	 * @param array{owner: string, shared: bool} $ownership The owner's uid and whether the list is shared with the caller.
	 *
	 * @return array{id: int, uri: string, displayName: string, color: string|null, owner: string, shared: bool} The entry.
	 */
	private static function entryOf(array $calendar, array $ownership): array {
		$color = ($calendar['{http://apple.com/ns/ical/}calendar-color'] ?? null);
		if ($color !== null) {
			$color = (string)$color;
		}

		return [
			'id'          => (int)$calendar['id'],
			'uri'         => (string)$calendar['uri'],
			'displayName' => (string)($calendar['{DAV:}displayname'] ?? $calendar['uri']),
			'color'       => $color,
		] + $ownership;
	}//end entryOf()

	/**
	 * The uid owning a calendar; a calendar without an owner principal is the caller's own.
	 *
	 * A calendar owned by a principal that is not a user (a room, a resource)
	 * answers '' so it never matches an owner the caller names.
	 *
	 * @param array  $calendar The calendar row.
	 * @param string $caller   The signed-in user.
	 *
	 * @return string The owner's uid.
	 */
	private function ownerOf(array $calendar, string $caller): string {
		$principal = (string)($calendar[self::OWNER] ?? '');
		if ($principal === '') {
			return $caller;
		}

		if (str_starts_with($principal, self::USER_PRINCIPAL) === false) {
			return '';
		}

		return substr($principal, strlen(self::USER_PRINCIPAL));
	}//end ownerOf()
}//end class

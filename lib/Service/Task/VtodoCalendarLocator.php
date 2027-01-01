<?php

/**
 * Finds a user's first VTODO-capable calendar, for ANY user by uid.
 *
 * The older CalDAV leaf resolved the SESSION user's calendar; a projection
 * needs the ASSIGNEE's, because a task assigned by A to B belongs in B's
 * calendar (flow-task-inbox-projections, design D-5). Both callers share
 * this one lookup so the two cannot disagree on what "supports VTODO" means.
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
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\VtodoCalendarCheckInterface;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;

/**
 * Calendar selection by uid.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */
class VtodoCalendarLocator implements VtodoCalendarCheckInterface {

	/**
	 * The CalDAV property naming a calendar's supported component set.
	 */
	private const COMPONENT_SET = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';

	/**
	 * The uri of a task list made by {@see self::ensureForUser()}.
	 */
	private const NEW_LIST_URI = 'tasks';

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend $calDavBackend The calendar store.
	 */
	public function __construct(
		private readonly CalDavBackend $calDavBackend,
	) {

	}//end __construct()

	/**
	 * The user's first VTODO-supporting calendar.
	 *
	 * @param string $uid The calendar owner.
	 *
	 * @return array{id: int, uri: string} The calendar id and uri.
	 *
	 * @throws NoVtodoCalendarException When the user has no calendar accepting tasks.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
	 */
	public function forUser(string $uid): array {
		$calendars = $this->calDavBackend->getCalendarsForUser('principals/users/' . $uid);

		foreach ($calendars as $calendar) {
			if ($this->supportsVtodo(components: ($calendar[self::COMPONENT_SET] ?? null)) === true) {
				return [
					'id' => (int)$calendar['id'],
					'uri' => (string)$calendar['uri'],
				];
			}
		}

		throw new NoVtodoCalendarException(userId: $uid);
	}//end forUser()

	/**
	 * The user's first task list, made on the spot when there is none (#977).
	 *
	 * The new calendar takes tasks only, so it does not show up as an empty
	 * event calendar in the Calendar app. Its uri is `tasks`, or `tasks-2`,
	 * `tasks-3` ... when the user already has a calendar of that uri.
	 *
	 * @param string $uid  The calendar owner.
	 * @param string $name The display name of a new list.
	 *
	 * @return array{id: int, uri: string, created: bool} The list, and whether it was made now.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
	 */
	public function ensureForUser(string $uid, string $name): array {
		try {
			return $this->forUser(uid: $uid) + ['created' => false];
		} catch (NoVtodoCalendarException) {
			// None yet: make one below.
		}

		$principal = 'principals/users/' . $uid;
		$uri       = $this->freeUri(principal: $principal);
		$this->calDavBackend->createCalendar($principal, $uri, [
			'{DAV:}displayname' => $name,
			// CalDavBackend's internal spelling of the component set, so no Sabre property object is needed.
			'components' => 'VTODO',
		]);

		return $this->forUser(uid: $uid) + ['created' => true];
	}//end ensureForUser()

	/**
	 * The first calendar uri the user does not have yet: the new-list uri, then that uri with -2, -3 and so on.
	 *
	 * @param string $principal The user's principal uri.
	 *
	 * @return string
	 */
	private function freeUri(string $principal): string {
		$taken  = array_map(
			static fn (array $calendar): string => (string)($calendar['uri'] ?? ''),
			$this->calDavBackend->getCalendarsForUser($principal)
		);
		$uri    = self::NEW_LIST_URI;
		$suffix = 2;
		while (in_array($uri, $taken, true) === true) {
			$uri = self::NEW_LIST_URI . '-' . $suffix++;
		}

		return $uri;
	}//end freeUri()

	/**
	 * Whether a supported-calendar-component-set value names VTODO.
	 *
	 * Handles the object, string and iterable shapes the backend has been
	 * observed to return.
	 *
	 * @param mixed $components The property value.
	 *
	 * @return bool True when VTODO is supported.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
	 */
	#[\Override]
	public function supportsVtodo(mixed $components): bool {
		if (is_string($components) === true) {
			return stripos($components, 'VTODO') !== false;
		}

		if (is_object($components) === true && method_exists($components, 'getValue') === true) {
			$components = (array)$components->getValue();
		}

		if (is_iterable($components) === false) {
			return false;
		}

		return $this->namesVtodo(components: $components);
	}//end supportsVtodo()

	/**
	 * Whether an iterable of component names contains VTODO.
	 *
	 * @param iterable<mixed> $components The component names.
	 *
	 * @return bool True when one is VTODO, any case.
	 */
	private function namesVtodo(iterable $components): bool {
		foreach ($components as $component) {
			if (is_scalar($component) === true && strtoupper((string)$component) === 'VTODO') {
				return true;
			}
		}

		return false;
	}//end namesVtodo()
}//end class

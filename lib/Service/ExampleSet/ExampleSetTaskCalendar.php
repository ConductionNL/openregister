<?php

/**
 * OpenRegister Example Set Task Calendar
 *
 * A set's task is copied into its assignee's calendar by the task engine, and
 * that copy needs a calendar that takes tasks. A demo account a seed has just
 * created has none yet: Nextcloud writes the Personal calendar at the first
 * sign-in, so on a fresh demo every set task was written without its calendar
 * copy and the account's task lists stayed empty until a later --refresh.
 * Before a task is written, the set gives its assignee the Personal calendar
 * Nextcloud would have written, when the account has no calendar that takes
 * tasks. Like the calendar the appointments writer creates, it is the
 * account's own and stays when the set is removed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Kernel\Contracts\VtodoCalendarCheckInterface;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Gives a set task's assignee a calendar that takes tasks.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */
class ExampleSetTaskCalendar {

	/**
	 * The uri and name Nextcloud gives the calendar it writes at the first sign-in (CalDavBackend's
	 * PERSONAL_CALENDAR_URI and PERSONAL_CALENDAR_NAME).
	 */
	private const PERSONAL_URI  = 'personal';
	private const PERSONAL_NAME = 'Personal';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the calendar store and the VTODO calendar lookup.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Write the account's Personal calendar when it has no calendar that takes tasks.
	 *
	 * Best effort: a calendar that cannot be written leaves the task as it was without one (the engine logs the
	 * skipped copy), so it never refuses the task.
	 *
	 * @param string $uid The assignee's account; '' does nothing.
	 *
	 * @return bool True when a calendar was written.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function ensureFor(string $uid): bool {
		if ($uid === '') {
			return false;
		}

		try {
			return $this->createPersonalIfMissing(principal: 'principals/users/'.$uid);
		} catch (Throwable) {
			return false;
		}
	}//end ensureFor()

	/**
	 * Create the Personal calendar of a principal that has no calendar for tasks yet.
	 *
	 * @param string $principal The CalDAV principal of the account.
	 *
	 * @return bool True when the calendar was created; false when CalDAV is unavailable or a calendar is already there.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	private function createPersonalIfMissing(string $principal): bool {
		$caldav  = $this->container->get(CalDavBackend::class);
		$locator = $this->container->get(VtodoCalendarCheckInterface::class);
		if ($caldav instanceof CalDavBackend === false || $locator instanceof VtodoCalendarCheckInterface === false) {
			return false;
		}

		if ($this->hasTaskCalendar(calendars: $caldav->getCalendarsForUser($principal), locator: $locator) === true) {
			return false;
		}

		$caldav->createCalendar($principal, self::PERSONAL_URI, ['{DAV:}displayname' => self::PERSONAL_NAME]);

		return true;
	}//end createPersonalIfMissing()

	/**
	 * Whether one of the calendars takes tasks or is the Personal calendar.
	 *
	 * @param array                       $calendars The principal's calendars.
	 * @param VtodoCalendarCheckInterface $locator   Tells whether a calendar takes tasks.
	 *
	 * @return bool True when no Personal calendar has to be created.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	private function hasTaskCalendar(array $calendars, VtodoCalendarCheckInterface $locator): bool {
		foreach ($calendars as $calendar) {
			// A calendar that takes tasks is there; a Personal calendar that does not is the account's choice.
			if ($locator->supportsVtodo(components: ($calendar['{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set'] ?? null)) === true
				|| ($calendar['uri'] ?? null) === self::PERSONAL_URI
			) {
				return true;
			}
		}

		return false;
	}//end hasTaskCalendar()
}//end class

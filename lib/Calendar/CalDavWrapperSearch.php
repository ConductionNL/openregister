<?php

/**
 * CalDavWrapperSearch — what Nextcloud's CalDAV wrapper of an app calendar searches for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * The searched value and the properties searched in, as one ICalendar::search()
 * call passes them, and whether one VEVENT matches them the way the CalDAV
 * wrapper (AppCalendar) searches: everything, a UID or a `<UID>.ics` filename.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
final class CalDavWrapperSearch {

	/**
	 * Build a search.
	 *
	 * @param string             $pattern    The searched value.
	 * @param array<int, string> $properties The properties searched in.
	 */
	public function __construct(
		public readonly string $pattern,
		public readonly array $properties,
	) {
	}//end __construct()

	/**
	 * Whether one VEVENT matches: an empty pattern matches every event, a `UID`
	 * search the event with that UID, an `X-FILENAME` search the event named `<UID>.ics`.
	 *
	 * @param array<string, mixed> $vevent The VEVENT properties.
	 *
	 * @return bool True when it matches.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function matches(array $vevent): bool {
		if ($this->pattern === '') {
			return true;
		}

		$uid = (string)($vevent['UID'][0] ?? '');
		if (in_array('UID', $this->properties, true) === true && $uid === $this->pattern) {
			return true;
		}

		return in_array('X-FILENAME', $this->properties, true) === true && $uid . '.ics' === $this->pattern;
	}//end matches()
}//end class

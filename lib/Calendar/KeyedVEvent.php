<?php

/**
 * KeyedVEvent — a VEVENT that answers a property name as an array key.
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

use Sabre\VObject\Component\VEvent;

/**
 * A VEVENT that also answers a property name as an array key.
 *
 * Nextcloud's AppCalendar groups the search results by `$object['UID']`.
 * On a plain Sabre component that reads a numeric child list and warns
 * "Undefined array key"; this event answers the UID property instead.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class KeyedVEvent extends VEvent {
	/**
	 * Whether a property (by name) or a child (by index) exists.
	 *
	 * @param mixed $offset The property name or index.
	 *
	 * @return bool True when it exists.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	#[\Override]
	public function offsetExists($offset): bool {
		if (is_string($offset) === true) {
			return $this->__isset(name: $offset);
		}

		return parent::offsetExists(offset: $offset);
	}//end offsetExists()

	/**
	 * The first property with that name, or the child at that index.
	 *
	 * @param mixed $offset The property name or index.
	 *
	 * @return mixed The property or child.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	#[\Override]
	public function offsetGet($offset): mixed {
		if (is_string($offset) === true) {
			return $this->__get(name: $offset);
		}

		return parent::offsetGet(offset: $offset);
	}//end offsetGet()
}//end class

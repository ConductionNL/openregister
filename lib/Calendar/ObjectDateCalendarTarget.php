<?php

/**
 * ObjectDateCalendarTarget — the schema or saved view one platform calendar lists.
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
 * The scope the feed's event generator lists for a platform calendar: a schema or a saved view.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
final readonly class ObjectDateCalendarTarget {

	/**
	 * Constructor.
	 *
	 * @param string $scopeType CalendarFeedToken::SCOPE_SCHEMA or CalendarFeedToken::SCOPE_VIEW.
	 * @param string $scopeId   The schema or view id.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function __construct(
		public string $scopeType,
		public string $scopeId,
	) {
	}//end __construct()
}//end class

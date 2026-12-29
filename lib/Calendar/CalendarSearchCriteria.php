<?php

/**
 * CalendarSearchCriteria — the text pattern and options of one ICalendar::search() call.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * The summary text pattern and the search options of one calendar search.
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final readonly class CalendarSearchCriteria {

	/**
	 * Constructor.
	 *
	 * @param string               $pattern The summary text pattern; '' matches every event.
	 * @param array<string, mixed> $options The search options (`timerange` is read).
	 */
	public function __construct(
		public string $pattern='',
		public array $options=[],
	) {
	}//end __construct()
}//end class

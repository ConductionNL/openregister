<?php

/**
 * CalendarSearchPage — the paging of one ICalendar::search() call.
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
 * The page size and offset of one calendar search; null means no limit or no offset.
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final readonly class CalendarSearchPage {

	/**
	 * Constructor.
	 *
	 * @param int|null $limit  The page size, or null for no limit.
	 * @param int|null $offset The page offset, or null.
	 */
	public function __construct(
		public ?int $limit=null,
		public ?int $offset=null,
	) {
	}//end __construct()
}//end class

<?php

/**
 * FlowTimerCalendarInterface: one role of FlowTimerMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\FlowTimer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowTimer;

use OCA\OpenRegister\Db\FlowTimer;

/**
 * The open timers that count on one working calendar.
 */
interface FlowTimerCalendarInterface {

	/**
	 * The OPEN timers that name a working calendar, oldest first.
	 *
	 * Only `armed` and `suspended` block a calendar's deletion: a fired,
	 * cancelled or superseded timer will never consult the calendar again, so
	 * refusing on its account would make a calendar undeletable forever.
	 *
	 * @param string $calendarSlug The calendar's slug.
	 * @param int $limit How many rows to return at most.
	 *
	 * @return array<int, FlowTimer> The open timers naming that calendar.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-only-an-administrator-writes-a-calendar-and-a-referenced-one-cannot-be-deleted
	 */
	public function findOpenByCalendarSlug(string $calendarSlug, int $limit): array;

	/**
	 * How many OPEN timers name a working calendar.
	 *
	 * Counted in the database rather than by measuring
	 * {@see findOpenByCalendarSlug()}, whose result is capped at the ten uuids
	 * the refusal quotes: a count read off a capped page would report ten for
	 * a calendar a thousand timers depend on.
	 *
	 * @param string $calendarSlug The calendar's slug.
	 *
	 * @return integer The number of armed or suspended timers.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-only-an-administrator-writes-a-calendar-and-a-referenced-one-cannot-be-deleted
	 */
	public function countOpenByCalendarSlug(string $calendarSlug): int;
}//end interface

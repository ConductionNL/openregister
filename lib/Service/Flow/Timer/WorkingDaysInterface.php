<?php

/**
 * WorkingDaysInterface: Names a working calendar and tells which dates are working days in its time zone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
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

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;

/**
 * Names a working calendar and tells which dates are working days in its time zone.
 *
 * One role of WorkingCalendarInterface: a caller that needs only this role types against it.
 */
interface WorkingDaysInterface extends BusinessCalendarInterface {
	/**
	 * The calendar's name.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function getSlug(): string;

	/**
	 * The zone the organisation counts its days in.
	 *
	 * WHY A CALENDAR HAS A ZONE, AND WHY IT IS NOT THE VIEWER'S. A calendar
	 * date is not an instant: "the term ends on 2 June" becomes a moment only
	 * once somebody says where midnight is. Without a zone the answer is the
	 * server's, which means a term computed at 23:30 UTC lands a day early for
	 * an organisation in Amsterdam and nothing on screen says why.
	 *
	 * It is the ORGANISATION's zone and not the signed-in person's. A display
	 * preference must not move a statutory deadline: two handlers on one case
	 * would then be owed different days, and the one who travelled would be
	 * right.
	 *
	 * @return string An IANA zone name.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function getTimezone(): string;

	/**
	 * The non-working dates of a year, computed from the rules and memoised.
	 *
	 * @param int $year The year.
	 *
	 * @return array<string, string> `Y-m-d` => name.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function nonWorkingDates(int $year): array;

	/**
	 * Whether the calendar day containing this instant is a working day.
	 *
	 * @param DateTimeInterface $moment Any instant on the day.
	 *
	 * @return boolean True on a working weekday that is not a non-working date.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function isWorkingDay(DateTimeInterface $moment): bool;

	/**
	 * An instant on this calendar's wall clock: its own zone when it names one, else the moment's own clock.
	 *
	 * @param DateTimeInterface $moment Any instant.
	 *
	 * @return DateTimeImmutable The instant, on the calendar's wall clock.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function local(DateTimeInterface $moment): DateTimeImmutable;
}//end interface

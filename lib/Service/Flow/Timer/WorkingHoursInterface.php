<?php

/**
 * WorkingHoursInterface: The working weekdays, day start and end, hours per working day and service hours of a working calendar.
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

/**
 * The working weekdays, day start and end, hours per working day and service hours of a working calendar.
 *
 * One role of WorkingCalendarInterface: a caller that needs only this role types against it.
 */
interface WorkingHoursInterface {
	/**
	 * The ISO weekdays that are working days.
	 *
	 * Exposed so the admin preview can echo back the weekdays it actually
	 * validated: a panel that previews the holidays but shows the weekdays
	 * straight from its own form cannot tell the reader that a malformed
	 * weekday list was normalised away.
	 *
	 * @return array<int, int> ISO weekdays, 1 = Monday.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
	 */
	public function getWorkingWeekdays(): array;

	/**
	 * The minute of the day the working day opens.
	 *
	 * WHY THE CALENDAR CARRIES A TIME OF DAY AT ALL. Until now a calendar
	 * answered which DAYS are worked and how many hours one of them holds,
	 * which is everything a deadline needs: "five business days from now"
	 * never asks what time the office opens. Elapsed business time does ask.
	 * A case entered at 16:00 on Friday and left at 09:00 on Monday spans one
	 * working hour or eight depending entirely on where the day starts, and
	 * there is no honest way to answer without knowing.
	 *
	 * The window is start plus `hoursPerWorkingDay`, so the two can never
	 * disagree: a calendar cannot say the day is eight hours long and then
	 * describe a nine-hour window.
	 *
	 * @return integer Minutes past midnight.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function getDayStartsAtMinute(): int;

	/**
	 * The minute of the day the working day closes.
	 *
	 * @return integer Minutes past midnight, never beyond the end of the day.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function getDayEndsAtMinute(): int;

	/**
	 * Working hours in one working day.
	 *
	 * @return float The hours.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function getHoursPerWorkingDay(): float;

	/**
	 * The hours of the day this calendar's clock runs, per weekday; empty when none are declared.
	 *
	 * @return ServiceHours The declared windows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function getServiceHours(): ServiceHours;
}//end interface

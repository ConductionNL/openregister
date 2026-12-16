<?php

/**
 * SlaMeasureInterface: measuring business time between instants and converting between units.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

/**
 * Measuring business time and converting amounts between units, part of {@see SlaCalculatorInterface}.
 */
interface SlaMeasureInterface {

	/**
	 * How much business time lies between two instants, signed.
	 *
	 * @param CalendarSpan $span The start, the end (before the start yields a negative amount) and the resolved calendar.
	 * @param string       $unit The unit.
	 *
	 * @return float The amount in the unit.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	public function measure(CalendarSpan $span, string $unit): float;

	/**
	 * How many WORKING hours lie between two instants.
	 *
	 * NOT THE SAME QUESTION AS `measure(..., UNIT_HOURS, ...)`, and the
	 * difference is the whole point of this method. That one answers wall
	 * clock: seconds divided by 3600, weekends and nights included, which is
	 * right for a deadline expressed in hours. This one answers how much of
	 * that interval the organisation was actually open, which is what a
	 * report comparing two teams has to count. A phase entered at 16:00 on
	 * Friday and left at 09:00 on Monday is 65 wall-clock hours and one
	 * working hour, and reporting the first rewards whoever draws the Friday
	 * afternoon cases.
	 *
	 * `measure(..., UNIT_BUSINESS_DAYS, ...)` cannot stand in for it either.
	 * It counts fractions of a CALENDAR day on working days, so the same
	 * interval reads 0.71 business days, and converting that at eight hours a
	 * day gives 5.67: a number that counts Friday evening and Monday before
	 * dawn as work. Both are defensible for a deadline and neither is
	 * elapsed working time.
	 *
	 * Negative when `to` precedes `from`, like `measure()`.
	 *
	 * @param CalendarSpan $span The start, the end, and the resolved calendar, which supplies
	 *                          the working weekdays, the non-working dates and the hours of the day.
	 *
	 * @return float The working hours between the two instants.
	 *
	 * @throws \OCA\OpenRegister\Exception\FlowTimerValidationException When the interval is longer than the walk allows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function elapsedBusinessHours(CalendarSpan $span): float;

	/**
	 * Convert an amount between units, through hours as the pivot: one business
	 * day is the calendar's working hours, one calendar day is 24 hours.
	 *
	 * @param UnitConversion $conversion The amount, the unit it is in, the unit wanted, and the calendar that supplies hoursPerWorkingDay.
	 *
	 * @return float The converted amount.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-extension-is-bounded-and-may-only-be-granted-before-expiry
	 */
	public function convert(UnitConversion $conversion): float;
}//end interface

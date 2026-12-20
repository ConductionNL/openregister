<?php

/**
 * Per-day sums over a span of a working calendar.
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

use Closure;
use DateTimeImmutable;

/**
 * Walks a span day by day on the calendar's wall clock and sums what each working day contributes:
 * the fraction of the day covered (business days) or the overlap with the working window (hours).
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */
final class CalendarDaySums {

	/**
	 * Seconds in a day, the fraction base for business days.
	 *
	 * @var int
	 */
	private const DAY = 86400;

	/**
	 * Constructor.
	 *
	 * @param int $maxDays Upper bound on calendar days walked in one sum.
	 */
	public function __construct(
		private readonly int $maxDays,
	) {
	}//end __construct()

	/**
	 * Business days a forward span covers: each working day counts by the fraction of it covered.
	 *
	 * @param CalendarSpan $span The span; `to` is not before `from`.
	 *
	 * @return float|null The business days, or null when the span is longer than the walk allows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	public function businessDays(CalendarSpan $span): ?float {
		$local = self::localSpan(span: $span);

		return $this->sumPerDay(span: $local, perDay: fn (DateTimeImmutable $cursor): float => $this->workingFraction(span: $local, cursor: $cursor));
	}//end businessDays()

	/**
	 * Working hours a forward span covers: each working day contributes its overlap with the working window.
	 *
	 * @param CalendarSpan $span The span; `to` is not before `from`.
	 *
	 * @return float|null The hours, or null when the span is longer than the walk allows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function workingHours(CalendarSpan $span): ?float {
		$local = self::localSpan(span: $span);

		return $this->sumPerDay(span: $local, perDay: fn (DateTimeImmutable $cursor): float => $this->hoursOn(span: $local, cursor: $cursor));
	}//end workingHours()

	/**
	 * The span on the calendar's wall clock, so its days start at local midnight.
	 *
	 * @param CalendarSpan $span The span.
	 *
	 * @return CalendarSpan The same instants in the calendar's zone.
	 */
	private static function localSpan(CalendarSpan $span): CalendarSpan {
		return new CalendarSpan(
			from: $span->calendar->local(moment: $span->from),
			to: $span->calendar->local(moment: $span->to),
			calendar: $span->calendar
		);
	}//end localSpan()

	/**
	 * Sum a per-day amount over each calendar day of a span.
	 *
	 * @param CalendarSpan                      $span   The span.
	 * @param Closure(DateTimeImmutable): float $perDay The amount the day starting at the cursor contributes.
	 *
	 * @return float|null The total, or null when the span is longer than the walk allows.
	 */
	private function sumPerDay(CalendarSpan $span, Closure $perDay): ?float {
		$cursor = $span->from;
		$total  = 0.0;
		for ($walked = 0; $walked <= $this->maxDays; $walked++) {
			if ($cursor >= $span->to) {
				return $total;
			}

			$total += $perDay($cursor);
			$cursor = MomentShift::by(moment: $cursor->setTime(0, 0, 0), modifier: '+1 day');
		}

		return null;
	}//end sumPerDay()

	/**
	 * The end of the covered part of the cursor's day: the span's end or the next midnight, whichever is first.
	 *
	 * @param CalendarSpan      $span   The span.
	 * @param DateTimeImmutable $cursor The start of the covered part of the day.
	 *
	 * @return int The timestamp.
	 */
	private static function segmentEnd(CalendarSpan $span, DateTimeImmutable $cursor): int {
		$nextMidnight = MomentShift::by(moment: $cursor->setTime(0, 0, 0), modifier: '+1 day');

		return min($span->to->getTimestamp(), $nextMidnight->getTimestamp());
	}//end segmentEnd()

	/**
	 * The fraction of a calendar day the span covers on the cursor's day, when it is a working day.
	 *
	 * @param CalendarSpan      $span   The span.
	 * @param DateTimeImmutable $cursor The start of the covered part of the day.
	 *
	 * @return float The fraction of a day, 0 on a non-working day.
	 */
	private function workingFraction(CalendarSpan $span, DateTimeImmutable $cursor): float {
		if ($span->calendar->isWorkingDay($cursor) === false) {
			return 0.0;
		}

		return ((self::segmentEnd(span: $span, cursor: $cursor) - $cursor->getTimestamp()) / self::DAY);
	}//end workingFraction()

	/**
	 * The working hours the span covers on the cursor's day.
	 *
	 * The overlap of [cursor, min(end, nextMidnight)] with the day's window.
	 * An interval entirely outside it contributes nothing, which is how a
	 * Monday 00:00 to 09:00 stretch adds zero rather than nine.
	 *
	 * @param CalendarSpan      $span   The span.
	 * @param DateTimeImmutable $cursor The start of the covered part of the day.
	 *
	 * @return float The hours, 0 on a non-working day or outside the window.
	 */
	private function hoursOn(CalendarSpan $span, DateTimeImmutable $cursor): float {
		if ($span->calendar->isWorkingDay($cursor) === false) {
			return 0.0;
		}

		$midnight = $cursor->setTime(0, 0, 0)->getTimestamp();
		$opens    = ($midnight + ($span->calendar->getDayStartsAtMinute() * 60));
		$closes   = ($midnight + ($span->calendar->getDayEndsAtMinute() * 60));
		$overlap  = (min(self::segmentEnd(span: $span, cursor: $cursor), $closes) - max($cursor->getTimestamp(), $opens));
		if ($overlap <= 0) {
			return 0.0;
		}

		return ($overlap / 3600);
	}//end hoursOn()

}//end class

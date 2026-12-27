<?php

/**
 * The day-by-day walk behind SlaCalculator: adding business days over a working
 * calendar, summing the working part of each day of a span, and shifting a moment.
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
use DateTimeInterface;
use OCA\OpenRegister\Exception\FlowTimerValidationException;

/**
 * Walks a working calendar one local day at a time, for {@see SlaCalculator}.
 *
 * Every loop is bounded by MAX_WALK_DAYS, and a walk past it is refused with a
 * FlowTimerValidationException rather than run on.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */
final class SlaDayWalk {

	/**
	 * Seconds in a day, the fraction base for business days.
	 *
	 * @var int
	 */
	private const DAY = 86400;

	/**
	 * Upper bound on calendar days walked in one operation. 10000 business
	 * days over a five-day week is ~14000 calendar days; anything past this
	 * is a bug, not a term.
	 *
	 * @var int
	 */
	private const MAX_WALK_DAYS = 20000;

	/**
	 * Tolerance on fractional-day comparisons.
	 *
	 * @var float
	 */
	private const EPSILON = 0.0000001;

	/**
	 * Sum the working fraction of every day of a span, in business days.
	 *
	 * @param CalendarSpan $span The span, on the calendar's local clock.
	 *
	 * @return float|null The business days, or null when the walk limit is reached.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function businessDays(CalendarSpan $span): ?float {
		return $this->sumPerDay(span: $span, perDay: fn (DateTimeImmutable $cursor): float => $this->workingFraction(span: $span, cursor: $cursor));
	}//end businessDays()

	/**
	 * Sum the hours of every day of a span that fall inside the working day.
	 *
	 * @param CalendarSpan $span The span, on the calendar's local clock.
	 *
	 * @return float|null The working hours, or null when the walk limit is reached.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function workingHours(CalendarSpan $span): ?float {
		return $this->sumPerDay(span: $span, perDay: fn (DateTimeImmutable $cursor): float => $this->workingHoursOf(span: $span, cursor: $cursor));
	}//end workingHours()

	/**
	 * Add calendar days.
	 *
	 * Calendar days are DATES, not 86400-second spans: a term of N days
	 * lands at the same wall-clock time across a DST change.
	 *
	 * @param DateTimeImmutable $start The start instant.
	 * @param float             $value The amount; negative subtracts.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function addCalendarDays(DateTimeImmutable $start, float $value): DateTimeImmutable {
		$whole = (int)floor(abs($value));
		$fraction = (abs($value) - (float) $whole);
		$sign = 1;
		if ($value < 0) {
			$sign = -1;
		}

		$landed = $this->shift(moment: $start, modifier: sprintf('%+d days', $sign * $whole));

		return $this->shift(moment: $landed, modifier: sprintf('%+d seconds', $sign * (int)round($fraction * (float) self::DAY)));
	}//end addCalendarDays()

	/**
	 * Walk over working days in the request's direction, consuming fractions of each.
	 *
	 * @param SlaAddition        $addition  The request; its calendar is required.
	 * @param WalkCollector|null $collector Records each day the walk examines, or null when nobody is watching.
	 *
	 * @return DateTimeImmutable The landing instant.
	 *
	 * @throws FlowTimerValidationException Without a calendar, or when the walk exceeds its bound.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function walk(SlaAddition $addition, ?WalkCollector $collector): DateTimeImmutable {
		// Days are walked at the calendar's local midnights, and the landing
		// is answered on the caller's own clock: the same instant either way.
		$landing = $this->walkFrom(addition: $addition, collector: $collector);

		return $landing->setTimezone($addition->start->getTimezone());
	}//end walk()

	/**
	 * Walk the days from the start on the calendar's wall clock.
	 *
	 * @param SlaAddition        $addition  The request.
	 * @param WalkCollector|null $collector Records the walk when a diagnostic is asking.
	 *
	 * @return DateTimeImmutable The landing instant, in the calendar's zone.
	 *
	 * @throws FlowTimerValidationException When the walk exceeds its bound.
	 */
	private function walkFrom(SlaAddition $addition, ?WalkCollector $collector): DateTimeImmutable {
		$cursor = $addition->calendar()->local(moment: $addition->start);
		for ($walked = 0, $remaining = $addition->amount(); $walked <= self::MAX_WALK_DAYS; $walked++) {
			$next = $this->boundary(addition: $addition, cursor: $cursor);
			$available = ((float) abs($next->getTimestamp() - $cursor->getTimestamp()) / (float) self::DAY);
			if ($addition->examine(day: self::earlier(cursor: $cursor, next: $next), collector: $collector) === true) {
				if ($remaining <= ($available + self::EPSILON)) {
					return $this->shift(moment: $cursor, modifier: sprintf('%+d seconds', $addition->sign() * (int)round($remaining * (float) self::DAY)));
				}

				$remaining -= $available;
			}

			$cursor = $next;
		}

		throw $this->walkLimit(subject: $addition->describe());
	}//end walkFrom()

	/**
	 * The edge of the cursor's day in the walk's direction: the next midnight
	 * going forward, the day's own midnight going back.
	 *
	 * @param SlaAddition       $addition The request.
	 * @param DateTimeImmutable $cursor   Where the walk stands.
	 *
	 * @return DateTimeImmutable The boundary.
	 */
	private function boundary(SlaAddition $addition, DateTimeImmutable $cursor): DateTimeImmutable {
		if ($addition->isForward() === true) {
			return $this->nextMidnight(cursor: $cursor);
		}

		$dayStart = $cursor->setTime(0, 0, 0);
		// An instant exactly at midnight belongs to the END of the previous day when walking back.
		if ($cursor->getTimestamp() === $dayStart->getTimestamp()) {
			return $this->shift(moment: $dayStart, modifier: '-1 day');
		}

		return $dayStart;
	}//end boundary()

	/**
	 * The earlier of the cursor and the boundary: the day a walk step examines.
	 *
	 * @param DateTimeImmutable $cursor Where the walk stands.
	 * @param DateTimeImmutable $next   The boundary it moves to.
	 *
	 * @return DateTimeImmutable The earlier instant.
	 */
	private static function earlier(DateTimeImmutable $cursor, DateTimeImmutable $next): DateTimeImmutable {
		if ($next < $cursor) {
			return $next;
		}

		return $cursor;
	}//end earlier()

	/**
	 * Midnight after the cursor's day.
	 *
	 * @param DateTimeImmutable $cursor The instant.
	 *
	 * @return DateTimeImmutable The next midnight.
	 */
	private function nextMidnight(DateTimeImmutable $cursor): DateTimeImmutable {
		return $this->shift(moment: $cursor->setTime(0, 0, 0), modifier: '+1 day');
	}//end nextMidnight()

	/**
	 * Wall-clock calendar days between two instants: whole dates plus the fraction of a day.
	 *
	 * @param DateTimeInterface $from The start.
	 * @param DateTimeInterface $to   The end; before the start yields a negative amount.
	 *
	 * @return float The days.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function calendarDaysBetween(DateTimeInterface $from, DateTimeInterface $to): float {
		$diff = $from->diff($to);
		$days = ((float) $diff->days + ((float) ($diff->h * 3600 + $diff->i * 60 + $diff->s) / (float) self::DAY));
		if ($diff->invert === 1) {
			return -$days;
		}

		return $days;
	}//end calendarDaysBetween()

	/**
	 * Sum a per-day amount over each calendar day of a span.
	 *
	 * @param CalendarSpan                       $span   The span.
	 * @param Closure(DateTimeImmutable): float $perDay The amount the day starting at the cursor contributes.
	 *
	 * @return float|null The total, or null when the span is longer than the walk allows.
	 */
	private function sumPerDay(CalendarSpan $span, Closure $perDay): ?float {
		$cursor = $span->from;
		$total = 0.0;
		for ($walked = 0; $walked <= self::MAX_WALK_DAYS; $walked++) {
			if ($cursor >= $span->to) {
				return $total;
			}

			$total += $perDay($cursor);
			$cursor = $this->nextMidnight(cursor: $cursor);
		}

		return null;
	}//end sumPerDay()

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

		$segmentEnd = min($span->to->getTimestamp(), $this->nextMidnight(cursor: $cursor)->getTimestamp());

		return (($segmentEnd - $cursor->getTimestamp()) / self::DAY);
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
	private function workingHoursOf(CalendarSpan $span, DateTimeImmutable $cursor): float {
		if ($span->calendar->isWorkingDay($cursor) === false) {
			return 0.0;
		}

		$midnight = $cursor->setTime(0, 0, 0)->getTimestamp();
		$opens = ($midnight + ($span->calendar->getDayStartsAtMinute() * 60));
		$closes = ($midnight + ($span->calendar->getDayEndsAtMinute() * 60));
		$segmentEnd = min($span->to->getTimestamp(), $this->nextMidnight(cursor: $cursor)->getTimestamp());
		$overlap = (min($segmentEnd, $closes) - max($cursor->getTimestamp(), $opens));
		if ($overlap <= 0) {
			return 0.0;
		}

		return ($overlap / 3600);
	}//end workingHoursOf()

	/**
	 * The refusal for a walk longer than its bound.
	 *
	 * @param string $subject What the walk was doing.
	 *
	 * @return FlowTimerValidationException The exception to throw.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function walkLimit(string $subject): FlowTimerValidationException {
		return new FlowTimerValidationException(message: sprintf('%s exceeds %d calendar days.', $subject, self::MAX_WALK_DAYS));
	}//end walkLimit()

	/**
	 * Apply a relative modifier, refusing PHP's silent `false`.
	 *
	 * @param DateTimeImmutable $moment The instant.
	 * @param string $modifier A relative modifier such as `+1 day`.
	 *
	 * @return DateTimeImmutable The shifted instant.
	 *
	 * @throws FlowTimerValidationException When the modifier is unparseable.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function shift(DateTimeImmutable $moment, string $modifier): DateTimeImmutable {
		return MomentShift::by(moment: $moment, modifier: $modifier);
	}//end shift()
}//end class

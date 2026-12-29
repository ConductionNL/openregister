<?php

/**
 * Business-time arithmetic over a resolved working calendar.
 *
 * Three units — `hours`, `businessDays`, `calendarDays` — and three
 * operations: `measure(from, to)` (how much of the unit lies between two
 * instants), `add(from, value)` and `sub(from, value)`. `businessDays` is
 * NEVER computed without a calendar: every signature takes one, and there is
 * no weekday-only path. A business day is counted fractionally by the part of
 * the working day covered, so a term suspended at 14:00 and resumed at 14:00
 * three working days later consumed exactly three.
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

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Exception\FlowTimerValidationException;

/**
 * SLA arithmetic: measure, add and subtract in hours, business days or calendar days.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable::createFromInterface
 * is PHP's own conversion; there is no instance form.
 */
final class SlaCalculator implements SlaCalculatorInterface {

	/**
	 * The walk over a calendar's declared service hours.
	 *
	 * @var ServiceHoursClock
	 */
	private readonly ServiceHoursClock $hoursClock;

	/**
	 * The declaration refusals, the working-day roll and the business-day walk.
	 *
	 * @var SlaCalculatorParts
	 */
	private readonly SlaCalculatorParts $parts;

	/**
	 * Constructor.
	 *
	 * The clock defaults rather than being required, because this class is
	 * also constructed directly in a dozen tests and in two consumers that
	 * predate it, and a required argument would turn a wiring change into a
	 * fatal error on an upgraded instance.
	 *
	 * @param ServiceHoursClock|null $hoursClock The service-hours walk, or null for the default.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function __construct(?ServiceHoursClock $hoursClock = null) {
		$this->hoursClock = ($hoursClock ?? new ServiceHoursClock());
		$this->parts = new SlaCalculatorParts();
	}//end __construct()

	/**
	 * Validate an SLA of shape `{value, unit}`.
	 *
	 * The refusals live in {@see SlaDeclaration}; this is the published
	 * surface the timer service and the diagnostic already ask.
	 *
	 * @param mixed $sla The declared SLA.
	 *
	 * @return array{value: int, unit: string} The normalised SLA.
	 *
	 * @throws FlowTimerValidationException When the shape, the range or the unit is refused.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	#[\Override]
	public function validateSla(mixed $sla): array {
		return $this->parts->declarations->validateSla(sla: $sla);
	}//end validateSla()

	/**
	 * Validate a unit name.
	 *
	 * @param mixed $unit The declared unit.
	 *
	 * @return string The unit.
	 *
	 * @throws FlowTimerValidationException On an unknown unit.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	#[\Override]
	public function validateUnit(mixed $unit): string {
		return $this->parts->declarations->validateUnit(unit: $unit);
	}//end validateUnit()

	/**
	 * Move a moment off a non-working day, and say what moved it.
	 *
	 * @param DateTimeInterface $moment The computed moment.
	 * @param RollRule          $rule   Which way to roll, and the resolved calendar.
	 *
	 * @return array{at: DateTimeImmutable, unrolledAt: ?DateTimeImmutable, rolledBy: ?string} Where it ended up.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-budget-may-roll-its-end-date-to-a-working-day
	 */
	#[\Override]
	public function roll(DateTimeInterface $moment, RollRule $rule): array {
		return $this->parts->workingDayRoll->apply(moment: $moment, rule: $rule);
	}//end roll()

	/**
	 * Add an amount of business time to an instant.
	 *
	 * @param SlaAddition $addition The start instant, the amount (negative subtracts), the unit, and the
	 *                              resolved calendar: required for business units and refused when absent,
	 *                              ignored for hours and calendar days.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	#[\Override]
	public function add(SlaAddition $addition): DateTimeImmutable {
		return $this->addWatched(addition: $addition, collector: null);
	}//end add()

	/**
	 * Add an amount of business time to an instant, recording the walk when someone is watching.
	 *
	 * @param SlaAddition        $addition  The start, the amount, the unit and the calendar.
	 * @param WalkCollector|null $collector Records the walk when a diagnostic is asking; the arm path passes none.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function addWatched(SlaAddition $addition, ?WalkCollector $collector): DateTimeImmutable {
		$this->validateUnit(unit: $addition->unit);

		if ($addition->unit === self::UNIT_HOURS) {
			return $this->addHours(addition: $addition);
		}

		if ($addition->unit === self::UNIT_CALENDAR_DAYS) {
			return $this->parts->walk->addCalendarDays(start: $addition->start, value: $addition->value);
		}

		return $this->parts->walk->walk(addition: $addition, collector: $collector);
	}//end addWatched()

	/**
	 * Subtract an amount of business time from an instant.
	 *
	 * @param DateTimeInterface $from The start instant.
	 * @param float $value The amount.
	 * @param string $unit The unit.
	 * @param WorkingCalendar $calendar The resolved calendar.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-escalation-rule-is-validated-against-its-sla-in-commensurable-units
	 */
	#[\Override]
	public function sub(DateTimeInterface $from, float $value, string $unit, ?WorkingCalendar $calendar): DateTimeImmutable {
		return $this->add(
			addition: new SlaAddition(
				start: DateTimeImmutable::createFromInterface($from),
				value: -$value,
				unit: $unit,
				calendar: $calendar
			)
		);
	}//end sub()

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
	#[\Override]
	public function measure(CalendarSpan $span, string $unit): float {
		return $this->measureSpan(span: $span, unit: $unit);
	}//end measure()

	/**
	 * The amount of one unit across a span; a span that runs backwards yields a negative amount.
	 *
	 * @param CalendarSpan $span The instants and the resolved calendar.
	 * @param string       $unit The unit.
	 *
	 * @return float The amount in the unit.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	private function measureSpan(CalendarSpan $span, string $unit): float {
		$this->validateUnit(unit: $unit);
		if ($unit === self::UNIT_HOURS) {
			return (($span->to->getTimestamp() - $span->from->getTimestamp()) / 3600);
		}

		if ($unit === self::UNIT_CALENDAR_DAYS) {
			return $this->parts->walk->calendarDaysBetween(from: $span->from, to: $span->to);
		}

		if ($span->to->getTimestamp() < $span->from->getTimestamp()) {
			return -$this->measureSpan(span: new CalendarSpan(from: $span->to, to: $span->from, calendar: $span->calendar), unit: $unit);
		}

		$local = self::localSpan(span: $span);

		return $this->parts->walk->businessDays(span: $local)
			?? throw $this->parts->walk->walkLimit(subject: $span->describe(what: 'business days'));
	}//end measureSpan()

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
	 * Negative when `to` precedes `from`, like `measure()`. Declared service hours are measured by the service-hours clock; otherwise
	 * each working day contributes the overlap with its working window.
	 *
	 * @param CalendarSpan $span The instants and the resolved calendar.
	 *
	 * @return float The working hours between the two instants.
	 *
	 * @throws FlowTimerValidationException When the interval is longer than the walk allows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function elapsedBusinessHours(CalendarSpan $span): float {
		if ($span->to->getTimestamp() < $span->from->getTimestamp()) {
			return -$this->elapsedBusinessHours(span: new CalendarSpan(from: $span->to, to: $span->from, calendar: $span->calendar));
		}

		$windows = $span->calendar->getServiceHours();
		if ($windows->areDeclared() === true) {
			return $this->hoursClock->frame(calendar: $span->calendar, windows: $windows)->elapsed(from: $span->from, to: $span->to);
		}

		$local = self::localSpan(span: $span);

		return $this->parts->walk->workingHours(span: $local)
			?? throw $this->parts->walk->walkLimit(subject: $span->describe(what: 'working hours'));
	}//end elapsedBusinessHours()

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
	 * Convert an amount between units, through hours as the pivot: one business
	 * day is the calendar's working hours, one calendar day is 24 hours.
	 *
	 * @param UnitConversion $conversion The amount, the unit it is in, the unit wanted, and the calendar that supplies hoursPerWorkingDay.
	 *
	 * @return float The converted amount.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-extension-is-bounded-and-may-only-be-granted-before-expiry
	 */
	#[\Override]
	public function convert(UnitConversion $conversion): float {
		$fromHours = $this->hoursPer(unit: $conversion->fromUnit, calendar: $conversion->calendar);
		$toHours = $this->hoursPer(unit: $conversion->toUnit, calendar: $conversion->calendar);
		// An identical unit returns the amount untouched rather than through
		// the pivot, so no rounding is introduced where nothing changed.
		return match ($conversion->fromUnit) { $conversion->toUnit => $conversion->value, default => (($conversion->value * $fromHours) / $toHours) };
	}//end convert()

	/**
	 * How many hours one of a unit stands for on this calendar, once the unit
	 * is validated; the only unit left after hours and calendar days is
	 * business days.
	 *
	 * @param string          $unit     The unit.
	 * @param WorkingCalendar $calendar Supplies hoursPerWorkingDay.
	 *
	 * @return float
	 *
	 * @throws FlowTimerValidationException When the unit is not one of the three.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-extension-is-bounded-and-may-only-be-granted-before-expiry
	 */
	private function hoursPer(string $unit, WorkingCalendar $calendar): float {
		$this->validateUnit(unit: $unit);

		return match ($unit) {
			self::UNIT_HOURS => 1.0,
			self::UNIT_CALENDAR_DAYS => 24.0,
			default => $calendar->getHoursPerWorkingDay(),
		};
	}//end hoursPer()

	/**
	 * Add hours: through the calendar's service hours when it declares any,
	 * else on the wall clock.
	 *
	 * Service hours, when the administrator declared any. An hours term then
	 * advances only while the organisation is open, which is the difference
	 * between a four-hour answer owed on Friday evening and one owed on
	 * Monday morning. See {@see SlaAddition::serviceHoursCalendar()} for why
	 * only forward.
	 *
	 * @param SlaAddition $addition The request.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 */
	private function addHours(SlaAddition $addition): DateTimeImmutable {
		$calendar = $addition->serviceHoursCalendar();
		if ($calendar !== null) {
			$frame = $this->hoursClock->frame(calendar: $calendar, windows: $calendar->getServiceHours());

			return $frame->due(from: $addition->start, hours: $addition->value);
		}

		return $this->parts->walk->shift(moment: $addition->start, modifier: sprintf('%+d seconds', (int)round($addition->value * 3600.0)));
	}//end addHours()
}//end class

<?php

/**
 * The moment a calendar trigger fires for one date value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use InvalidArgumentException;
use RuntimeException;

/**
 * A record's date plus the trigger's offset.
 *
 * Without a working calendar the offset is wall-clock time. With one, the
 * years and months of the offset stay calendar arithmetic, its days are
 * counted in working days and its hours, minutes and seconds in hours,
 * all through the flow-business-timers calculator; a moment that then lands
 * outside the calendar's working hours moves to the next opening. A date
 * without a time is midnight in the calendar's zone, or in UTC without one.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class TriggerCalendarMoment {

	/**
	 * How many days the search for an opening looks ahead before giving up.
	 *
	 * @var integer
	 */
	private const OPENING_HORIZON_DAYS = 400;

	/**
	 * The business-time calculator.
	 *
	 * @var SlaCalculatorInterface
	 */
	private readonly SlaCalculatorInterface $calculator;

	/**
	 * Constructor.
	 *
	 * @param SlaCalculatorInterface $calculator The business-time calculator.
	 */
	public function __construct(SlaCalculatorInterface $calculator) {
		$this->calculator = $calculator;
	}//end __construct()

	/**
	 * The moment the trigger fires for a date value, or null when the value holds no date.
	 *
	 * @param mixed                $value    The record's date property value.
	 * @param string               $offset   An ISO 8601 duration, negative for before the date.
	 * @param WorkingCalendar|null $calendar The working calendar the offset is counted in, if any.
	 *
	 * @return DateTimeImmutable|null The moment.
	 *
	 * @throws \InvalidArgumentException When the offset is not an ISO 8601 duration.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function moment(mixed $value, string $offset, ?WorkingCalendar $calendar): ?DateTimeImmutable {
		$date = self::date(value: $value, zone: self::zoneOf(calendar: $calendar));
		if ($date === null) {
			return null;
		}

		$duration = self::duration(offset: $offset);
		if ($calendar === null) {
			return self::shiftedPlainly(date: $date, duration: $duration);
		}

		return $this->counted(date: $date, offset: new WorkingOffset(duration: $duration, calendar: $calendar));
	}//end moment()

	/**
	 * The zone dates are read in: the calendar's, else UTC.
	 *
	 * @param WorkingCalendar|null $calendar The working calendar, if any.
	 *
	 * @return DateTimeZone
	 */
	private static function zoneOf(?WorkingCalendar $calendar): DateTimeZone {
		if ($calendar !== null) {
			return new DateTimeZone($calendar->getTimezone());
		}

		return new DateTimeZone('UTC');
	}//end zoneOf()

	/**
	 * A date moved by an offset in plain calendar time, without a working calendar.
	 *
	 * @param DateTimeImmutable                 $date     The date.
	 * @param array{0: int, 1: DateInterval}    $duration The sign and the unsigned interval.
	 *
	 * @return DateTimeImmutable
	 */
	private static function shiftedPlainly(DateTimeImmutable $date, array $duration): DateTimeImmutable {
		[$sign, $interval] = $duration;
		if ($sign < 0) {
			return $date->sub($interval);
		}

		return $date->add($interval);
	}//end shiftedPlainly()

	/**
	 * The offset counted in the calendar's working time, then moved to an opening.
	 *
	 * @param DateTimeImmutable $date   The date, in the calendar's zone.
	 * @param WorkingOffset     $offset The signed offset and the calendar it is counted in.
	 *
	 * @return DateTimeImmutable The moment.
	 */
	private function counted(DateTimeImmutable $date, WorkingOffset $offset): DateTimeImmutable {
		$calendar = $offset->calendar;
		$moment   = $date->add($offset->months());
		if ($offset->sign < 0) {
			$moment = $date->sub($offset->months());
		}

		foreach (self::workingSteps(sign: $offset->sign, interval: $offset->interval) as [$value, $unit]) {
			$moment = $this->calculator->add(
				addition: new SlaAddition(start: $moment, value: $value, unit: $unit, calendar: $calendar)
			);
		}

		return self::opening(moment: $moment->setTimezone(new DateTimeZone($calendar->getTimezone())), calendar: $calendar);
	}//end counted()

	/**
	 * The working-time parts of an offset: its days as business days, then its time as hours.
	 *
	 * A part that is zero is left out, so a calendar without hours never counts an empty step.
	 *
	 * @param integer      $sign     1 or -1.
	 * @param DateInterval $interval The unsigned offset.
	 *
	 * @return list<array{0: float, 1: string}> The signed value and the calculator unit of each part.
	 */
	private static function workingSteps(int $sign, DateInterval $interval): array {
		$steps = [];
		if ($interval->d > 0) {
			$steps[] = [(float)($sign * $interval->d), SlaCalculatorInterface::UNIT_BUSINESS_DAYS];
		}

		$hours = (float) (($interval->h * 3600) + ($interval->i * 60) + $interval->s) / 3600.0;
		if ($hours > 0) {
			$steps[] = [((float) $sign * $hours), SlaCalculatorInterface::UNIT_HOURS];
		}

		return $steps;
	}//end workingSteps()

	/**
	 * The moment itself when it falls in working hours, else the next opening.
	 *
	 * @param DateTimeImmutable $moment   The moment, in the calendar's zone.
	 * @param WorkingCalendar   $calendar The calendar.
	 *
	 * @return DateTimeImmutable The moment or the next opening.
	 *
	 * @throws \RuntimeException When the calendar has no working day within the horizon.
	 */
	private static function opening(DateTimeImmutable $moment, WorkingCalendar $calendar): DateTimeImmutable {
		$cursor = $moment;
		for ($day = 0; $day < self::OPENING_HORIZON_DAYS; $day++) {
			$found = self::openingOn(cursor: $cursor, calendar: $calendar);
			if ($found !== null) {
				return $found;
			}

			$cursor = $cursor->modify('+1 day')->setTime(0, 0);
		}

		throw new RuntimeException(
			sprintf('The working calendar "%s" has no working day in the next %d days.', $calendar->getSlug(), self::OPENING_HORIZON_DAYS)
		);
	}//end opening()

	/**
	 * The cursor itself when it falls in working hours, the day's opening when it falls before it, else null.
	 *
	 * @param DateTimeImmutable $cursor   The moment, in the calendar's zone.
	 * @param WorkingCalendar   $calendar The calendar.
	 *
	 * @return DateTimeImmutable|null Null when the day has no working time left at the cursor.
	 */
	private static function openingOn(DateTimeImmutable $cursor, WorkingCalendar $calendar): ?DateTimeImmutable {
		if ($calendar->isWorkingDay($cursor) === false) {
			return null;
		}

		$opens   = $calendar->getDayStartsAtMinute();
		$closes  = $calendar->getDayEndsAtMinute();
		$opening = $cursor->setTime(intdiv($opens, 60), ($opens % 60));
		if ($cursor < $opening) {
			return $opening;
		}

		return ($cursor < $cursor->setTime(intdiv($closes, 60), ($closes % 60))) ? $cursor : null;
	}//end openingOn()

	/**
	 * The date a property value holds, or null.
	 *
	 * @param mixed        $value The value.
	 * @param DateTimeZone $zone  The zone a date without a time is read in.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function date(mixed $value, DateTimeZone $zone): ?DateTimeImmutable {
		if ($value instanceof DateTimeInterface) {
			return DateTimeImmutable::createFromInterface($value);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return self::textDate(value: trim($value), zone: $zone);
	}//end date()

	/**
	 * The date a trimmed text holds: a bare `Y-m-d` day read strictly, else any date-time text.
	 *
	 * @param string       $value The trimmed text.
	 * @param DateTimeZone $zone  The zone a date without a time is read in.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function textDate(string $value, DateTimeZone $zone): ?DateTimeImmutable {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			return self::strictDay(value: $value, zone: $zone);
		}

		try {
			return new DateTimeImmutable($value, $zone);
		} catch (Exception) {
			return null;
		}
	}//end textDate()

	/**
	 * A `Y-m-d` day read strictly at midnight in the zone; null for a day that does not exist (2026-02-30).
	 *
	 * @param string       $value The day.
	 * @param DateTimeZone $zone  The zone.
	 *
	 * @return DateTimeImmutable|null The day.
	 */
	private static function strictDay(string $value, DateTimeZone $zone): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end strictDay()

	/**
	 * The sign and the unsigned interval of an offset.
	 *
	 * @param string $offset The offset, e.g. `-P30D`.
	 *
	 * @return array{0: int, 1: DateInterval} The sign and the interval.
	 *
	 * @throws \InvalidArgumentException When the offset is not an ISO 8601 duration.
	 */
	private static function duration(string $offset): array {
		$offset = trim($offset);
		$sign   = 1;
		if (str_starts_with($offset, '-') === true) {
			$sign   = -1;
			$offset = substr($offset, 1);
		}

		try {
			return [$sign, new DateInterval($offset)];
		} catch (Exception) {
			throw new InvalidArgumentException(sprintf('"%s" is not an ISO 8601 duration.', $offset));
		}
	}//end duration()
}//end class

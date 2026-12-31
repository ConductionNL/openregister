<?php

/**
 * SlaDayWalk: business days and working hours over a span, and walking a term across weekends both ways.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\CalendarSpan;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use OCA\OpenRegister\Service\Flow\Timer\SlaDayWalk;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarSpan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaAddition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\MomentShift::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\SlaDayWalk::class)]
final class SlaDayWalkTest extends TestCase {

	/**
	 * A Monday-to-Friday calendar of eight hours from 09:00, in UTC, without holidays.
	 *
	 * @return WorkingCalendar
	 */
	private function weekdays(): WorkingCalendar {
		return WorkingCalendar::fromArray(definition: ['slug' => 'week', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'rules' => []]);
	}//end weekdays()

	/**
	 * A UTC instant.
	 *
	 * @param string $at The time
	 *
	 * @return DateTimeImmutable
	 */
	private function at(string $at): DateTimeImmutable {
		return new DateTimeImmutable($at, new DateTimeZone('UTC'));
	}//end at()

	/**
	 * Friday noon to Monday noon is half of Friday and half of Monday: one business day.
	 *
	 * @return void
	 */
	public function testBusinessDaysSkipTheWeekend(): void {
		$span = new CalendarSpan(from: $this->at('2027-01-08 12:00'), to: $this->at('2027-01-11 12:00'), calendar: $this->weekdays());

		$this->assertEqualsWithDelta(1.0, (new SlaDayWalk())->businessDays(span: $span), 0.000001);
	}//end testBusinessDaysSkipTheWeekend()

	/**
	 * Working hours count only the 09:00 to 17:00 window of a working day: 12-17 Friday, 9-12 Monday.
	 *
	 * @return void
	 */
	public function testWorkingHoursCountTheWindow(): void {
		$walk = new SlaDayWalk();
		$span = new CalendarSpan(from: $this->at('2027-01-08 12:00'), to: $this->at('2027-01-11 12:00'), calendar: $this->weekdays());

		$this->assertEqualsWithDelta(8.0, $walk->workingHours(span: $span), 0.000001);

		$evening = new CalendarSpan(from: $this->at('2027-01-08 18:00'), to: $this->at('2027-01-08 23:00'), calendar: $this->weekdays());
		$this->assertSame(0.0, $walk->workingHours(span: $evening));
	}//end testWorkingHoursCountTheWindow()

	/**
	 * A span that ends where it starts, or before, measures nothing.
	 *
	 * @return void
	 */
	public function testEmptySpanIsZero(): void {
		$span = new CalendarSpan(from: $this->at('2027-01-11 12:00'), to: $this->at('2027-01-08 12:00'), calendar: $this->weekdays());

		$this->assertSame(0.0, (new SlaDayWalk())->businessDays(span: $span));
	}//end testEmptySpanIsZero()

	/**
	 * A span longer than the walk limit gives null rather than a figure.
	 *
	 * @return void
	 */
	public function testSpanBeyondTheLimitIsNull(): void {
		$span = new CalendarSpan(from: $this->at('2000-01-01 00:00'), to: $this->at('2056-01-01 00:00'), calendar: $this->weekdays());

		$this->assertNull((new SlaDayWalk())->workingHours(span: $span));
	}//end testSpanBeyondTheLimitIsNull()

	/**
	 * Calendar days add and subtract whole days and the fraction as seconds.
	 *
	 * @return void
	 */
	public function testAddCalendarDays(): void {
		$walk  = new SlaDayWalk();
		$start = $this->at('2027-01-08 12:00');

		$this->assertSame('2027-01-10 00:00', $walk->addCalendarDays(start: $start, value: 1.5)->format('Y-m-d H:i'));
		$this->assertSame('2027-01-07 00:00', $walk->addCalendarDays(start: $start, value: -1.5)->format('Y-m-d H:i'));
		$this->assertSame('2027-01-08 12:00', $walk->addCalendarDays(start: $start, value: 0.0)->format('Y-m-d H:i'));
	}//end testAddCalendarDays()

	/**
	 * One business day from Friday noon lands on Monday noon.
	 *
	 * @return void
	 */
	public function testWalkForwardOverTheWeekend(): void {
		$addition = new SlaAddition(start: $this->at('2027-01-08 12:00'), value: 1.0, unit: 'businessDays', calendar: $this->weekdays());

		$this->assertSame('2027-01-11 12:00', (new SlaDayWalk())->walk(addition: $addition, collector: null)->format('Y-m-d H:i'));
	}//end testWalkForwardOverTheWeekend()

	/**
	 * Within one working day the walk lands on the same day.
	 *
	 * @return void
	 */
	public function testWalkForwardWithinTheDay(): void {
		$addition = new SlaAddition(start: $this->at('2027-01-05 06:00'), value: 0.5, unit: 'businessDays', calendar: $this->weekdays());

		$this->assertSame('2027-01-05 18:00', (new SlaDayWalk())->walk(addition: $addition, collector: null)->format('Y-m-d H:i'));
	}//end testWalkForwardWithinTheDay()

	/**
	 * One business day back from Monday noon lands on Friday noon.
	 *
	 * @return void
	 */
	public function testWalkBackOverTheWeekend(): void {
		$addition = new SlaAddition(start: $this->at('2027-01-11 12:00'), value: -1.0, unit: 'businessDays', calendar: $this->weekdays());

		$this->assertSame('2027-01-08 12:00', (new SlaDayWalk())->walk(addition: $addition, collector: null)->format('Y-m-d H:i'));
	}//end testWalkBackOverTheWeekend()

	/**
	 * Walking back from Monday midnight counts Friday, not Monday.
	 *
	 * @return void
	 */
	public function testWalkBackFromMidnightStartsOnThePreviousDay(): void {
		$addition = new SlaAddition(start: $this->at('2027-01-11 00:00'), value: -0.5, unit: 'businessDays', calendar: $this->weekdays());

		$this->assertSame('2027-01-08 12:00', (new SlaDayWalk())->walk(addition: $addition, collector: null)->format('Y-m-d H:i'));
	}//end testWalkBackFromMidnightStartsOnThePreviousDay()

	/**
	 * Days are walked on the calendar's own clock, and the landing is answered in the start's zone.
	 *
	 * @return void
	 */
	public function testWalkAnswersInTheStartsZone(): void {
		$amsterdam = WorkingCalendar::fromArray(
			definition: ['slug' => 'nl', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'rules' => [], 'timezone' => 'Europe/Amsterdam']
		);
		$addition  = new SlaAddition(start: $this->at('2027-01-08 11:00'), value: 1.0, unit: 'businessDays', calendar: $amsterdam);

		$landed = (new SlaDayWalk())->walk(addition: $addition, collector: null);

		$this->assertSame('UTC', $landed->getTimezone()->getName());
		$this->assertSame('2027-01-11 11:00', $landed->format('Y-m-d H:i'));
	}//end testWalkAnswersInTheStartsZone()

	/**
	 * A term that uses up exactly the rest of a working day lands at that day's midnight, not on the next working day.
	 *
	 * @return void
	 */
	public function testWalkLandsOnTheExactDayEnd(): void {
		$addition = new SlaAddition(start: $this->at('2027-01-08 12:00'), value: 0.5, unit: 'businessDays', calendar: $this->weekdays());

		$this->assertSame('2027-01-09 00:00', (new SlaDayWalk())->walk(addition: $addition, collector: null)->format('Y-m-d H:i'));
	}//end testWalkLandsOnTheExactDayEnd()

	/**
	 * Calendar days between two instants carry the time of day, and turn negative when reversed.
	 *
	 * @return void
	 */
	public function testCalendarDaysBetween(): void {
		$walk = new SlaDayWalk();

		$this->assertEqualsWithDelta(2.5, $walk->calendarDaysBetween(from: $this->at('2027-01-01 00:00'), to: $this->at('2027-01-03 12:00')), 0.000001);
		$between = $walk->calendarDaysBetween(from: $this->at('2027-01-01 00:00:00'), to: $this->at('2027-01-03 12:30:45'));
		$this->assertEqualsWithDelta(2.0 + (45045 / 86400), $between, 0.000001);
		$this->assertEqualsWithDelta(-2.5, $walk->calendarDaysBetween(from: $this->at('2027-01-03 12:00'), to: $this->at('2027-01-01 00:00')), 0.000001);
	}//end testCalendarDaysBetween()

	/**
	 * The walk-limit refusal names the subject and the limit.
	 *
	 * @return void
	 */
	public function testWalkLimitNamesTheSubject(): void {
		$refusal = (new SlaDayWalk())->walkLimit(subject: 'Adding 5 businessDays');

		$this->assertInstanceOf(FlowTimerValidationException::class, $refusal);
		$this->assertSame('Adding 5 businessDays exceeds 20000 calendar days.', $refusal->getMessage());
	}//end testWalkLimitNamesTheSubject()
}//end class

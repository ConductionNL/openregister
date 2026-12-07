<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarMoment;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A calendar trigger's hours offset is counted in the calendar's working time,
 * also on a calendar without declared service hours.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class TriggerCalendarMomentWorkingHoursTest extends TestCase {

	/**
	 * Monday to Friday from 09:00 to 17:00 in Amsterdam, Monday 5 April a holiday, no service hours.
	 *
	 * @param array<int, array<string, mixed>> $rules Extra closing rules.
	 *
	 * @return WorkingCalendar The calendar.
	 */
	private static function calendar(array $rules=[]): WorkingCalendar {
		return WorkingCalendar::fromArray(
			definition: [
				'slug' => 'gemeente-standaard',
				'hoursPerWorkingDay' => 8,
				'workingWeekdays' => [1, 2, 3, 4, 5],
				'dayStartsAt' => '09:00',
				'timezone' => 'Europe/Amsterdam',
				'rules' => array_merge([['kind' => 'fixed', 'month' => 4, 'day' => 5, 'name' => 'Holiday']], $rules),
			]
		);
	}//end calendar()

	/**
	 * A calendar whose every date is a closing day.
	 *
	 * @return WorkingCalendar The calendar.
	 */
	private static function neverOpen(): WorkingCalendar {
		$rules = [];
		foreach (range(1, 12) as $month) {
			foreach (range(1, (int)date('t', (int)mktime(0, 0, 0, $month, 1, 2028))) as $day) {
				$rules[] = ['kind' => 'fixed', 'month' => $month, 'day' => $day, 'name' => 'Closed'];
			}
		}

		return WorkingCalendar::fromArray(
			definition: [
				'slug' => 'nooit-open',
				'hoursPerWorkingDay' => 8,
				'workingWeekdays' => [1, 2, 3, 4, 5, 6, 7],
				'dayStartsAt' => '09:00',
				'timezone' => 'Europe/Amsterdam',
				'rules' => $rules,
			]
		);
	}//end neverOpen()

	/**
	 * The moment as an ATOM string.
	 *
	 * @param mixed                $value    The date value.
	 * @param string               $offset   The offset.
	 * @param WorkingCalendar|null $calendar The calendar.
	 *
	 * @return string|null The moment.
	 */
	private static function at(mixed $value, string $offset, ?WorkingCalendar $calendar=null): ?string {
		return (new TriggerCalendarMoment(new SlaCalculator()))->moment($value, $offset, ($calendar ?? self::calendar()))?->format(DATE_ATOM);
	}//end at()

	public function testHoursPastClosingCarryIntoTheNextWorkingMorning(): void {
		// Wednesday 16:00 plus two working hours: one hour left on Wednesday, one on Thursday morning.
		$this->assertSame('2027-04-08T10:00:00+02:00', self::at('2027-04-07T16:00:00+02:00', 'PT2H'));
	}//end testHoursPastClosingCarryIntoTheNextWorkingMorning()

	public function testHoursCarryOverTheWeekendAndAHoliday(): void {
		// Friday 2 April 16:30 plus three hours: half an hour on Friday, Monday 5 is the holiday, 11:30 on Tuesday 6.
		$this->assertSame('2027-04-06T11:30:00+02:00', self::at('2027-04-02T16:30:00+02:00', 'PT3H'));
	}//end testHoursCarryOverTheWeekendAndAHoliday()

	public function testHoursBeforeOpeningStartCountingAtTheOpening(): void {
		$this->assertSame('2027-04-07T11:00:00+02:00', self::at('2027-04-07T06:00:00+02:00', 'PT2H'));
	}//end testHoursBeforeOpeningStartCountingAtTheOpening()

	public function testADateWithoutATimeCountsFromItsOpening(): void {
		$this->assertSame('2027-04-07T13:00:00+02:00', self::at('2027-04-07', 'PT4H'));
	}//end testADateWithoutATimeCountsFromItsOpening()

	public function testNegativeHoursGoBackIntoThePreviousWorkingAfternoon(): void {
		// Thursday 10:00 minus two working hours: one hour of Thursday morning, then 16:00 on Wednesday.
		$this->assertSame('2027-04-07T16:00:00+02:00', self::at('2027-04-08T10:00:00+02:00', '-PT2H'));
	}//end testNegativeHoursGoBackIntoThePreviousWorkingAfternoon()

	public function testNegativeHoursSkipTheHolidayAndTheWeekend(): void {
		// Tuesday 6 April 09:30 minus one hour: half an hour on Tuesday, then Friday 2 April 16:30.
		$this->assertSame('2027-04-02T16:30:00+02:00', self::at('2027-04-06T09:30:00+02:00', '-PT1H'));
	}//end testNegativeHoursSkipTheHolidayAndTheWeekend()

	public function testNegativeHoursFromAfterClosingStartAtTheClosing(): void {
		$this->assertSame('2027-04-07T15:00:00+02:00', self::at('2027-04-07T21:00:00+02:00', '-PT2H'));
	}//end testNegativeHoursFromAfterClosingStartAtTheClosing()

	public function testAWholeWorkingDayOfHoursLandsOnTheNextDayAtTheSameTime(): void {
		$this->assertSame('2027-04-08T11:00:00+02:00', self::at('2027-04-07T11:00:00+02:00', 'PT8H'));
	}//end testAWholeWorkingDayOfHoursLandsOnTheNextDayAtTheSameTime()

	public function testDaysAndHoursTogether(): void {
		// Wednesday 7 April 15:00 plus one working day (Thursday 15:00) plus three hours: Friday 10:00.
		$this->assertSame('2027-04-09T10:00:00+02:00', self::at('2027-04-07T15:00:00+02:00', 'P1DT3H'));
	}//end testDaysAndHoursTogether()

	public function testAnInstantInAnotherZoneIsCountedOnTheCalendarsClock(): void {
		// 14:00 UTC is 16:00 in Amsterdam: plus two working hours is Thursday 10:00 Amsterdam.
		$this->assertSame('2027-04-08T10:00:00+02:00', self::at('2027-04-07T14:00:00+00:00', 'PT2H'));
	}//end testAnInstantInAnotherZoneIsCountedOnTheCalendarsClock()

	public function testServiceHoursStillDecideAForwardOffset(): void {
		$calendar = WorkingCalendar::fromArray(
			definition: [
				'slug' => 'loket',
				'hoursPerWorkingDay' => 8,
				'workingWeekdays' => [1, 2, 3, 4, 5],
				'dayStartsAt' => '09:00',
				'timezone' => 'Europe/Amsterdam',
				'serviceHours' => [
					'monday' => [['start' => '09:00', 'end' => '12:00']],
					'tuesday' => [['start' => '09:00', 'end' => '12:00']],
					'wednesday' => [['start' => '09:00', 'end' => '12:00']],
					'thursday' => [['start' => '09:00', 'end' => '12:00']],
					'friday' => [['start' => '09:00', 'end' => '12:00']],
				],
			]
		);

		// Wednesday 11:00 plus two service hours: one on Wednesday, one on Thursday from 09:00.
		$this->assertSame('2027-04-08T10:00:00+02:00', self::at('2027-04-07T11:00:00+02:00', 'PT2H', $calendar));
	}//end testServiceHoursStillDecideAForwardOffset()

	public function testACalendarThatNeverOpensIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('has no working day in the next 400 days');
		self::at('2027-04-07T10:00:00+02:00', 'PT1H', self::neverOpen());
	}//end testACalendarThatNeverOpensIsRefused()

	public function testACalendarThatNeverOpensIsRefusedGoingBack(): void {
		$this->expectException(RuntimeException::class);
		self::at('2027-04-07T10:00:00+02:00', '-PT1H', self::neverOpen());
	}//end testACalendarThatNeverOpensIsRefusedGoingBack()
}//end class

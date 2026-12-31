<?php

/**
 * A calendar that gains exceptions skips them when a timer is armed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Flow\Timer\BusinessTime;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-script-pushes-a-municipal-holiday-list
 */
#[CoversNothing]
class CalendarPushedExceptionsTest extends TestCase {

	/**
	 * The national calendar with the given extra exceptions.
	 *
	 * @param array<int, array<string, string>> $exceptions The exceptions the script pushes.
	 *
	 * @return WorkingCalendar
	 */
	private static function calendarWith(array $exceptions): WorkingCalendar {
		$definition               = WorkingCalendarTest::nlNational();
		$definition['slug']       = 'gemeente-x';
		$definition['timezone']   = 'Europe/Amsterdam';
		$definition['exceptions'] = $exceptions;

		return WorkingCalendar::fromArray(definition: $definition);
	}//end calendarWith()

	/**
	 * The date a timer armed on a Tuesday with one business day to run falls due.
	 *
	 * @param WorkingCalendar $calendar The calendar to count on.
	 *
	 * @return string The due date in Amsterdam, Y-m-d.
	 */
	private static function dueAfterOneBusinessDay(WorkingCalendar $calendar): string {
		$time = new BusinessTime(calendars: self::unusedCalendars(), calculator: new SlaCalculator());
		$due  = $time->add(
			start: new DateTimeImmutable('2027-03-02T10:00:00+01:00'),
			value: 1,
			unit: 'businessDays',
			calendar: $calendar
		);

		return $due->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d');
	}//end dueAfterOneBusinessDay()

	/**
	 * A calendar service the arithmetic never calls, because the calendar is passed in.
	 *
	 * @return WorkingCalendarService
	 */
	private static function unusedCalendars(): WorkingCalendarService {
		return (new self('unused'))->createStub(originalClassName: WorkingCalendarService::class);
	}//end unusedCalendars()

	/**
	 * Without the pushed dates the next business day is Wednesday.
	 *
	 * @return void
	 */
	public function testWithoutExceptionsTheNextBusinessDayIsTheDayAfter(): void {
		$this->assertSame(expected: '2027-03-03', actual: self::dueAfterOneBusinessDay(calendar: self::calendarWith(exceptions: [])));
	}//end testWithoutExceptionsTheNextBusinessDayIsTheDayAfter()

	/**
	 * Three pushed exceptions on Wednesday to Friday move the due date to Monday.
	 *
	 * @return void
	 */
	public function testThePushedExceptionsAreSkippedWhenATimerIsArmed(): void {
		$calendar = self::calendarWith(
			exceptions: [
				['date' => '2027-03-03', 'name' => 'Sluitingsdag 1'],
				['date' => '2027-03-04', 'name' => 'Sluitingsdag 2'],
				['date' => '2027-03-05', 'name' => 'Sluitingsdag 3'],
			]
		);

		$this->assertSame(expected: '2027-03-08', actual: self::dueAfterOneBusinessDay(calendar: $calendar));
	}//end testThePushedExceptionsAreSkippedWhenATimerIsArmed()
}//end class

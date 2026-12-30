<?php

/**
 * The holidays a working calendar holds in one year: fixed dates, Easter
 * offsets, an observed shift when a fixed date falls on a given weekday, the
 * calendar's own exceptions for that year, and the per-year cache.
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
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * WorkingCalendarHolidays::cached and remember.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHours::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration::class)]
class WorkingCalendarHolidaysDirectTest extends TestCase {

	private static function holidays(array $rules, array $exceptions=[]): WorkingCalendarHolidays {
		return new WorkingCalendarHolidays(new WorkingCalendarDefinition([
			'slug'               => 'gemeente',
			'workingWeekdays'    => [1, 2, 3, 4, 5],
			'hoursPerWorkingDay' => 8,
			'rules'              => $rules,
			'exceptions'         => $exceptions,
		]));
	}//end holidays()

	private static function easter(string $date): DateTimeImmutable {
		return new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('UTC'));
	}//end easter()

	public function testAYearIsNotCachedUntilRemembered(): void {
		$holidays = self::holidays([['kind' => 'fixed', 'month' => 12, 'day' => 25, 'name' => 'Kerst']]);

		$this->assertNull($holidays->cached(2026));
		$dates = $holidays->remember(2026, self::easter('2026-04-05'));

		$this->assertSame($dates, $holidays->cached(2026));
		$this->assertNull($holidays->cached(2027));
	}//end testAYearIsNotCachedUntilRemembered()

	public function testFixedAndEasterRulesGiveTheirDatesInOrderWithTheirNames(): void {
		$dates = self::holidays([
			['kind' => 'fixed', 'month' => 12, 'day' => 25, 'name' => 'Eerste kerstdag'],
			['kind' => 'easter', 'offset' => 1, 'name' => 'Tweede paasdag'],
			['kind' => 'easter', 'offset' => -2],
		])->remember(2026, self::easter('2026-04-05'));

		$this->assertSame(
			['2026-04-03' => 'easter', '2026-04-06' => 'Tweede paasdag', '2026-12-25' => 'Eerste kerstdag'],
			$dates
		);
	}//end testFixedAndEasterRulesGiveTheirDatesInOrderWithTheirNames()

	public function testTheFixedDateIsTakenInTheYearOfTheEasterGiven(): void {
		$dates = self::holidays([['kind' => 'fixed', 'month' => 1, 'day' => 1, 'name' => 'Nieuwjaar']])
			->remember(2031, self::easter('2031-04-13'));

		$this->assertSame(['2031-01-01' => 'Nieuwjaar'], $dates);
	}//end testTheFixedDateIsTakenInTheYearOfTheEasterGiven()

	public function testAnObservedShiftMovesAFixedDateOnlyOnItsWeekday(): void {
		$rule = ['kind' => 'fixed', 'month' => 4, 'day' => 27, 'name' => 'Koningsdag', 'observedShift' => ['whenWeekday' => 7, 'days' => -1]];

		// 27 April 2025 is a Sunday: observed on Saturday the 26th.
		$this->assertSame(['2025-04-26' => 'Koningsdag'], self::holidays([$rule])->remember(2025, self::easter('2025-04-20')));
		// 27 April 2026 is a Monday: stays.
		$this->assertSame(['2026-04-27' => 'Koningsdag'], self::holidays([$rule])->remember(2026, self::easter('2026-04-05')));
	}//end testAnObservedShiftMovesAFixedDateOnlyOnItsWeekday()

	public function testOnlyThatYearsExceptionsAreAddedAndTheyWinOverARuleOnTheSameDay(): void {
		$dates = self::holidays(
			[['kind' => 'fixed', 'month' => 12, 'day' => 25, 'name' => 'Kerst']],
			[
				['date' => '2026-12-25', 'name' => 'Gesloten'],
				['date' => '2026-12-24', 'name' => 'Kerstavond'],
				['date' => '2027-12-24', 'name' => 'Kerstavond'],
				['date' => '2025-12-31', 'name' => 'Oudjaar'],
			]
		)->remember(2026, self::easter('2026-04-05'));

		$this->assertSame(['2026-12-24' => 'Kerstavond', '2026-12-25' => 'Gesloten'], $dates);
	}//end testOnlyThatYearsExceptionsAreAddedAndTheyWinOverARuleOnTheSameDay()
}//end class

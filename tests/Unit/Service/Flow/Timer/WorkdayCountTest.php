<?php

/**
 * The report engine's working-day count on the instance's working calendar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\CalendarWorkdays;
use OCA\OpenRegister\Service\Flow\Timer\WorkdayCount;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\TestCase;

final class WorkdayCountTest extends TestCase {

	/**
	 * A Monday-to-Friday calendar with the given fixed holidays.
	 *
	 * @param array<int, array{0: int, 1: int}> $holidays Month and day.
	 *
	 * @return WorkingCalendar
	 */
	private static function calendar(array $holidays): WorkingCalendar {
		$rules = array_map(static fn (array $md): array => ['kind' => 'fixed', 'month' => $md[0], 'day' => $md[1], 'name' => 'holiday'], $holidays);
		return WorkingCalendar::fromArray(
			definition: ['slug' => 'default', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'rules' => $rules]
		);
	}//end calendar()

	public function testFridayToTheNextTuesdayWithMondayAHolidayIsOne(): void {
		$calendar = self::calendar([[3, 8]]);
		$friday = new DateTimeImmutable('2027-03-05T09:00:00+00:00');
		$tuesday = new DateTimeImmutable('2027-03-09T16:00:00+00:00');

		$this->assertSame(1, (new CalendarWorkdays($calendar))->between($tuesday, $friday));
		$this->assertSame(2, (new CalendarWorkdays(self::calendar([])))->between($tuesday, $friday), 'without the holiday Monday counts');
		$this->assertSame(-1, (new CalendarWorkdays($calendar))->between($friday, $tuesday), 'the other way round counts negative');
		$this->assertSame(0, (new CalendarWorkdays($calendar))->between($friday, $friday->setTime(17, 0)), 'the same day is 0');
	}//end testFridayToTheNextTuesdayWithMondayAHolidayIsOne()

	public function testTheCalendarIsResolvedForEveryCounterSoANewHolidayCountsFromTheNextReport(): void {
		$calendars = $this->createMock(WorkingCalendarService::class);
		$calendars->expects($this->exactly(2))->method('resolve')
			->with(null, null)
			->willReturnOnConsecutiveCalls(self::calendar([]), self::calendar([[3, 8]]));
		$count = new WorkdayCount($calendars);
		$friday = new DateTimeImmutable('2027-03-05T09:00:00+00:00');
		$tuesday = new DateTimeImmutable('2027-03-09T09:00:00+00:00');

		$this->assertSame(2, $count->counter(null)($tuesday, $friday), 'before the administrator adds the holiday');
		$this->assertSame(1, $count->counter(null)($tuesday, $friday), 'the next render skips it');
	}//end testTheCalendarIsResolvedForEveryCounterSoANewHolidayCountsFromTheNextReport()

	public function testANamedCalendarIsResolvedBySlug(): void {
		$calendars = $this->createMock(WorkingCalendarService::class);
		$calendars->expects($this->once())->method('resolve')->with('be', null)->willReturn(self::calendar([]));
		(new WorkdayCount($calendars))->counter('be');
	}//end testANamedCalendarIsResolvedBySlug()
}//end class

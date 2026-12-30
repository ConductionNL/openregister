<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use DateInterval;
use OCA\OpenRegister\Service\Flow\Nodes\WorkingOffset;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\TestCase;

/**
 * An offset's sign, interval and calendar, and the months it counts in plain time.
 *
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\WorkingOffset
 * @uses   \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar
 */
final class WorkingOffsetTest extends TestCase {

	/**
	 * A plain weekday calendar.
	 *
	 * @return WorkingCalendar
	 */
	private static function calendar(): WorkingCalendar {
		return WorkingCalendar::fromArray(definition: ['slug' => 'week', 'hoursPerWorkingDay' => 8, 'dayStartsAt' => '09:00', 'workingWeekdays' => [1, 2, 3, 4, 5], 'timezone' => 'Europe/Amsterdam']);
	}

	public function testItSplitsTheDurationAndKeepsTheCalendar(): void {
		$calendar = self::calendar();
		$offset   = new WorkingOffset([-1, new DateInterval('P1Y2M3DT4H')], $calendar);
		$this->assertSame(-1, $offset->sign);
		$this->assertSame(3, $offset->interval->d);
		$this->assertSame($calendar, $offset->calendar);
	}

	public function testMonthsKeepsOnlyYearsAndMonths(): void {
		$months = (new WorkingOffset([1, new DateInterval('P1Y2M3DT4H')], self::calendar()))->months();
		$this->assertSame([1, 2, 0, 0], [$months->y, $months->m, $months->d, $months->h]);
	}
}

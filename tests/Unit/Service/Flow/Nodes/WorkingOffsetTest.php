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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An offset's sign, interval and calendar, and the months it counts in plain time.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WorkingOffset::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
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
		$offset   = new WorkingOffset(duration: [-1, new DateInterval('P1Y2M3DT4H')], calendar: $calendar);
		$this->assertSame(expected: -1, actual: $offset->sign);
		$this->assertSame(expected: 3, actual: $offset->interval->d);
		$this->assertSame(expected: $calendar, actual: $offset->calendar);
	}

	public function testMonthsKeepsOnlyYearsAndMonths(): void {
		$months = (new WorkingOffset(duration: [1, new DateInterval('P1Y2M3DT4H')], calendar: self::calendar()))->months();
		$this->assertSame(expected: [1, 2, 0, 0], actual: [$months->y, $months->m, $months->d, $months->h]);
	}
}

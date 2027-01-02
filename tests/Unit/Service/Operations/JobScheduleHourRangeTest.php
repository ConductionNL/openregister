<?php

/**
 * JobScheduleService: an hour is inside a window of hours, also one that wraps midnight.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\JobScheduleService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Operations\JobScheduleService::class)]
final class JobScheduleHourRangeTest extends TestCase {

	/**
	 * Whether an hour lies in a range.
	 *
	 * @param int             $hour   The hour.
	 * @param array{int, int} $bounds The first and last allowed hour.
	 *
	 * @return bool
	 */
	private static function inRange(int $hour, array $bounds): bool {
		return (new ReflectionMethod(JobScheduleService::class, 'hourInRange'))->invoke(null, $hour, $bounds);
	}//end inRange()

	/**
	 * A daytime window holds its bounds and the hours between them, nothing else.
	 *
	 * @return void
	 */
	public function testADaytimeWindow(): void {
		self::assertTrue(self::inRange(9, [9, 17]));
		self::assertTrue(self::inRange(12, [9, 17]));
		self::assertTrue(self::inRange(17, [9, 17]));
		self::assertFalse(self::inRange(8, [9, 17]));
		self::assertFalse(self::inRange(18, [9, 17]));
		self::assertTrue(self::inRange(5, [5, 5]));
		self::assertFalse(self::inRange(6, [5, 5]));
	}//end testADaytimeWindow()

	/**
	 * A window from 22 to 6 wraps midnight.
	 *
	 * @return void
	 */
	public function testAWindowThatWrapsMidnight(): void {
		self::assertTrue(self::inRange(22, [22, 6]));
		self::assertTrue(self::inRange(23, [22, 6]));
		self::assertTrue(self::inRange(0, [22, 6]));
		self::assertTrue(self::inRange(6, [22, 6]));
		self::assertFalse(self::inRange(7, [22, 6]));
		self::assertFalse(self::inRange(21, [22, 6]));
	}//end testAWindowThatWrapsMidnight()
}//end class

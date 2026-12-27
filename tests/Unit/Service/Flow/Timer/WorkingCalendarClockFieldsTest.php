<?php

/**
 * A working calendar's clock fields (day start, time zone, weekdays) are read and refused with the calendar's slug.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarClockFields;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarClockFields
 */
class WorkingCalendarClockFieldsTest extends TestCase {

	private static function fields(array $raw): WorkingCalendarClockFields {
		return new WorkingCalendarClockFields(slug: 'office', raw: $raw);
	}

	public function testABlankDayStartIsNineOClock(): void {
		$this->assertSame(540, self::fields([])->validDayStart());
		$this->assertSame(540, self::fields(['dayStartsAt' => '  '])->validDayStart());
	}

	public function testADayStartCountsMinutesFromMidnight(): void {
		$this->assertSame(510, self::fields(['dayStartsAt' => '08:30'])->validDayStart());
		$this->assertSame(0, self::fields(['dayStartsAt' => '00:00'])->validDayStart());
		$this->assertSame((23 * 60) + 59, self::fields(['dayStartsAt' => ' 23:59 '])->validDayStart());
	}

	public function testAMalformedDayStartNamesTheCalendarAndTheValue(): void {
		foreach (['24:00', '8:30', '08:60', 'noon'] as $bad) {
			try {
				self::fields(['dayStartsAt' => $bad])->validDayStart();
				$this->fail("'$bad' should be refused");
			} catch (FlowTimerValidationException $e) {
				$this->assertStringContainsString("'office'", $e->getMessage());
				$this->assertStringContainsString("'$bad'", $e->getMessage());
			}
		}
	}

	public function testADayStartThatIsNotAStringIsRefusedByType(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage("dayStartsAt 'array'");
		self::fields(['dayStartsAt' => [8, 30]])->validDayStart();
	}

	public function testABlankTimezoneIsUtc(): void {
		$this->assertSame('UTC', self::fields([])->validTimezone());
		$this->assertSame('UTC', self::fields(['timezone' => ''])->validTimezone());
	}

	public function testAnIanaTimezoneIsTrimmedAndAccepted(): void {
		$this->assertSame('Europe/Amsterdam', self::fields(['timezone' => ' Europe/Amsterdam '])->validTimezone());
	}

	public function testATimezoneThatIsNotAStringIsRefused(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('timezone that is not a string');
		self::fields(['timezone' => 3600])->validTimezone();
	}

	public function testAnUnknownTimezoneIsRefused(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage("timezone 'Mars/Olympus', which is not an IANA zone name");
		self::fields(['timezone' => 'Mars/Olympus'])->validTimezone();
	}

	public function testItReportsWhetherATimezoneWasDeclared(): void {
		$this->assertTrue(self::fields(['timezone' => 'UTC'])->declaresTimezone());
		$this->assertFalse(self::fields([])->declaresTimezone());
		$this->assertFalse(self::fields(['timezone' => ' '])->declaresTimezone());
	}

	public function testWeekdaysAreKeptOnceEach(): void {
		$this->assertSame([1, 2, 5], self::fields(['workingWeekdays' => [1, 2, 2, 5]])->validWeekdays());
	}

	public function testMissingOrEmptyWeekdaysAreRefused(): void {
		foreach ([[], ['workingWeekdays' => []], ['workingWeekdays' => 'mon']] as $raw) {
			try {
				self::fields($raw)->validWeekdays();
				$this->fail('weekdays should be refused');
			} catch (FlowTimerValidationException $e) {
				$this->assertStringContainsString("'office' must declare its workingWeekdays", $e->getMessage());
			}
		}
	}

	public function testAWeekdayOutsideOneToSevenIsRefused(): void {
		foreach ([0, 8, '1', 1.5] as $bad) {
			try {
				self::fields(['workingWeekdays' => [1, $bad]])->validWeekdays();
				$this->fail('weekday should be refused');
			} catch (FlowTimerValidationException $e) {
				$this->assertStringContainsString('invalid weekday', $e->getMessage());
			}
		}
	}
}

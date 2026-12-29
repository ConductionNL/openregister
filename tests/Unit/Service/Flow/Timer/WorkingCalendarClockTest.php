<?php

/**
 * WorkingCalendarClock: the opening time and the zone of a working calendar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarClock;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md
 */
class WorkingCalendarClockTest extends TestCase {

	public function testAnAbsentOrBlankOpeningTimeIsNineOClock(): void {
		$clock = new WorkingCalendarClock('office');
		$this->assertSame(540, $clock->dayStartsAtMinute(null));
		$this->assertSame(540, $clock->dayStartsAtMinute('  '));
	}

	public function testAnOpeningTimeIsReadAsMinutesPastMidnight(): void {
		$clock = new WorkingCalendarClock('office');
		$this->assertSame(510, $clock->dayStartsAtMinute('08:30'));
		$this->assertSame(0, $clock->dayStartsAtMinute('00:00'));
		$this->assertSame(1439, $clock->dayStartsAtMinute(' 23:59 '));
	}

	public function testAMalformedOpeningTimeIsRefusedNamingTheCalendarAndTheValue(): void {
		foreach (['9', '9am', '24:00', '08:60'] as $bad) {
			try {
				(new WorkingCalendarClock('office'))->dayStartsAtMinute($bad);
				$this->fail('Expected a refusal for ' . $bad);
			} catch (FlowTimerValidationException $e) {
				$this->assertStringContainsString("'office'", $e->getMessage());
				$this->assertStringContainsString("'" . $bad . "'", $e->getMessage());
			}
		}
	}

	public function testANonStringOpeningTimeIsShownByItsType(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage("dayStartsAt 'array'");
		(new WorkingCalendarClock('office'))->dayStartsAtMinute(['08:00']);
	}

	public function testTheZoneDefaultsToUtcAndAnIanaNameIsKept(): void {
		$clock = new WorkingCalendarClock('office');
		$this->assertSame('UTC', $clock->timezone(null));
		$this->assertSame('UTC', $clock->timezone(''));
		$this->assertSame('Europe/Amsterdam', $clock->timezone(' Europe/Amsterdam '));
	}

	public function testAZoneThatDoesNotResolveIsRefused(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('not an IANA zone name');
		(new WorkingCalendarClock('office'))->timezone('Mars/Olympus');
	}

	public function testAZoneThatIsNotAStringIsRefused(): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('not a string');
		(new WorkingCalendarClock('office'))->timezone(3);
	}

	public function testATimezoneIsDeclaredWhenItIsNeitherNullNorBlank(): void {
		$clock = new WorkingCalendarClock('office');
		$this->assertFalse($clock->declaresTimezone(null));
		$this->assertFalse($clock->declaresTimezone(" \t"));
		$this->assertTrue($clock->declaresTimezone('UTC'));
	}
}

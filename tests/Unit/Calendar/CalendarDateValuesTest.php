<?php

/**
 * Unit tests for CalendarDateValues.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;


use OCA\OpenRegister\Calendar\CalendarDateValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * DTSTART and the default DTEND of a calendar event.
 *
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Calendar\CalendarDateValues::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\SourceTimezoneDesignator::class)]
class CalendarDateValuesTest extends TestCase {

	/**
	 * An all-day value is a DATE; a UTC value keeps its Z.
	 *
	 * @return void
	 */
	public function testAllDayIsADateAndUtcKeepsItsZone(): void {
		$dates = new CalendarDateValues();

		$this->assertSame(['20260301', ['VALUE' => 'DATE']], $dates->formatDateValue(value: '2026-03-01T10:00:00Z', allDay: true));
		$this->assertSame('20260301T100000Z', $dates->formatDateValue(value: '2026-03-01T10:00:00Z', allDay: false)[0]);
	}//end testAllDayIsADateAndUtcKeepsItsZone()

	/**
	 * The default DTEND is one day after an all-day start and one hour after a timed one.
	 *
	 * @return void
	 */
	public function testTheDefaultEndIsADayOrAnHourLater(): void {
		$dates = new CalendarDateValues();

		$this->assertSame(['20260302', ['VALUE' => 'DATE']], $dates->defaultDtend(dtstartValue: '2026-03-01', allDay: true));
		$this->assertSame('20260301T110000Z', $dates->defaultDtend(dtstartValue: '2026-03-01T10:00:00Z', allDay: false)[0]);
	}//end testTheDefaultEndIsADayOrAnHourLater()
}//end class

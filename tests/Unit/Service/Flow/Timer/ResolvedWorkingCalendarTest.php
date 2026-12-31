<?php

/**
 * Unit tests for ResolvedWorkingCalendar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\ResolvedWorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\ResolvedWorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ResolvedWorkingCalendarTest extends TestCase {

	/**
	 * Without a pattern source the calendar decided on its own.
	 *
	 * @return void
	 */
	public function testWithoutAPatternSourceTheCalendarDecides(): void {
		$resolved = new ResolvedWorkingCalendar(calendar: self::calendar(), scope: WorkingCalendarScope::SCOPE_INSTANCE, person: 'alice');

		self::assertSame(expected: ResolvedWorkingCalendar::PATTERN_CALENDAR, actual: $resolved->pattern);
		self::assertSame(expected: 'calendar', actual: $resolved->describe()['workingPattern']);
		self::assertNull(actual: $resolved->describe()['workingPatternSource']);
	}//end testWithoutAPatternSourceTheCalendarDecides()

	/**
	 * With a pattern source the person's pattern was applied, and the diagnostic names the app.
	 *
	 * @return void
	 */
	public function testAPatternSourceMeansThePersonsPatternApplies(): void {
		$resolved = new ResolvedWorkingCalendar(
			calendar: self::calendar(),
			scope: WorkingCalendarScope::SCOPE_INSTANCE,
			person: 'alice',
			patternSource: 'humaniq'
		);

		self::assertSame(expected: ResolvedWorkingCalendar::PATTERN_PERSON, actual: $resolved->pattern);
		self::assertSame(
			expected: [
				'calendar'             => $resolved->calendar->getSlug(),
				'calendarScope'        => WorkingCalendarScope::SCOPE_INSTANCE,
				'workingPattern'       => 'person',
				'person'               => 'alice',
				'workingPatternSource' => 'humaniq',
			],
			actual: $resolved->describe()
		);
	}//end testAPatternSourceMeansThePersonsPatternApplies()

	/**
	 * A plain working calendar.
	 *
	 * @return WorkingCalendar
	 */
	private static function calendar(): WorkingCalendar {
		return WorkingCalendar::fromArray(definition: WorkingCalendarTest::nlNational());
	}//end calendar()
}//end class

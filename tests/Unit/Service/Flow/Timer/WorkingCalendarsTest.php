<?php

/**
 * Direct tests for WorkingCalendars::fromDefinition() and parse().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendars;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendars
 * @uses \OCA\OpenRegister\Service\Flow\Timer\ServiceHours
 * @uses \OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration
 * @uses \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar
 * @uses \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition
 * @uses \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays
 * @uses \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class WorkingCalendarsTest extends TestCase {

	/**
	 * The static factory and the instance parser read the same definition the same way.
	 *
	 * @return void
	 */
	public function testFromDefinitionAndParseAgree(): void {
		$definition = ['slug' => 'kantoor', 'workingWeekdays' => [1, 2, 3, 4], 'hoursPerWorkingDay' => 7.5, 'timezone' => 'Europe/Amsterdam'];

		$static = WorkingCalendars::fromDefinition($definition);
		$parsed = (new WorkingCalendars())->parse($definition);

		$this->assertSame('kantoor', $static->getSlug());
		$this->assertSame([1, 2, 3, 4], $static->getWorkingWeekdays());
		$this->assertSame(7.5, $static->getHoursPerWorkingDay());
		$this->assertSame('Europe/Amsterdam', $static->getTimezone());
		$this->assertSame('kantoor', $parsed->getSlug());
		$this->assertSame([1, 2, 3, 4], $parsed->getWorkingWeekdays());
		$this->assertSame('Europe/Amsterdam', $parsed->getTimezone());
	}

	/**
	 * A refused definition surfaces the calendar's own validation error through parse().
	 *
	 * @return void
	 */
	public function testParseRefusesWhatTheCalendarRefuses(): void {
		$this->expectException(FlowTimerValidationException::class);

		(new WorkingCalendars())->parse(['slug' => 'x', 'hoursPerWorkingDay' => 8, 'workingWeekdays' => [1], 'timezone' => 'Europe/Nowhere']);
	}
}

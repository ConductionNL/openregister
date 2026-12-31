<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of WorkingCalendarDefinition: personal days (own weekdays and
 * hours, absences that never rename a holiday, sorted), whether a timezone
 * is declared, defaults (09:00, UTC, no organisation), and the refusals for
 * slug, hours, weekdays, enumerated-only dates, dayStartsAt and timezone.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHours::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
final class WorkingCalendarDefinitionDirectTest extends TestCase {

	private function raw(array $override = []): array {
		return array_replace(
			[
				'slug' => ' gemeente ',
				'workingWeekdays' => [1, 2, 3, 4, 5],
				'hoursPerWorkingDay' => 8,
				'rules' => [['kind' => 'fixed', 'month' => 12, 'day' => 25, 'name' => 'Kerst']],
				'exceptions' => [['date' => '2026-12-24', 'name' => 'Kerstavond']],
			],
			$override
		);
	}//end raw()

	private function refusal(array $raw): string {
		try {
			new WorkingCalendarDefinition($raw);
		} catch (FlowTimerValidationException $e) {
			return $e->getMessage();
		}

		$this->fail('Expected a refusal.');
	}//end refusal()

	public function testDefaults(): void {
		$calendar = new WorkingCalendarDefinition($this->raw(['workingWeekdays' => [1, 2, 2, 3]]));
		$this->assertSame('gemeente', $calendar->getSlug());
		$this->assertSame([1, 2, 3], $calendar->getWorkingWeekdays());
		$this->assertSame(8.0, $calendar->getHoursPerWorkingDay());
		$this->assertSame(540, $calendar->getDayStartsAtMinute());
		$this->assertSame('UTC', $calendar->getTimezone());
		$this->assertFalse($calendar->declaresTimezone());
		$this->assertNull($calendar->getOrganisation());
	}//end testDefaults()

	public function testDeclaredValuesAreTrimmedAndRead(): void {
		$calendar = new WorkingCalendarDefinition($this->raw([
			'timezone' => ' Europe/Amsterdam ',
			'dayStartsAt' => ' 08:30 ',
			'organisation' => ' org-1 ',
			'hoursPerWorkingDay' => '7.5',
		]));
		$this->assertSame('Europe/Amsterdam', $calendar->getTimezone());
		$this->assertTrue($calendar->declaresTimezone());
		$this->assertSame(510, $calendar->getDayStartsAtMinute());
		$this->assertSame('org-1', $calendar->getOrganisation());
		$this->assertSame(7.5, $calendar->getHoursPerWorkingDay());
		$blank = new WorkingCalendarDefinition($this->raw(['timezone' => '  ', 'dayStartsAt' => '', 'organisation' => ' ']));
		$this->assertFalse($blank->declaresTimezone());
	}//end testDeclaredValuesAreTrimmedAndRead()

	public function testPersonalDaysOverrideWeekdaysAndHoursAndAddAbsences(): void {
		$calendar = new WorkingCalendarDefinition($this->raw());
		$personal = $calendar->withPersonalDays([1, 2, 3], 6.0, [
			['date' => '2026-12-28', 'name' => 'Verlof'],
			['date' => '2026-12-24', 'name' => 'Verlof'],
			['date' => '2026-01-05', 'name' => 'Cursus'],
		]);

		$this->assertSame([1, 2, 3], $personal->getWorkingWeekdays());
		$this->assertSame(6.0, $personal->getHoursPerWorkingDay());
		$this->assertSame(['2026-01-05' => 'Cursus', '2026-12-24' => 'Kerstavond', '2026-12-28' => 'Verlof'], $personal->getExceptions());
		$this->assertSame(['2026-12-24' => 'Kerstavond'], $calendar->getExceptions());

		$same = $calendar->withPersonalDays(null, null, []);
		$this->assertNotSame($calendar, $same);
		$this->assertSame([1, 2, 3, 4, 5], $same->getWorkingWeekdays());
		$this->assertSame(8.0, $same->getHoursPerWorkingDay());
	}//end testPersonalDaysOverrideWeekdaysAndHoursAndAddAbsences()

	public function testRefusals(): void {
		$this->assertSame('A working calendar requires a non-empty slug.', $this->refusal($this->raw(['slug' => '  '])));
		$hours = "Working calendar 'gemeente' requires hoursPerWorkingDay between 0 and 24; without it hours and businessDays are not commensurable.";
		foreach ([0, -1, 24.5, 'acht', null] as $value) {
			$this->assertSame($hours, $this->refusal($this->raw(['hoursPerWorkingDay' => $value])), var_export($value, true));
		}

		new WorkingCalendarDefinition($this->raw(['hoursPerWorkingDay' => 24]));
		$weekdays = "Working calendar 'gemeente' must declare its workingWeekdays (ISO 1..7).";
		$this->assertSame($weekdays, $this->refusal($this->raw(['workingWeekdays' => []])));
		$weekday = "Working calendar 'gemeente' has an invalid weekday '8'; use ISO 1..7.";
		$this->assertSame($weekday, $this->refusal($this->raw(['workingWeekdays' => [1, 8]])));
		$this->assertSame("Working calendar 'gemeente' has an invalid weekday '0'; use ISO 1..7.", $this->refusal($this->raw(['workingWeekdays' => [0]])));
		$this->assertSame(
			"Working calendar 'gemeente' consists only of enumerated dates and would expire after '2027-01-01'; declare computed rules.",
			$this->refusal($this->raw(['rules' => [], 'exceptions' => ['2027-01-01', '2026-05-05']]))
		);
		new WorkingCalendarDefinition($this->raw(['rules' => [], 'exceptions' => []]));
		$this->assertSame(
			"Working calendar 'gemeente' declares dayStartsAt '24:00'; it must be HH:MM in 24-hour form.",
			$this->refusal($this->raw(['dayStartsAt' => '24:00']))
		);
		$this->assertStringContainsString("dayStartsAt 'array'", $this->refusal($this->raw(['dayStartsAt' => ['09:00']])));
		$this->assertStringContainsString("dayStartsAt '9:00'", $this->refusal($this->raw(['dayStartsAt' => '9:00'])));
		$this->assertSame(
			"Working calendar 'gemeente' declares timezone 'Mars/Olympus', which is not an IANA zone name.",
			$this->refusal($this->raw(['timezone' => 'Mars/Olympus']))
		);
		$this->assertSame("Working calendar 'gemeente' declares a timezone that is not a string.", $this->refusal($this->raw(['timezone' => 1])));
	}//end testRefusals()
}//end class

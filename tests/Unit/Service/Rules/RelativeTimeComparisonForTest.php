<?php

/**
 * Direct tests for RelativeTimeEvaluation::comparisonFor(): the query comparison an age condition compiles to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Service\Rules\ConditionRefusedException;
use OCA\OpenRegister\Service\Rules\RelativeTimeCondition;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation::class)]
<<<<<<< HEAD
#[UsesClass(\OCA\OpenRegister\Exception\FlowTimerValidationException::class)]
=======
>>>>>>> origin/main
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\MomentShift::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaAddition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaCalculator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RelativeTimeCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RelativeTimeMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHours::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
<<<<<<< HEAD
=======
#[UsesClass(\OCA\OpenRegister\Exception\FlowTimerValidationException::class)]
>>>>>>> origin/main
final class RelativeTimeComparisonForTest extends TestCase {

	/**
	 * The calendar service.
	 *
	 * @var WorkingCalendarService&MockObject
	 */
	private WorkingCalendarService&MockObject $calendars;

	/**
	 * A fresh calendar service mock per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->calendars = $this->createMock(WorkingCalendarService::class);
	}

	/**
	 * A node that is not an age condition compiles to nothing and resolves no calendar.
	 *
	 * @return void
	 */
	public function testNonAgeNodeIsNull(): void {
		$this->calendars->expects($this->never())->method('resolve');

		$this->assertNull($this->evaluation()->comparisonFor(['status' => 'open'], 'org-1'));
		$this->assertNull($this->evaluation()->comparisonFor('createdAt'));
	}

	/**
	 * A wall-clock age compiles against the clock without a calendar: more than 3 hours old is at or before now - 3h.
	 *
	 * @return void
	 */
	public function testWallClockAgeCompilesWithoutACalendar(): void {
		$this->calendars->expects($this->never())->method('resolve');

		$comparison = $this->evaluation()->comparisonFor(self::age(RelativeTimeCondition::MORE_THAN, 3, RelativeTimeCondition::UNIT_HOURS));

		$this->assertSame(['property' => 'createdAt', 'operator' => '<=', 'value' => '2026-09-14T06:30:00+00:00'], $comparison);
	}

	/**
	 * A less-than age compiles to a strictly-after comparison.
	 *
	 * @return void
	 */
	public function testLessThanAgeIsStrictlyAfter(): void {
		$comparison = $this->evaluation()->comparisonFor(self::age(RelativeTimeCondition::LESS_THAN, 2, RelativeTimeCondition::UNIT_CALENDAR_DAYS));

		$this->assertSame('>', $comparison['operator']);
		$this->assertSame('2026-09-12T09:30:00+00:00', $comparison['value']);
	}

	/**
	 * A business-day age resolves the named calendar for the organisation and counts its working days: one
	 * business day before Monday 09:30 is Friday 09:30.
	 *
	 * @return void
	 */
	public function testBusinessDaysResolveTheCalendarForTheOrganisation(): void {
		$this->calendars->expects($this->once())->method('resolve')
			->with('kantoor', 'org-1')
			->willReturn(WorkingCalendar::fromArray(['slug' => 'kantoor', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8]));

		$node = self::age(RelativeTimeCondition::MORE_THAN, 1, RelativeTimeCondition::UNIT_BUSINESS_DAYS);
		$node[RelativeTimeCondition::KEY]['calendar'] = 'kantoor';

		$comparison = $this->evaluation()->comparisonFor($node, 'org-1');

		$this->assertSame('<=', $comparison['operator']);
		$this->assertSame('createdAt', $comparison['property']);
		$this->assertSame('2026-09-11T09:30:00+00:00', $comparison['value']);
	}

	/**
	 * A calendar that does not resolve refuses the comparison, naming why.
	 *
	 * @return void
	 */
	public function testUnresolvableCalendarRefuses(): void {
		$this->calendars->method('resolve')->willThrowException(new FlowTimerValidationException('no calendar "weg"'));
		$node = self::age(RelativeTimeCondition::MORE_THAN, 1, RelativeTimeCondition::UNIT_WORKING_HOURS);

		try {
			$this->evaluation()->comparisonFor($node);
			$this->fail('expected a refusal');
		} catch (ConditionRefusedException $refused) {
			$this->assertSame('its working calendar does not resolve: no calendar "weg"', $refused->getWhy());
		}
	}

	/**
	 * An age condition node.
	 *
	 * @param string $comparison MORE_THAN or LESS_THAN.
	 * @param int    $value      The offset.
	 * @param string $unit       The unit.
	 *
	 * @return array<string, mixed>
	 */
	private static function age(string $comparison, int $value, string $unit): array {
		return [RelativeTimeCondition::KEY => ['property' => 'createdAt', $comparison => ['value' => $value, 'unit' => $unit]]];
	}

	/**
	 * The evaluation at Monday 14 September 2026, 09:30 UTC.
	 *
	 * @return RelativeTimeEvaluation
	 */
	private function evaluation(): RelativeTimeEvaluation {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-09-14T09:30:00+00:00'));

		return new RelativeTimeEvaluation(new RelativeTimeCondition(new SlaCalculator()), $this->calendars, $clock);
	}
}

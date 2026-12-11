<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * RelativeTimeEvaluation::isRelativeTime, ::comparisonFor on a node that is
 * no relative-time condition, and ::refusalAtSave (a calendar is only
 * resolved for business units; a calendar that is not a slug, or one that
 * does not resolve, is the refusal).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Service\Rules\RelativeTimeCondition;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

class RelativeTimeEvaluationDirectTest extends TestCase
{
    private function evaluation(?WorkingCalendarService $calendars = null): RelativeTimeEvaluation
    {
        return new RelativeTimeEvaluation(
            $this->createMock(RelativeTimeCondition::class),
            $calendars ?? $this->createMock(WorkingCalendarService::class),
            $this->createMock(ITimeFactory::class)
        );
    }

    private static function node(string $unit, mixed $calendar = null): array
    {
        $body = ['property' => 'ontvangen', RelativeTimeCondition::MORE_THAN => ['amount' => 5, 'unit' => $unit]];
        if ($calendar !== null) {
            $body['calendar'] = $calendar;
        }
        return [RelativeTimeCondition::KEY => $body];
    }

    public function testIsRelativeTimeAndComparisonForOtherNodes(): void
    {
        $condition = new RelativeTimeCondition($this->createMock(SlaCalculatorInterface::class));
        $evaluation = new RelativeTimeEvaluation(
            $condition,
            $this->createMock(WorkingCalendarService::class),
            $this->createMock(ITimeFactory::class)
        );

        $this->assertTrue($evaluation->isRelativeTime(self::node(RelativeTimeCondition::UNIT_HOURS)));
        $this->assertFalse($evaluation->isRelativeTime(['==' => [1, 1]]));
        $this->assertFalse($evaluation->isRelativeTime('tekst'));
        $this->assertNull($evaluation->comparisonFor(['==' => [1, 1]]));
    }

    public function testPlainUnitsResolveNoCalendar(): void
    {
        $calendars = $this->createMock(WorkingCalendarService::class);
        $calendars->expects($this->never())->method('resolve');

        $this->assertNull($this->evaluation($calendars)->refusalAtSave(self::node(RelativeTimeCondition::UNIT_CALENDAR_DAYS, ['geen' => 'slug'])));
    }

    public function testABusinessUnitNeedsACalendarSlug(): void
    {
        $refusal = $this->evaluation()->refusalAtSave(self::node(RelativeTimeCondition::UNIT_BUSINESS_DAYS, 42));

        $this->assertSame('its "calendar" must name a calendar by slug', $refusal);
    }

    public function testABusinessUnitCalendarThatDoesNotResolveIsTheRefusal(): void
    {
        $calendars = $this->createMock(WorkingCalendarService::class);
        $calendars->expects($this->once())->method('resolve')->with('gemeente', null)
            ->willThrowException(new FlowTimerValidationException('no calendar "gemeente"'));

        $refusal = $this->evaluation($calendars)->refusalAtSave(self::node(RelativeTimeCondition::UNIT_WORKING_HOURS, 'gemeente'));

        $this->assertSame('its working calendar does not resolve: no calendar "gemeente"', $refusal);
    }
}

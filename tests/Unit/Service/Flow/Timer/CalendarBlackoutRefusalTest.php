<?php

/**
 * CalendarBlackoutRefusalTest
 *
 * The refusal a timer raises when a booking falls in a blackout period of a working calendar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\Timer\CalendarBlackoutRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarBlackoutRefusal::class)]
class CalendarBlackoutRefusalTest extends TestCase
{
    private const PERIOD = [
        'name' => 'Christmas closure',
        'from' => '2026-12-24',
        'to'   => '2027-01-02',
    ];

    public function testTheMessageNamesKindPeriodDatesAndCalendar(): void
    {
        $refusal = new CalendarBlackoutRefusal(slug: 'municipality-office', kind: 'hearing', period: self::PERIOD);

        $this->assertSame(
            "A hearing cannot be booked in 'Christmas closure' (2026-12-24 to 2027-01-02) on working calendar 'municipality-office'.",
            $refusal->getMessage()
        );
    }

    public function testItKeepsTheSlugKindAndPeriod(): void
    {
        $refusal = new CalendarBlackoutRefusal(slug: 'court', kind: 'deadline', period: self::PERIOD);

        $this->assertSame('court', $refusal->slug);
        $this->assertSame('deadline', $refusal->kind);
        $this->assertSame(self::PERIOD, $refusal->period);
    }

    public function testItIsARuntimeExceptionThatCanBeCaughtAsSuch(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("on working calendar 'court'");

        throw new CalendarBlackoutRefusal(slug: 'court', kind: 'deadline', period: self::PERIOD);
    }
}

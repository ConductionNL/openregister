<?php

/**
 * The lapse window ends the given number of days after the moment it opens.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Rbac\LapseWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * LapseWindow turns a moment and a number of days into the last timestamp inside the window.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
#[CoversClass(LapseWindow::class)]
class LapseWindowTest extends TestCase
{
    /**
     * The horizon is the opening moment plus whole days of 86400 seconds.
     *
     * @return void
     */
    public function testHorizonIsTheMomentPlusTheDays(): void
    {
        $now    = new DateTimeImmutable('2026-12-29T12:00:00+00:00');
        $window = new LapseWindow(now: $now, days: 30);

        $this->assertSame(expected: ($now->getTimestamp() + (30 * 86400)), actual: $window->horizon());
        $this->assertSame(expected: (new DateTimeImmutable('2027-01-28T12:00:00+00:00'))->getTimestamp(), actual: $window->horizon());
    }//end testHorizonIsTheMomentPlusTheDays()

    /**
     * With no days the window closes at the moment it opens.
     *
     * @return void
     */
    public function testZeroDaysLooksNoFurtherThanNow(): void
    {
        $now = new DateTimeImmutable('2026-12-29T12:00:00+00:00');

        $this->assertSame(expected: $now->getTimestamp(), actual: (new LapseWindow(now: $now, days: 0))->horizon());
    }//end testZeroDaysLooksNoFurtherThanNow()

    /**
     * The window keeps the values it was built with.
     *
     * @return void
     */
    public function testTheWindowExposesItsOpeningMomentAndLength(): void
    {
        $now    = new DateTimeImmutable('2026-12-29T12:00:00+00:00');
        $window = new LapseWindow(now: $now, days: 7);

        $this->assertSame(expected: $now, actual: $window->now);
        $this->assertSame(expected: 7, actual: $window->days);
    }//end testTheWindowExposesItsOpeningMomentAndLength()
}//end class

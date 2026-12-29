<?php

/**
 * Unit test for CeilingBreach: the wait it names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Exception;

use OCA\OpenRegister\Middleware\Exception\CeilingBreach;
use OCA\OpenRegister\Middleware\Exception\CeilingClock;
use OCA\OpenRegister\Middleware\Exception\CeilingRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Exception\CeilingBreach::class)]
#[CoversClass(\OCA\OpenRegister\Middleware\Exception\CeilingClock::class)]
#[CoversClass(\OCA\OpenRegister\Middleware\Exception\CeilingRate::class)]
class CeilingBreachTest extends TestCase {

	public function testRetryAfterIsTheSecondsUntilTheWindowRolls(): void {
		$this->assertSame(10, (new CeilingBreach(new CeilingRate(5, 30), new CeilingClock(1000, 990)))->retryAfter());
	}

	public function testRetryAfterIsNeverLessThanOneSecond(): void {
		$this->assertSame(1, (new CeilingBreach(new CeilingRate(5, 30), new CeilingClock(1000, 1000)))->retryAfter());
		$this->assertSame(1, (new CeilingBreach(new CeilingRate(5, 30), new CeilingClock(1000, 2000)))->retryAfter());
	}

	public function testTheBreachCarriesTheRateAndTheClock(): void {
		$breach = new CeilingBreach(new CeilingRate(limit: 7, windowSeconds: 45), new CeilingClock(resetAt: 2000, now: 1960));

		$this->assertSame(7, $breach->limit);
		$this->assertSame(45, $breach->windowSeconds);
		$this->assertSame(2000, $breach->resetAt);
		$this->assertSame(1960, $breach->now);
		$this->assertSame(40, $breach->retryAfter());
	}
}//end class

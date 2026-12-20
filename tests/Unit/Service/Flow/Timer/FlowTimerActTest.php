<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A timer act carries the acting identity and its clock; without a clock it reads the real one.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
#[CoversClass(FlowTimerAct::class)]
#[UsesClass(FlowTimerValues::class)]
class FlowTimerActTest extends TestCase {

	public function testAnActWithoutAClockReadsTheRealClock(): void {
		$before = new DateTimeImmutable();
		$act    = new FlowTimerAct(actor: 'alice');
		$after  = new DateTimeImmutable();

		$this->assertSame('alice', $act->actor);
		$this->assertGreaterThanOrEqual($before, $act->now);
		$this->assertLessThanOrEqual($after, $act->now);
		$this->assertNull($act->when);
	}//end testAnActWithoutAClockReadsTheRealClock()

	public function testAGivenClockIsKeptAsGiven(): void {
		$now = new DateTimeImmutable('2026-03-01 09:00:00');
		$this->assertSame($now, (new FlowTimerAct(actor: null, now: $now))->now);
	}//end testAGivenClockIsKeptAsGiven()

	public function testOfTakesAMutableClockAsTheSameInstant(): void {
		$act = FlowTimerAct::of(actor: 'bob', now: new DateTime('2026-03-01 09:00:00'));
		$this->assertSame('2026-03-01 09:00:00', $act->now->format('Y-m-d H:i:s'));
	}//end testOfTakesAMutableClockAsTheSameInstant()
}//end class

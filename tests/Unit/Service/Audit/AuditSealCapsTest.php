<?php

/**
 * A seal pass stops at its row cap first, then at its deadline.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-the-scheduled-seal-job-shall-be-hard-bounded-per-invocation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditSealCaps;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

final class AuditSealCapsTest extends TestCase {

	private function clockAt(int $now): ITimeFactory {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($now);
		return $time;
	}

	public function testRowCapStopsOnceTheRowsAreSealed(): void {
		$caps = new AuditSealCaps(maxRows: 10, deadline: null);

		$this->assertSame('row-cap', $caps->reached(sealed: 10, time: $this->clockAt(now: 0)));
		$this->assertNull($caps->reached(sealed: 9, time: $this->clockAt(now: 0)));
	}

	public function testTimeCapStopsAtTheDeadline(): void {
		$caps = new AuditSealCaps(maxRows: 10, deadline: 100);

		$this->assertSame('time-cap', $caps->reached(sealed: 0, time: $this->clockAt(now: 100)));
		$this->assertNull($caps->reached(sealed: 0, time: $this->clockAt(now: 99)));
	}

	public function testRowCapWinsOverTheTimeCap(): void {
		$caps = new AuditSealCaps(maxRows: 1, deadline: 100);

		$this->assertSame('row-cap', $caps->reached(sealed: 1, time: $this->clockAt(now: 200)));
	}

	public function testWithoutADeadlineTheClockIsNotRead(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->expects($this->never())->method('getTime');

		$this->assertNull((new AuditSealCaps(maxRows: 5, deadline: null))->reached(sealed: 0, time: $time));
	}
}

<?php

/**
 * Tests for ExpiredSweepRun: the moment and mode of one run of the expired-object sweep.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Retention\ExpiredSweepRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A run keeps the moment it was given and changes data unless it is a dry run.
 */
#[CoversClass(ExpiredSweepRun::class)]
final class ExpiredSweepRunTest extends TestCase {

	/**
	 * A run carries its moment as given and is not a dry run unless asked.
	 *
	 * @return void
	 */
	public function testARunKeepsItsMomentAndChangesDataByDefault(): void {
		$now = new DateTimeImmutable('2026-12-28T20:00:00+00:00');
		$run = new ExpiredSweepRun(now: $now);

		$this->assertSame(expected: $now, actual: $run->now);
		$this->assertFalse(condition: $run->dryRun);
	}//end testARunKeepsItsMomentAndChangesDataByDefault()

	/**
	 * A dry run says so.
	 *
	 * @return void
	 */
	public function testADryRunSaysSo(): void {
		$run = new ExpiredSweepRun(now: new DateTimeImmutable('2026-12-28T20:00:00+00:00'), dryRun: true);

		$this->assertTrue(condition: $run->dryRun);
	}//end testADryRunSaysSo()
}//end class

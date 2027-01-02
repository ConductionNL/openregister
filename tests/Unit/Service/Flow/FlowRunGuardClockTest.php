<?php

/**
 * The flow run guard's clock reads monotonic seconds and measures a run's age from its start.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowRunGuardClock;
use PHPUnit\Framework\TestCase;

class FlowRunGuardClockTest extends TestCase {

	public function testTheClockReadsSecondsOfTheMonotonicTimer(): void {
		$before = (hrtime(true) / 1.0e9);
		$now    = FlowRunGuardClock::now();
		$after  = (hrtime(true) / 1.0e9);

		$this->assertGreaterThanOrEqual($before, $now);
		$this->assertLessThanOrEqual($after, $now);
	}

	public function testARunIsAsOldAsTheTimeSinceItStarted(): void {
		$clock = new FlowRunGuardClock('run-1', (FlowRunGuardClock::now() - 5.0), 60);

		$this->assertGreaterThanOrEqual(5.0, $clock->elapsed());
		$this->assertLessThan(6.0, $clock->elapsed());
	}

	public function testARunThatJustStartedHasNotYetAged(): void {
		$clock = new FlowRunGuardClock('run-2', FlowRunGuardClock::now(), 60);

		$this->assertGreaterThanOrEqual(0.0, $clock->elapsed());
		$this->assertLessThan(1.0, $clock->elapsed());
	}

	public function testTheBeatIntervalDefaultsToThirtySecondsAndCanBeSet(): void {
		$default = new FlowRunGuardClock('run-3', 0.0, 120);
		$custom  = new FlowRunGuardClock('run-4', 0.0, 120, 10);

		$this->assertSame(30, $default->minInterval);
		$this->assertSame(10, $custom->minInterval);
		$this->assertSame('run-3', $default->runUuid);
		$this->assertSame(120, $default->budget);
	}
}

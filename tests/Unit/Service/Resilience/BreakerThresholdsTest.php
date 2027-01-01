<?php

/**
 * The breaker thresholds read their trip counts, backoff and window from three small groups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Resilience\BreakerBackoff;
use OCA\OpenRegister\Service\Resilience\BreakerThresholds;
use OCA\OpenRegister\Service\Resilience\BreakerTrip;
use OCA\OpenRegister\Service\Resilience\BreakerWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Resilience\BreakerThresholds::class)]
#[CoversClass(\OCA\OpenRegister\Service\Resilience\BreakerTrip::class)]
#[CoversClass(\OCA\OpenRegister\Service\Resilience\BreakerBackoff::class)]
#[CoversClass(\OCA\OpenRegister\Service\Resilience\BreakerWindow::class)]
final class BreakerThresholdsTest extends TestCase {

	public function testTheDefaultsAreTheDesignValues(): void {
		$thresholds = new BreakerThresholds();

		$this->assertSame(
			[10, 5, 50, 30, 300, 60, 10],
			[$thresholds->minCalls, $thresholds->minFailures, $thresholds->failurePercent, $thresholds->coolDown, $thresholds->maxCoolDown, $thresholds->window, $thresholds->bucket]
		);
	}//end testTheDefaultsAreTheDesignValues()

	public function testEachGroupLandsOnItsOwnFields(): void {
		$thresholds = new BreakerThresholds(
			trip: new BreakerTrip(minCalls: 1, minFailures: 2, failurePercent: 3),
			backoff: new BreakerBackoff(coolDown: 4, maxCoolDown: 5),
			counts: new BreakerWindow(window: 6, bucket: 7),
		);

		$this->assertSame(
			[1, 2, 3, 4, 5, 6, 7],
			[$thresholds->minCalls, $thresholds->minFailures, $thresholds->failurePercent, $thresholds->coolDown, $thresholds->maxCoolDown, $thresholds->window, $thresholds->bucket]
		);
	}//end testEachGroupLandsOnItsOwnFields()

	public function testAGroupLeftOutKeepsItsDefaults(): void {
		$thresholds = new BreakerThresholds(backoff: new BreakerBackoff(coolDown: 90));

		$this->assertSame(10, $thresholds->minCalls);
		$this->assertSame(90, $thresholds->coolDown);
		$this->assertSame(300, $thresholds->maxCoolDown);
		$this->assertSame(60, $thresholds->window);
	}//end testAGroupLeftOutKeepsItsDefaults()
}//end class

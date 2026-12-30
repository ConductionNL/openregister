<?php

/**
 * FacetRun carries the facet query and answers the milliseconds since the request started.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\FacetRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FacetRun::class)]
final class FacetRunTest extends TestCase {

	public function testItKeepsTheQueryItWasGiven(): void {
		$query = ['_search' => 'zaak', '@self' => ['register' => 7]];

		$run = new FacetRun(query: $query, startTime: microtime(true));

		$this->assertSame(expected: $query, actual: $run->query);
	}

	public function testItCountsMillisecondsFromTheStartTimeRoundedToTwoDecimals(): void {
		$run = new FacetRun(query: [], startTime: microtime(true) - 2.5);

		$elapsed = $run->elapsedMs();

		$this->assertGreaterThanOrEqual(expected: 2500.0, actual: $elapsed);
		$this->assertLessThan(expected: 2600.0, actual: $elapsed);
		$this->assertSame(expected: round($elapsed, 2), actual: $elapsed);
	}

	public function testARunThatStartedNowHasElapsedAlmostNothing(): void {
		$run = new FacetRun(query: [], startTime: microtime(true));

		$this->assertGreaterThanOrEqual(expected: 0.0, actual: $run->elapsedMs());
		$this->assertLessThan(expected: 500.0, actual: $run->elapsedMs());
	}
}

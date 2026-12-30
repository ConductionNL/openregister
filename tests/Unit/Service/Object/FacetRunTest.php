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

		$this->assertSame($query, $run->query);
	}

	public function testItCountsMillisecondsFromTheStartTimeRoundedToTwoDecimals(): void {
		$run = new FacetRun(query: [], startTime: microtime(true) - 2.5);

		$elapsed = $run->elapsedMs();

		$this->assertGreaterThanOrEqual(2500.0, $elapsed);
		$this->assertLessThan(2600.0, $elapsed);
		$this->assertSame(round($elapsed, 2), $elapsed);
	}

	public function testARunThatStartedNowHasElapsedAlmostNothing(): void {
		$run = new FacetRun(query: [], startTime: microtime(true));

		$this->assertGreaterThanOrEqual(0.0, $run->elapsedMs());
		$this->assertLessThan(500.0, $run->elapsedMs());
	}
}

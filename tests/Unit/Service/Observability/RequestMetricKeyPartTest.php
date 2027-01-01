<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Service\Observability\RequestMetricKeyPart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the two key parts: the duration bucket's bounds and the cleaned label.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Observability\RequestMetricKeyPart::class)]
final class RequestMetricKeyPartTest extends TestCase {

	public function testADurationFallsInTheFirstBucketItDoesNotExceed(): void {
		$part = new RequestMetricKeyPart();

		$this->assertSame('10', $part->bucket(durationMs: -5));
		$this->assertSame('10', $part->bucket(durationMs: 10));
		$this->assertSame('50', $part->bucket(durationMs: 11));
		$this->assertSame('250', $part->bucket(durationMs: 101));
		$this->assertSame('10000', $part->bucket(durationMs: 10000));
		$this->assertSame('inf', $part->bucket(durationMs: 10001));
	}

	public function testALabelLosesSeparatorsAndWhitespaceAndIsCappedAt64(): void {
		$part = new RequestMetricKeyPart();

		$this->assertSame('GET_/api/objects_x', $part->clean(value: "GET|/api/objects \tx"));
		$this->assertSame('unknown', $part->clean(value: ''));
		$this->assertSame(str_repeat('a', 64), $part->clean(value: str_repeat('a', 100)));
		$this->assertSame('_', $part->clean(value: ' | '));
	}
}

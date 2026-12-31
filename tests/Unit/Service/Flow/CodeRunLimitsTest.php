<?php

/**
 * Unit tests for CodeRunLimits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\CodeRunLimits::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\CodeRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CodeRunLimitsTest extends TestCase {

	/**
	 * The limits read as the runner expects them, with the egress hosts as a plain list.
	 *
	 * @return void
	 */
	public function testToArrayListsTheLimitsWithEgressReindexed(): void {
		$limits = new CodeRunLimits(timeoutMs: 2500, memoryMb: 48, egress: ['a' => 'api.example.org', 'b' => 'files.example.org']);

		self::assertSame(
			expected: ['timeoutMs' => 2500, 'memoryMb' => 48, 'egress' => ['api.example.org', 'files.example.org']],
			actual: $limits->toArray()
		);
	}//end testToArrayListsTheLimitsWithEgressReindexed()

	/**
	 * Without egress hosts the code may reach no host.
	 *
	 * @return void
	 */
	public function testEgressDefaultsToNone(): void {
		$limits = new CodeRunLimits(timeoutMs: 1000, memoryMb: 32);

		self::assertSame(expected: [], actual: $limits->toArray()['egress']);
	}//end testEgressDefaultsToNone()

	/**
	 * A run's request carries its limits under `limits`, next to the source, mode and items.
	 *
	 * @return void
	 */
	public function testRunRequestCarriesTheLimits(): void {
		$limits = new CodeRunLimits(timeoutMs: 1000, memoryMb: 32, egress: ['api.example.org']);
		$run    = new CodeRun(source: 'return items;', mode: 'allItems', items: [['json' => ['a' => 1]]], limits: $limits);

		self::assertSame(
			expected: [
				'source' => 'return items;',
				'mode'   => 'allItems',
				'items'  => [['json' => ['a' => 1]]],
				'limits' => ['timeoutMs' => 1000, 'memoryMb' => 32, 'egress' => ['api.example.org']],
			],
			actual: $run->toRequest()
		);
	}//end testRunRequestCarriesTheLimits()
}//end class

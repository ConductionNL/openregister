<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowStreamAdvance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * FlowStreamAdvance::firings called directly: `all` is no limit, a number is that many
 * firings, never below zero.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowStreamAdvanceFiringsDirectTest extends TestCase {

	/**
	 * @return array<string, array{int|string, int|null}>
	 */
	public static function budgets(): array {
		return [
			'all'            => ['all', null],
			'a number'       => [3, 3],
			'a numeric text' => ['2', 2],
			'zero'           => [0, 0],
			'below zero'     => [-4, 0],
			'other text'     => ['ALL', 0],
		];
	}//end budgets()

	#[DataProvider('budgets')]
	public function testFiringsReadsTheBudget(int|string $budget, ?int $expected): void {
		$advance = new FlowStreamAdvance('stream-1', $budget);
		$this->assertSame($expected, $advance->firings());
		$this->assertSame('stream-1', $advance->streamId);
	}//end testFiringsReadsTheBudget()
}//end class

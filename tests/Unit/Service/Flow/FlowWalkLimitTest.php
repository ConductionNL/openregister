<?php

/**
 * Unit tests for FlowWalkLimit: a flow can lower the engine's walk ceiling but never raise it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowWalkLimit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWalkLimit::class)]
final class FlowWalkLimitTest extends TestCase {

	/**
	 * A declared limit below the ceiling is the run's bound, and its error names it.
	 *
	 * @return void
	 */
	public function testADeclaredLimitBelowTheCeilingBoundsTheWalk(): void {
		$limit = new FlowWalkLimit(flow: ['limits' => ['maxNodes' => 10]], engineCeiling: 1000);

		$this->assertTrue($limit->declared);
		$this->assertSame(10, $limit->ceiling);
		$this->assertFalse($limit->exceededBy(executions: 10));
		$this->assertTrue($limit->exceededBy(executions: 11));
		$this->assertSame('Flow stopped at its limit of 10 node executions (limits.maxNodes).', $limit->error());
	}//end testADeclaredLimitBelowTheCeilingBoundsTheWalk()

	/**
	 * A numeric string is read as its number.
	 *
	 * @return void
	 */
	public function testANumericStringLimitIsRead(): void {
		$limit = new FlowWalkLimit(flow: ['limits' => ['maxNodes' => '25']], engineCeiling: 1000);

		$this->assertTrue($limit->declared);
		$this->assertSame(25, $limit->ceiling);
	}//end testANumericStringLimitIsRead()

	/**
	 * Flows whose limit is absent, unusable or not lower than the ceiling keep the engine's ceiling.
	 *
	 * @return array<string, array{0: array}>
	 */
	public static function flowsThatKeepTheCeiling(): array {
		return [
			'no limits'         => [[]],
			'no maxNodes'       => [['limits' => ['streams' => 2]]],
			'limits not a map'  => [['limits' => 'tight']],
			'zero'              => [['limits' => ['maxNodes' => 0]]],
			'negative'          => [['limits' => ['maxNodes' => -5]]],
			'not a number'      => [['limits' => ['maxNodes' => 'ten']]],
			'equal to ceiling'  => [['limits' => ['maxNodes' => 1000]]],
			'above the ceiling' => [['limits' => ['maxNodes' => 5000]]],
		];
	}//end flowsThatKeepTheCeiling()

	/**
	 * The engine's ceiling stays the bound, and the error keeps the unbounded-loop wording.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return void
	 */
	#[DataProvider('flowsThatKeepTheCeiling')]
	public function testTheEngineCeilingStaysWhenNoLowerLimitIsDeclared(array $flow): void {
		$limit = new FlowWalkLimit(flow: $flow, engineCeiling: 1000);

		$this->assertFalse($limit->declared);
		$this->assertSame(1000, $limit->ceiling);
		$this->assertFalse($limit->exceededBy(executions: 1000));
		$this->assertTrue($limit->exceededBy(executions: 1001));
		$this->assertSame('Flow did not settle within 1000 transitions; it may contain an unbounded loop.', $limit->error());
	}//end testTheEngineCeilingStaysWhenNoLowerLimitIsDeclared()
}//end class

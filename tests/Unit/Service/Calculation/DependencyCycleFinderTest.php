<?php

/**
 * The first cycle in a calculation dependency graph.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\DependencyCycleFinder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Calculation\DependencyCycleFinder
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class DependencyCycleFinderTest extends TestCase {

	public function testAnEmptyGraphHasNoCycle(): void {
		$this->assertNull((new DependencyCycleFinder())->find(deps: []));
	}//end testAnEmptyGraphHasNoCycle()

	public function testAChainWithoutABackEdgeHasNoCycle(): void {
		$deps = ['total' => ['net', 'vat'], 'vat' => ['net'], 'net' => []];

		$this->assertNull((new DependencyCycleFinder())->find(deps: $deps));
	}//end testAChainWithoutABackEdgeHasNoCycle()

	public function testASelfReferenceIsACycleOfOne(): void {
		$this->assertSame(['a', 'a'], (new DependencyCycleFinder())->find(deps: ['a' => ['a']]));
	}//end testASelfReferenceIsACycleOfOne()

	public function testATwoNodeCycleIsReturnedAsTheClosingPath(): void {
		$this->assertSame(['a', 'b', 'a'], (new DependencyCycleFinder())->find(deps: ['a' => ['b'], 'b' => ['a']]));
	}//end testATwoNodeCycleIsReturnedAsTheClosingPath()

	public function testTheCycleStartsAtTheRevisitedNodeNotAtTheRoot(): void {
		$deps = ['root' => ['x'], 'x' => ['y'], 'y' => ['z'], 'z' => ['x']];

		$this->assertSame(['x', 'y', 'z', 'x'], (new DependencyCycleFinder())->find(deps: $deps));
	}//end testTheCycleStartsAtTheRevisitedNodeNotAtTheRoot()

	public function testEdgesToNamesOutsideTheGraphAreIgnored(): void {
		$deps = ['a' => ['b', 'external'], 'b' => ['external']];

		$this->assertNull((new DependencyCycleFinder())->find(deps: $deps));
	}//end testEdgesToNamesOutsideTheGraphAreIgnored()

	public function testADiamondIsNotACycle(): void {
		$deps = ['top' => ['left', 'right'], 'left' => ['bottom'], 'right' => ['bottom'], 'bottom' => []];

		$this->assertNull((new DependencyCycleFinder())->find(deps: $deps));
	}//end testADiamondIsNotACycle()

	public function testTheFirstCycleInGraphOrderIsReturned(): void {
		$deps = ['p' => ['q'], 'q' => ['p'], 'r' => ['s'], 's' => ['r']];

		$this->assertSame(['p', 'q', 'p'], (new DependencyCycleFinder())->find(deps: $deps));
	}//end testTheFirstCycleInGraphOrderIsReturned()

	public function testACycleReachedFromALaterRootIsFound(): void {
		$deps = ['clean' => [], 'r' => ['s'], 's' => ['r']];

		$this->assertSame(['r', 's', 'r'], (new DependencyCycleFinder())->find(deps: $deps));
	}//end testACycleReachedFromALaterRootIsFound()

	public function testAFinderCanBeReusedWithoutCarryingState(): void {
		$finder = new DependencyCycleFinder();

		$this->assertSame(['a', 'a'], $finder->find(deps: ['a' => ['a']]));
		$this->assertNull($finder->find(deps: ['a' => []]));
	}//end testAFinderCanBeReusedWithoutCarryingState()
	public function testAFinishedSiblingIsNotPartOfTheCyclePath(): void {
		$deps = ['a' => ['b', 'c'], 'b' => [], 'c' => ['a']];

		$this->assertSame(['a', 'c', 'a'], (new DependencyCycleFinder())->find(deps: $deps));
	}//end testAFinishedSiblingIsNotPartOfTheCyclePath()

	public function testANodeFinishedInAnEarlierSearchIsSearchedAgain(): void {
		$finder = new DependencyCycleFinder();

		$this->assertNull($finder->find(deps: ['x' => []]));
		$this->assertSame(['x', 'x'], $finder->find(deps: ['x' => ['x']]));
	}//end testANodeFinishedInAnEarlierSearchIsSearchedAgain()
}//end class

<?php

/**
 * Unit tests for the dependency cycle finder.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\DependencyCycleFinder;
use PHPUnit\Framework\TestCase;

/**
 * DependencyCycleFinderTest.
 */
class DependencyCycleFinderTest extends TestCase {


	/**
	 * An empty graph has no cycle.
	 *
	 * @return void
	 */
	public function testEmptyGraphHasNoCycle(): void {
		self::assertNull((new DependencyCycleFinder())->find([]));
	}//end testEmptyGraphHasNoCycle()


	/**
	 * A chain without a back edge has no cycle.
	 *
	 * @return void
	 */
	public function testAcyclicGraphHasNoCycle(): void {
		$deps = [
			'a' => ['b', 'c'],
			'b' => ['c'],
			'c' => [],
		];
		self::assertNull((new DependencyCycleFinder())->find($deps));
	}//end testAcyclicGraphHasNoCycle()


	/**
	 * A node depending on itself is a cycle of one node.
	 *
	 * @return void
	 */
	public function testSelfDependencyIsACycle(): void {
		self::assertSame(['a', 'a'], (new DependencyCycleFinder())->find(['a' => ['a']]));
	}//end testSelfDependencyIsACycle()


	/**
	 * The cycle is returned as the path that closes it, its first node repeated.
	 *
	 * @return void
	 */
	public function testCycleIsReturnedAsClosedPath(): void {
		$deps = [
			'a' => ['b'],
			'b' => ['c'],
			'c' => ['a'],
		];
		self::assertSame(['a', 'b', 'c', 'a'], (new DependencyCycleFinder())->find($deps));
	}//end testCycleIsReturnedAsClosedPath()


	/**
	 * Nodes leading into a cycle are not part of the returned path.
	 *
	 * @return void
	 */
	public function testPathExcludesNodesBeforeTheCycle(): void {
		$deps = [
			'start' => ['x'],
			'x'     => ['y'],
			'y'     => ['x'],
		];
		self::assertSame(['x', 'y', 'x'], (new DependencyCycleFinder())->find($deps));
	}//end testPathExcludesNodesBeforeTheCycle()


	/**
	 * Edges to names that are not nodes are ignored.
	 *
	 * @return void
	 */
	public function testEdgesToUnknownNodesAreIgnored(): void {
		$deps = [
			'a' => ['ghost'],
			'b' => ['a', 'phantom'],
		];
		self::assertNull((new DependencyCycleFinder())->find($deps));
	}//end testEdgesToUnknownNodesAreIgnored()


	/**
	 * A finished node reached again through a diamond is not a cycle.
	 *
	 * @return void
	 */
	public function testDiamondIsNotACycle(): void {
		$deps = [
			'a' => ['b', 'c'],
			'b' => ['d'],
			'c' => ['d'],
			'd' => [],
		];
		self::assertNull((new DependencyCycleFinder())->find($deps));
	}//end testDiamondIsNotACycle()


	/**
	 * The first cycle in graph order wins when there are several.
	 *
	 * @return void
	 */
	public function testFirstCycleInGraphOrderIsReturned(): void {
		$deps = [
			'p' => ['q'],
			'q' => ['p'],
			'r' => ['s'],
			's' => ['r'],
		];
		self::assertSame(['p', 'q', 'p'], (new DependencyCycleFinder())->find($deps));
	}//end testFirstCycleInGraphOrderIsReturned()


	/**
	 * A finder instance keeps no state between searches.
	 *
	 * @return void
	 */
	public function testFinderCanBeReused(): void {
		$finder = new DependencyCycleFinder();
		self::assertSame(['a', 'a'], $finder->find(['a' => ['a']]));
		self::assertNull($finder->find(['a' => []]));
	}//end testFinderCanBeReused()
}//end class

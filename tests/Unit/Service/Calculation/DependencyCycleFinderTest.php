<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\DependencyCycleFinder;
use PHPUnit\Framework\TestCase;

/**
 * The cycle finder on its own: no cycle in an acyclic graph, the cycle as a closed path
 * when there is one, and dependencies on names outside the graph ignored.
 *
 * @covers \OCA\OpenRegister\Service\Calculation\DependencyCycleFinder
 */
final class DependencyCycleFinderTest extends TestCase {

	public function testAnEmptyGraphHasNoCycle(): void {
		$this->assertNull((new DependencyCycleFinder())->find([]));
	}

	public function testAnAcyclicGraphHasNoCycle(): void {
		$deps = ['total' => ['net', 'vat'], 'vat' => ['net'], 'net' => []];

		$this->assertNull((new DependencyCycleFinder())->find($deps));
	}

	public function testADependencyOutsideTheGraphIsIgnored(): void {
		$this->assertNull((new DependencyCycleFinder())->find(['a' => ['price', 'b'], 'b' => ['price']]));
	}

	public function testASelfReferenceIsACycleOfOne(): void {
		$this->assertSame(['a', 'a'], (new DependencyCycleFinder())->find(['a' => ['a']]));
	}

	public function testTheCycleIsReturnedAsAClosedPathWithoutTheLeadIn(): void {
		$deps = ['start' => ['a'], 'a' => ['b'], 'b' => ['c'], 'c' => ['a']];

		$this->assertSame(['a', 'b', 'c', 'a'], (new DependencyCycleFinder())->find($deps));
	}

	public function testAFinderCanBeReusedWithoutCarryingState(): void {
		$finder = new DependencyCycleFinder();

		$this->assertSame(['a', 'b', 'a'], $finder->find(['a' => ['b'], 'b' => ['a']]));
		$this->assertNull($finder->find(['a' => ['b'], 'b' => []]));
	}

	public function testASharedDependencyIsNotACycle(): void {
		$deps = ['a' => ['c'], 'b' => ['c'], 'c' => ['d'], 'd' => []];

		$this->assertNull((new DependencyCycleFinder())->find($deps));
	}
}

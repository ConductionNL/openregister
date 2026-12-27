<?php

/**
 * The validation state one schema's calculation check builds up.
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

use OCA\OpenRegister\Service\Calculation\CalculationWalk;
use OCA\OpenRegister\Service\Calculation\DependencyCycleFinder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Calculation\CalculationWalk
 *
 * @uses \OCA\OpenRegister\Service\Calculation\DependencyCycleFinder
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class CalculationWalkTest extends TestCase {

	private function walk(): CalculationWalk {
		return new CalculationWalk(propKeys: ['net', 'vat'], referenceKeys: ['owner'], aggregateRefKeys: ['lines']);
	}//end walk()

	public function testANewWalkHoldsTheDeclaredNamesAndNothingElse(): void {
		$walk = $this->walk();

		$this->assertSame(['net', 'vat'], $walk->propKeys);
		$this->assertSame(['owner'], $walk->referenceKeys);
		$this->assertSame(['lines'], $walk->aggregateRefKeys);
		$this->assertSame([], $walk->errors);
		$this->assertSame([], $walk->deps);
		$this->assertSame('', $walk->name);
	}//end testANewWalkHoldsTheDeclaredNamesAndNothingElse()

	public function testErrorsAreKeptInTheOrderTheyWereFound(): void {
		$walk = $this->walk();
		$walk->fail(code: 'unknown_prop', message: 'total reads gross, which is not declared.');
		$walk->fail(code: 'cycle', message: 'a -> b -> a');

		$this->assertSame(
			[
				['code' => 'unknown_prop', 'message' => 'total reads gross, which is not declared.'],
				['code' => 'cycle', 'message' => 'a -> b -> a'],
			],
			$walk->errors
		);
	}//end testErrorsAreKeptInTheOrderTheyWereFound()

	public function testADependencyIsRecordedUnderTheCalculationBeingChecked(): void {
		$walk = $this->walk();
		$walk->name = 'total';
		$walk->dependOn(dependency: 'net');
		$walk->dependOn(dependency: 'tax');
		$walk->name = 'tax';
		$walk->dependOn(dependency: 'vat');

		$this->assertSame(['total' => ['net', 'tax'], 'tax' => ['vat']], $walk->deps);
	}//end testADependencyIsRecordedUnderTheCalculationBeingChecked()

	public function testTheRecordedDependenciesFeedTheCycleSearch(): void {
		$walk = $this->walk();
		$walk->name = 'a';
		$walk->dependOn(dependency: 'b');
		$walk->name = 'b';
		$walk->dependOn(dependency: 'a');

		$this->assertSame(['a', 'b', 'a'], (new DependencyCycleFinder())->find(deps: $walk->deps));
	}//end testTheRecordedDependenciesFeedTheCycleSearch()
}//end class

<?php

/**
 * The quantity and schedule a rate operator resolved before its types are checked.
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

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\RateOperands;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/computed-fields/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\RateOperands::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RateOperandsTest extends TestCase {

	public function testItKeepsTheQuantityAndTheScheduleUntouched(): void {
		$bands    = [['upTo' => 10, 'rate' => 2]];
		$operands = new RateOperands(quantity: 7, bands: $bands);

		$this->assertSame(expected: 7, actual: $operands->quantity);
		$this->assertSame(expected: $bands, actual: $operands->bands);
	}//end testItKeepsTheQuantityAndTheScheduleUntouched()

	public function testBothOperandsHeldMeansNeitherIsNull(): void {
		$operands = new RateOperands(quantity: 7, bands: []);

		$this->assertFalse(condition: $operands->hasNull());
	}//end testBothOperandsHeldMeansNeitherIsNull()

	public function testZeroAndAnEmptyScheduleAreHeldValuesNotNull(): void {
		$operands = new RateOperands(quantity: 0, bands: []);

		$this->assertFalse(condition: $operands->hasNull());
	}//end testZeroAndAnEmptyScheduleAreHeldValuesNotNull()

	public function testANullQuantityMakesTheOperatorYieldNull(): void {
		$operands = new RateOperands(quantity: null, bands: [['upTo' => 10, 'rate' => 2]]);

		$this->assertTrue(condition: $operands->hasNull());
	}//end testANullQuantityMakesTheOperatorYieldNull()

	public function testANullScheduleMakesTheOperatorYieldNull(): void {
		$operands = new RateOperands(quantity: 7, bands: null);

		$this->assertTrue(condition: $operands->hasNull());
	}//end testANullScheduleMakesTheOperatorYieldNull()
}//end class

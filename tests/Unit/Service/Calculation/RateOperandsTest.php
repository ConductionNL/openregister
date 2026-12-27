<?php

/**
 * The operands of graduated and bandRate, and when they make the operator yield null.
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

use OCA\OpenRegister\Service\Calculation\BandPosition;
use OCA\OpenRegister\Service\Calculation\RateOperands;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Calculation\RateOperands
 * @covers \OCA\OpenRegister\Service\Calculation\BandPosition
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RateOperandsTest extends TestCase {

	public function testEitherOperandBeingNullMakesTheOperatorYieldNull(): void {
		$this->assertTrue((new RateOperands(quantity: null, bands: [['rate' => 1]]))->hasNull());
		$this->assertTrue((new RateOperands(quantity: 3, bands: null))->hasNull());
		$this->assertTrue((new RateOperands(quantity: null, bands: null))->hasNull());
	}//end testEitherOperandBeingNullMakesTheOperatorYieldNull()

	public function testFalsyOperandsAreNotNull(): void {
		$this->assertFalse((new RateOperands(quantity: 0, bands: []))->hasNull());
		$this->assertFalse((new RateOperands(quantity: '', bands: false))->hasNull());
	}//end testFalsyOperandsAreNotNull()

	public function testABandPositionKeepsItsNumberAndWhetherItIsLast(): void {
		$position = new BandPosition(number: 3, isLast: true);

		$this->assertSame(3, $position->number);
		$this->assertTrue($position->isLast);
		$this->assertFalse((new BandPosition(number: 1, isLast: false))->isLast);
	}//end testABandPositionKeepsItsNumberAndWhetherItIsLast()
}//end class

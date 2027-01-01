<?php

/**
 * Edges of the exact-decimal multipleOf check: a zero divisor, numbers past
 * 18 digits, exponent forms, and the fallbacks when no exact decimal exists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ExactMultipleOfKeyword;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The edges of isMultipleOf().
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfKeyword::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ExactMultipleOfKeywordEdgesTest extends TestCase {

	/**
	 * A zero divisor only divides zero.
	 *
	 * @return void
	 */
	public function testAZeroDivisorOnlyDividesZero(): void {
		$this->assertTrue(ExactMultipleOfKeyword::isMultipleOf(0, 0));
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(5, 0));
	}//end testAZeroDivisorOnlyDividesZero()

	/**
	 * Numbers past 18 digits, in exponent form, are compared exactly with bcmath.
	 *
	 * @return void
	 */
	public function testNumbersPastEighteenDigitsAreComparedExactly(): void {
		$this->assertTrue(ExactMultipleOfKeyword::isMultipleOf(1.0e25, 5));
		$this->assertTrue(ExactMultipleOfKeyword::isMultipleOf(1.0e25, 0.001));
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(1.0e25, 3));
	}//end testNumbersPastEighteenDigitsAreComparedExactly()

	/**
	 * A non-finite value or divisor is never a multiple, and raises no warning.
	 *
	 * @return void
	 */
	public function testANonFiniteValueIsNeverAMultiple(): void {
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(NAN, 1));
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(INF, 1));
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(-INF, 2));
		$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(10, INF));
	}//end testANonFiniteValueIsNeverAMultiple()

	/**
	 * Without shortest round-trip floats, floats fall back to the approximation.
	 *
	 * @return void
	 */
	public function testAFloatWithoutRoundTripPrecisionFallsBack(): void {
		$previous = ini_get('serialize_precision');
		ini_set('serialize_precision', '17');
		try {
			$this->assertTrue(ExactMultipleOfKeyword::isMultipleOf(10.0, 2.5));
			$this->assertFalse(ExactMultipleOfKeyword::isMultipleOf(10.0, 3.0));
		} finally {
			ini_set('serialize_precision', (string)$previous);
		}
	}//end testAFloatWithoutRoundTripPrecisionFallsBack()
}//end class

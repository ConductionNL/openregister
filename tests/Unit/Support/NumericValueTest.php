<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Support\NumericValue}.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Support\NumericValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Numbers come out as the same int or float that `$value + 0` gives.
 */
class NumericValueTest extends TestCase {

	/**
	 * Numeric inputs and the number `$value + 0` makes of them.
	 *
	 * @return array<string, array{int|float|string, int|float}>
	 */
	public static function values(): array {
		return [
			'int' => [7, 7],
			'float' => [1.5, 1.5],
			'integer string' => ['42', 42],
			'signed integer string' => ['-3', -3],
			'decimal string' => ['2.50', 2.5],
			'whole decimal string' => ['1.0', 1.0],
			'exponent string' => ['1e3', 1000.0],
			'out of range integer string' => ['99999999999999999999', 1.0E20],
		];
	}

	/**
	 * Each input becomes the int or float PHP's own arithmetic would make.
	 *
	 * @param int|float|string $value    The input.
	 * @param int|float        $expected The number.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testOfMatchesPhpArithmetic(int|float|string $value, int|float $expected): void {
		$this->assertSame(expected: $expected, actual: NumericValue::of(value: $value));
		$this->assertSame(expected: $value + 0, actual: NumericValue::of(value: $value));
	}

	/**
	 * Two ints stay an int; any float makes the result a float.
	 *
	 * @return void
	 */
	public function testArithmeticKeepsIntsAndPromotesFloats(): void {
		$this->assertSame(expected: 5, actual: NumericValue::add(left: 2, right: 3));
		$this->assertSame(expected: 5.5, actual: NumericValue::add(left: 2, right: 3.5));
		$this->assertSame(expected: -1, actual: NumericValue::subtract(left: 2, right: 3));
		$this->assertSame(expected: 0.5, actual: NumericValue::subtract(left: 2.5, right: 2));
		$this->assertSame(expected: 6, actual: NumericValue::multiply(left: 2, right: 3));
		$this->assertSame(expected: 3.0, actual: NumericValue::multiply(left: 1.5, right: 2));
	}
}

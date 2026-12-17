<?php

/**
 * NumericValue test.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Support\NumericValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * NumericValue::of(value: ) gives exactly what `$value + 0` gives.
 */
final class NumericValueTest extends TestCase {
	/**
	 * Numeric inputs, each paired with itself for the `+ 0` comparison.
	 *
	 * @return array<string, array{0: int|float|string}>
	 */
	public static function values(): array {
		return [
			'int'              => [3],
			'float'            => [2.5],
			'digits'           => ['12'],
			'padded digits'    => [' 12 '],
			'signed, leading 0' => ['+012'],
			'minus zero'       => ['-0'],
			'decimal'          => ['1.5'],
			'leading dot'      => ['.5'],
			'exponent'         => ['1e3'],
			'int max'          => ['9223372036854775807'],
			'past int max'     => ['9223372036854775808'],
			'int min'          => ['-9223372036854775808'],
			'past int min'     => ['-9223372036854775809'],
		];
	}//end values()

	/**
	 * The result matches `+ 0` in type and value.
	 *
	 * @param int|float|string $value The input.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testMatchesPlusZero(int|float|string $value): void {
		$this->assertSame(expected: ($value + 0), actual: NumericValue::of(value: $value));
	}//end testMatchesPlusZero()
}//end class

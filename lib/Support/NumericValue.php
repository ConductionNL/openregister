<?php

/**
 * NumericValue — turn a numeric value into an int or a float, the way `$value + 0` does.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

/**
 * Normalises a numeric value without mixing number types in one operation.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
final class NumericValue {
	/**
	 * The int or float a numeric value stands for: an integer string within range
	 * becomes an int, every other numeric string a float.
	 *
	 * @param int|float|string $value An int, a float or a numeric string.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function of(int|float|string $value): int|float {
		if (is_string($value) === false) {
			return $value;
		}

		if (self::isInRangeInteger(value: $value) === true) {
			return (int) $value;
		}

		return (float) $value;
	}//end of()

	/**
	 * Whether a numeric string is an integer that fits an int.
	 *
	 * @param string $value A numeric string.
	 *
	 * @return bool True for an in-range integer string.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function isInRangeInteger(string $value): bool {
		$float = (float) $value;
		return preg_match('/^\s*[+-]?\d+\s*$/', $value) === 1
			&& $float >= (float) PHP_INT_MIN
			&& $float < (float) PHP_INT_MAX;
	}//end isInRangeInteger()

	/**
	 * The sum of two numbers: an int when both are ints, otherwise a float.
	 *
	 * @param int|float $left  The first number.
	 * @param int|float $right The second number.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function add(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left + $right);
		}

		return ((float) $left + (float) $right);
	}

	/**
	 * The difference of two numbers: an int when both are ints, otherwise a float.
	 *
	 * @param int|float $left  The number to subtract from.
	 * @param int|float $right The number to subtract.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function subtract(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left - $right);
		}

		return ((float) $left - (float) $right);
	}

	/**
	 * The product of two numbers: an int when both are ints, otherwise a float.
	 *
	 * @param int|float $left  The first number.
	 * @param int|float $right The second number.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function multiply(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left * $right);
		}

		return ((float) $left * (float) $right);
	}
}

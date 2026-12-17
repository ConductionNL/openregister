<?php

/**
 * NumericValue — a numeric value as the int or float PHP's `+ 0` would make of it.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

/**
 * Turns an int, a float or a numeric string into an int or a float, with the
 * result `$value + 0` gives, without the implicit numeric-string arithmetic that
 * strict operand checking refuses.
 *
 * A string of digits (optionally signed, surrounding whitespace allowed) that
 * fits an int becomes an int; every other numeric string ("1.5", "1e3", an
 * integer beyond PHP_INT_MAX) becomes a float.
 */
final class NumericValue {
	/**
	 * The value as an int or a float.
	 *
	 * @param int|float|numeric-string $value The value.
	 *
	 * @return int|float
	 */
	public static function of(int|float|string $value): int|float {
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		$trimmed = trim($value, " \t\n\r\v\f");
		if (preg_match('/^[+-]?\d+$/', $trimmed) === 1 && self::fitsInt(digits: $trimmed) === true) {
			return (int) $trimmed;
		}

		return (float) $trimmed;
	}//end of()

	/**
	 * The sum of two numbers: an int when both are ints, as `+` gives, a float otherwise.
	 *
	 * @param int|float $left  The first number.
	 * @param int|float $right The second number.
	 *
	 * @return int|float
	 */
	public static function add(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left + $right);
		}

		return ((float) $left + (float) $right);
	}//end add()

	/**
	 * The difference of two numbers: an int when both are ints, as `-` gives, a float otherwise.
	 *
	 * @param int|float $left  The number subtracted from.
	 * @param int|float $right The number subtracted.
	 *
	 * @return int|float
	 */
	public static function subtract(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left - $right);
		}

		return ((float) $left - (float) $right);
	}//end subtract()

	/**
	 * The product of two numbers: an int when both are ints, as `*` gives, a float otherwise.
	 *
	 * @param int|float $left  The first factor.
	 * @param int|float $right The second factor.
	 *
	 * @return int|float
	 */
	public static function multiply(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left * $right);
		}

		return ((float) $left * (float) $right);
	}//end multiply()

	/**
	 * Whether a signed string of digits lies within the int range.
	 *
	 * @param string $digits The digits, optionally led by a sign.
	 *
	 * @return bool
	 */
	private static function fitsInt(string $digits): bool {
		$limit = (string) PHP_INT_MAX;
		if (str_starts_with($digits, '-') === true) {
			$limit = substr((string) PHP_INT_MIN, 1);
		}

		$body = ltrim(ltrim($digits, '+-'), '0');
		if (strlen($body) !== strlen($limit)) {
			return strlen($body) < strlen($limit);
		}

		return strcmp($body, $limit) <= 0;
	}//end fitsInt()
}//end class

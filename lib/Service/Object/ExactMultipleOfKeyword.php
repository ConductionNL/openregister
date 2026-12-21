<?php

/**
 * A multipleOf check that compares decimals exactly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Keywords\MultipleOfKeyword;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\ValidationContext;

/**
 * Opis's own check formats both numbers at 14 decimals, where 1234.56 reads
 * as 1234.55999999999995 and is refused as a multiple of 0.01. This one takes
 * the shortest decimal that round-trips each float (the value as written in
 * the JSON) and compares those as integers. Where no exact answer exists it
 * leaves the verdict to opis's own check, the parent keyword.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class ExactMultipleOfKeyword extends MultipleOfKeyword {
	/**
	 * The divisor.
	 *
	 * @var integer|float
	 */
	private int|float $divisor;

	/**
	 * Construct the keyword.
	 *
	 * @param integer|float $divisor The schema's multipleOf value.
	 */
	public function __construct(int|float $divisor) {
		parent::__construct(number: (float) $divisor);
		$this->divisor = $divisor;
	}//end __construct()

	/**
	 * Refuse a value that is not a whole multiple of the divisor.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param Schema            $schema  The schema node.
	 *
	 * @return ValidationError|null The error, or null when the value is a multiple.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	public function validate(ValidationContext $context, Schema $schema): ?ValidationError {
		$verdict = self::isMultipleOf(value: $context->currentData(), divisor: $this->divisor);
		if ($verdict === null) {
			return parent::validate(context: $context, schema: $schema);
		}

		if ($verdict === true) {
			return null;
		}

		return $this->error(
			schema: $schema,
			context: $context,
			keyword: 'multipleOf',
			message: 'Number must be a multiple of {divisor}',
			args: ['divisor' => $this->divisor]
		);
	}//end validate()

	/**
	 * Whether a number is a whole multiple of a divisor, compared as exact decimals.
	 *
	 * A non-finite value or divisor (NAN, INF) is never a multiple; it is not handed to
	 * opis, whose approximation casts it to bool. A value with no plain decimal form, or
	 * one past 18 digits without bcmath, cannot be told exactly: validate() then asks
	 * opis's approximation.
	 *
	 * @param integer|float $value   The number checked.
	 * @param integer|float $divisor The divisor, greater than zero.
	 *
	 * @return boolean|null Whether the value is a multiple, or null when it cannot be told exactly.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public static function isMultipleOf(int|float $value, int|float $divisor): ?bool {
		if (is_finite((float) $value) === false || is_finite((float) $divisor) === false) {
			return false;
		}

		return self::exactly(value: $value, divisor: $divisor);
	}//end isMultipleOf()

	/**
	 * Whether the value is a whole multiple, compared as exact decimals, or null when it cannot be told exactly.
	 *
	 * @param integer|float $value   The number checked, finite.
	 * @param integer|float $divisor The divisor, finite.
	 *
	 * @return boolean|null Null for a value with no plain decimal form, or one past 18 digits without bcmath.
	 */
	private static function exactly(int|float $value, int|float $divisor): ?bool {
		$number = self::decimal(value: $value);
		$step = self::decimal(value: $divisor);
		if ($number === null || $step === null) {
			return null;
		}

		[$numerator, $denominator] = self::onOneScale(number: $number, step: $step);

		return self::remainderIsZero(numerator: $numerator, denominator: $denominator);
	}//end exactly()

	/**
	 * Both numbers as whole digit strings on the larger of their two scales.
	 *
	 * @param array{digits: string, scale: int} $number The number checked.
	 * @param array{digits: string, scale: int} $step   The divisor.
	 *
	 * @return array{0: string, 1: string} The numerator and the denominator.
	 */
	private static function onOneScale(array $number, array $step): array {
		$scale = max($number['scale'], $step['scale']);

		return [
			$number['digits'].str_repeat('0', $scale - $number['scale']),
			$step['digits'].str_repeat('0', $scale - $step['scale']),
		];
	}//end onOneScale()

	/**
	 * Whether a whole number divides another without remainder, or null when it cannot be told exactly.
	 *
	 * @param string $numerator   The digits of the number.
	 * @param string $denominator The digits of the divisor.
	 *
	 * @return boolean|null Null past 18 digits without bcmath.
	 */
	private static function remainderIsZero(string $numerator, string $denominator): ?bool {
		if ($denominator === '0') {
			return $numerator === '0';
		}

		if (self::fitsAnInteger(digits: $numerator) === true && self::fitsAnInteger(digits: $denominator) === true) {
			return ((int) $numerator % (int) $denominator) === 0;
		}

		return self::bcRemainderIsZero(numerator: $numerator, denominator: $denominator);
	}//end remainderIsZero()

	/**
	 * Whether bcmath finds no remainder, or null when bcmath is not installed.
	 *
	 * @param string $numerator   The digits of the number.
	 * @param string $denominator The digits of the divisor, not zero.
	 *
	 * @return boolean|null
	 */
	private static function bcRemainderIsZero(string $numerator, string $denominator): ?bool {
		if (function_exists('bcmod') === false) {
			return null;
		}

		return bcmod($numerator, $denominator, 0) === '0';
	}//end bcRemainderIsZero()

	/**
	 * Whether a digit string of at most 18 digits, which a 64-bit integer always holds.
	 *
	 * @param string $digits The digits.
	 *
	 * @return boolean
	 */
	private static function fitsAnInteger(string $digits): bool {
		return strlen($digits) <= 18;
	}//end fitsAnInteger()

	/**
	 * The unsigned digits and decimal scale of a number's shortest round-trip form.
	 *
	 * @param integer|float $value The number.
	 *
	 * @return array{digits: string, scale: int}|null Null when the number has no such form.
	 */
	private static function decimal(int|float $value): ?array {
		if (self::encodesExactly(value: $value) === false) {
			return null;
		}

		$text = (string) json_encode(abs($value));
		if (preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $text, $parts) !== 1) {
			return null;
		}

		return self::digitsAndScale(parts: $parts);
	}//end decimal()

	/**
	 * Whether json_encode writes the number's shortest round-trip form: any integer, and a
	 * finite float while serialize_precision is -1.
	 *
	 * @param integer|float $value The number.
	 *
	 * @return boolean
	 */
	private static function encodesExactly(int|float $value): bool {
		if (is_float($value) === false) {
			return true;
		}

		return is_finite($value) === true && ini_get('serialize_precision') === '-1';
	}//end encodesExactly()

	/**
	 * The unsigned digits and scale of a number matched as whole part, fraction and exponent.
	 *
	 * @param array<int, string> $parts The match: whole digits, fraction digits, exponent.
	 *
	 * @return array{digits: string, scale: int}
	 */
	private static function digitsAndScale(array $parts): array {
		$fraction = ($parts[2] ?? '');
		$scale = strlen($fraction) - (int) ($parts[3] ?? 0);
		$digits = $parts[1].$fraction;
		if ($scale < 0) {
			$digits .= str_repeat('0', -$scale);
			$scale = 0;
		}

		return [
			'digits' => self::withoutLeadingZeros(digits: $digits),
			'scale' => $scale,
		];
	}//end digitsAndScale()

	/**
	 * Digits without leading zeros, and `0` for none left.
	 *
	 * @param string $digits The digits.
	 *
	 * @return string
	 */
	private static function withoutLeadingZeros(string $digits): string {
		$digits = ltrim($digits, '0');
		if ($digits === '') {
			return '0';
		}

		return $digits;
	}//end withoutLeadingZeros()
}//end class

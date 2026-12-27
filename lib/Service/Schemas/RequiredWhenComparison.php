<?php

/**
 * OpenRegister required-when comparison.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * How one `x-openregister-required-when` condition is read and compared on an
 * object: the dotted field path, loose equality through the string form, and
 * ordering as numbers or as moments, the way nextcloud-vue's
 * `compareVisibleWhen()` does it.
 *
 * Moved out of RequiredWhenDeclaration unchanged, so the declaration keeps the
 * grammar and this class keeps the comparison.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class RequiredWhenComparison {

	/**
	 * Operators that take no value.
	 *
	 * @var array<int, string>
	 */
	private const VALUELESS = ['empty', 'notEmpty'];

	/**
	 * Debug types JavaScript's `Number()` turns into a number directly.
	 *
	 * @var array<int, string>
	 */
	private const NUMBER_LIKE = ['null', 'bool', 'int', 'float'];

	/**
	 * Whether a value counts as not given: null, an empty string or an empty list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when the value is empty.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()

	/**
	 * Read a dotted field path off the object, the way the form does.
	 *
	 * @param array<string, mixed> $data  The object's values.
	 * @param string               $field The field, possibly dotted.
	 *
	 * @return mixed The value, or null when the path is not there.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function read(array $data, string $field): mixed {
		$value = $data;
		foreach (explode('.', $field) as $key) {
			if (is_array($value) === false || array_key_exists($key, $value) === false) {
				return null;
			}

			$value = $value[$key];
		}

		return $value;
	}//end read()

	/**
	 * Compare a value with a condition's operand, as nextcloud-vue's `compareVisibleWhen()` does.
	 *
	 * @param mixed  $actual   The object's value.
	 * @param string $operator The operator.
	 * @param mixed  $expected The condition's value.
	 *
	 * @return bool Whether the condition holds.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function compare(mixed $actual, string $operator, mixed $expected): bool {
		if (in_array($operator, self::VALUELESS, true) === true) {
			return $this->isEmpty(value: $actual) === ($operator === 'empty');
		}

		if ($operator === 'eq' || $operator === 'neq') {
			return $this->equals(actual: $actual, expected: $expected) === ($operator === 'eq');
		}

		$pair = $this->orderable(actual: $actual, expected: $expected);
		if ($pair === null) {
			return false;
		}

		return $this->ordered(operator: $operator, pair: $pair);
	}//end compare()

	/**
	 * Whether two values are equal the loose way the form compares them: through their string form.
	 *
	 * @param mixed $actual   The object's value.
	 * @param mixed $expected The condition's value.
	 *
	 * @return bool True when they are equal.
	 */
	private function equals(mixed $actual, mixed $expected): bool {
		return $actual === $expected || $this->text(value: $actual) === $this->text(value: $expected);
	}//end equals()

	/**
	 * Whether an ordering operator holds between two orderable sides.
	 *
	 * @param string                   $operator The ordering operator: gt, gte, lt or lte.
	 * @param array{0: float, 1: float} $pair     The object's side and the condition's side.
	 *
	 * @return bool Whether the ordering holds.
	 */
	private function ordered(string $operator, array $pair): bool {
		[$left, $right] = $pair;
		return match ($operator) {
			'gt' => $left > $right,
			'gte' => $left >= $right,
			'lt' => $left < $right,
			default => $left <= $right,
		};
	}//end ordered()

	/**
	 * Both sides as numbers, or as moments when both are dates; null when they cannot be ordered.
	 *
	 * @param mixed $actual   The object's value.
	 * @param mixed $expected The condition's value.
	 *
	 * @return array{0: float, 1: float}|null The two sides, or null.
	 */
	private function orderable(mixed $actual, mixed $expected): ?array {
		return $this->pair(left: $this->number(value: $actual), right: $this->number(value: $expected))
			?? $this->pair(left: $this->moment(value: $actual), right: $this->moment(value: $expected));
	}//end orderable()

	/**
	 * Two sides as a pair, or null when either is missing.
	 *
	 * @param float|null $left  The object's side.
	 * @param float|null $right The condition's side.
	 *
	 * @return array{0: float, 1: float}|null The pair, or null.
	 */
	private function pair(float|null $left, float|null $right): array|null {
		if ($left === null || $right === null) {
			return null;
		}

		return [$left, $right];
	}//end pair()

	/**
	 * A value as a number the way JavaScript's `Number()` reads it, or null when it is none.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float|null The number.
	 */
	private function number(mixed $value): ?float {
		if (is_string($value) === true) {
			return $this->numericString(value: $value);
		}

		// Null, booleans and numbers convert the way Number() does: null and false to 0, true to 1.
		if (in_array(get_debug_type($value), self::NUMBER_LIKE, true) === true) {
			return (float)$value;
		}

		return null;
	}//end number()

	/**
	 * A string as a number the way the form reads it: the empty string as 0, a numeric one as its number.
	 *
	 * @param string $value The string.
	 *
	 * @return float|null The number, or null when the string is not numeric.
	 */
	private function numericString(string $value): float|null {
		if ($value === '') {
			return 0.0;
		}

		if (is_numeric(trim($value)) === false) {
			return null;
		}

		return (float)trim($value);
	}//end numericString()

	/**
	 * A date-like string as a timestamp, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float|null The moment.
	 */
	private function moment(mixed $value): ?float {
		if (is_string($value) === false) {
			return null;
		}

		return $this->stringMoment(value: $value);
	}//end moment()

	/**
	 * A string as a timestamp when it reads as a date and not as a number, or null.
	 *
	 * @param string $value The string.
	 *
	 * @return float|null The moment.
	 */
	private function stringMoment(string $value): float|null {
		$trimmed = trim($value);
		if ($trimmed === '' || is_numeric($trimmed) === true) {
			return null;
		}

		$time = strtotime($value);
		if ($time === false) {
			return null;
		}

		return (float)$time;
	}//end stringMoment()

	/**
	 * A value in the string form JavaScript's `String()` gives it.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function text(mixed $value): string {
		if ($value === null) {
			return 'null';
		}

		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end text()
}//end class

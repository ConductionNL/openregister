<?php

/**
 * OpenRegister RequiredWhenComparison
 *
 * Evaluates one x-openregister-required-when condition against an object's value.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Compares an object's value with one condition the way nextcloud-vue's
 * `compareVisibleWhen()` does: emptiness, equality by value or text, and
 * ordering as numbers or else as moments. Holds no state; split from
 * RequiredWhenDeclaration, which builds it to evaluate its conditions.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class RequiredWhenComparison {
	/**
	 * The operators that compare against no value.
	 *
	 * @var array<int, string>
	 */
	public const VALUELESS = ['empty', 'notEmpty'];

	/**
	 * The non-string types a value converts from to a number, as get_debug_type() names them.
	 *
	 * @var array<int, string>
	 */
	private const NUMBER_LIKE = ['null', 'bool', 'int', 'float'];

	/**
	 * Whether a value counts as empty for `empty` / `notEmpty` and for a required property: null, '' or [].
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when empty.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()

	/**
	 * Compare a value with a condition's operand, as nextcloud-vue's `compareVisibleWhen()` does.
	 *
	 * @param mixed                $actual    The object's value.
	 * @param array<string, mixed> $condition The condition: its `op` and its `value`.
	 *
	 * @return bool Whether the condition holds.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function holds(mixed $actual, array $condition): bool {
		$operator = $condition['op'];
		$expected = $condition['value'];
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
	}//end holds()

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

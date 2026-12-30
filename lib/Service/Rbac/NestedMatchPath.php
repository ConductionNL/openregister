<?php

/**
 * A rule's `match` key that reaches into an object property.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * A dotted `match` key such as `permissions.viewers` (openregister#1472).
 *
 * The first segment names an object-typed property, the rest walk into its
 * JSON. Only string comparisons, `null` (missing), `$in`/`$nin` over strings,
 * `$contains` and `$exists` are supported, because the list query compares extracted JSON as
 * text; any other condition on a nested key denies, on list and on find.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class NestedMatchPath {

	/**
	 * What one segment has to look like; it is inlined in a JSON path literal.
	 *
	 * @var string
	 */
	private const SEGMENT = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/D';

	/**
	 * The deepest path accepted, the property included.
	 *
	 * @var int
	 */
	private const MAX_SEGMENTS = 8;

	/**
	 * The operators a nested key supports.
	 *
	 * @var array<int, string>
	 */
	private const OPERATORS = ['$eq', '$ne', '$in', '$nin', '$contains', '$exists'];

	/**
	 * Constructor.
	 *
	 * @param string             $root     The object-typed property.
	 * @param array<int, string> $segments The keys inside it, outermost first.
	 */
	private function __construct(
		public readonly string $root,
		public readonly array $segments,
	) {
	}//end __construct()

	/**
	 * Whether a key is written as a nested path: dotted, and not record metadata.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return bool True when it is, well-formed or not.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isNested(string $key): bool {
		return str_contains($key, '.') === true
			&& str_starts_with($key, '_') === false
			&& str_starts_with($key, '@') === false
			&& str_starts_with($key, '$') === false;
	}//end isNested()

	/**
	 * The path a nested key names, or null when it is not one or is malformed.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return self|null The path.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function parse(string $key): ?self {
		if (self::isNested(key: $key) === false) {
			return null;
		}

		$parts = explode('.', $key);
		if (self::segmentsAreValid(parts: $parts) === false) {
			return null;
		}

		return new self(root: (string)array_shift($parts), segments: $parts);
	}//end parse()

	/**
	 * Whether the dotted parts are few enough and each a well-formed segment.
	 *
	 * @param array<int, string> $parts The key split on its dots.
	 *
	 * @return bool True when the parts name a path.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function segmentsAreValid(array $parts): bool {
		if (count($parts) > self::MAX_SEGMENTS) {
			return false;
		}

		foreach ($parts as $part) {
			if (preg_match(self::SEGMENT, $part) !== 1) {
				return false;
			}
		}

		return true;
	}//end segmentsAreValid()

	/**
	 * Whether a condition on a nested key can be evaluated the same on list and find.
	 *
	 * @param mixed $value The condition as written in the rule.
	 *
	 * @return bool True for a string, null, or an operator object of supported operators.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function supports(mixed $value): bool {
		if (is_string($value) === true || $value === null) {
			return true;
		}

		if (self::isOperatorObject(value: $value) === false) {
			return false;
		}

		return self::supportsEveryOperator(operators: $value);
	}//end supports()

	/**
	 * Whether a condition is a non-empty object keyed by operators.
	 *
	 * @param mixed $value The condition as written in the rule.
	 *
	 * @return bool True for a non-empty associative array.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function isOperatorObject(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === false;
	}//end isOperatorObject()

	/**
	 * Whether every operator of an operator object is supported with its operand.
	 *
	 * @param array<string, mixed> $operators The operator object.
	 *
	 * @return bool True when no operator is refused.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function supportsEveryOperator(array $operators): bool {
		foreach ($operators as $operator => $operand) {
			if (self::supportsOperator(operator: (string)$operator, operand: $operand) === false) {
				return false;
			}
		}

		return true;
	}//end supportsEveryOperator()

	/**
	 * Whether a property's schema entry is stored as JSON a nested key can reach into.
	 *
	 * @param mixed $config The property's schema entry.
	 *
	 * @return bool True for a plain object property; a reference is stored as a uuid.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isJsonObject(mixed $config): bool {
		return is_array($config) === true
			&& ($config['type'] ?? null) === 'object'
			&& isset($config['$ref']) === false;
	}//end isJsonObject()

	/**
	 * The value this path holds in an object's data, or null when any step is missing.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function valueIn(array $data): mixed {
		$value = ($data[$this->root] ?? null);
		foreach ($this->segments as $segment) {
			if (is_array($value) === false || array_key_exists($segment, $value) === false) {
				return null;
			}

			$value = $value[$segment];
		}

		return $value;
	}//end valueIn()

	/**
	 * The value a nested condition compares, with a JSON object hidden from `$contains`.
	 *
	 * The list query's `$contains` holds only for a JSON array, so a JSON object
	 * at the path reads as missing whenever the condition uses `$contains`.
	 *
	 * @param mixed $value     The value at the path.
	 * @param mixed $condition The condition as written in the rule.
	 *
	 * @return mixed The value, or null for an object under `$contains`.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function containable(mixed $value, mixed $condition): mixed {
		if (is_array($value) === true && array_is_list($value) === false
			&& is_array($condition) === true && array_key_exists('$contains', $condition) === true
		) {
			return null;
		}

		return $value;
	}//end containable()

	/**
	 * Whether one operator and its operand are supported.
	 *
	 * @param string $operator The operator.
	 * @param mixed  $operand  Its operand as written.
	 *
	 * @return bool True when supported.
	 */
	private static function supportsOperator(string $operator, mixed $operand): bool {
		if (in_array($operator, self::OPERATORS, true) === false) {
			return false;
		}

		return match ($operator) {
			'$exists' => is_bool($operand),
			'$in', '$nin' => is_array($operand) && array_is_list($operand) && $operand === array_filter($operand, 'is_string'),
			default => is_string($operand),
		};
	}//end supportsOperator()

	/**
	 * Whether a resolved match value is a scalar (string, number or boolean).
	 *
	 * @param mixed $value The resolved match value.
	 *
	 * @return bool True when it is a scalar.
	 */
	public static function isScalar(mixed $value): bool {
		return is_string($value) === true
			|| is_numeric($value) === true
			|| is_bool($value) === true;
	}//end isScalar()

	/**
	 * The id of a resolved relation, or the value itself when it is not one.
	 *
	 * @param mixed $value The object value, possibly a resolved relation carrying an `id`.
	 *
	 * @return mixed The id, or the value unchanged.
	 */
	public static function unwrapRelation(mixed $value): mixed {
		if (is_array($value) === true && isset($value['id']) === true) {
			return $value['id'];
		}

		return $value;
	}//end unwrapRelation()
}//end class

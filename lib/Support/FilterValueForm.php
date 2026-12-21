<?php

/**
 * FilterValueForm: the comparable form of a property filter value.
 *
 * Split out of FilterParams, which keeps the filter grammar (which keys are
 * filters, both spellings, unknown-key warnings); this class only maps a
 * value to the form the column compares against.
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
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-boolean-filter-value-filters-like-its-string-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

/**
 * Maps a filter value to its comparable form for the property's declared type.
 *
 * Stateless: FilterParams::comparableValue() makes one per call, so both read
 * paths still reach the same answer through one function.
 */
final class FilterValueForm {

	/**
	 * The words a boolean-column filter accepts, in the form every supported database reads.
	 *
	 * @var array<string, string>
	 */
	private const BOOLEAN_WORDS = ['true' => '1', 'false' => '0'];

	/**
	 * The form a property filter value is compared in, whatever PHP type it came as.
	 *
	 * Every object-filter builder turns a value into SQL text. PHP casts `false`
	 * to `''`, which PostgreSQL refuses for a boolean column (SQLSTATE 22P02), so a
	 * PHP caller's `['isDraft' => false]` returned zero rows while `'false'` worked.
	 * This gives every builder the same comparable form:
	 *
	 *  - boolean property: `true`/`false`/`'true'`/`'false'` (any case) become
	 *    `'1'`/`'0'`, which PostgreSQL, MySQL and MariaDB all read as the boolean;
	 *  - integer or number property: a PHP boolean becomes `1`/`0`;
	 *  - any other property: a PHP boolean becomes `'true'`/`'false'`.
	 *
	 * An array is mapped element by element; in an operator bag the `isnull` and
	 * `like` values keep their own rules and are returned untouched. Every other
	 * value is returned as it came. A null or missing column still matches neither
	 * true nor false: this changes the value, not the predicate.
	 *
	 * @param mixed  $value        The filter value as the caller passed it.
	 * @param string $propertyType The property's declared JSON-Schema type.
	 *
	 * @return mixed The value in its comparable form.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-boolean-filter-value-filters-like-its-string-form
	 */
	public function comparableValue(mixed $value, string $propertyType): mixed {
		if (is_array($value) === true) {
			return $this->comparableList(values: $value, propertyType: $propertyType);
		}

		if ($propertyType === 'boolean') {
			return $this->booleanColumnValue(value: $value);
		}

		if (is_bool($value) === false) {
			return $value;
		}

		if (in_array($propertyType, ['integer', 'number'], true) === true) {
			return (int)$value;
		}

		// `'true'` or `'false'`, the value's JSON spelling.
		return var_export($value, true);
	}//end comparableValue()

	/**
	 * Map a value list or an operator bag element by element.
	 *
	 * The `isnull` and `like` operator values keep their own rules and are
	 * returned untouched.
	 *
	 * @param array<array-key, mixed> $values       The list or operator bag.
	 * @param string                  $propertyType The property's declared JSON-Schema type.
	 *
	 * @return array<array-key, mixed> The mapped list or bag.
	 */
	private function comparableList(array $values, string $propertyType): array {
		$mapped = [];
		foreach ($values as $key => $item) {
			$mapped[$key] = $item;
			if (in_array($key, ['isnull', 'like'], true) === false) {
				$mapped[$key] = $this->comparableValue(value: $item, propertyType: $propertyType);
			}
		}

		return $mapped;
	}//end comparableList()

	/**
	 * The `'1'`/`'0'` form of a boolean-column filter value.
	 *
	 * @param mixed $value A scalar filter value.
	 *
	 * @return mixed `'1'` or `'0'` for a boolean or its word, the value itself otherwise.
	 */
	private function booleanColumnValue(mixed $value): mixed {
		if (is_bool($value) === true) {
			return (string)(int)$value;
		}

		if (is_string($value) === true) {
			return self::BOOLEAN_WORDS[strtolower($value)] ?? $value;
		}

		return $value;
	}//end booleanColumnValue()
}//end class

<?php

/**
 * OpenRegister ComparableFilterValue.
 *
 * The form a property filter value is compared in, whatever PHP type it came as.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Turns an object-filter value into the form every database reads the same way.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-boolean-filter-value-filters-like-its-string-form
 */
final class ComparableFilterValue {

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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property.
	 */
	public function of(mixed $value, string $propertyType): mixed {
		if (is_array($value) === true) {
			return $this->comparableList(values: $value, propertyType: $propertyType);
		}

		return $this->scalarValue(value: $value, propertyType: $propertyType);
	}//end of()

	/**
	 * The comparable form of one scalar value, by the property's type.
	 *
	 * @param mixed  $value        A scalar filter value.
	 * @param string $propertyType The property's declared JSON-Schema type.
	 *
	 * @return mixed The value in its comparable form.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property.
	 */
	private function scalarValue(mixed $value, string $propertyType): mixed {
		if ($propertyType === 'boolean') {
			return $this->booleanColumnValue(value: $value);
		}

		// An untyped property is stored as JSON text, so a value is compared as that text.
		if ($propertyType === 'untyped') {
			return UntypedProperty::filterText(value: $value);
		}

		if (is_bool($value) === false) {
			return $value;
		}

		if (in_array($propertyType, ['integer', 'number'], true) === true) {
			return (int)$value;
		}

		// `'true'` or `'false'`, the value's JSON spelling.
		return var_export($value, true);
	}//end scalarValue()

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
				$mapped[$key] = $this->of(value: $item, propertyType: $propertyType);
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

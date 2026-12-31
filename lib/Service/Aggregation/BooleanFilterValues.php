<?php

/**
 * BooleanFilterValues
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use OCA\OpenRegister\Db\Schema;

/**
 * The filter of an aggregation with the query-string spellings of a boolean
 * property's value read as booleans.
 *
 * A filter arrives from the query string (`filter[isDraft]=false`), so every
 * value is text. Compared as text, `"false"` matched nothing in the PHP path
 * (a stored `false` reads as `''`) and `"true"` matched the `false` rows on
 * MySQL (a TINYINT column reads the text `'true'` as 0). Read as booleans
 * here, both paths count what the list endpoint counts.
 *
 * Only properties the schema types as `boolean` are touched, and only the
 * spellings `true`/`false`/`1`/`0`; anything else is left as it came, so the
 * aggregation still refuses or matches it exactly as before.
 *
 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
 */
final class BooleanFilterValues {
	/**
	 * The query-string spellings of a boolean.
	 */
	private const SPELLINGS = [
		'true'  => true,
		'1'     => true,
		'false' => false,
		'0'     => false,
	];

	/**
	 * The filter with each boolean property's value read as a boolean.
	 *
	 * A scalar, each item of a plain list (implicit `in`), and each operand of
	 * an operator map (`ne`, `in`, `notIn`) are read; `isnull` and the
	 * `IS NULL` spellings stay as they are.
	 *
	 * @param array  $filter The placeholder-resolved filter map.
	 * @param Schema $schema The schema the filter runs over.
	 *
	 * @return array The filter, boolean values read.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 */
	public static function read(array $filter, Schema $schema): array {
		$properties = $schema->getProperties();
		foreach ($filter as $name => $value) {
			if (self::isBooleanProperty(property: ($properties[$name] ?? null)) === false) {
				continue;
			}

			$filter[$name] = self::readCriterion(criterion: $value);
		}

		return $filter;
	}//end read()

	/**
	 * Whether a property definition types its value as a boolean.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool
	 */
	private static function isBooleanProperty(mixed $property): bool {
		if (is_array($property) === false) {
			return false;
		}

		$type = ($property['type'] ?? null);
		if (is_array($type) === true) {
			return in_array('boolean', $type, true) === true;
		}

		return $type === 'boolean';
	}//end isBooleanProperty()

	/**
	 * One criterion with its boolean spellings read.
	 *
	 * @param mixed $criterion A scalar, a plain list, or an operator map.
	 *
	 * @return mixed
	 */
	private static function readCriterion(mixed $criterion): mixed {
		if (is_array($criterion) === false) {
			return self::readScalar(value: $criterion);
		}

		if (array_is_list($criterion) === true) {
			return array_map(static fn (mixed $item): mixed => self::readScalar(value: $item), $criterion);
		}

		foreach ($criterion as $operator => $operand) {
			if ($operator === 'isnull') {
				continue;
			}

			$criterion[$operator] = self::readCriterion(criterion: $operand);
		}

		return $criterion;
	}//end readCriterion()

	/**
	 * A scalar read as a boolean when it spells one, else unchanged.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private static function readScalar(mixed $value): mixed {
		if (is_int($value) === true && ($value === 0 || $value === 1)) {
			return $value === 1;
		}

		if (is_string($value) === false) {
			return $value;
		}

		return self::readSpelling(value: $value);
	}//end readScalar()

	/**
	 * A string read as a boolean when it is a known spelling, else the string as given.
	 *
	 * @param string $value The string.
	 *
	 * @return mixed The boolean, or the string.
	 */
	private static function readSpelling(string $value): mixed {
		$key = strtolower(trim($value));
		if (array_key_exists($key, self::SPELLINGS) === true) {
			return self::SPELLINGS[$key];
		}

		return $value;
	}//end readSpelling()
}//end class

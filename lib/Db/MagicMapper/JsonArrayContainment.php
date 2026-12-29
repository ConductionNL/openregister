<?php

/**
 * JsonArrayContainment
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The `contains` operator on an array property: the array holds one entry
 * with all the given keys and values.
 *
 * `sourceIdentifiers[contains][system]=decos&sourceIdentifiers[contains][identifier]=Z-1`
 * matches an object whose `sourceIdentifiers` holds an entry
 * `{"system": "decos", "identifier": "Z-1", ...}`. Both keys must sit on the
 * SAME entry, which a filter per key cannot express. The strings `true` and
 * `false` compare as booleans, the way a query string carries them. An
 * operand that is not a non-empty map of scalars matches nothing.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class JsonArrayContainment {

	/**
	 * The operator key.
	 */
	public const KEY = 'contains';

	/**
	 * The condition that matches no row, for an unusable operand.
	 */
	public const NO_MATCH = '1 = 0';

	/**
	 * Whether a filter value uses the operator.
	 *
	 * @param mixed $value The filter value of an array property.
	 *
	 * @return bool True when the value is an operator bag holding `contains`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function applies(mixed $value): bool {
		return is_array($value) === true && array_key_exists(self::KEY, $value) === true;
	}//end applies()

	/**
	 * The JSON the array must contain: a one-entry list, or null when the operand is unusable.
	 *
	 * @param mixed $value The filter value, holding `contains`.
	 *
	 * @return string|null The JSON, such as `[{"system":"decos","identifier":"Z-1"}]`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function json(mixed $value): ?string {
		$operand = self::operandOf(value: $value);
		if (self::isNamedOperand(operand: $operand) === false) {
			return null;
		}

		$entry = self::entryOf(operand: $operand);
		if ($entry === null) {
			return null;
		}

		return self::encoded(entry: $entry);
	}//end json()

	/**
	 * The `contains` operand of a filter value, or null when the value holds none.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return mixed The operand as written.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function operandOf(mixed $value): mixed {
		if (is_array($value) === false) {
			return null;
		}

		return ($value[self::KEY] ?? null);
	}//end operandOf()

	/**
	 * Whether the operand is a non-empty object of named parts.
	 *
	 * @param mixed $operand The `contains` operand.
	 *
	 * @return bool True for a non-empty associative array.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function isNamedOperand(mixed $operand): bool {
		return is_array($operand) === true && $operand !== [] && array_is_list($operand) === false;
	}//end isNamedOperand()

	/**
	 * The entry as a one-entry JSON list, or null when it cannot be encoded.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string|null The JSON.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function encoded(array $entry): ?string {
		$json = json_encode([$entry], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if ($json === false) {
			return null;
		}

		return $json;
	}//end encoded()

	/**
	 * The operand as one entry of named scalars, or null when a key is not a name or a value is not a scalar or null.
	 *
	 * @param array<mixed> $operand The `contains` operand.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function entryOf(array $operand): ?array {
		$entry = [];
		foreach ($operand as $key => $part) {
			if (self::isNamedScalar(key: $key, part: $part) === false) {
				return null;
			}

			$entry[$key] = self::scalar(value: $part);
		}

		return $entry;
	}//end entryOf()

	/**
	 * Whether one part of the operand has a name for a key and a scalar or null for a value.
	 *
	 * @param int|string $key  The part's key.
	 * @param mixed      $part The part's value.
	 *
	 * @return bool True when the part can be matched.
	 */
	private static function isNamedScalar(int|string $key, mixed $part): bool {
		return is_string($key) === true && $key !== '' && ($part === null || is_scalar($part) === true);
	}//end isNamedScalar()

	/**
	 * The containment condition on a column, with the JSON already in SQL form.
	 *
	 * SQLite has no JSON_CONTAINS: there an array entry matches when it equals the
	 * one-entry list's value, or, for an object, holds every key and value of it.
	 * A nested object or array inside such an object is compared as JSON text, so
	 * it must match exactly (key order included), unlike `@>` and JSON_CONTAINS.
	 * A key holding a double quote does not match.
	 * The JSON may appear more than once, so it is a named parameter or a literal.
	 *
	 * @param string $column     The column reference.
	 * @param string $json       The JSON, as a named parameter placeholder or a quoted literal.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 * @param bool   $isSqlite   Whether the platform is SQLite.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The platform flags select the SQL dialect.
	 */
	public static function condition(string $column, string $json, bool $isPostgres, bool $isSqlite=false): string {
		if ($isPostgres === true) {
			return "COALESCE({$column}, '[]')::jsonb @> {$json}::jsonb";
		}

		if ($isSqlite === true) {
			return "EXISTS (SELECT 1 FROM json_each(COALESCE({$column}, '[]')) AS je WHERE CASE WHEN json_type({$json}, '$[0]') = 'object'"
				." THEN CASE WHEN je.type = 'object' THEN NOT EXISTS (SELECT 1 FROM json_each({$json}, '$[0]') AS ne"
				." WHERE json_extract(je.value, '$.\"' || ne.key || '\"') IS NOT ne.value) ELSE 0 END"
				." ELSE je.value = json_extract({$json}, '$[0]') END)";
		}

		return "JSON_CONTAINS(COALESCE({$column}, '[]'), {$json})";
	}//end condition()

	/**
	 * A query-string boolean as a boolean; anything else unchanged.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The value to compare.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function scalar(mixed $value): mixed {
		if ($value === 'true') {
			return true;
		}

		if ($value === 'false') {
			return false;
		}

		return $value;
	}//end scalar()
}//end class

<?php

/**
 * Untyped Property
 *
 * How a schema property that declares no type is stored and read back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * An untyped property accepts any JSON value, so it is stored as its JSON text
 * and decoded on read (SchemaTypeConverter, read type UNTYPED): `false` reads back
 * as `false`, `"2024-11-01"` as that string.
 *
 * A property counts as untyped only when nothing else in its definition fixes a
 * shape: no `type`, `format`, `$ref`, `items`, `properties`, translation or encryption.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
 */
final class UntypedProperty {
	/**
	 * The definition keys that give a property a shape of its own.
	 */
	private const SHAPING_KEYS = ['type', 'format', '$ref', 'items', 'properties', 'translatable', 'x-openregister-encrypted'];

	/**
	 * Whether a property definition declares no type.
	 *
	 * @param mixed $config The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function applies(mixed $config): bool {
		if (is_array($config) === false) {
			return false;
		}

		foreach (self::SHAPING_KEYS as $key) {
			if (array_key_exists($key, $config) === true) {
				return false;
			}
		}

		return true;
	}//end applies()

	/**
	 * The column value of an untyped property: its JSON text, or null.
	 *
	 * An empty string is NULL, except in a NOT NULL column (a required property), which keeps it as `""`
	 * instead of failing the save with a database error.
	 *
	 * @param mixed $value   The property value.
	 * @param bool  $notNull Whether the column refuses NULL.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The column's nullability is the one fact the empty string depends on.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function stored(mixed $value, bool $notNull=false): ?string {
		if ($value === null) {
			return null;
		}

		if ($value === '') {
			return self::emptyStored(notNull: $notNull);
		}

		$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) {
			return null;
		}

		return $json;
	}//end stored()

	/**
	 * The property type a filter or facet reads a property definition as: `untyped` when it declares none.
	 *
	 * @param mixed  $config  The property definition.
	 * @param string $default The type of a typed property that names none.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function readType(mixed $config, string $default='string'): string {
		if (self::applies(config: $config) === true) {
			return 'untyped';
		}

		if (is_array($config) === false || is_string($config['type'] ?? null) === false) {
			return $default;
		}

		return $config['type'];
	}//end readType()

	/**
	 * The JSON text a filter value matches in an untyped column: `true`, `12`, or a JSON string.
	 *
	 * A bare word or number is the JSON literal of that name; anything else is a JSON string.
	 * A stored string that spells `true` is therefore found by `"true"` only through a typed column.
	 *
	 * @param mixed $value The filter value as passed.
	 *
	 * @return mixed The JSON text, or the value itself when it is no scalar.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function filterText(mixed $value): mixed {
		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string) json_encode($value);
		}

		if (is_string($value) === false) {
			return $value;
		}

		return self::stringFilterText(value: $value);
	}//end filterText()

	/**
	 * The JSON text of a string filter value: a bare JSON literal as itself, any other text as a JSON string.
	 *
	 * @param string $value The filter value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	private static function stringFilterText(string $value): string {
		$isLiteral = in_array($value, ['true', 'false', 'null'], true) === true
			|| preg_match('/^-?(0|[1-9][0-9]*)(\.[0-9]+)?([eE][+-]?[0-9]+)?$/', $value) === 1;
		if ($isLiteral === true) {
			return $value;
		}

		return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}//end stringFilterText()

	/**
	 * The facet bucket key of one stored JSON text: a string as itself, `true` and `false` as their words.
	 *
	 * @param string $text The column's JSON text.
	 *
	 * @return string|null The key, or null for JSON null and text that is no JSON.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function facetKey(string $text): ?string {
		$decoded = json_decode($text, true);
		if ($decoded === null) {
			return null;
		}

		if (is_bool($decoded) === true) {
			return var_export($decoded, true);
		}

		if (is_scalar($decoded) === true) {
			return (string) $decoded;
		}

		return $text;
	}//end facetKey()

	/**
	 * A column compared or grouped as its JSON text: a json column has no equality on PostgreSQL.
	 *
	 * @param string $ref        The column reference as written in the SQL.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The platform is the one fact the cast depends on.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	public static function textCast(string $ref, bool $isPostgres): string {
		if ($isPostgres === true) {
			return $ref.'::text';
		}

		return 'CAST('.$ref.' AS CHAR)';
	}//end textCast()

	/**
	 * The column value of an empty string: NULL, or the JSON string `""` where the column refuses NULL.
	 *
	 * @param bool $notNull Whether the column refuses NULL.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The column's nullability is the one fact the empty string depends on.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-an-untyped-property-keeps-the-json-type-of-its-values-req-mtc-006
	 */
	private static function emptyStored(bool $notNull): ?string {
		if ($notNull === true) {
			return '""';
		}

		return null;
	}//end emptyStored()
}//end class

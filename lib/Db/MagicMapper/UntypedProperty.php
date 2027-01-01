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

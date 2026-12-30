<?php

/**
 * OpenRegister FieldTypesFile
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use UnexpectedValueException;

/**
 * Reads an entity's field-type map from the JSON file beside its *FieldTypes class, once per process.
 *
 * Every entity constructor registers its column types from such a map, so the file is decoded on the
 * first row of that entity and served from memory for every row after it.
 *
 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
 */
final class FieldTypesFile {

	/**
	 * The maps read so far, keyed by file path.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $maps = [];

	/**
	 * The field-type map in a JSON file: field name => Nextcloud entity type.
	 *
	 * @param string $path The JSON file holding one object of field name => type name.
	 *
	 * @return array<string, string> The map, in the file's order.
	 *
	 * @throws UnexpectedValueException When the file is missing, not JSON, or not a map of names to type names.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function read(string $path): array {
		if (isset(self::$maps[$path]) === false) {
			self::$maps[$path] = self::decoded(path: $path);
		}

		return self::$maps[$path];
	}//end read()

	/**
	 * Decode and check one file.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return array<string, string> The map.
	 *
	 * @throws UnexpectedValueException When the file is missing, not JSON, or not a map of names to type names.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	private static function decoded(string $path): array {
		$map = null;
		if (is_file($path) === true) {
			$map = json_decode((string) file_get_contents($path), true, 2);
		}

		if (self::isTypeMap(map: $map) === false) {
			throw new UnexpectedValueException(sprintf('Field types file %s is missing or not a JSON map of field names to type names.', $path));
		}

		return $map;
	}//end decoded()

	/**
	 * Whether a decoded value is a non-empty map of field names to type names.
	 *
	 * @param mixed $map The decoded JSON.
	 *
	 * @return bool True for a map of strings keyed by field name.
	 *
	 * @psalm-assert-if-true array<string, string> $map
	 * @phpstan-assert-if-true array<string, string> $map
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	private static function isTypeMap(mixed $map): bool {
		if (is_array($map) === false || $map === [] || array_is_list($map) === true) {
			return false;
		}

		return count(array_filter($map, 'is_string')) === count($map);
	}//end isTypeMap()
}//end class

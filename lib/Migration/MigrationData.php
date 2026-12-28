<?php

/**
 * MigrationData: the table definitions a migration keeps in a JSON file beside it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Refactoring helper without behaviour of its own: it reads the column and index tables migrations used to hold as constants (#19399).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

/**
 * Reads a migration's JSON data file once per request and returns it as an array.
 *
 * @spec exclude Refactoring helper without behaviour of its own (#19399).
 */
final class MigrationData {
	/**
	 * The files read so far, by path.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $read = [];

	/**
	 * The decoded contents of a migration's data file.
	 *
	 * @param string $file Absolute path of the JSON file.
	 *
	 * @return array<string, mixed> The file's top-level object.
	 *
	 * @throws \JsonException When the file is not valid JSON.
	 *
	 * @spec exclude Refactoring helper without behaviour of its own (#19399).
	 */
	public static function read(string $file): array {
		if (isset(self::$read[$file]) === false) {
			self::$read[$file] = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
		}

		return self::$read[$file];
	}//end read()
}//end class

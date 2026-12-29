<?php

/**
 * NameList: a fixed list of names a class keeps in a JSON file beside it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Refactoring helper without behaviour of its own: it reads name lists classes used to hold as constants (#19399).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

use UnexpectedValueException;

/**
 * Reads a JSON array of strings once per request and returns it as a list.
 *
 * @spec exclude Refactoring helper without behaviour of its own (#19399).
 */
final class NameList {
	/**
	 * The lists read so far, by path.
	 *
	 * @var array<string, list<string>>
	 */
	private static array $read = [];

	/**
	 * The names in a list file, in file order.
	 *
	 * @param string $file Absolute path of the JSON file, an array of strings.
	 *
	 * @return list<string> The names.
	 *
	 * @throws \JsonException            When the file is not valid JSON.
	 * @throws UnexpectedValueException When the file is not an array of strings.
	 *
	 * @spec exclude Refactoring helper without behaviour of its own (#19399).
	 */
	public static function read(string $file): array {
		if (isset(self::$read[$file]) === false) {
			$names = json_decode((string) file_get_contents($file), true, 2, JSON_THROW_ON_ERROR);
			if (is_array($names) === false || array_is_list($names) === false
				|| count(array_filter($names, 'is_string')) !== count($names)
			) {
				throw new UnexpectedValueException('Not a list of names: ' . basename($file));
			}

			self::$read[$file] = $names;
		}

		return self::$read[$file];
	}//end read()
}//end class

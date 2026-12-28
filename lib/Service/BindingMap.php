<?php

/**
 * Reads a binding map: a JSON file of interface => the class (or interface) the container resolves it to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * A binding map's pairs, kept in a JSON file beside the class that registers them.
 *
 * The file holds fully qualified names, so the class that registers the map carries no `use` list for
 * them. Each file is read once per process.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class BindingMap {

	/**
	 * The decoded maps, by file path.
	 *
	 * @var array<string, array<class-string, class-string>>
	 */
	private static array $maps = [];

	/**
	 * The interface => class pairs of one map file.
	 *
	 * @param string $file The JSON file's path.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function read(string $file): array {
		if (isset(self::$maps[$file]) === false) {
			self::$maps[$file] = json_decode((string) file_get_contents($file), true, 2, JSON_THROW_ON_ERROR);
		}

		return self::$maps[$file];
	}//end read()
}//end class

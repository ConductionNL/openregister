<?php

/**
 * FileTypeTables: the MIME type and file extension lists of file properties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * The file type lists, kept in file-type-tables.json beside this class, each grouped
 * by kind of file (images, documents, text, archives, audio, video, other).
 *
 * @spec openspec/specs/content-versioning/spec.md
 */
final class FileTypeTables {
	/**
	 * The groups of the file, read once per process.
	 *
	 * @var array<string, array<string, array<int|string, string>>>|null
	 */
	private static ?array $tables = null;

	/**
	 * The extension a stored file gets for its MIME type; any type not listed gets `bin`.
	 *
	 * @return array<string, string> MIME type => extension.
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public static function mimeToExtension(): array {
		return array_merge(...array_values(self::groups(name: 'mimeToExtension')));
	}//end mimeToExtension()

	/**
	 * Common extensions that mark a URL as a downloadable file.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public static function commonFileExtensions(): array {
		return array_merge(...array_values(self::groups(name: 'commonFileExtensions')));
	}//end commonFileExtensions()

	/**
	 * One table's groups.
	 *
	 * @param string $name The table: mimeToExtension or commonFileExtensions.
	 *
	 * @return array<string, array<int|string, string>> Group name => its entries.
	 */
	private static function groups(string $name): array {
		if (self::$tables === null) {
			self::$tables = json_decode((string) file_get_contents(__DIR__ . '/file-type-tables.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return self::$tables[$name];
	}//end groups()
}//end class

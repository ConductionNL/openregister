<?php

/**
 * A CSV file without its C0 control bytes, so the spreadsheet reader accepts it.
 *
 * Free text extracted from PDFs often carries bytes such as 0x01 and 0x07. One such byte makes the
 * file look binary (finfo reports application/octet-stream), and PhpSpreadsheet's CSV reader then
 * refuses the whole file as an invalid spreadsheet. Stripping them keeps every row importable;
 * tab, line feed and carriage return stay, as they are CSV structure. UTF-8 multibyte sequences
 * use bytes of 0x80 and up only, so they pass through untouched.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use RuntimeException;

/**
 * Copies a CSV file without its control bytes.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class CsvControlBytes {

	/**
	 * The C0 control bytes and DEL, except tab, line feed and carriage return.
	 */
	public const PATTERN = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

	/**
	 * Bytes read per chunk, so a large import is never held in memory at once.
	 */
	private const CHUNK = 1048576;

	/**
	 * A cleaned temporary copy of the file, or null when the file has no control bytes.
	 *
	 * The caller deletes the copy once it has been read.
	 *
	 * @param string $filePath The CSV file.
	 *
	 * @return array{path: string, removed: int}|null The copy and how many bytes were removed.
	 *
	 * @throws RuntimeException When the file or the copy cannot be opened.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function cleanCopy(string $filePath): ?array {
		if (self::hasControlBytes(filePath: $filePath) === false) {
			return null;
		}

		[$source, $copy, $copyPath] = self::openPair(filePath: $filePath);
		$removed = self::copyWithout(source: $source, copy: $copy);

		fclose($source);
		fclose($copy);

		return ['path' => $copyPath, 'removed' => $removed];
	}//end cleanCopy()

	/**
	 * The open source file, an open temporary copy and the copy's path.
	 *
	 * @param string $filePath The CSV file.
	 *
	 * @return array{0: resource, 1: resource, 2: string}
	 *
	 * @throws RuntimeException When the file or the copy cannot be opened.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function openPair(string $filePath): array {
		$copyPath = tempnam(sys_get_temp_dir(), 'or-csv-');
		$source   = fopen($filePath, 'rb');
		$copy     = false;
		if ($copyPath !== false) {
			$copy = fopen($copyPath, 'wb');
		}

		if ($source === false || $copy === false) {
			throw new RuntimeException('Could not prepare the CSV file for import');
		}

		return [$source, $copy, $copyPath];
	}//end openPair()

	/**
	 * Copy the source into the copy chunk by chunk without its control bytes.
	 *
	 * @param resource $source The open CSV file.
	 * @param resource $copy   The open temporary copy.
	 *
	 * @return int How many bytes were removed.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function copyWithout($source, $copy): int {
		$removed = 0;
		while (feof($source) === false) {
			$chunk = (string) fread($source, self::CHUNK);
			fwrite($copy, (string) preg_replace(self::PATTERN, '', $chunk, -1, $count));
			$removed += $count;
		}

		return $removed;
	}//end copyWithout()

	/**
	 * Whether the file holds at least one control byte.
	 *
	 * @param string $filePath The CSV file.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function hasControlBytes(string $filePath): bool {
		$source = self::openReadable(filePath: $filePath);
		if ($source === false) {
			return false;
		}

		$found = self::scanForControlBytes(source: $source);
		fclose($source);
		return $found;
	}//end hasControlBytes()

	/**
	 * Open a file for reading, or false when it is missing or unreadable.
	 *
	 * @param string $filePath The CSV file.
	 *
	 * @return resource|false
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function openReadable(string $filePath) {
		// A missing or unreadable file holds nothing to strip; the reader
		// that follows refuses it. Asked first so fopen() raises no warning.
		if (is_file($filePath) === false || is_readable($filePath) === false) {
			return false;
		}

		return fopen($filePath, 'rb');
	}//end openReadable()

	/**
	 * Read the open file chunk by chunk until a control byte turns up.
	 *
	 * @param resource $source The open CSV file.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function scanForControlBytes($source): bool {
		$found = false;
		while ($found === false && feof($source) === false) {
			$found = preg_match(self::PATTERN, (string) fread($source, self::CHUNK)) === 1;
		}

		return $found;
	}//end scanForControlBytes()
}//end class

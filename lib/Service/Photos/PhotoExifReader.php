<?php

/**
 * Reads the EXIF of a photo file without changing the file.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

use OCP\Files\File;
use Throwable;

/**
 * Reads EXIF with `exif_read_data` from a read-only stream of the file; the file is never written.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class PhotoExifReader {

	/**
	 * The file's EXIF, flat as `exif_read_data` returns it, with text made valid UTF-8; empty when there is none.
	 *
	 * @param File $file The photo.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function read(File $file): array {
		$stream = self::open(file: $file);
		if ($stream === null) {
			return [];
		}

		return self::utf8(value: self::exifOf(stream: $stream));
	}//end read()

	/**
	 * A read-only stream of the file, or null when EXIF cannot be read from it.
	 *
	 * @param File $file The photo.
	 *
	 * @return mixed The stream resource, or null.
	 */
	private static function open(File $file): mixed {
		if (function_exists('exif_read_data') === false) {
			return null;
		}

		try {
			$stream = $file->fopen('r');
		} catch (Throwable) {
			return null;
		}

		if (is_resource($stream) === false) {
			return null;
		}

		return $stream;
	}//end open()

	/**
	 * The EXIF read from a stream, which is closed afterwards; empty when there is none.
	 *
	 * A damaged EXIF block makes exif_read_data warn; a photo without readable EXIF simply has none.
	 *
	 * @param mixed $stream The open stream resource.
	 *
	 * @return array<string, mixed>
	 */
	private static function exifOf(mixed $stream): array {
		set_error_handler(static fn (): bool => true);
		try {
			$exif = exif_read_data($stream);
		} finally {
			restore_error_handler();
			fclose($stream);
		}

		if (is_array($exif) === false) {
			return [];
		}

		return $exif;
	}//end exifOf()

	/**
	 * The value with every string made valid UTF-8, so it can be stored as JSON.
	 *
	 * @param mixed $value An EXIF value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public static function utf8(mixed $value): mixed {
		if (is_array($value) === true) {
			return array_map(static fn (mixed $item): mixed => self::utf8(value: $item), $value);
		}

		if (is_string($value) === true && mb_check_encoding($value, 'UTF-8') === false) {
			return mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
		}

		return $value;
	}//end utf8()
}//end class

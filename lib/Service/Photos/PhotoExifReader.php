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
		if (function_exists('exif_read_data') === false) {
			return [];
		}

		$stream = $this->openStream(file: $file);
		if ($stream === null) {
			return [];
		}

		$exif = $this->readStream(stream: $stream);
		if (is_array($exif) === false) {
			return [];
		}

		return self::utf8(value: $exif);
	}//end read()

	/**
	 * A read-only stream of the file, or null when it cannot be opened.
	 *
	 * @param File $file The photo.
	 *
	 * @return resource|null
	 */
	private function openStream(File $file): mixed {
		try {
			$stream = $file->fopen('r');
		} catch (Throwable) {
			return null;
		}

		if (is_resource($stream) === false) {
			return null;
		}

		return $stream;
	}//end openStream()

	/**
	 * What `exif_read_data` returns for the stream, which is closed afterwards.
	 *
	 * @param resource $stream A read-only stream of the photo.
	 *
	 * @return mixed The EXIF array, or false when there is none.
	 */
	private function readStream(mixed $stream): mixed {
		// A damaged EXIF block makes exif_read_data warn; a photo without readable EXIF simply has none.
		set_error_handler(static fn (): bool => true);
		try {
			return exif_read_data($stream);
		} finally {
			restore_error_handler();
			fclose($stream);
		}
	}//end readStream()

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

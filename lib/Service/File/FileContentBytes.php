<?php

/**
 * FileContentBytes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * Reads incoming file content without keeping it: its md5, its base64-decoded form and
 * the prefix the executable check reads. A stream is read bounded and rewound.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileContentBytes {

	/**
	 * Number of leading bytes read from a stream resource for the magic-byte
	 * executable check. Executable signatures live at offset 0, so a small
	 * bounded prefix gives full parity with the string path without buffering
	 * the whole file into memory.
	 *
	 * @var int
	 */
	private const EXECUTABLE_MAGIC_BYTE_PREFIX_LENGTH = 512;

	/**
	 * The md5 of incoming content; a stream is hashed chunk by chunk and rewound.
	 *
	 * @param mixed $content A byte string or a readable stream resource
	 *
	 * @return string The md5 hex digest
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function md5Of(mixed $content): string {
		if (is_resource($content) === false) {
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- Md5 is the checksum Nextcloud stores for the file, compared to skip an unchanged write.
			return md5(string: $content);
		}

		$hashContext = hash_init('md5');
		hash_update_stream($hashContext, $content);
		$md5 = hash_final($hashContext);
		rewind($content);

		return $md5;
	}//end md5Of()

	/**
	 * String content decoded when it is base64; a stream resource, or a string
	 * that is not base64 (raw bytes), as given.
	 *
	 * The strict decode answers false for raw bytes; that false must not reach
	 * base64_encode(), which only takes a string (it threw a TypeError, so an
	 * update with raw content always failed with 500).
	 *
	 * @param mixed $content A byte string or a readable stream resource
	 *
	 * @return mixed The content to write
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function decoded(mixed $content): mixed {
		if (is_string($content) === false) {
			return $content;
		}

		$decoded = base64_decode($content, true);
		if ($decoded !== false && base64_encode($decoded) === $content) {
			return $decoded;
		}

		return $content;
	}//end decoded()

	/**
	 * The bytes the executable check reads: a string as given, a stream's bounded prefix.
	 *
	 * Executable signatures live at offset 0, so for a stream only a bounded prefix
	 * is read, and the stream is rewound before writing.
	 *
	 * @param mixed $content A byte string or a readable stream resource
	 *
	 * @return mixed The bytes to check
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function checkBytes(mixed $content): mixed {
		$execCheckBytes = $content;
		if (is_resource($content) === true) {
			$execCheckBytes = (string)fread($content, self::EXECUTABLE_MAGIC_BYTE_PREFIX_LENGTH);
			rewind($content);
		}

		return $execCheckBytes;
	}//end checkBytes()
}//end class

<?php

/**
 * The SHA-256 of a document stream, used to prove a moved copy matches its source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/register-document-store/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use RuntimeException;

/**
 * Hashes a stream to its end and closes it.
 *
 * @spec openspec/changes/register-document-store/specs/file-actions/spec.md
 */
final class DocumentStreamHash {

	/**
	 * The SHA-256 of a stream, read to its end and closed.
	 *
	 * @param resource|false $stream The stream.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the stream cannot be read.
	 *
	 * @spec openspec/changes/register-document-store/specs/file-actions/spec.md
	 */
	public static function sha256($stream): string {
		if (is_resource($stream) === false) {
			throw new RuntimeException('the bytes cannot be read');
		}

		$context = hash_init('sha256');
		hash_update_stream($context, $stream);
		fclose($stream);
		return hash_final($context);
	}//end sha256()
}//end class

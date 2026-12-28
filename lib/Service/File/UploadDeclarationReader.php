<?php

/**
 * UploadDeclarationReader: checks what a chunked upload declares about its file.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;

/**
 * Reads the declared name, size and SHA-256 of an upload and refuses a bad one.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
class UploadDeclarationReader {

	/**
	 * The declared name, size and SHA-256, checked.
	 *
	 * @param array $declared The request body: name, size, sha256.
	 *
	 * @return array{name: string, size: int, sha256: string}
	 *
	 * @throws FileActionRefusal With 400 for a missing name, a size that is not positive or a SHA-256 that is not 64 hex digits.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function check(array $declared): array {
		$name   = trim((string) ($declared['name'] ?? ''));
		if ($name === '' || str_contains($name, '/') === true) {
			throw new FileActionRefusal(message: 'A file name without a slash is required', code: 400);
		}

		$size   = $this->declaredSize(size: ($declared['size'] ?? null));
		$sha256 = strtolower((string) ($declared['sha256'] ?? ''));
		if (preg_match('/^[0-9a-f]{64}$/D', $sha256) !== 1) {
			throw new FileActionRefusal(message: 'sha256 must be the 64 hex digit SHA-256 of the file', code: 400);
		}

		return ['name' => $name, 'size' => $size, 'sha256' => $sha256];
	}//end check()

	/**
	 * The declared size as a positive whole number of bytes; a string of digits counts.
	 *
	 * @param mixed $size The declared size.
	 *
	 * @return int
	 *
	 * @throws FileActionRefusal With 400 when it is not a positive whole number.
	 */
	private function declaredSize(mixed $size): int {
		if (is_string($size) === true && ctype_digit($size) === true) {
			$size = (int) $size;
		}

		if (is_int($size) === false || $size < 1) {
			throw new FileActionRefusal(message: 'size must be a positive whole number of bytes', code: 400);
		}

		return $size;
	}//end declaredSize()
}//end class

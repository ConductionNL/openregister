<?php

/**
 * OpenRegister OOXML package reader, for sanitisation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Exception\SanitizationException;
use ZipArchive;

/**
 * Reads an OOXML package off disk into an in-memory OoxmlPackage.
 *
 * The XLSX and PPTX sanitisers hold one and ask it, instead of reaching a
 * static reader on the package (the read touches the file system).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class OoxmlPackageReader {

	/**
	 * The content types part every OOXML package carries.
	 */
	private const CONTENT_TYPES = '[Content_Types].xml';

	/**
	 * Read a package from disk.
	 *
	 * @param string $path The package file.
	 *
	 * @return OoxmlPackage
	 *
	 * @throws SanitizationException When the file is not a readable OOXML package.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function read(string $path): OoxmlPackage {
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			throw new SanitizationException(reason: SanitizationException::REASON_CORRUPT_ZIP, message: 'Document is not a valid zip package');
		}

		$parts = self::partsOf(zip: $zip);
		$zip->close();

		$package = new OoxmlPackage(parts: $parts);
		if ($package->has(name: self::CONTENT_TYPES) === false) {
			throw new SanitizationException(reason: SanitizationException::REASON_ENCRYPTED, message: 'Document is encrypted or not a valid OOXML package');
		}

		return $package;
	}//end read()

	/**
	 * Every part of an open package by name; the package is closed before an unreadable part is refused.
	 *
	 * @param ZipArchive $zip The open package.
	 *
	 * @return array<string, string> The part bytes by part name.
	 *
	 * @throws SanitizationException When a part cannot be read.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	private static function partsOf(ZipArchive $zip): array {
		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name  = $zip->getNameIndex($index);
			$bytes = $zip->getFromIndex($index);
			if ($name === false || $bytes === false) {
				$zip->close();
				throw new SanitizationException(reason: SanitizationException::REASON_CORRUPT_ZIP, message: 'Document package has an unreadable part');
			}

			$parts[$name] = $bytes;
		}

		return $parts;
	}//end partsOf()
}//end class

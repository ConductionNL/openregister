<?php

/**
 * OpenRegister OdtPackage
 *
 * Zips the parts of an OpenDocument Text file into its package.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

use RuntimeException;
use ZipArchive;

/**
 * The ODT package of a set of parts: a zip whose first entry is the uncompressed `mimetype`.
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */
final class OdtPackage {

	/**
	 * The media type an ODT package declares in its `mimetype` entry.
	 *
	 * @var string
	 */
	public const MEDIA_TYPE = 'application/vnd.oasis.opendocument.text';

	/**
	 * Zip the parts, with the uncompressed `mimetype` entry first.
	 *
	 * @param array<string, string> $parts Part name => XML (or bytes, for a logo or a font).
	 *
	 * @return string The package bytes.
	 *
	 * @throws RuntimeException When the package cannot be written.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function bytes(array $parts): string {
		$path = tempnam(sys_get_temp_dir(), 'openregister_odt_');
		$zip = new ZipArchive();
		if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException('Could not create the ODT package');
		}

		$this->writeParts(zip: $zip, parts: $parts);
		$bytes = (string) file_get_contents($path);
		// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the tempnam() file this method created.
		unlink($path);

		return $bytes;
	}//end bytes()

	/**
	 * Write the uncompressed `mimetype` entry first, then every part, and close the archive.
	 *
	 * @param ZipArchive            $zip   The open archive.
	 * @param array<string, string> $parts Part name => XML.
	 *
	 * @return void
	 */
	private function writeParts(ZipArchive $zip, array $parts): void {
		$zip->addFromString('mimetype', self::MEDIA_TYPE);
		$zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
		foreach ($parts as $name => $xml) {
			$zip->addFromString($name, $xml);
		}

		$zip->close();
	}//end writeParts()
}//end class

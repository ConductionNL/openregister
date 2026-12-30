<?php

/**
 * BaseExportDocuments: the JSON documents in a base export, zipped or not.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use ZipArchive;

/**
 * Every decoded `.json` entry of a zip archive, or the file itself decoded.
 *
 * An instance, not a static helper: it reads a file off disk, so the readers
 * hold one (phpmd StaticAccess).
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseExportDocuments {

	/**
	 * The decoded JSON documents in the file; entries that are not JSON objects or lists are left out.
	 *
	 * @param string $filePath Path to the export on disk.
	 * @param string $product  The product, for the refusal.
	 *
	 * @return list<array<mixed>>
	 *
	 * @throws InvalidArgumentException When the file cannot be read.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function read(string $filePath, string $product): array {
		if (is_file($filePath) === false || is_readable($filePath) === false) {
			throw new InvalidArgumentException('The '.$product.' export "'.basename($filePath).'" cannot be read.');
		}

		$documents = [];
		foreach ($this->rawDocuments(filePath: $filePath) as $document) {
			$decoded = json_decode($document, true);
			if (is_array($decoded) === true) {
				$documents[] = $decoded;
			}
		}

		return $documents;
	}//end read()

	/**
	 * The raw JSON texts in a file: its own text, or every `.json` entry of a zip.
	 *
	 * @param string $filePath The file.
	 *
	 * @return array<int, string> The texts.
	 */
	private function rawDocuments(string $filePath): array {
		$zip = new ZipArchive();
		if ($zip->open($filePath, ZipArchive::RDONLY) !== true) {
			return [(string) file_get_contents($filePath)];
		}

		$raw = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			if (str_ends_with(strtolower((string) $zip->getNameIndex($index)), '.json') === true) {
				$raw[] = (string) $zip->getFromIndex($index);
			}
		}

		$zip->close();

		return $raw;
	}//end rawDocuments()
}//end class

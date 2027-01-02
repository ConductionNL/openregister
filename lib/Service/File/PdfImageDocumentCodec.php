<?php

/**
 * Opens a PDF for an image burn and writes the burned document back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard;
use Throwable;

/**
 * Loads untrusted PDF bytes through the page-tree guard and rebuilds a burned PDF in one revision.
 *
 * Both directions fail closed: bytes that do not load and a document that
 * cannot be written are refused with {@see ImageRegionNotBurnableException}.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class PdfImageDocumentCodec {

	/**
	 * Load the PDF.
	 *
	 * @param string $bytes    The PDF.
	 * @param string $fileName The file, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When it does not load.
	 *
	 * @return PdfImageDecoder The document, with the file it came from.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function load(string $bytes, string $fileName): PdfImageDecoder {
		$doc = false;
		if ($bytes !== '') {
			try {
				$doc = @PdfPageTreeGuard::load(bytes: $bytes);
			} catch (Throwable) {
				$doc = false;
			}
		}

		if (($doc instanceof PDFDoc) === false) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the PDF is corrupt or encrypted.');
		}

		return new PdfImageDecoder(doc: $doc, fileName: $fileName);
	}//end load()

	/**
	 * The burned PDF's bytes, rebuilt.
	 *
	 * @param PdfImageDecoder $pdf The burned PDF.
	 *
	 * @throws ImageRegionNotBurnableException When it cannot be written.
	 *
	 * @return string The bytes.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function serialised(PdfImageDecoder $pdf): string {
		try {
			$serialised = $pdf->doc->to_pdf_file_s(rebuild: true);
		} catch (Throwable) {
			$serialised = false;
		}

		if (is_string($serialised) === false || $serialised === '') {
			throw new ImageRegionNotBurnableException(fileName: $pdf->fileName, reason: 'the burned PDF could not be written.');
		}

		return $serialised;
	}//end serialised()
}//end class

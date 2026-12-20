<?php

/**
 * PdfSanitizerInput
 *
 * The input step of PDF sanitisation: refuses bytes that are not a PDF or are
 * encrypted, and parses the rest through the page-tree guard.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use Throwable;

/**
 * Parses the bytes PdfDocumentSanitizer is asked to clean.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final class PdfSanitizerInput {

	/**
	 * Parse PDF bytes, refusing what is not a PDF and an encrypted PDF.
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return PDFDoc The parsed document.
	 *
	 * @throws SanitizationException When the bytes are not a PDF, are encrypted, or cannot be parsed.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function parse(string $bytes): PDFDoc {
		$this->assertPlainPdf(bytes: $bytes);

		try {
			$doc = PdfPageTreeGuard::load(bytes: $bytes);
		} catch (Throwable $e) {
			$doc = false;
		}

		if ($doc === false) {
			throw new SanitizationException(reason: SanitizationException::REASON_INTERNAL, message: 'The PDF could not be parsed');
		}

		return $doc;

	}//end parse()

	/**
	 * Refuse bytes that are not a PDF, and an encrypted PDF.
	 *
	 * @param string $bytes The candidate PDF.
	 *
	 * @return void
	 *
	 * @throws SanitizationException When the bytes are not a PDF or are encrypted.
	 */
	private function assertPlainPdf(string $bytes): void {
		if (str_starts_with(ltrim($bytes), '%PDF') === false) {
			throw new SanitizationException(reason: SanitizationException::REASON_UNSUPPORTED_MIME, message: 'The bytes are not a PDF');
		}

		if (preg_match('#/Encrypt\s*(\d+\s+\d+\s+R|<<)#', $bytes) === 1) {
			throw new SanitizationException(
				reason: SanitizationException::REASON_ENCRYPTED,
				message: 'The PDF is encrypted; decrypt it before sanitising'
			);
		}

	}//end assertPlainPdf()
}//end class

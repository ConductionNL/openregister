<?php

/**
 * PdfInputProbe
 *
 * The checks a PDF passes before it is redacted: not encrypted, and with a
 * text layer to redact.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use Psr\Log\LoggerInterface;

/**
 * Probes a PDF's bytes before redaction.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class PdfInputProbe {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse PDFs that cannot be anonymised by byte replacement.
	 *
	 * Encrypted PDFs carry an `/Encrypt N G R` indirect reference in the
	 * trailer dictionary. SAPP cannot byte-replace, and smalot cannot
	 * extract, an encrypted PDF without the password, which is out of scope
	 * for v1, so it is refused up front with the caller-correctable
	 * REASON_ENCRYPTED_PDF (HTTP 422). The `\s+\d+\s+\d+\s+R` form matches the
	 * trailer's indirect reference and avoids false positives from the
	 * literal string inside a content stream. Image-only scans defer to the
	 * `ocr-document-scanning` capability rather than producing an empty
	 * no-op output.
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the PDF is encrypted, unparsable or has no text layer.
	 *
	 * @return void
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function assertTextLayer(string $content): void {
		$this->assertNotEncrypted(content: $content);

		if (trim($this->extractText(content: $content)) === '') {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_TEXT_LAYER_MISSING,
				message: 'PDF has no extractable text layer; defer to OCR',
				diagnostic: ['stage' => 'input.text_layer_probe']
			);
		}
	}//end assertTextLayer()

	/**
	 * Refuse an encrypted PDF: decryption is out of scope.
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the PDF is encrypted.
	 *
	 * @return void
	 */
	private function assertNotEncrypted(string $content): void {
		if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $content) === 1) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_ENCRYPTED_PDF,
				message: 'PDF is encrypted; decryption is out of scope (v1)',
				diagnostic: ['stage' => 'input.encryption_probe']
			);
		}
	}//end assertNotEncrypted()

	/**
	 * Extract the text layer of a PDF for the pre-dispatch probe.
	 *
	 * The smalot parser rejects encrypted/secured PDFs with a message rather
	 * than a typed exception; that maps to the caller-correctable 422.
	 * Everything else is a genuine input-parse failure (500).
	 *
	 * @param string $content The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When the parser fails.
	 *
	 * @return string The extracted text.
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function extractText(string $content): string {
		try {
			return (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $content);
		} catch (\Throwable $e) {
			throw $this->readFailure(e: $e);
		}
	}//end extractText()

	/**
	 * The anonymisation failure for a PDF the parser could not read: encrypted, or otherwise unreadable.
	 *
	 * @param \Throwable $e What the parser threw.
	 *
	 * @return PdfAnonymisationException The failure to throw.
	 */
	private function readFailure(\Throwable $e): PdfAnonymisationException {
		[$reason, $message, $stage] = [
			PdfAnonymisationException::REASON_INTERNAL_ERROR,
			'smalot/pdfparser failed on input PDF',
			'input.text_layer_probe',
		];
		if (preg_match('/secured|encrypt/i', $e->getMessage()) === 1) {
			[$reason, $message, $stage] = [
				PdfAnonymisationException::REASON_ENCRYPTED_PDF,
				'PDF is encrypted; decryption is out of scope (v1)',
				'input.encryption_probe',
			];
		}

		return new PdfAnonymisationException(reason: $reason, message: $message, diagnostic: ['stage' => $stage], previous: $e);
	}//end readFailure()

}//end class

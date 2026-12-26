<?php

/**
 * PdfDocumentSanitizer
 *
 * The per-file entry point for sanitising a PDF, beside
 * {@see OfficeDocumentSanitizer} for office documents. One pass removes the
 * /Info identity fields and XMP identity namespaces (the scope of
 * {@see Pdf\PdfMetadataSanitizer}), annotations, embedded files, JavaScript,
 * /OpenAction and /AA, and writes the result as one full save of the objects
 * still referenced, so earlier revisions and orphaned objects are gone. Page
 * content is not touched. In a PDF/A-3 document an attachment declared
 * /AFRelationship /Source or /Data is kept with its /AF association and
 * listed in the report. An encrypted PDF is refused, never half-processed.
 *
 * The source file is never changed: the result is a temporary file the caller
 * stores where it wants.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sanitises one PDF into a temporary file.
 */
class PdfDocumentSanitizer {

	public const MIME = 'application/pdf';

	/**
	 * Constructor.
	 *
	 * @param PdfSanitizerFiles      $files      Reads the PDF and writes the temporary clean file.
	 * @param PdfMetadataSanitizer   $metadata    Strips /Info and XMP identity fields.
	 * @param LoggerInterface        $logger      The log.
	 * @param PdfPayloadStripper     $payload     Strips annotations, embedded files, JavaScript and actions.
	 * @param PdfReachableSerialiser $serialiser  Writes the full save.
	 */
	public function __construct(
		private readonly PdfSanitizerFiles $files,
		private readonly PdfMetadataSanitizer $metadata,
		private readonly LoggerInterface $logger,
		private readonly PdfPayloadStripper $payload = new PdfPayloadStripper(),
		private readonly PdfReachableSerialiser $serialiser = new PdfReachableSerialiser(),
	) {
	}//end __construct()

	/**
	 * Whether this sanitiser handles a MIME type.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool True for a PDF.
	 */
	public function isSanitizable(string $mimeType): bool {
		return $mimeType === self::MIME;

	}//end isSanitizable()

	/**
	 * Sanitise a stored PDF into a temporary file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return PdfSanitizationResult The temporary file and the report.
	 *
	 * @throws SanitizationException When the file is not a PDF, is encrypted, or cannot be sanitised.
	 */
	public function sanitize(int $fileId): PdfSanitizationResult {
		[$clean, $report] = $this->sanitizeBytes(bytes: $this->files->read(fileId: $fileId));
		$tempPath = $this->files->writeTemporary(clean: $clean);

		$this->logger->info(
			message: '[PdfDocumentSanitizer] PDF sanitised',
			context: ['fileId' => $fileId, 'counts' => $report->jsonSerialize()]
		);

		return new PdfSanitizationResult(path: $tempPath, report: $report);

	}//end sanitize()



	/**
	 * Sanitise PDF bytes, for a caller that holds the bytes rather than a file
	 * (a final artifact before it is stored).
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return array{0: string, 1: PdfSanitizationReport} The sanitised bytes and the report.
	 *
	 * @throws SanitizationException When the PDF is encrypted or cannot be sanitised.
	 */
	public function sanitizeBytes(string $bytes): array {
		$doc = $this->parse(bytes: $bytes);

		try {
			$metadata = $this->metadata->sanitize(doc: $doc);
			$stripped = $this->payload->strip(doc: $doc, isPdfA3: PdfPayloadStripper::declaresPdfA3(bytes: $bytes));
			$clean = $this->serialiser->serialise(doc: $doc);
		} catch (Throwable $e) {
			throw new SanitizationException(reason: SanitizationException::REASON_INTERNAL, message: 'PDF sanitisation failed', previous: $e);
		}

		return [$clean, new PdfSanitizationReport(metadata: $metadata, payload: $stripped)];

	}//end sanitizeBytes()

	/**
	 * Parse PDF bytes, refusing what is not a PDF and an encrypted PDF.
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return PDFDoc The parsed document.
	 *
	 * @throws SanitizationException When the bytes are not a PDF, are encrypted, or cannot be parsed.
	 */
	private function parse(string $bytes): PDFDoc {
		self::assertPlainPdf(bytes: $bytes);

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
	private static function assertPlainPdf(string $bytes): void {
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

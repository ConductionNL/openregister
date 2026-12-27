<?php

/**
 * PdfDocumentCodec
 *
 * Loads PDF bytes into a SAPP document and serialises it back, refusing with
 * a PdfAnonymisationException when SAPP fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and writes the SAPP document of a PDF anonymisation run.
 *
 * Every failure is an internal-error PdfAnonymisationException with the stage
 * in its diagnostic, so the controller layer maps it to an HTTP status.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class PdfDocumentCodec {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger passed to the metadata sanitizer.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load PDF bytes into a SAPP document.
	 *
	 * @param string $pdfBytes Raw input PDF bytes.
	 *
	 * @return PDFDoc The loaded document.
	 *
	 * @throws PdfAnonymisationException When SAPP cannot load the bytes.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function load(string $pdfBytes): PDFDoc {
		try {
			$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
		} catch (Throwable $e) {
			throw self::loadFailure(message: 'Failed to load PDF via SAPP', previous: $e);
		}

		if ($doc === false) {
			throw self::loadFailure(message: 'SAPP returned false on PDFDoc::from_string');
		}

		return $doc;
	}//end load()

	/**
	 * Serialise the document with rebuild=true per the SAPP contract.
	 *
	 * Incremental mode produces an unopenable PDF once _pdf_objects is
	 * populated by replace_text_in_document. `to_pdf_file_s()` is the
	 * string-returning sibling of `to_pdf_file_b()` (calls `get_raw()` on the
	 * underlying Buffer); `Buffer::__toString()` returns a `debug_var()`
	 * dump, NOT the raw bytes.
	 *
	 * @param PDFDoc $doc The replaced document.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws PdfAnonymisationException When SAPP returns nothing.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function serialise(PDFDoc $doc): string {
		$serialised = $doc->to_pdf_file_s(rebuild: true);
		if ($serialised === false || $serialised === '') {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'SAPP to_pdf_file_s returned false/empty',
				diagnostic: ['stage' => 'serialise']
			);
		}

		return $serialised;
	}//end serialise()

	/**
	 * Strip the /Info dictionary and XMP metadata from PDF bytes.
	 *
	 * Fails closed: when the PDF library cannot reparse or reserialise the
	 * bytes, the unsanitised input (which still carries the original
	 * document metadata) is never returned.
	 *
	 * @param string            $pdfBytes PDF bytes, typically the output of {@see replaceInPdf()}.
	 * @param MetadataMask|null $mask     An anonymisation run's substitution map: descriptive fields are masked, not stripped.
	 *
	 * @return string The re-serialised PDF without document metadata.
	 *
	 * @throws PdfAnonymisationException When the bytes cannot be reparsed or the serialised result is empty.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 */
	public function withoutMetadata(string $pdfBytes, ?MetadataMask $mask = null): string {
		$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
		if ($doc === false) {
			throw self::internalError(message: 'SAPP failed to reparse replaced PDF for metadata sanitisation', stage: 'sanitize.reparse');
		}

		(new PdfMetadataSanitizer(logger: $this->logger))->sanitize(doc: $doc, mask: $mask);
		$serialised = $doc->to_pdf_file_s(rebuild: true);
		if ($serialised === false || $serialised === '') {
			throw self::internalError(message: 'SAPP serialise after metadata sanitisation returned empty', stage: 'sanitize.serialise');
		}

		return $serialised;
	}//end withoutMetadata()

	/**
	 * An internal-error refusal at the load stage.
	 *
	 * @param string         $message  What failed.
	 * @param Throwable|null $previous The cause, when there is one.
	 *
	 * @return PdfAnonymisationException The refusal to throw.
	 */
	private static function loadFailure(string $message, ?Throwable $previous=null): PdfAnonymisationException {
		return new PdfAnonymisationException(
			reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
			message: $message,
			diagnostic: ['stage' => 'load'],
			previous: $previous
		);
	}//end loadFailure()

	/**
	 * An internal-error refusal at a named stage.
	 *
	 * @param string $message What failed.
	 * @param string $stage   The diagnostic stage.
	 *
	 * @return PdfAnonymisationException The refusal to throw.
	 */
	private static function internalError(string $message, string $stage): PdfAnonymisationException {
		return new PdfAnonymisationException(
			reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
			message: $message,
			diagnostic: ['stage' => $stage]
		);
	}//end internalError()
}//end class

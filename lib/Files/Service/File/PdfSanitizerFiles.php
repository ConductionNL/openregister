<?php

/**
 * PdfSanitizerFiles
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

use OCA\OpenRegister\Exception\SanitizationException;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use Throwable;

/**
 * Reads the PDF a sanitiser works on and writes its result to a temporary file.
 */
class PdfSanitizerFiles {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder  $rootFolder  Resolves a file id to its file.
	 * @param ITempManager $tempManager Hands out the temporary file for the clean PDF.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ITempManager $tempManager,
	) {
	}//end __construct()

	/**
	 * The bytes of a stored PDF.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws SanitizationException When the file is missing, not a PDF, or cannot be read.
	 */
	public function read(int $fileId): string {
		$file = ($this->rootFolder->getById($fileId)[0] ?? null);
		if (($file instanceof File) === false || $file->getMimeType() !== PdfDocumentSanitizer::MIME) {
			throw new SanitizationException(reason: SanitizationException::REASON_UNSUPPORTED_MIME, message: 'Sanitisation target is not a PDF file');
		}

		try {
			return (string) $file->getContent();
		} catch (Throwable $e) {
			throw new SanitizationException(reason: SanitizationException::REASON_INTERNAL, message: 'Could not read the PDF', previous: $e);
		}

	}//end read()

	/**
	 * Write the sanitised bytes to a new temporary file.
	 *
	 * @param string $clean The sanitised PDF.
	 *
	 * @return string The temporary file's path.
	 *
	 * @throws SanitizationException When no temporary file can be written.
	 */
	public function writeTemporary(string $clean): string {
		$tempPath = $this->tempManager->getTemporaryFile('.pdf');
		if ($tempPath === false || file_put_contents($tempPath, $clean) === false) {
			throw new SanitizationException(
				reason: SanitizationException::REASON_INTERNAL,
				message: 'Could not write the sanitised PDF to a temporary file'
			);
		}

		return $tempPath;

	}//end writeTemporary()
}//end class

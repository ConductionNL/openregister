<?php

/**
 * OpenRegister PdfAnonymisationFailure
 *
 * Maps a PDF anonymisation failure to its JSON answer and logs its reason and
 * PII-free diagnostic. The log line keeps the controller's prefix.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
/**
 * The answer and log line of a failed PDF anonymisation.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final class PdfAnonymisationFailure {
	/**
	 * Bundle the collaborators.
	 *
	 * @param LoggerInterface $logger Where the failure is logged.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Map a PDF anonymisation failure to its response (pdf-anonymisation spec).
	 *
	 * The reasons encrypted_pdf and text_layer_missing are caller-correctable (422); validation_failed,
	 * internal_error and anything else are pipeline failures (500). The exception's diagnostic
	 * surface is PII-free by construction and is the only detail forwarded (ADR-005).
	 *
	 * @param PdfAnonymisationException $exception The failure.
	 * @param int                       $fileId    The file id.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function respond(PdfAnonymisationException $exception, int $fileId): JSONResponse {
		$reason = $exception->getReason();
		$this->logPdfFailure(exception: $exception, fileId: $fileId);

		return new JSONResponse(
			data: ['success' => false, 'error' => 'pdf_anonymisation_failed', 'reason' => $reason, 'details' => $exception->getDiagnostic()],
			statusCode: self::pdfFailureStatus(reason: $reason)
		);
	}//end respond()

	/**
	 * Log a PDF anonymisation failure with its reason and PII-free diagnostic.
	 *
	 * @param PdfAnonymisationException $exception The failure.
	 * @param int                       $fileId    The file id.
	 *
	 * @return void
	 */
	private function logPdfFailure(PdfAnonymisationException $exception, int $fileId): void {
		$this->logger->error(
			message: '[FileTextController] PDF anonymisation failed',
			context: [
				'file'       => __FILE__,
				'line'       => __LINE__,
				'file_id'    => $fileId,
				'reason'     => $exception->getReason(),
				'diagnostic' => $exception->getDiagnostic(),
			]
		);
	}//end logPdfFailure()

	/**
	 * The HTTP status of a PDF anonymisation failure: 422 when the caller can correct it, else 500.
	 *
	 * @param string $reason The failure reason.
	 *
	 * @return int The status.
	 */
	private static function pdfFailureStatus(string $reason): int {
		if ($reason === PdfAnonymisationException::REASON_ENCRYPTED_PDF
			|| $reason === PdfAnonymisationException::REASON_TEXT_LAYER_MISSING
		) {
			return Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end pdfFailureStatus()
}//end class

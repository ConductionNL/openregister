<?php

/**
 * OpenRegister record PDF refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The refusals of the single record PDF export and its download file name.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfRefusals {
	/**
	 * Bundle the logger.
	 *
	 * @param LoggerInterface $logger Logs an unexpected failure.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The 401 for a request without a signed-in user.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function notAuthenticated(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
	}//end notAuthenticated()

	/**
	 * The 404 for a register, schema or record the user cannot reach.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function notFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Record not found'], statusCode: Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * The response for a failed export: 404 for an unreachable register, schema
	 * or record, the office-server notice, else a logged 500.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function forFailure(Throwable $error): JSONResponse {
		if ($error instanceof RegisterNotFoundException || $error instanceof SchemaNotInRegisterException || $error instanceof DoesNotExistException) {
			return $this->notFound();
		}

		if ($error instanceof OfficeServerRequiredException) {
			return new JSONResponse(data: $error->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		$this->logger->error(message: '[RecordPdfController] Record PDF export failed', context: ['exception' => $error]);
		return new JSONResponse(data: ['error' => 'The record could not be exported.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end forFailure()

	/**
	 * The PDF as a download named after the record.
	 *
	 * @param string      $pdf  The PDF bytes.
	 * @param string|null $name The record's name.
	 * @param string      $id   The record's id.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function download(string $pdf, ?string $name, string $id): DataDownloadResponse {
		return new DataDownloadResponse($pdf, $this->filename(name: $name, id: $id), 'application/pdf');
	}//end download()

	/**
	 * The download's file name: the record's name, else its id, as safe characters.
	 *
	 * @param string|null $name The record's name.
	 * @param string      $id   The record's id.
	 *
	 * @return string The file name, ending in .pdf.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function filename(?string $name, string $id): string {
		$base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($name ?? '')), '-.');
		if ($base === '') {
			$base = (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $id);
		}

		return substr($base, 0, 120) . '.pdf';
	}//end filename()
}//end class

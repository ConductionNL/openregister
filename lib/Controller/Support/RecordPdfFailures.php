<?php

/**
 * OpenRegister RecordPdfFailures
 *
 * Maps a failed record PDF export to its response.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The refusals of the record PDF export: 404 for anything the user cannot
 * reach, the office-server notice, else a logged 500.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfFailures {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a failed export.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	public function responseFor(Throwable $error): JSONResponse {
		if ($error instanceof RegisterNotFoundException || $error instanceof SchemaNotInRegisterException || $error instanceof DoesNotExistException) {
			return $this->notFound();
		}

		if ($error instanceof OfficeServerRequiredException) {
			return new JSONResponse(data: $error->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		$this->logger->error(message: '[RecordPdfController] Record PDF export failed', context: ['exception' => $error]);
		return new JSONResponse(data: ['error' => 'The record could not be exported.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end responseFor()

	/**
	 * The 404 for a register, schema or record the user cannot reach.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function notFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Record not found'], statusCode: Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * The 401 for a request without a signed-in user.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function unauthenticated(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
	}//end unauthenticated()
}//end class

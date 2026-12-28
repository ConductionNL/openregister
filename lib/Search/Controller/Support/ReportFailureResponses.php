<?php

/**
 * ReportFailureResponses — the JSON answers for a report that could not be loaded or rendered.
 *
 * A missing dashboard is a 404, a validation error is a 422 with its message,
 * a format that needs an office server says so, and anything else is a 500 with
 * a generic message while the detail goes to the log. Split out of ReportsController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Builds the failure answers of the reports API.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
 */
class ReportFailureResponses {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Records the detail of a failure the caller only sees as generic.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The response to a dashboard that could not be loaded.
	 *
	 * @param string     $identifier The dashboard identifier.
	 * @param \Throwable $error      Why loading failed.
	 *
	 * @return JSONResponse 404 for an unknown dashboard, a generic 500 otherwise.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
	 */
	public function loadFailureResponse(string $identifier, \Throwable $error): JSONResponse {
		if ($error instanceof DoesNotExistException) {
			return $this->notFoundResponse(identifier: $identifier);
		}

		// SECURITY: log internal exception detail (file paths, SQL
		// fragments, library state) and return a generic message.
		$this->logger->error(
			message: '[ReportsController] Failed to load dashboard',
			context: ['identifier' => $identifier, 'error' => $error->getMessage()]
		);
		return new JSONResponse(
			data: ['error' => 'Failed to load dashboard'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end loadFailureResponse()

	/**
	 * The 404 for an unknown dashboard.
	 *
	 * @param string $identifier The dashboard identifier.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
	 */
	public function notFoundResponse(string $identifier): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Dashboard not found', 'identifier' => $identifier],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFoundResponse()

	/**
	 * The response to a render that failed.
	 *
	 * @param ReportRenderRequest $request The identifier and format.
	 * @param \Throwable          $error   Why rendering failed.
	 *
	 * @return JSONResponse 422 for a validation error, 501 without an office server, a generic 500 otherwise.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
	 */
	public function renderFailureResponse(ReportRenderRequest $request, \Throwable $error): JSONResponse {
		if ($error instanceof InvalidArgumentException) {
			// Validation errors are safe to return verbatim (the caller
			// controls the input that triggered them).
			return new JSONResponse(
				data: ['error' => $error->getMessage()],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		if ($error instanceof OfficeServerRequiredException) {
			return new JSONResponse(data: $error->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		return $this->unexpectedFailure(request: $request, error: $error);
	}//end renderFailureResponse()

	/**
	 * Log a render that failed unexpectedly and answer a generic 500.
	 *
	 * @param ReportRenderRequest $request The identifier and format.
	 * @param \Throwable          $error   Why rendering failed.
	 *
	 * @return JSONResponse
	 */
	private function unexpectedFailure(ReportRenderRequest $request, \Throwable $error): JSONResponse {
		$this->logger->error(
			message: '[ReportsController] Render failed',
			context: ['identifier' => $request->identifier, 'format' => $request->format, 'error' => $error->getMessage()]
		);
		return new JSONResponse(
			data: ['error' => 'Render failed; see server logs for details'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end unexpectedFailure()
}//end class

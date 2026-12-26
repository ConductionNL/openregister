<?php

/**
 * OpenRegister report render failures
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * The failure answers of ReportsController: a dashboard not found, one that could not be loaded, and a failed render.
 *
 * Internal detail is logged, never answered.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
 */
final class ReportRenderFailures {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the internal detail of a failure.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The 404 for an unknown dashboard.
	 *
	 * @param string $identifier The dashboard identifier.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
	 */
	public function notFound(string $identifier): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Dashboard not found', 'identifier' => $identifier],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFound()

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
	public function loadFailure(string $identifier, \Throwable $error): JSONResponse {
		if ($error instanceof DoesNotExistException) {
			return $this->notFound(identifier: $identifier);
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
	}//end loadFailure()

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
	public function renderFailure(ReportRenderRequest $request, \Throwable $error): JSONResponse {
		$answer = self::callerFailure(error: $error);
		if ($answer !== null) {
			return $answer;
		}

		$this->logger->error(
			message: '[ReportsController] Render failed',
			context: ['identifier' => $request->identifier, 'format' => $request->format, 'error' => $error->getMessage()]
		);
		return new JSONResponse(
			data: ['error' => 'Render failed; see server logs for details'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end renderFailure()

	/**
	 * The answer to a render failure the caller can act on, or null for an internal one.
	 *
	 * @param \Throwable $error Why rendering failed.
	 *
	 * @return JSONResponse|null 422 for a validation error, 501 without an office server, null otherwise.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
	 */
	private static function callerFailure(\Throwable $error): ?JSONResponse {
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

		return null;
	}//end callerFailure()
}//end class

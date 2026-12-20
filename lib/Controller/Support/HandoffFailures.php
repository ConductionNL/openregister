<?php

/**
 * OpenRegister HandoffFailures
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

use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The answers of the handoff endpoints when a handoff is refused or fails:
 * a missing provider is a 409, an undeclared handoff or an unseen object a
 * 404, a denial a 403, anything else a logged generic 500.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffFailures {
	/**
	 * The generic 500 message per endpoint.
	 *
	 * @var array<string, string>
	 */
	private const INTERNAL_ERROR_MESSAGES = [
		'availability' => 'Handoff availability failed.',
		'execute' => 'Handoff execution failed.',
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs an unexpected failure.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Map a handoff refusal: a missing provider is a machine-readable conflict
	 * with current install state, never a 5xx; anything else is not declared.
	 *
	 * @param HandoffException $e The refusal.
	 *
	 * @return JSONResponse 409 or 404.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function refusal(HandoffException $e): JSONResponse {
		if ($e->getErrorCode() === HandoffException::PROVIDER_UNAVAILABLE) {
			return new JSONResponse(
				data: ['error' => HandoffException::PROVIDER_UNAVAILABLE, 'message' => $e->getMessage()],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		return new JSONResponse(
			data: ['error' => HandoffException::NOT_DECLARED, 'message' => $e->getMessage()],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end refusal()

	/**
	 * Map a failure shared by both endpoints: 403, 404, or a logged 500.
	 *
	 * @param Throwable $e         The failure.
	 * @param string    $operation The endpoint: availability or execute.
	 *
	 * @return JSONResponse 403, 404 or 500.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function failure(Throwable $e, string $operation): JSONResponse {
		if ($e instanceof NotAuthorizedException) {
			return new JSONResponse(data: ['error' => 'forbidden', 'message' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($e instanceof DoesNotExistException) {
			return $this->objectNotFound();
		}

		return $this->internalError(e: $e, operation: $operation);
	}//end failure()

	/**
	 * The 404 for a source object that does not exist or cannot be seen.
	 *
	 * @return JSONResponse 404.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function objectNotFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'not-found', 'message' => 'Object not found.'], statusCode: Http::STATUS_NOT_FOUND);
	}//end objectNotFound()

	/**
	 * Log an unexpected failure and answer a generic 500.
	 *
	 * @param Throwable $e         The failure.
	 * @param string    $operation The endpoint: availability or execute.
	 *
	 * @return JSONResponse 500.
	 */
	private function internalError(Throwable $e, string $operation): JSONResponse {
		$this->logger->error(
			message: '[HandoffController] ' . $operation . ' failed: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e]
		);
		return new JSONResponse(
			data: ['error' => 'internal', 'message' => self::INTERNAL_ERROR_MESSAGES[$operation]],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end internalError()
}//end class

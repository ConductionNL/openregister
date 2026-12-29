<?php

/**
 * OpenRegister watcher responses
 *
 * The HTTP answers the object watcher endpoints give besides the subscription
 * itself: an empty success, the refusals, and the logged generic failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Empty success, refusals and the generic failure of the watcher endpoints.
 *
 * An unexpected failure is logged with its exception and answered with a
 * generic 500, so internals never reach the caller.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
 */
final class WatcherResponses {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for unexpected failures.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The empty answer of a successful unwatch or remove.
	 *
	 * @return JSONResponse A 204 without a body.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function noContent(): JSONResponse {
		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}//end noContent()

	/**
	 * The refusal of a subscription change the caller may not make.
	 *
	 * @param NotAuthorizedException $exception The refusal from the watcher service.
	 *
	 * @return JSONResponse A 403 carrying the refusal's message.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function forbidden(NotAuthorizedException $exception): JSONResponse {
		return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
	}//end forbidden()

	/**
	 * The refusal of a subscription for a uid that names no user.
	 *
	 * @return JSONResponse A 400.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function unknownUser(): JSONResponse {
		return new JSONResponse(['message' => 'Unknown user'], Http::STATUS_BAD_REQUEST);
	}//end unknownUser()

	/**
	 * Log an unexpected failure and return a generic error.
	 *
	 * @param Throwable $exception The failure.
	 * @param string    $context   Short label for the log line.
	 *
	 * @return JSONResponse A generic 500.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function unexpected(Throwable $exception, string $context): JSONResponse {
		$this->logger->error(
			message: '[ObjectWatchersController] ' . $context . ': ' . $exception->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception]
		);

		return new JSONResponse(
			['message' => 'Could not complete the watcher request'],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end unexpected()
}//end class

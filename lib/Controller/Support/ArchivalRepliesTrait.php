<?php

/**
 * OpenRegister archival replies trait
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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The refusals and plain answers the archival routes share, used as `self::`.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
trait ArchivalRepliesTrait {

	/**
	 * An error body with a status.
	 *
	 * @param string $error  The message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function error(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end error()

	/**
	 * The 404 for a destruction list that does not exist.
	 *
	 * @return JSONResponse
	 */
	private static function listNotFound(): JSONResponse {
		return self::error(error: 'Destruction list not found', status: Http::STATUS_NOT_FOUND);
	}//end listNotFound()

	/**
	 * The 401 for a caller who is not signed in.
	 *
	 * @return JSONResponse
	 */
	private static function notAuthenticated(): JSONResponse {
		return self::error(error: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
	}//end notAuthenticated()

	/**
	 * The answer of a listing while no destruction-list register and schema are configured.
	 *
	 * @param array<string,mixed> $empty The listing's empty fields, in the order the response lists them.
	 *
	 * @return JSONResponse A 200 saying the listing is not configured.
	 */
	private static function notConfigured(array $empty): JSONResponse {
		return new JSONResponse(
			data: array_merge(
				$empty,
				[
					'configured' => false,
					'error' => 'No destruction list register and schema are configured',
				]
			),
			statusCode: Http::STATUS_OK
		);
	}//end notConfigured()
}//end class

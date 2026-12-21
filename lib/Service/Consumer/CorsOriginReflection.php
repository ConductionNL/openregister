<?php

/**
 * OpenRegister CORS Origin Reflection
 *
 * Reflects the request's Origin onto a public API response, refusing credentialed CORS.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

use OC\AppFramework\Middleware\Security\Exceptions\SecurityException;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Adds Access-Control-Allow-Origin for the request's Origin, never with credentials.
 *
 * Moved out of AuthorizationService::corsAfterController(), which delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class CorsOriginReflection {

	/**
	 * Add CORS headers to a controller result.
	 *
	 * @param IRequest $request  The incoming request
	 * @param Response $response The outgoing response
	 *
	 * @return Response The updated response.
	 *
	 * @throws SecurityException If CSRF-unsafe headers are detected.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function apply(IRequest $request, Response $response): Response {
		$origin = $request->getHeader('Origin');
		if (empty($origin) === false) {
			foreach ($response->getHeaders() as $header => $value) {
				if (strtolower(string: $header) === 'access-control-allow-credentials'
					&& strtolower(string: trim(string: $value)) === 'true'
				) {
					$msg = 'Access-Control-Allow-Credentials must not be set to true in order to prevent CSRF';
					throw new SecurityException($msg);
				}
			}

			$response->addHeader('Access-Control-Allow-Origin', $origin);
		}

		return $response;
	}//end apply()
}//end class

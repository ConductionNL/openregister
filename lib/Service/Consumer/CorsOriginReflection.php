<?php

/**
 * Reflects a request's Origin onto a controller response, refusing credentialed CORS.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-3/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

use OC\AppFramework\Middleware\Security\Exceptions\SecurityException;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Adds `Access-Control-Allow-Origin` for a request that carries an Origin.
 *
 * A response that already allows credentials is refused instead: reflecting
 * any origin together with credentials would let every site make
 * authenticated requests (CSRF).
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-3/tasks.md#task-5
 */
final class CorsOriginReflection {

	/**
	 * Add the CORS origin header to a controller result.
	 *
	 * @param IRequest $request  The incoming request.
	 * @param Response $response The outgoing response.
	 *
	 * @return Response The updated response.
	 *
	 * @throws SecurityException If the response allows credentials.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-3/tasks.md#task-5
	 */
	public function apply(IRequest $request, Response $response): Response {
		$origin = $request->getHeader('Origin');
		if (empty($origin) === true) {
			return $response;
		}

		foreach ($response->getHeaders() as $header => $value) {
			if (strtolower(string: $header) === 'access-control-allow-credentials'
				&& strtolower(string: trim(string: $value)) === 'true'
			) {
				throw new SecurityException('Access-Control-Allow-Credentials must not be set to true in order to prevent CSRF');
			}
		}

		$response->addHeader('Access-Control-Allow-Origin', $origin);

		return $response;
	}//end apply()
}//end class

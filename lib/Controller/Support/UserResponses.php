<?php

/**
 * OpenRegister user API responses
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

use OCA\OpenRegister\Service\SecurityHeadersInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds the security-headed JSON responses of the user API.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class UserResponses {
	/**
	 * The brute-force throttle action of the app's password login.
	 */
	public const LOGIN_THROTTLE_ACTION = 'openregister_login';

	/**
	 * Constructor.
	 *
	 * @param SecurityHeadersInterface $securityService Adds the security headers.
	 */
	public function __construct(
		private readonly SecurityHeadersInterface $securityService,
	) {
	}//end __construct()

	/**
	 * A JSON response with the security headers applied.
	 *
	 * @param mixed $data       The response body.
	 * @param int   $statusCode The HTTP status code.
	 *
	 * @return JSONResponse The response.
	 */
	public function secured(mixed $data, int $statusCode=200): JSONResponse {
		$response = new JSONResponse(data: $data, statusCode: $statusCode);
		return $this->securityService->addSecurityHeaders(response: $response);
	}//end secured()

	/**
	 * The `{error: message}` response with the security headers applied.
	 *
	 * @param string $message    The error message.
	 * @param int    $statusCode The HTTP status code.
	 *
	 * @return JSONResponse The response.
	 */
	public function error(string $message, int $statusCode): JSONResponse {
		return $this->secured(data: ['error' => $message], statusCode: $statusCode);
	}//end error()

	/**
	 * The refused-login response: the wrong-password answer, throttled.
	 *
	 * Every refusal after the password check (wrong password, disabled
	 * account, second factor) answers with this one body and status, so the
	 * answer never confirms a password; the real reason goes to the log and
	 * the failed-attempt record only.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
	 */
	public function refusedLogin(): JSONResponse {
		$response = new JSONResponse(data: ['error' => 'Invalid username or password'], statusCode: 401);
		$response->throttle(['action' => self::LOGIN_THROTTLE_ACTION]);
		return $this->securityService->addSecurityHeaders(response: $response);
	}//end refusedLogin()
}//end class

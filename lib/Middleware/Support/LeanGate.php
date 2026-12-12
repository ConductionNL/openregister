<?php

/**
 * Decides whether the lean entry point serves a request or hands it to the normal stack (ADR-015 rule 5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

/**
 * Pure decision over what the entry point has read: the route, the credential, the flags, the instance state
 * and, for a write, whether the object write listeners match what the full stack recorded.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanGate {

	/**
	 * App config key that switches the lean entry point on (`'1'`).
	 */
	public const FLAG_ENABLED = 'lean_api_enabled';

	/**
	 * App config key that additionally lets the lean entry point serve creates (`'1'`).
	 */
	public const FLAG_CREATE = 'lean_api_create';

	/**
	 * Whether the credential is a consumer JWT: a Bearer token of three dot-separated parts.
	 *
	 * @param string $authorization The Authorization header, empty when absent.
	 *
	 * @return bool True for a Bearer JWT.
	 */
	public static function isBearerJwt(string $authorization): bool {
		if (str_starts_with($authorization, 'Bearer ') === false) {
			return false;
		}

		return count(explode('.', substr($authorization, 7))) === 3;
	}//end isBearerJwt()

	/**
	 * Decide.
	 *
	 * @param LeanRoute $route             The matched route.
	 * @param string    $authorization     The Authorization header, empty when absent.
	 * @param bool      $enabled           Whether `lean_api_enabled` is on.
	 * @param bool      $createEnabled     Whether `lean_api_create` is on.
	 * @param bool      $instanceAvailable False in maintenance mode or when an upgrade is pending.
	 * @param bool      $listenersMatch    For a write: the write listeners equal the recorded manifest.
	 *
	 * @return bool True to serve on the lean path, false to fall back.
	 */
	public function serves(
		LeanRoute $route,
		string $authorization,
		bool $enabled,
		bool $createEnabled,
		bool $instanceAvailable,
		bool $listenersMatch,
	): bool {
		if ($enabled === false || $instanceAvailable === false || self::isBearerJwt(authorization: $authorization) === false) {
			return false;
		}

		if ($route->writes() === false) {
			return true;
		}

		return $createEnabled === true && $listenersMatch === true;
	}//end serves()
}//end class

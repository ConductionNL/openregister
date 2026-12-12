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
	 * The Authorization header of this request, wherever the web server put it.
	 *
	 * Under mod_php Apache does not hand the header to PHP; Nextcloud's own `.htaccess` copies it into
	 * `HTTP_AUTHORIZATION`, but a rule that ends rewriting before that line (as the lean rule must) skips the
	 * copy. The header is then only in `apache_request_headers()`. Without it a consumer's JWT call would fall
	 * back and be answered as anonymous: a 200 with no results instead of the consumer's objects.
	 *
	 * @param array<string, mixed>  $server  The `$_SERVER` array.
	 * @param array<string, string> $headers The request headers the SAPI reports (`apache_request_headers()`), or [].
	 *
	 * @return string The header value, '' when the request carries none.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function authorization(array $server, array $headers): string {
		foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
			if (is_string($server[$key] ?? null) === true && $server[$key] !== '') {
				return $server[$key];
			}
		}

		foreach ($headers as $name => $value) {
			if (strcasecmp((string)$name, 'Authorization') === 0) {
				return (string)$value;
			}
		}

		return '';
	}//end authorization()

	/**
	 * Decide.
	 *
	 * @param LeanRoute                $route The matched route.
	 * @param array<string, bool|string> $state What the entry point read: `authorization` (the Authorization
	 *                                          header), `enabled` (`lean_api_enabled`), `createEnabled`
	 *                                          (`lean_api_create`), `instanceAvailable` (false in maintenance
	 *                                          or with an upgrade pending), `listenersMatch` (for a write: the
	 *                                          write listeners equal the recorded manifest). Missing is false.
	 *
	 * @return bool True to serve on the lean path, false to fall back.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function serves(LeanRoute $route, array $state): bool {
		if (self::opens(state: $state) === false) {
			return false;
		}

		if ($route->writes() === false) {
			return true;
		}

		return ($state['createEnabled'] ?? false) === true && ($state['listenersMatch'] ?? false) === true;
	}//end serves()

	/**
	 * Whether the lean path is open at all: flag on, instance available, consumer JWT.
	 *
	 * @param array<string, bool|string> $state See {@see self::serves()}.
	 *
	 * @return bool True when open.
	 */
	private static function opens(array $state): bool {
		return ($state['enabled'] ?? false) === true
			&& ($state['instanceAvailable'] ?? false) === true
			&& self::isBearerJwt(authorization: (string)($state['authorization'] ?? '')) === true;
	}//end opens()
}//end class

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
	 * App config key that lets the lean entry point also serve reads on the normal `/api/v1/objects/` path
	 * (`'1'`), for a web-server rule that routes those GETs to `lean.php`. Off by default: the switch that
	 * makes the lean entry the default for API reads, one setting to flip and to flip back.
	 */
	public const FLAG_DEFAULT = 'lean_api_default';

	/**
	 * Debug response header naming why a request did not take the minimal boot (or the lean path at all).
	 * Set on every answer the lean entry point hands to a fuller boot; absent on a `lean-minimal` answer.
	 */
	public const REASON_HEADER = 'X-OpenRegister-Lean-Reason';

	/**
	 * The request state a missing (or null) key stands for: every flag off, no credential.
	 *
	 * @var array<string, bool|string>
	 */
	private const STATE_DEFAULTS = [
		'enabled'           => false,
		'instanceAvailable' => false,
		'authorization'     => '',
		'defaultPath'       => false,
		'defaultEnabled'    => false,
		'createEnabled'     => false,
		'listenersMatch'    => false,
	];

	/**
	 * The `X-OpenRegister-Lean-Reason` header line for a reason: one line of printable ASCII, at most 100 characters.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string The header line.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function reasonHeader(string $reason): string {
		$value = trim((string)preg_replace('/[^\x20-\x7E]+/', ' ', $reason));
		if ($value === '') {
			$value = 'other';
		}

		return self::REASON_HEADER . ': ' . substr($value, 0, 100);
	}//end reasonHeader()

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
		$fromServer = self::serverAuthorization(server: $server);
		if ($fromServer !== '') {
			return $fromServer;
		}

		return self::headerAuthorization(headers: $headers);
	}//end authorization()

	/**
	 * The Authorization header as the server variables carry it, plain or after a rewrite.
	 *
	 * @param array<string, mixed> $server The `$_SERVER` array.
	 *
	 * @return string The header value, '' when neither variable holds one.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	private static function serverAuthorization(array $server): string {
		foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
			if (is_string($server[$key] ?? null) === true && $server[$key] !== '') {
				return $server[$key];
			}
		}

		return '';
	}//end serverAuthorization()

	/**
	 * The Authorization header from the SAPI's request headers, matched without regard to case.
	 *
	 * @param array<string, string> $headers The request headers the SAPI reports, or [].
	 *
	 * @return string The header value, '' when the request carries none.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	private static function headerAuthorization(array $headers): string {
		foreach ($headers as $name => $value) {
			if (strcasecmp((string)$name, 'Authorization') === 0) {
				return (string)$value;
			}
		}

		return '';
	}//end headerAuthorization()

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
		return $this->reason(route: $route, state: $state) === null;
	}//end serves()

	/**
	 * Why the lean path does not serve this request, for the `X-OpenRegister-Lean-Reason` header.
	 *
	 * @param LeanRoute                  $route The matched route.
	 * @param array<string, bool|string> $state See {@see self::serves()}.
	 *
	 * @return string|null The reason, or null when the lean path serves.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function reason(LeanRoute $route, array $state): ?string {
		// A null value reads as missing, as `??` did.
		$state    = array_filter($state, static fn (mixed $value): bool => $value !== null) + self::STATE_DEFAULTS;
		$readOnly = $route->writes() === false;

		return self::firstFailed(
			checks: [
				'lean_api_enabled off' => $state['enabled'] === true,
				'instance unavailable' => $state['instanceAvailable'] === true,
				'no consumer JWT'      => self::isBearerJwt(authorization: (string)$state['authorization']),
				'lean_api_default off' => $state['defaultPath'] === false || $state['defaultEnabled'] === true,
				'lean_api_create off'  => $readOnly || $state['createEnabled'] === true,
				'listener manifest'    => $readOnly || $state['listenersMatch'] === true,
			]
		);
	}//end reason()

	/**
	 * The key of the first failed check, in order.
	 *
	 * @param array<string, bool> $checks Reason to passed.
	 *
	 * @return string|null The first failed check's reason, or null when all passed.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function firstFailed(array $checks): ?string {
		$failed = array_search(false, $checks, true);
		if ($failed === false) {
			return null;
		}

		return (string)$failed;
	}//end firstFailed()
}//end class

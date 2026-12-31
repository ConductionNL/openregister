<?php

/**
 * The API paths whose address itself is the credential.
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
 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

/**
 * The paths that carry a capability token, so an answer must never repeat them.
 *
 * A webhook trigger, a share link or a case token is reachable by whoever knows
 * the address. An error answer that echoes the request path (the problem
 * details `instance`) would hand the token to anyone who reads the answer or a
 * log of it.
 *
 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
 */
final class SecretBearingPaths {

	/**
	 * One pattern per kind of token-bearing address, matched against the app-relative path.
	 *
	 * @var array<string, string>
	 */
	public const PATTERNS = [
		'Flow webhook triggers'   => '#^/api/(?:v[0-9]+/)?flows/hooks/#',
		'Flow run signals'        => '#^/api/(?:v[0-9]+/)?flow-run-signals/#',
		'Public case tokens'      => '#^/api/(?:v[0-9]+/)?public/case-tokens/#',
		'Calendar feed tokens'    => '#^/api/(?:v[0-9]+/)?public/calendar-feeds/#',
		'Shared links'            => '#^/api/(?:v[0-9]+/)?shared/#',
		'Record import progress'  => '#^/api/(?:v[0-9]+/)?record-import/progress/#',
	];

	/**
	 * Whether a path carries a capability token.
	 *
	 * @param string $path An app-relative path or a request path under the app root.
	 *
	 * @return bool True when the path must not be repeated in an answer.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
	 */
	public static function matches(string $path): bool {
		$relative = StandardProtocolPaths::appRelative(path: $path);
		foreach (self::PATTERNS as $pattern) {
			if (preg_match($pattern, $relative) === 1) {
				return true;
			}
		}

		return false;
	}//end matches()
}//end class

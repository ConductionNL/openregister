<?php

/**
 * Matches the URL shapes the lean entry point serves (ADR-015 rule 1).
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
 * Pure matcher: method and request URI in, a route or null out. Runs before Nextcloud boots, so it uses
 * nothing but PHP.
 *
 * Served: `GET .../api/v2/objects/{register}/{schema}` (list and search), `GET .../{id}` (show) and
 * `POST .../api/v2/objects/{register}/{schema}` (create). The same two reads on the normal `.../api/v1/objects/`
 * path, which LeanGate serves only while `lean_api_default` is on. Everything else is null, which means fall back.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanRouter {

	/**
	 * The lean URL space, optionally behind `/index.php`.
	 */
	private const PATTERN = '#^(?:/index\.php)?/apps/openregister/api/(v[12])/objects/([^/]+)/([^/]+)(?:/([^/]+))?/?$#';

	/**
	 * Segments that name a literal sub-route of the normal stack, never an object id. LeanRouterTest checks
	 * this list against appinfo/routes.php.
	 */
	public const RESERVED_IDS = ['aggregate', 'by-key', 'chart', 'dedup-check', 'export', 'geo-search', 'recompute', 'validate'];

	/**
	 * Match a request.
	 *
	 * @param string $method     The HTTP method.
	 * @param string $requestUri The request URI, with or without a query string.
	 *
	 * @return LeanRoute|null The route, or null when the lean path does not serve the request.
	 */
	public function match(string $method, string $requestUri): LeanRoute|null {
		$path = (string)parse_url($requestUri, PHP_URL_PATH);
		if (preg_match(self::PATTERN, $path, $parts) !== 1) {
			return null;
		}

		// The normal v1 path is served only for reads, and only while lean_api_default is on (LeanGate).
		if ($parts[1] === 'v1' && $method !== 'GET') {
			return null;
		}

		$params = ['register' => rawurldecode($parts[2]), 'schema' => rawurldecode($parts[3])];
		$id     = rawurldecode($parts[4] ?? '');
		if ($id === '') {
			return $this->collectionRoute(method: $method, params: $params);
		}

		return $this->itemRoute(method: $method, params: $params + ['id' => $id]);
	}//end match()

	/**
	 * The route of a request on the collection URL.
	 *
	 * @param string                $method The HTTP method.
	 * @param array<string, string> $params The register and schema.
	 *
	 * @return LeanRoute|null List for GET, create for POST, null otherwise.
	 */
	private function collectionRoute(string $method, array $params): ?LeanRoute {
		$actions = ['GET' => 'index', 'POST' => 'create'];
		if (isset($actions[$method]) === false) {
			return null;
		}

		return new LeanRoute(action: $actions[$method], urlParams: $params);
	}//end collectionRoute()

	/**
	 * The route of a request on an object URL: show for GET, unless the segment is a literal sub-route.
	 *
	 * @param string                $method The HTTP method.
	 * @param array<string, string> $params The register, schema and id.
	 *
	 * @return LeanRoute|null Show, or null.
	 */
	private function itemRoute(string $method, array $params): ?LeanRoute {
		if ($method !== 'GET' || in_array($params['id'], self::RESERVED_IDS, true) === true) {
			return null;
		}

		return new LeanRoute(action: 'show', urlParams: $params);
	}//end itemRoute()

	/**
	 * Whether a request URI is on the normal `/api/v1/objects/` path rather than the lean `/api/v2/` one.
	 *
	 * @param string $requestUri The request URI as the client sent it.
	 *
	 * @return bool True for the v1 (default) path.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function isDefaultPath(string $requestUri): bool {
		$path = (string)parse_url($requestUri, PHP_URL_PATH);
		return preg_match('#^(?:/index\.php)?/apps/openregister/api/v1/objects/#', $path) === 1;
	}//end isDefaultPath()
}//end class

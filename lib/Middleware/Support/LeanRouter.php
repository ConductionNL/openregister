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
 * `POST .../api/v2/objects/{register}/{schema}` (create). Everything else is null, which means fall back.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanRouter {

	/**
	 * The lean URL space, optionally behind `/index.php`.
	 */
	private const PATTERN = '#^(?:/index\.php)?/apps/openregister/api/v2/objects/([^/]+)/([^/]+)(?:/([^/]+))?/?$#';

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
	public function match(string $method, string $requestUri): ?LeanRoute {
		$path = (string)parse_url($requestUri, PHP_URL_PATH);
		if (preg_match(self::PATTERN, $path, $parts) !== 1) {
			return null;
		}

		$register = rawurldecode($parts[1]);
		$schema   = rawurldecode($parts[2]);
		$id       = rawurldecode($parts[3] ?? '');
		$base     = '/apps/openregister/api/v1/objects/' . $parts[1] . '/' . $parts[2];
		$params   = ['register' => $register, 'schema' => $schema];

		if ($id === '') {
			return $this->collectionRoute(method: $method, params: $params, base: $base);
		}

		if ($method !== 'GET' || in_array($id, self::RESERVED_IDS, true) === true) {
			return null;
		}

		return new LeanRoute(action: 'show', urlParams: $params + ['id' => $id], v1Path: $base . '/' . $parts[3]);
	}//end match()

	/**
	 * The route of a request on the collection URL.
	 *
	 * @param string                $method The HTTP method.
	 * @param array<string, string> $params The register and schema.
	 * @param string                $base   The normal-stack path of the collection.
	 *
	 * @return LeanRoute|null List for GET, create for POST, null otherwise.
	 */
	private function collectionRoute(string $method, array $params, string $base): ?LeanRoute {
		if ($method === 'GET') {
			return new LeanRoute(action: 'index', urlParams: $params, v1Path: $base);
		}

		if ($method === 'POST') {
			return new LeanRoute(action: 'create', urlParams: $params, v1Path: $base);
		}

		return null;
	}//end collectionRoute()
}//end class

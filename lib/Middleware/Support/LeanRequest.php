<?php

/**
 * The parts of a lean-entry request the entry reads, and the server rewrite to its v1 route (ADR-015).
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
 * Method, URI, query, v1 path and host of the request lean.php serves.
 *
 * A web-server rule routes `/apps/openregister/api/v2/objects/...` to lean.php. The request is rewritten to
 * its `/api/v1/objects/...` route first, so every middleware and the response see exactly the normal
 * request. This runs before any autoloader, so it uses plain PHP only.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanRequest {

	/**
	 * Read the request from the server array.
	 *
	 * @param string $method The HTTP method.
	 * @param string $uri    The request URI as received.
	 */
	public function __construct(public readonly string $method, public readonly string $uri) {
	}//end __construct()

	/**
	 * The request of a server array.
	 *
	 * @param array<string, mixed> $server The server array.
	 *
	 * @return self
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function fromServer(array $server): self {
		return new self(
			method: (string) ($server['REQUEST_METHOD'] ?? 'GET'),
			uri: (string) ($server['REQUEST_URI'] ?? '/')
		);
	}//end fromServer()

	/**
	 * The query string of the request URI, empty when it has none.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function query(): string {
		return (string) (parse_url($this->uri, PHP_URL_QUERY) ?? '');
	}//end query()

	/**
	 * The request path with a v2 objects path written as its v1 objects path.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function v1Path(): string {
		return (string) preg_replace(
			'#^(?:/index\.php)?/apps/openregister/api/v2/objects/#',
			'/apps/openregister/api/v1/objects/',
			(string) parse_url($this->uri, PHP_URL_PATH)
		);
	}//end v1Path()

	/**
	 * The lower-case host the request was sent to, without its port.
	 *
	 * @param array<string, mixed> $server The server array.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function host(array $server): string {
		return strtolower((string) preg_replace('/:\d+$/', '', (string) ($server['HTTP_HOST'] ?? '')));
	}//end host()

	/**
	 * The server array as Nextcloud's index.php would see the v1 route, under the given Nextcloud root.
	 *
	 * @param array<string, mixed> $server The server array.
	 * @param string               $root   The Nextcloud root.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function rewrite(array $server, string $root): array {
		$path   = $this->v1Path();
		$query  = $this->query();
		$server = array_merge($server, ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => $root . '/index.php']);
		$server['PHP_SELF']    = '/index.php' . $path;
		$server['PATH_INFO']   = $path;
		$server['REQUEST_URI'] = '/index.php' . $path;
		if ($query !== '') {
			$server['REQUEST_URI'] .= '?' . $query;
		}

		return $server;
	}//end rewrite()
}//end class

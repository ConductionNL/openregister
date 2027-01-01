<?php

/**
 * GitHubApiCall — one GitHub API request a publish makes through the credential broker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * The method, path and body of one GitHub API request.
 *
 * A read carries no body; a write (create a repository, put a file or the
 * topics) carries its JSON body as a string.
 *
 * @spec exclude parameter object for FederatedConfigService's brokered GitHub calls, not a capability of its own
 */
final class GitHubApiCall {

	/**
	 * Constructor.
	 *
	 * @param string      $method The HTTP method.
	 * @param string      $path   The GitHub API path.
	 * @param string|null $body   The request body, null for none.
	 */
	private function __construct(
		public readonly string $method,
		public readonly string $path,
		public readonly ?string $body,
	) {
	}//end __construct()

	/**
	 * A read without a body.
	 *
	 * @param string $path The GitHub API path.
	 *
	 * @return self
	 */
	public static function get(string $path): self {
		return new self(method: 'GET', path: $path, body: null);
	}//end get()

	/**
	 * A create with a JSON body.
	 *
	 * @param string $path The GitHub API path.
	 * @param string $body The JSON body.
	 *
	 * @return self
	 */
	public static function post(string $path, string $body): self {
		return new self(method: 'POST', path: $path, body: $body);
	}//end post()

	/**
	 * A replace with a JSON body.
	 *
	 * @param string $path The GitHub API path.
	 * @param string $body The JSON body.
	 *
	 * @return self
	 */
	public static function put(string $path, string $body): self {
		return new self(method: 'PUT', path: $path, body: $body);
	}//end put()

	/**
	 * An update with a JSON body.
	 *
	 * @param string $path The GitHub API path.
	 * @param string $body The JSON body.
	 *
	 * @return self
	 */
	public static function patch(string $path, string $body): self {
		return new self(method: 'PATCH', path: $path, body: $body);
	}//end patch()
}//end class

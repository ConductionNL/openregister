<?php

/**
 * MCP protected-resource metadata (RFC 9728)
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Mcp\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mcp-discovery/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Mcp;

use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IURLGenerator;

/**
 * Tells an OAuth 2.1 MCP client where to get a token for the MCP endpoint.
 *
 * Hosted MCP clients (claude.ai connectors, ChatGPT connectors) only speak
 * OAuth 2.1 Bearer tokens and discover the authorization server through the
 * RFC 9728 document that a 401's `WWW-Authenticate: Bearer resource_metadata`
 * points at (openregister#4374). The authorization servers come from the app
 * setting `mcp_oauth_authorization_servers` (comma separated URLs); without it,
 * the instance itself is named when Nextcloud's `oidc` provider app is enabled.
 * With neither there is nothing to advertise and Basic auth stays the only
 * challenge.
 *
 * @spec openspec/specs/mcp-discovery/spec.md
 */
class McpProtectedResource {
	/**
	 * App setting holding the authorization server URLs, comma separated
	 */
	public const SETTING = 'mcp_oauth_authorization_servers';

	/**
	 * Build the metadata service.
	 *
	 * @param IURLGenerator $urlGenerator Builds the absolute endpoint URLs
	 * @param IAppConfig    $appConfig    Reads the authorization server setting
	 * @param IAppManager   $appManager   Tells whether the oidc provider app is enabled
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The authorization servers a client may get a token from
	 *
	 * @return list<string> Absolute issuer URLs, empty when none is known
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-protected-resource-metadata-req-mcp-auth-001
	 */
	public function authorizationServers(): array {
		$servers = $this->configuredServers();
		if ($servers !== []) {
			return $servers;
		}

		if ($this->appManager->isEnabledForAnyone('oidc') === true) {
			return [rtrim($this->urlGenerator->getAbsoluteURL('/'), '/')];
		}

		return [];
	}//end authorizationServers()

	/**
	 * The http(s) servers the setting lists, without a trailing slash and without duplicates.
	 *
	 * @return array<int, string>
	 */
	private function configuredServers(): array {
		$configured = $this->appConfig->getValueString('openregister', self::SETTING, '');
		$servers    = [];
		foreach (explode(',', $configured) as $server) {
			$server = rtrim(trim($server), '/');
			if (preg_match('#^https?://#i', $server) === 1) {
				$servers[] = $server;
			}
		}

		return array_values(array_unique($servers));
	}//end configuredServers()

	/**
	 * The absolute URL of the MCP endpoint, the protected resource's identifier
	 *
	 * @return string The resource URL
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-protected-resource-metadata-req-mcp-auth-001
	 */
	public function resource(): string {
		return $this->urlGenerator->linkToRouteAbsolute('openregister.mcpServer.handle');
	}//end resource()

	/**
	 * The absolute URL the metadata document is served at
	 *
	 * @return string The metadata URL
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-protected-resource-metadata-req-mcp-auth-001
	 */
	public function metadataUrl(): string {
		return $this->urlGenerator->linkToRouteAbsolute('openregister.mcpServer.protectedResource');
	}//end metadataUrl()

	/**
	 * The RFC 9728 document, or null when no authorization server is known
	 *
	 * @return array<string, mixed>|null The metadata
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-protected-resource-metadata-req-mcp-auth-001
	 */
	public function document(): ?array {
		$servers = $this->authorizationServers();
		if ($servers === []) {
			return null;
		}

		return [
			'resource'                 => $this->resource(),
			'authorization_servers'    => $servers,
			'bearer_methods_supported' => ['header'],
			'resource_name'            => 'OpenRegister MCP',
		];
	}//end document()

	/**
	 * The Bearer challenge for a 401 from the MCP endpoint, or null when no authorization server is known
	 *
	 * @return string|null The challenge, e.g. `Bearer resource_metadata="https://…"`
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-protected-resource-metadata-req-mcp-auth-001
	 */
	public function bearerChallenge(): ?string {
		if ($this->authorizationServers() === []) {
			return null;
		}

		return 'Bearer resource_metadata="' . $this->metadataUrl() . '"';
	}//end bearerChallenge()
}//end class

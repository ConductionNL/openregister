<?php

/**
 * OpenRegister Schema Import — the provider credential header for one URL.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;

/**
 * The stored credential as a header, only for the provider's own hosts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class CredentialHeaders {

	/**
	 * GitHub hosts a provider with a repository may send its token to.
	 *
	 * @var array<int, string>
	 */
	private const GITHUB_HOSTS = ['api.github.com', 'raw.githubusercontent.com'];

	/**
	 * The credential header per kind when config.secretHeader is empty; any other kind sends a bearer token.
	 *
	 * @var array<string, string>
	 */
	private const DEFAULT_HEADERS = ['objecttypen-api' => 'Authorization: Token'];

	/**
	 * Constructor.
	 *
	 * @param SchemaProviderStore $providers The store holding the credential.
	 */
	public function __construct(
		private readonly SchemaProviderStore $providers,
	) {
	}//end __construct()

	/**
	 * The credential header for this URL, or none when the host is not the provider's own or no credential is stored.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The URL about to be fetched.
	 *
	 * @return array<string, string> Zero or one header.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function forUrl(SchemaProvider $provider, string $url): array {
		$host = strtolower((string)parse_url($url, PHP_URL_HOST));
		if ($provider->hasSecret === false || in_array($host, $this->hosts(provider: $provider), true) === false) {
			return [];
		}

		$secret = $this->providers->secretFor(id: $provider->id);
		if ($secret === null) {
			return [];
		}

		[$name, $value] = $this->header(provider: $provider, secret: $secret);

		return [$name => $value];
	}//end forUrl()

	/**
	 * The header name and value: config.secretHeader ("Name" or "Name: Scheme"), else Authorization Bearer (Token for Objecttypen).
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $secret The credential.
	 *
	 * @return array{0: string, 1: string} Name and value.
	 */
	private function header(SchemaProvider $provider, string $secret): array {
		$declared = (string)($provider->config['secretHeader'] ?? '');
		if ($declared === '') {
			$declared = self::DEFAULT_HEADERS[$provider->kind] ?? 'Authorization: Bearer';
		}

		$parts = explode(':', $declared, 2);
		$scheme = trim($parts[1] ?? '');

		return [trim($parts[0]), ltrim($scheme . ' ' . $secret)];
	}//end header()

	/**
	 * The hosts named in the provider's configuration, plus GitHub for a repository.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return array<int, string> The hosts.
	 */
	private function hosts(SchemaProvider $provider): array {
		$hosts = array_map(
			static fn (string $url): string => strtolower((string)parse_url($url, PHP_URL_HOST)),
			$this->urls(config: $provider->config)
		);
		if (($provider->config['repository'] ?? '') !== '') {
			array_push($hosts, ...self::GITHUB_HOSTS);
		}

		return array_values(array_unique(array_filter($hosts)));
	}//end hosts()

	/**
	 * Every http(s) URL anywhere in a configuration.
	 *
	 * @param array<mixed> $config The configuration.
	 *
	 * @return array<int, string> The URLs.
	 */
	private function urls(array $config): array {
		$urls = [];
		array_walk_recursive(
			$config,
			static function (mixed $value) use (&$urls): void {
				if (is_string($value) === true && preg_match('#^https?://#i', $value) === 1) {
					$urls[] = $value;
				}
			}
		);

		return $urls;
	}//end urls()

}//end class

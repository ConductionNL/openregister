<?php

/**
 * OpenRegister Schema Import — SchemaDocumentFetcher.
 *
 * The only class in the schema import that opens a socket (design.md
 * section 3.3). Every URL and every redirect hop passes SafeFetchUrl before
 * a request; redirects are followed by hand, at most three; the body is
 * capped at 8 MiB; a provider's credential is sent only to a host its config
 * names, in the header its kind declares. Bodies are cached in the
 * distributed cache with a TTL from max-age (capped at one hour, five
 * minutes when absent); a fresh fetch revalidates with If-None-Match and a
 * 304 counts as live. A failure never serves the cached body.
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
use OCP\ICacheFactory;

/**
 * Fetches schema documents for a provider, safely and cached.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class SchemaDocumentFetcher {

	/**
	 * The body cap in bytes.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 8388608;

	/**
	 * The most redirect hops followed.
	 *
	 * @var int
	 */
	public const MAX_REDIRECTS = 3;

	/**
	 * Hosts a provider with a GitHub repository in its config is reached on.
	 *
	 * @var array<int, string>
	 */
	private const GITHUB_HOSTS = ['api.github.com', 'raw.githubusercontent.com'];

	/**
	 * The cache of fetched bodies.
	 *
	 * @var SchemaFetchCache
	 */
	private readonly SchemaFetchCache $cache;

	/**
	 * The response check.
	 *
	 * @var FetchResponseCheck
	 */
	private readonly FetchResponseCheck $check;

	/**
	 * The URL guard checked before every hop.
	 *
	 * @var FetchUrlGuard
	 */
	private readonly FetchUrlGuard $urlGuard;

	/**
	 * Constructor.
	 *
	 * @param SchemaFetchTransport $transport The redirect-free transport.
	 * @param SchemaProviderStore $providers The store, for the credential.
	 * @param ICacheFactory $cacheFactory The cache factory.
	 * @param FetchUrlGuard|null $urlGuard The hop guard; null means SafeFetchUrl.
	 */
	public function __construct(
		private readonly SchemaFetchTransport $transport,
		private readonly SchemaProviderStore $providers,
		ICacheFactory $cacheFactory,
		?FetchUrlGuard $urlGuard = null,
	) {
		$this->cache = new SchemaFetchCache(cacheFactory: $cacheFactory);
		$this->check = new FetchResponseCheck();
		$this->urlGuard = $urlGuard ?? new FetchUrlGuard();
	}//end __construct()

	/**
	 * Fetch one document for a provider.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The document URL.
	 * @param FetchOptions $options Whether the cache may answer.
	 *
	 * @return FetchedDocument The document.
	 *
	 * @throws SchemaFetchException In the error model of design.md section 3.4.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function get(SchemaProvider $provider, string $url, FetchOptions $options = new FetchOptions()): FetchedDocument {
		$key = sha1($provider->id . "\n" . $url);
		$cached = $this->cache->cached(key: $key);
		if ($cached !== null && $options->fresh === false) {
			return $this->cache->document(url: $url, entry: $cached, source: 'cache');
		}

		$headers = ['Accept' => ($options->accept ?? FetchOptions::DEFAULT_ACCEPT)];
		if ($cached !== null && ($cached['etag'] ?? null) !== null) {
			$headers['If-None-Match'] = (string)$cached['etag'];
		}

		[$finalUrl, $response] = $this->follow(provider: $provider, url: $url, headers: $headers);

		if ($response->status === 304 && $cached !== null) {
			$this->cache->store(key: $key, entry: $cached, response: $response);
			return $this->cache->document(url: $finalUrl, entry: $cached, source: 'revalidated');
		}

		$this->check->assertSuccess(provider: $provider, url: $finalUrl, response: $response);

		$entry = [
			'body' => $response->body,
			'etag' => $response->header(name: 'etag'),
			'lastModified' => $response->header(name: 'last-modified'),
			'contentType' => $response->header(name: 'content-type'),
		];
		$this->cache->store(key: $key, entry: $entry, response: $response);

		return $this->cache->document(url: $finalUrl, entry: $entry, source: 'live');
	}//end get()

	/**
	 * Send the request and follow redirects by hand, checking every hop.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The first URL.
	 * @param array<string, string> $headers The headers without credential.
	 *
	 * @return array{0: string, 1: FetchResponse} The final URL and its response.
	 *
	 * @throws SchemaFetchException On an unsafe hop, too many hops or a transport failure.
	 */
	private function follow(SchemaProvider $provider, string $url, array $headers): array {
		$current = $url;
		for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
			$this->urlGuard->assertSafe(url: $current);

			try {
				$response = $this->transport->send(
					$current,
					$this->withCredential(provider: $provider, url: $current, headers: $headers),
					self::MAX_BYTES
				);
			} catch (\RuntimeException $e) {
				throw new SchemaFetchException([
					'errorCode' => 'provider_unreachable',
					'httpStatus' => 502,
					'message' => 'The schema provider could not be reached. Try again later, or ask your administrator to check the provider.',
					'detail' => ['url' => $current],
					'previous' => $e,
				]);
			}

			$location = $response->header(name: 'location');
			if (in_array($response->status, [301, 302, 303, 307, 308], true) === false || $location === null) {
				return [$current, $response];
			}

			$current = $this->resolve(base: $current, location: $location);
		}

		throw new SchemaFetchException([
			'errorCode' => 'provider_unreachable',
			'httpStatus' => 502,
			'message' => 'The schema provider redirected more than ' . self::MAX_REDIRECTS . ' times.',
			'detail' => ['url' => $url],
		]);
	}//end follow()

	/**
	 * Add the provider's credential when the URL's host is one its config names.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The URL of this hop.
	 * @param array<string, string> $headers The headers.
	 *
	 * @return array<string, string> The headers, with the credential when allowed.
	 */
	private function withCredential(SchemaProvider $provider, string $url, array $headers): array {
		if ($provider->hasSecret === false) {
			return $headers;
		}

		$host = strtolower((string)parse_url($url, PHP_URL_HOST));
		if (in_array($host, $this->credentialHosts(provider: $provider), true) === false) {
			return $headers;
		}

		$secret = $this->providers->secretFor(id: $provider->id);
		if ($secret === null) {
			return $headers;
		}

		[$name, $value] = $this->credentialHeader(provider: $provider, secret: $secret);
		$headers[$name] = $value;

		return $headers;
	}//end withCredential()

	/**
	 * The header a provider's kind sends its credential in.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $secret The credential.
	 *
	 * @return array{0: string, 1: string} Header name and value.
	 */
	private function credentialHeader(SchemaProvider $provider, string $secret): array {
		$declared = (string)($provider->config['secretHeader'] ?? '');
		if ($declared === '') {
			$declared = 'Authorization: Bearer';
			if ($provider->kind === 'objecttypen-api') {
				$declared = 'Authorization: Token';
			}
		}

		$parts = explode(':', $declared, 2);
		$scheme = trim($parts[1] ?? '');
		if ($scheme === '') {
			return [trim($parts[0]), $secret];
		}

		return [trim($parts[0]), $scheme . ' ' . $secret];
	}//end credentialHeader()

	/**
	 * The hosts a provider's config names: every http(s) value, plus the
	 * GitHub hosts when it names a repository.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return array<int, string> Lowercase hosts.
	 */
	private function credentialHosts(SchemaProvider $provider): array {
		$hosts = [];
		$config = $provider->config;
		array_walk_recursive(
			$config,
			static function (mixed $value) use (&$hosts): void {
				if (is_string($value) === true && preg_match('#^https?://#i', $value) === 1) {
					$hosts[] = strtolower((string)parse_url($value, PHP_URL_HOST));
				}
			}
		);
		if (($provider->config['repository'] ?? '') !== '') {
			array_push($hosts, ...self::GITHUB_HOSTS);
		}

		return array_values(array_unique(array_filter($hosts)));
	}//end credentialHosts()

	/**
	 * Resolve a Location header against the URL it answered.
	 *
	 * @param string $base The URL of the hop.
	 * @param string $location The Location header.
	 *
	 * @return string The absolute URL.
	 */
	private function resolve(string $base, string $location): string {
		if (preg_match('#^https?://#i', $location) === 1) {
			return $location;
		}

		$parts = parse_url($base);
		$origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
		if (isset($parts['port']) === true) {
			$origin .= ':' . $parts['port'];
		}

		if (str_starts_with($location, '/') === true) {
			return $origin . $location;
		}

		$dir = rtrim(dirname($parts['path'] ?? '/'), '/');

		return $origin . $dir . '/' . $location;
	}//end resolve()

}//end class

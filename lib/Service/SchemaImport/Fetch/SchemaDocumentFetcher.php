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
	public const MAX_REDIRECTS = RedirectFollower::MAX_REDIRECTS;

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
	 * Constructor.
	 *
	 * @param RedirectFollower $follower The guarded, credentialed GET with redirects.
	 * @param ICacheFactory $cacheFactory The cache factory.
	 */
	public function __construct(
		private readonly RedirectFollower $follower,
		ICacheFactory $cacheFactory,
	) {
		$this->cache = new SchemaFetchCache(cacheFactory: $cacheFactory);
		$this->check = new FetchResponseCheck();
	}//end __construct()

	/**
	 * Fetch one document of a provider with the default options (cached for browse, revalidated by ETag).
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string $url The URL.
	 *
	 * @return FetchedDocument The document.
	 *
	 * @throws SchemaFetchException unsafe_url, provider_unreachable, provider_auth_failed, reference_not_found or document_too_large.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function get(SchemaProvider $provider, string $url): FetchedDocument {
		return $this->fetch(provider: $provider, options: new FetchOptions(record: ['url' => $url]));
	}//end get()

	/**
	 * Fetch one document of a provider: a cached body unless fresh, else a GET (If-None-Match when cached).
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param FetchOptions $options The URL, fresh and Accept.
	 *
	 * @return FetchedDocument The document; source is live, revalidated or cache.
	 *
	 * @throws SchemaFetchException unsafe_url, provider_unreachable, provider_auth_failed, reference_not_found or document_too_large.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function fetch(SchemaProvider $provider, FetchOptions $options): FetchedDocument {
		$key = sha1($provider->id . "\n" . $options->url);
		$cached = $this->cache->cached(key: $key);
		if ($cached !== null && $options->fresh === false) {
			return $this->cache->document(entry: ['url' => $options->url, 'source' => 'cache'] + $cached);
		}

		$request = new FetchRequest(record: ['url' => $options->url, 'headers' => $this->headers(options: $options, cached: $cached ?? [])]);
		$response = $this->follower->follow(provider: $provider, request: $request);
		if ($response->status === 304 && $cached !== null) {
			$this->cache->store(key: $key, entry: $cached + ['cacheControl' => $response->header(name: 'cache-control')]);
			return $this->cache->document(entry: ['url' => $response->url, 'source' => 'revalidated'] + $cached);
		}

		$this->check->assertSuccess(provider: $provider, response: $response);

		return $this->live(key: $key, response: $response);
	}//end fetch()

	/**
	 * The request headers: Accept, and If-None-Match when a cached body has an ETag.
	 *
	 * @param FetchOptions $options The options.
	 * @param array<string, mixed> $cached The cached entry, or [].
	 *
	 * @return array<string, string> The headers.
	 */
	private function headers(FetchOptions $options, array $cached): array {
		$headers = ['Accept' => ($options->accept ?? FetchOptions::DEFAULT_ACCEPT)];
		if (($cached['etag'] ?? null) !== null) {
			$headers['If-None-Match'] = (string)$cached['etag'];
		}

		return $headers;
	}//end headers()

	/**
	 * Cache a successful response and answer it as a live document.
	 *
	 * @param string $key The cache key.
	 * @param FetchResponse $response The checked response.
	 *
	 * @return FetchedDocument The document.
	 */
	private function live(string $key, FetchResponse $response): FetchedDocument {
		$entry = [
			'body' => $response->body,
			'etag' => $response->header(name: 'etag'),
			'lastModified' => $response->header(name: 'last-modified'),
			'contentType' => $response->header(name: 'content-type'),
		];
		$this->cache->store(key: $key, entry: $entry + ['cacheControl' => $response->header(name: 'cache-control')]);

		return $this->cache->document(entry: ['url' => $response->url, 'source' => 'live'] + $entry);
	}//end live()

}//end class

<?php

/**
 * OpenRegister Schema Import — the schema fetcher's cache: bodies and
 * validators in the distributed cache, TTL from max-age capped at one hour,
 * five minutes when absent.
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

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Cached fetch results.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class SchemaFetchCache {

	/**
	 * Cache TTL when the response names no max-age, in seconds.
	 *
	 * @var int
	 */
	public const DEFAULT_TTL = 300;

	/**
	 * The longest cache TTL, in seconds.
	 *
	 * @var int
	 */
	public const MAX_TTL = 3600;

	/**
	 * The distributed cache, created on first use.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
	) {
	}//end __construct()

	/**
	 * The cached entry, or null.
	 *
	 * @param string $key The cache key.
	 *
	 * @return array<string, mixed>|null The entry.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function cached(string $key): ?array {
		$raw = $this->cache()->get($key);
		if (is_string($raw) === false) {
			return null;
		}

		$entry = json_decode($raw, true);
		if (is_array($entry) === false || is_string($entry['body'] ?? null) === false) {
			return null;
		}

		return $entry;
	}//end cached()

	/**
	 * Store an entry for its max-age (default 300 s, at most 3600 s); max-age=0 stores nothing.
	 *
	 * @param string $key The key.
	 * @param array<string, mixed> $entry Body, etag, lastModified, contentType and the response's cacheControl header.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function store(string $key, array $entry): void {
		$ttl = self::DEFAULT_TTL;
		if (preg_match('/max-age=(\d+)/i', (string)($entry['cacheControl'] ?? ''), $match) === 1) {
			$ttl = min((int)$match[1], self::MAX_TTL);
		}

		unset($entry['cacheControl']);
		if ($ttl > 0) {
			$this->cache()->set($key, (string)json_encode($entry), $ttl);
		}
	}//end store()

	/**
	 * A document from an entry.
	 *
	 * @param array<string, mixed> $entry Body, etag, lastModified, contentType, the url it came from and its source (live, revalidated, cache).
	 *
	 * @return FetchedDocument The document.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function document(array $entry): FetchedDocument {
		return new FetchedDocument(record: [
			'url' => (string)$entry['url'],
			'body' => (string)$entry['body'],
			'contentType' => $this->stringOrNull(value: $entry['contentType'] ?? null),
			'etag' => $this->stringOrNull(value: $entry['etag'] ?? null),
			'lastModified' => $this->stringOrNull(value: $entry['lastModified'] ?? null),
			'source' => (string)$entry['source'],
		]);
	}//end document()

	/**
	 * A string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string.
	 */
	private function stringOrNull(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end stringOrNull()

	/**
	 * The distributed cache.
	 *
	 * @return ICache The cache.
	 */
	private function cache(): ICache {
		if ($this->cache === null) {
			$this->cache = $this->cacheFactory->createDistributed('openregister-schema-import');
		}

		return $this->cache;
	}//end cache()

}//end class

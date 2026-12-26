<?php

/**
 * OpenRegister Schema Import — ObjecttypenApi.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Objecttypen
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

namespace OCA\OpenRegister\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Reads an Objecttypen API (v2) through the guarded fetcher: objecttypes and their versions.
 *
 * The credential travels with the fetcher, which sends it to the provider's own hosts only.
 * A `next` link on another host than the base is never followed.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
class ObjecttypenApi {

	/**
	 * The most list pages read for one listing, so a runaway `next` chain ends.
	 *
	 * @var int
	 */
	public const MAX_PAGES = 20;

	/**
	 * Constructor.
	 *
	 * @param SchemaDocumentFetcher $fetcher The guarded fetcher.
	 */
	public function __construct(
		private readonly SchemaDocumentFetcher $fetcher
	) {
	}//end __construct()

	/**
	 * The API root: the configured base URL, `/api/v2` appended once.
	 *
	 * @param SchemaProvider $provider The objecttypen-api provider.
	 *
	 * @return string The root, without a trailing slash.
	 *
	 * @throws SchemaImportException When the provider has no base URL.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function root(SchemaProvider $provider): string {
		$base = rtrim(trim((string) ($provider->config['baseUrl'] ?? '')), '/');
		if ($base === '') {
			throw new SchemaImportException(message: 'The Objecttypen provider has no base URL.', httpStatus: 422);
		}

		if (str_ends_with($base, '/api/v2') === false) {
			$base .= '/api/v2';
		}

		return $base;
	}//end root()

	/**
	 * Every objecttype of the API (all list pages) and the listing document's cache facts.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return array{items: array<int, array<string, mixed>>, etag: string|null, count: int} The objecttypes.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched.
	 * @throws SchemaImportException When the API answers something other than JSON.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function objecttypes(SchemaProvider $provider): array {
		$url   = $this->root(provider: $provider) . '/objecttypes';
		$first = $this->fetch(provider: $provider, url: $url);
		$items = $this->results(page: $first['body']);
		$next  = $first['body']['next'] ?? null;
		for ($read = 1; $read < self::MAX_PAGES && $this->followable(provider: $provider, next: $next) === true; $read++) {
			$page  = $this->fetch(provider: $provider, url: (string) $next);
			$items = array_merge($items, $this->results(page: $page['body']));
			$next  = $page['body']['next'] ?? null;
		}

		return ['items' => $items, 'etag' => $first['etag'], 'count' => (int) ($first['body']['count'] ?? count($items))];
	}//end objecttypes()

	/**
	 * One objecttype.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string         $uuid     The objecttype UUID.
	 *
	 * @return array<string, mixed> The objecttype record.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched (a missing objecttype is reference_not_found).
	 * @throws SchemaImportException When the API answers something other than JSON.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function objecttype(SchemaProvider $provider, string $uuid): array {
		return $this->fetch(provider: $provider, url: $this->root(provider: $provider) . '/objecttypes/' . rawurlencode($uuid))['body'];
	}//end objecttype()

	/**
	 * The versions of one objecttype, each with its `jsonSchema`.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string         $uuid     The objecttype UUID.
	 *
	 * @return array<int, array<string, mixed>> The version records.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched.
	 * @throws SchemaImportException When the API answers something other than JSON.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function versions(SchemaProvider $provider, string $uuid): array {
		$page     = $this->fetch(provider: $provider, url: $this->root(provider: $provider) . '/objecttypes/' . rawurlencode($uuid) . '/versions');
		$versions = $this->results(page: $page['body']);
		$next     = $page['body']['next'] ?? null;
		for ($read = 1; $read < self::MAX_PAGES && $this->followable(provider: $provider, next: $next) === true; $read++) {
			$page     = $this->fetch(provider: $provider, url: (string) $next);
			$versions = array_merge($versions, $this->results(page: $page['body']));
			$next     = $page['body']['next'] ?? null;
		}

		return $versions;
	}//end versions()

	/**
	 * The records of a list answer: `results` of a paged answer, or the list itself.
	 *
	 * @param array<int|string, mixed> $page The decoded answer.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 */
	private function results(array $page): array {
		$records = $page;
		if (is_array($page['results'] ?? null) === true) {
			$records = $page['results'];
		}

		return array_values(array_filter($records, static fn (mixed $record): bool => is_array($record) === true));
	}//end results()

	/**
	 * Whether a `next` link has the same scheme, host and port as the API root (the credential is never sent elsewhere, nor over plain http).
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param mixed          $next     The `next` value of a list answer.
	 *
	 * @return bool True when it may be followed.
	 */
	private function followable(SchemaProvider $provider, mixed $next): bool {
		if (is_string($next) === false || $next === '') {
			return false;
		}

		return $this->origin(url: $next) !== '' && $this->origin(url: $next) === $this->origin(url: $this->root(provider: $provider));
	}//end followable()

	/**
	 * The origin of a URL (scheme, host and port), or an empty string when it has no host.
	 *
	 * @param string $url The URL.
	 *
	 * @return string The origin, lower case.
	 */
	private function origin(string $url): string {
		$parts = parse_url($url);
		if (is_array($parts) === false || isset($parts['host']) === false) {
			return '';
		}

		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$port   = (int) ($parts['port'] ?? 80);
		if (isset($parts['port']) === false && $scheme === 'https') {
			$port = 443;
		}

		return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
	}//end origin()

	/**
	 * Fetch and decode one JSON document.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param string         $url      The URL.
	 *
	 * @return array{body: array<int|string, mixed>, etag: string|null} The decoded body and its ETag.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched.
	 * @throws SchemaImportException When the body is not a JSON object or list.
	 */
	private function fetch(SchemaProvider $provider, string $url): array {
		$document = $this->fetcher->get(provider: $provider, url: $url);

		return ['body' => $this->decode(document: $document), 'etag' => $document->etag];
	}//end fetch()

	/**
	 * Decode a fetched document.
	 *
	 * @param FetchedDocument $document The document.
	 *
	 * @return array<int|string, mixed> The decoded JSON.
	 *
	 * @throws SchemaImportException When the body is not JSON.
	 */
	private function decode(FetchedDocument $document): array {
		$decoded = json_decode($document->body, true);
		if (is_array($decoded) === false) {
			throw new SchemaImportException(message: sprintf('The Objecttypen API at %s did not answer JSON.', $document->url), httpStatus: 502);
		}

		return $decoded;
	}//end decode()

}//end class

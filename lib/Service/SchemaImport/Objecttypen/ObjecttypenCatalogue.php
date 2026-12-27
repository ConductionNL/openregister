<?php

/**
 * OpenRegister Schema Import — ObjecttypenCatalogue.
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
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * The browse side of an Objecttypen API: search the objecttypes, list each one's versions, and name
 * the provider-wide upstream version.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
class ObjecttypenCatalogue {

	/**
	 * Constructor.
	 *
	 * @param ObjecttypenApi $api The API reader.
	 */
	public function __construct(
		private readonly ObjecttypenApi $api
	) {
	}//end __construct()

	/**
	 * Search the objecttypes by name or description; each row carries its versions.
	 *
	 * @param SchemaProvider $provider The provider to browse.
	 * @param BrowseQuery    $query    The search term and page.
	 *
	 * @return BrowseResult One page of objecttypes with their versions.
	 *
	 * @throws SchemaImportException When the API answers something other than JSON.
	 * @throws SchemaFetchException When the API cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
		public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult {
		$list       = $this->api->objecttypes(provider: $provider);
		$candidates = array_values(array_filter($list['items'], fn (array $item): bool => $this->matches(item: $item, term: $query->query)));
		$page       = $query->pageOf(candidates: $candidates, upstreamVersion: $this->listVersion(provider: $provider, list: $list));
		$rows       = array_map(fn (array $item): array => $this->row(provider: $provider, item: $item), $page->items);

		return new BrowseResult(record: ['items' => $rows, 'upstreamVersion' => $page->upstreamVersion, 'query' => $query, 'hasMore' => $page->hasMore]);
	}//end browse()

	/**
	 * Read the list: reachable with the number of objecttypes, or not JSON.
	 *
	 * @param SchemaProvider $provider The provider to probe.
	 *
	 * @return ProbeResult The probe result.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function probe(SchemaProvider $provider): ProbeResult {
		try {
			$list = $this->api->objecttypes(provider: $provider);
		} catch (SchemaImportException $e) {
			return new ProbeResult(record: ['reachable' => false, 'message' => $e->getMessage()]);
		}

		return new ProbeResult(
			record: [
				'reachable' => true,
				'message' => sprintf('%s answered with %d objecttypes.', $provider->title, $list['count']),
				'detail' => ['objecttypes' => $list['count'], 'apiRoot' => $this->api->root(provider: $provider)],
			]
		);
	}//end probe()

	/**
	 * What the API is at: the list's ETag when it sends one, else the number of objecttypes.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return UpstreamVersion The provider-wide version.
	 *
	 * @throws SchemaImportException When the API answers something other than JSON.
	 * @throws SchemaFetchException When the API cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function upstreamVersion(SchemaProvider $provider): UpstreamVersion {
		return $this->listVersion(provider: $provider, list: $this->api->objecttypes(provider: $provider));
	}//end upstreamVersion()

	/**
	 * Whether an objecttype matches the search term (name, plural name or description).
	 *
	 * @param array<string, mixed> $item The objecttype.
	 * @param string               $term The search term; empty matches all.
	 *
	 * @return bool True on a match.
	 */
	private function matches(array $item, string $term): bool {
		if ($term === '') {
			return true;
		}

		$text     = ($item['name'] ?? '') . ' ' . ($item['namePlural'] ?? '') . ' ' . ($item['description'] ?? '');
		$haystack = mb_strtolower($text);

		return str_contains($haystack, mb_strtolower($term)) === true;
	}//end matches()

	/**
	 * The browse row of an objecttype with its versions and the one imported by default.
	 *
	 * @param SchemaProvider       $provider The provider.
	 * @param array<string, mixed> $item     The objecttype.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @throws SchemaImportException When the API answers something other than JSON.
	 * @throws SchemaFetchException When the API cannot be fetched.
	 */
	private function row(SchemaProvider $provider, array $item): array {
		$uuid     = (string) ($item['uuid'] ?? '');
		$versions = new ObjecttypeVersions();
		$listed   = $this->api->versions(provider: $provider, uuid: $uuid);

		return [
			'id' => $uuid,
			'label' => (string) ($item['name'] ?? $uuid),
			'description' => (string) ($item['description'] ?? ''),
			'parent' => null,
			'versions' => $versions->summary(versions: $listed),
			'latestPublished' => $versions->latestPublished(versions: $listed),
		];
	}//end row()

	/**
	 * The provider-wide version from a read list.
	 *
	 * @param SchemaProvider       $provider The provider.
	 * @param array<string, mixed> $list     The objecttypes() answer.
	 *
	 * @return UpstreamVersion The version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function listVersion(SchemaProvider $provider, array $list): UpstreamVersion {
		$etag = null;
		if (is_string($list['etag']) === true && $list['etag'] !== '') {
			$etag = $list['etag'];
		}

		return new UpstreamVersion(
			record: [
				'version' => ($etag ?? sprintf('%d objecttypes', $list['count'])),
				'url' => $this->api->root(provider: $provider) . '/objecttypes',
				'etag' => $etag,
			]
		);
	}//end listVersion()

}//end class

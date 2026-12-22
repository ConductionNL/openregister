<?php

/**
 * OpenRegister Schema Import — SnapshotDialectImporter.
 *
 * The provider contract answered from a bundled snapshot: the probe reports
 * the snapshot, browse searches it page by page, and the upstream version is
 * the snapshot's release with the provider's document URL. The Schema.org and
 * GGM importers read their snapshots this way until the live adapters (lanes
 * L3 and L5) replace them and task 1.9 deletes the snapshots.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Probe, browse and upstream version over a bundled snapshot.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
abstract class SnapshotDialectImporter implements SchemaDialectImporter {
	/**
	 * The version of the bundled snapshot.
	 *
	 * @return string The snapshot version.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	abstract public function snapshotVersion(): string;

	/**
	 * Search the bundled snapshot.
	 *
	 * @param string $query The search term; empty returns a bounded sample.
	 *
	 * @return array<int, array<string, mixed>> Candidates: id, label, description, parent, snapshotVersion.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	abstract public function discover(string $query): array;

	/**
	 * Report the snapshot; there is no network answer to test yet.
	 *
	 * @param SchemaProvider $provider The provider to probe.
	 *
	 * @return ProbeResult Reachable, with the snapshot version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	#[\Override]
	public function probe(SchemaProvider $provider): ProbeResult {
		return new ProbeResult(
			reachable: true,
			message: sprintf('%s is read from the snapshot shipped with OpenRegister.', $provider->title),
			detail: ['upstreamVersion' => $this->snapshotVersion()]
		);
	}//end probe()

	/**
	 * Search the snapshot by the query's term, one page at a time; the path is ignored.
	 *
	 * @param SchemaProvider $provider The provider to browse.
	 * @param BrowseQuery    $query    The search term and page.
	 *
	 * @return BrowseResult The page of candidates.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BrowseResult::page is the value object's named constructor.
	 */
	#[\Override]
	public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult {
		return BrowseResult::page(
			candidates: $this->discover(query: $query->query),
			query: $query,
			upstreamVersion: $this->upstreamVersion(provider: $provider)
		);
	}//end browse()

	/**
	 * The snapshot's release, read from the provider's document URL.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return UpstreamVersion The snapshot version with the provider's URL.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	#[\Override]
	public function upstreamVersion(SchemaProvider $provider): UpstreamVersion {
		$url = '';
		if (is_string($provider->config['url'] ?? null) === true) {
			$url = $provider->config['url'];
		}

		return new UpstreamVersion(version: $this->snapshotVersion(), url: $url);
	}//end upstreamVersion()
}//end class

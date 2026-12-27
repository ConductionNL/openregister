<?php

/**
 * OpenRegister Schema Import — pluggable dialect importer interface.
 *
 * Each external standard (Schema.org, GGM, and future DCAT/SKOS/ZGW dialects)
 * is implemented as a `SchemaDialectImporter`. Implementations are registered
 * with the {@see SchemaImportService} so additional dialects are follow-up
 * changes, not refactors. The interface is deliberately free of Nextcloud
 * dependencies so concrete importers stay pure and unit-testable.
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

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Contract for importing a register schema from a schema provider.
 *
 * One importer per dialect. A provider (how to reach the source) hands its
 * record to the importer of its dialect (how to read it). An importer never
 * persists: `import()` maps one reference and the service decides what is saved.
 *
 * @spec openspec/specs/schema-import/spec.md
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
interface SchemaDialectImporter {
	/**
	 * The dialect identifier this importer handles (e.g. `json-schema`, `rdf`, `ggm`).
	 *
	 * @return string The dialect key.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function dialect(): string;

	/**
	 * Test the provider's reachability and credentials. Never writes.
	 *
	 * @param SchemaProvider $provider The provider to probe.
	 *
	 * @return ProbeResult Whether it answered, a sentence an administrator can act on, and details.
	 *
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function probe(SchemaProvider $provider): ProbeResult;

	/**
	 * Search or walk the provider: `query` searches, `path` walks a tree, `page` pages.
	 *
	 * @param SchemaProvider $provider The provider to browse.
	 * @param BrowseQuery    $query    The search term, tree node and page.
	 *
	 * @return BrowseResult One page of candidates with the provider's upstream version.
	 *
	 * @throws SchemaImportException When the provider cannot be read.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult;

	/**
	 * Map one reference of the provider into a register schema without persisting it.
	 *
	 * @param SourceReference $source  The provider and the reference inside it (type IRI, document URL,
	 *                                 objecttype version, class path).
	 * @param ImportOptions   $options Import options (include, reference plan, slug, title, target register).
	 *
	 * @return ImportedSchema The mapped schema with its warnings, references and licence.
	 *
	 * @throws SchemaImportException When the reference is not in the provider.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function import(SourceReference $source, ImportOptions $options): ImportedSchema;

	/**
	 * The upstream version the provider is at now (release tag, commit, ETag or version date).
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return UpstreamVersion The current upstream version.
	 *
	 * @throws SchemaImportException When the provider cannot be read.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function upstreamVersion(SchemaProvider $provider): UpstreamVersion;
}//end interface

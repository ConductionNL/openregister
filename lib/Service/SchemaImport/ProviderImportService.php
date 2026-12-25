<?php

/**
 * OpenRegister Schema Import — ProviderImportService.
 *
 * Reads schema providers through the importer of their dialect: probe,
 * browse, preview (map one reference without persisting) and the upstream
 * version. The dialect registry stays in SchemaImportService; this class
 * routes a provider record to the importer that reads it.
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
 * Probe, browse, preview and version a schema provider through its dialect's importer.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class ProviderImportService {
	/**
	 * Constructor.
	 *
	 * @param SchemaImportService $registry The dialect importer registry.
	 */
	public function __construct(
		private readonly SchemaImportService $registry,
	) {
	}//end __construct()

	/**
	 * The importer that reads a provider's dialect, or fail with 404.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return SchemaDialectImporter The importer.
	 *
	 * @throws SchemaImportException When no importer handles the provider's dialect.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function importerFor(SchemaProvider $provider): SchemaDialectImporter {
		return $this->registry->importerFor(dialect: $this->dialectOf(provider: $provider));
	}//end importerFor()

	/**
	 * The importer dialect of a provider: a provider of an RDF kind (the schema.org preset included) is read live by the rdf importer.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return string The dialect key.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function dialectOf(SchemaProvider $provider): string {
		$byKind = (SchemaProvider::KIND_DIALECTS[$provider->kind] ?? $provider->dialect);
		if ($byKind === 'rdf' && in_array('rdf', $this->registry->importableDialects(), true) === true) {
			return 'rdf';
		}

		return $provider->dialect;
	}//end dialectOf()

	/**
	 * Probe a provider through its dialect's importer. Never writes.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return ProbeResult The probe result.
	 *
	 * @throws SchemaImportException When no importer handles the provider's dialect.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function probe(SchemaProvider $provider): ProbeResult {
		return $this->importerFor(provider: $provider)->probe($provider);
	}//end probe()

	/**
	 * Browse a provider: one page of candidates with its upstream version.
	 *
	 * @param SchemaProvider $provider The provider.
	 * @param BrowseQuery    $query    The search term, tree node and page.
	 *
	 * @return BrowseResult The page.
	 *
	 * @throws SchemaImportException When no importer handles the provider's dialect or the provider cannot be read.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult {
		return $this->importerFor(provider: $provider)->browse($provider, $query);
	}//end browse()

	/**
	 * Map one reference of a provider without persisting it.
	 *
	 * @param SourceReference $source  The provider and the reference inside it.
	 * @param ImportOptions   $options Import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When no importer handles the provider's dialect or the reference is not in it.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function preview(SourceReference $source, ImportOptions $options): ImportedSchema {
		return $this->importerFor(provider: $source->provider)->import($source, $options);
	}//end preview()

	/**
	 * The upstream version a provider is at now.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return UpstreamVersion The upstream version.
	 *
	 * @throws SchemaImportException When no importer handles the provider's dialect or the provider cannot be read.
	 * @throws SchemaFetchException When the provider cannot be fetched (provider_unreachable, provider_auth_failed, unsafe_url).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function upstreamVersion(SchemaProvider $provider): UpstreamVersion {
		return $this->importerFor(provider: $provider)->upstreamVersion($provider);
	}//end upstreamVersion()
}//end class

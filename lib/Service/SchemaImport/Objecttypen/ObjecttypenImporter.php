<?php

/**
 * OpenRegister Schema Import — ObjecttypenImporter.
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
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\SchemaDialectImporter;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Imports the objecttypes of an Objecttypen API (v2) instance as register schemas.
 *
 * Browse lists the objecttypes with their versions; import maps the chosen version's
 * `jsonSchema` (the latest published one unless the reference pins a version) through the
 * reference resolver, with the objecttype's name and description as title and description.
 * The version URL and integer are the upstream facts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The dialect contract names its value objects.
 */
class ObjecttypenImporter implements SchemaDialectImporter {

	/**
	 * Constructor.
	 *
	 * @param ObjecttypenApi       $api       The API reader.
	 * @param ObjecttypenMapping   $mapping   Maps a chosen version into a schema.
	 * @param ObjecttypenCatalogue $catalogue Searches the objecttypes and names the upstream version.
	 */
	public function __construct(
		private readonly ObjecttypenApi $api,
		private readonly ObjecttypenMapping $mapping,
		private readonly ObjecttypenCatalogue $catalogue
	) {
	}//end __construct()

	/**
	 * The dialect this importer handles.
	 *
	 * @return string The dialect key.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	#[\Override]
	public function dialect(): string {
		return DialectDetector::DIALECT_OBJECTTYPEN;
	}//end dialect()

	/**
	 * Read the first list page: reachable with the number of objecttypes, or not JSON.
	 *
	 * @param SchemaProvider $provider The provider to probe.
	 *
	 * @return ProbeResult The probe result.
	 *
	 * @throws SchemaFetchException When the API cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	#[\Override]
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
	#[\Override]
	public function browse(SchemaProvider $provider, BrowseQuery $query): BrowseResult {
		return $this->catalogue->browse(provider: $provider, query: $query);
	}//end browse()

	/**
	 * Map one objecttype version into a register schema without persisting it.
	 *
	 * @param SourceReference $source  The provider and the reference (`<uuid>` or `<uuid>@<version>`).
	 * @param ImportOptions   $options Import options; `propertySubset` limits the properties.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the reference is malformed or no version can be imported.
	 * @throws SchemaFetchException When the API cannot be fetched (a missing objecttype is reference_not_found).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException is built through its named constructor.
	 */
	#[\Override]
	public function import(SourceReference $source, ImportOptions $options): ImportedSchema {
		$reference  = ObjecttypeReference::parse(reference: $source->reference);
		$objecttype = $this->api->objecttype(provider: $source->provider, uuid: $reference->uuid);
		$versions   = $this->api->versions(provider: $source->provider, uuid: $reference->uuid);
		$version    = (new ObjecttypeVersions())->choose(versions: $versions, pinned: $reference->version);
		if ($version === null) {
			throw SchemaImportException::unknownReference($source->reference, $this->dialect());
		}

		return $this->mapping->map(provider: $source->provider, objecttype: $objecttype, version: $version, reference: $reference, options: $options);
	}//end import()

	/**
	 * What the API is at: the list's ETag when it sends one, else the number of objecttypes.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return UpstreamVersion The provider-wide version, with the list URL.
	 *
	 * @throws SchemaImportException When the API answers something other than JSON.
	 * @throws SchemaFetchException When the API cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	#[\Override]
	public function upstreamVersion(SchemaProvider $provider): UpstreamVersion {
		return $this->catalogue->listVersion(provider: $provider, list: $this->api->objecttypes(provider: $provider));
	}//end upstreamVersion()

}//end class

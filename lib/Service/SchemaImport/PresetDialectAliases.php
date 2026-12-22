<?php

/**
 * OpenRegister Schema Import — PresetDialectAliases.
 *
 * The routes `/api/schema-import/{dialect}/*` predate schema providers. For
 * one release they stay, answered by the preset provider of that dialect
 * (`schema.org` by `schemaorg`, `ggm` by `ggm`). This class does that
 * aliasing.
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
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;

/**
 * Answers the deprecated dialect routes through the preset provider of the dialect.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class PresetDialectAliases {
	/**
	 * Constructor.
	 *
	 * @param SchemaProviderPresets $presets The preset providers.
	 */
	public function __construct(
		private readonly SchemaProviderPresets $presets = new SchemaProviderPresets(),
	) {
	}//end __construct()

	/**
	 * The preset provider a deprecated dialect route aliases onto.
	 *
	 * A registered dialect without a preset gets a provider record that names only
	 * the dialect, so an importer registered at runtime still answers the old routes.
	 *
	 * @param string $dialect The dialect key.
	 *
	 * @return SchemaProvider The preset provider, or a bare provider for the dialect.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 *
	 */
	public function providerFor(string $dialect): SchemaProvider {
		foreach ($this->presets->all() as $preset) {
			if ($preset->dialect === $dialect) {
				return $preset;
			}
		}

		return new SchemaProvider(
			id: $dialect,
			preset: null,
			kind: '',
			dialect: $dialect,
			title: $dialect,
			enabled: true,
			config: [],
			license: []
		);
	}//end providerFor()

	/**
	 * Browse the dialect's preset provider with a search term (first page).
	 *
	 * @param SchemaDialectImporter $importer The importer registered for the dialect.
	 * @param string                $query    The search term.
	 *
	 * @return BrowseResult The first page of candidates.
	 *
	 * @throws SchemaImportException When the provider cannot be read.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function browse(SchemaDialectImporter $importer, string $query): BrowseResult {
		return $importer->browse($this->providerFor(dialect: $importer->dialect()), new BrowseQuery(query: $query));
	}//end browse()

	/**
	 * The upstream version of the dialect's preset provider.
	 *
	 * @param SchemaDialectImporter $importer The importer registered for the dialect.
	 *
	 * @return UpstreamVersion The upstream version.
	 *
	 * @throws SchemaImportException When the provider cannot be read.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function upstreamVersion(SchemaDialectImporter $importer): UpstreamVersion {
		return $importer->upstreamVersion($this->providerFor(dialect: $importer->dialect()));
	}//end upstreamVersion()

	/**
	 * Map one reference of the dialect's preset provider.
	 *
	 * @param SchemaDialectImporter $importer  The importer registered for the dialect.
	 * @param string                $reference The reference.
	 * @param ImportOptions         $options   Import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the reference is not in the provider.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function import(SchemaDialectImporter $importer, string $reference, ImportOptions $options): ImportedSchema {
		return $importer->import($this->providerFor(dialect: $importer->dialect()), $reference, $options);
	}//end import()
}//end class

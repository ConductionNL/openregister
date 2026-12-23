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
	 * The record of a provider that names only its dialect, without the id, dialect and title.
	 *
	 * @var array<string, mixed>
	 */
	private const BARE_PROVIDER = ['preset' => null, 'kind' => '', 'enabled' => true, 'config' => [], 'license' => []];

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

		return new SchemaProvider(record: ['id' => $dialect, 'dialect' => $dialect, 'title' => $dialect] + self::BARE_PROVIDER);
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
		return $importer->browse($this->providerFor(dialect: $importer->dialect()), new BrowseQuery(record: ['query' => $query]));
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
	 * A reference inside the dialect's preset provider.
	 *
	 * @param SchemaDialectImporter $importer  The importer registered for the dialect.
	 * @param string                $reference The reference.
	 *
	 * @return SourceReference The preset provider with the reference.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function reference(SchemaDialectImporter $importer, string $reference): SourceReference {
		return new SourceReference(provider: $this->providerFor(dialect: $importer->dialect()), reference: $reference);
	}//end reference()
}//end class

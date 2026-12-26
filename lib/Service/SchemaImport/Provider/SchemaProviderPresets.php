<?php

/**
 * OpenRegister Schema Import — the preset providers.
 *
 * DON, GGM v3.0.0 and schema.org, declared in code so a release can correct
 * a preset's URLs without a data migration. Only a preset's enabled state and
 * its credential are ever stored (design.md section 3.1).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Provider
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

namespace OCA\OpenRegister\Service\SchemaImport\Provider;

/**
 * The three preset schema providers.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class SchemaProviderPresets {

	/**
	 * The preset records, keyed by id, in display order. One key per SchemaProvider field.
	 *
	 * - don: Developer Overheid (DON) schema register: a JSON Schema tree.
	 * - ggm: Gemeentelijk Gegevensmodel v3.0.0 (Gemeente Delft): a release tree.
	 * - schemaorg: Schema.org: the current JSON-LD vocabulary, read by the RDF importer.
	 *   The spec names the dialect `schema.org`, the RDF profile it runs on.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const PRESETS = [
		'don' => [
			'id' => 'don',
			'preset' => 'don',
			'kind' => 'json-schema-tree',
			'dialect' => 'json-schema',
			'title' => 'Developer Overheid (DON) schema register',
			'enabled' => true,
			'config' => [
				'repository' => 'developer-overheid-nl/don-static',
				'ref' => 'main',
				'path' => 'assets/schemas',
				'fetchBase' => 'https://static.developer.overheid.nl/schemas/',
				'idRewrite' => ['from' => 'https://schemas.developer.overheid.nl/', 'to' => 'https://static.developer.overheid.nl/'],
				'listingApi' => 'https://api.developer.overheid.nl/schema-register/v1/schemas',
				'accept' => 'application/schema+json',
				'secretHeader' => 'X-Api-Key',
				'beta' => true,
			],
			'license' => [
				'spdx' => 'EUPL-1.2',
				'name' => 'European Union Public Licence 1.2',
				'url' => 'https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12',
				'attribution' => 'Developer Overheid, schemas.developer.overheid.nl',
			],
			'slugPrefix' => 'don-',
			'secretLabel' => 'API key (optional, enables the search API)',
		],
		'ggm' => [
			'id' => 'ggm',
			'preset' => 'ggm',
			'kind' => 'ggm-release',
			'dialect' => 'ggm',
			'title' => 'Gemeentelijk Gegevensmodel (GGM) v3.0.0',
			'enabled' => true,
			'config' => [
				'repository' => 'Gemeente-Delft/Gemeentelijk-Gegevensmodel',
				'ref' => 'v3.0.0',
				'release' => 'v3.0.0',
				'jsonSchemaPath' => 'v3.0.0/jsonschema',
				'linkedDataPath' => 'v3.0.0/linked data',
				'secretHeader' => 'Authorization: Bearer',
			],
			'license' => [
				'spdx' => 'EUPL-1.2',
				'name' => 'European Union Public Licence 1.2',
				'url' => 'https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12',
				'attribution' => 'Gemeente Delft, Gemeentelijk Gegevensmodel',
			],
			'slugPrefix' => 'ggm-',
			'secretLabel' => '',
		],
		'schemaorg' => [
			'id' => 'schemaorg',
			'preset' => 'schemaorg',
			'kind' => 'rdf-vocabulary',
			'dialect' => 'schema.org',
			'title' => 'Schema.org',
			'enabled' => true,
			'config' => [
				'url' => 'https://schema.org/version/latest/schemaorg-current-https.jsonld',
				'format' => 'jsonld',
				'preferShapes' => true,
				'labelLanguages' => ['en'],
				// The live document names no schemaVersion; the release page lists the newest release first.
				'versionIndexUrl' => 'https://schema.org/docs/releases.html',
				'versionPattern' => '/id="v([0-9]+(?:\\.[0-9]+)*)"/',
			],
			'license' => [
				'spdx' => 'CC-BY-SA-3.0',
				'name' => 'Creative Commons Attribution-ShareAlike 3.0',
				'url' => 'https://creativecommons.org/licenses/by-sa/3.0/',
				'attribution' => 'Schema.org, https://schema.org, CC BY-SA 3.0',
			],
			'slugPrefix' => 'schemaorg-',
			'secretLabel' => '',
		],
	];

	/**
	 * Every preset, keyed by id, in display order.
	 *
	 * @return array<string, SchemaProvider> The presets.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function all(): array {
		return array_map(
			static fn (array $record): SchemaProvider => new SchemaProvider(record: $record),
			self::PRESETS
		);
	}//end all()

	/**
	 * One preset by id, or null.
	 *
	 * @param string $id The preset id.
	 *
	 * @return SchemaProvider|null The preset.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function get(string $id): ?SchemaProvider {
		return ($this->all()[$id] ?? null);
	}//end get()

}//end class

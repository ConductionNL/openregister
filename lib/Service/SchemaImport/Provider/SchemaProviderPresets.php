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
	 * - ggm: Gemeentelijk Gegevensmodel (Gemeente Delft): a release tree. Until the real v3.0.0 import
	 *   lands it serves the bundled 2.2.0 snapshot, and its title says so.
	 * - schemaorg: Schema.org: the current JSON-LD vocabulary, read by the RDF importer.
	 *   The spec names the dialect `schema.org`, the RDF profile it runs on.
	 *
	 * They live in schema-provider-presets.json beside this class.
	 */
	private const FILE = __DIR__ . '/schema-provider-presets.json';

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
			json_decode((string) file_get_contents(self::FILE), true, 8, JSON_THROW_ON_ERROR)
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

<?php

/**
 * OpenRegister Schema Import — ImportedSchema value object.
 *
 * The pure result of mapping an external standard definition into an
 * OpenRegister schema: the schema array (title, description, properties) plus
 * the `configuration` fragments (`jsonld` vocabulary mapping that
 * json-ld-output consumes, and the `importSource` provenance block). Carries
 * no Nextcloud dependencies so importers are unit-testable without a database.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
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

/**
 * The mapped schema produced by a dialect importer.
 *
 * @spec openspec/specs/schema-import/spec.md
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class ImportedSchema implements ImportedSchemaInterface {
	/**
	 * The schema title.
	 *
	 * @var string
	 */
	public readonly string $title;

	/**
	 * The schema description.
	 *
	 * @var string
	 */
	public readonly string $description;

	/**
	 * JSON Schema property definitions keyed by name.
	 *
	 * @var array<string, array<string,mixed>>
	 */
	public readonly array $properties;

	/**
	 * The `configuration.jsonld` block (@vocab, type, properties map).
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $jsonld;

	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['unknownRequested' => [], 'warnings' => [], 'references' => [], 'license' => [], 'configuration' => []];

	/**
	 * The `configuration.importSource` provenance block.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $importSource;

	/**
	 * Requested property names not present on the source type.
	 *
	 * @var array<int, string>
	 */
	public readonly array $unknownRequested;

	/**
	 * What the mapping changed or dropped, with the property path.
	 *
	 * @var array<int, array{path: string, message: string}>
	 */
	public readonly array $warnings;

	/**
	 * Object references found: property, ref, resolvedUrl, title, suggested, boundTo.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public readonly array $references;

	/**
	 * The provider's licence: spdx, name, url, attribution.
	 *
	 * @var array<string, string>
	 */
	public readonly array $license;

	/**
	 * Configuration markers the importer sets on the schema (for example `x-rdf-class`), beside jsonld and importSource.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $configuration;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: heading, definition, importSource, unknownRequested,
	 *                                     warnings, references, license, configuration (the last five optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->importSource = $record['importSource'];
		$this->unknownRequested = $record['unknownRequested'];
		$this->warnings = $record['warnings'];
		$this->references = $record['references'];
		$this->license = $record['license'];
		$this->configuration = $record['configuration'];
		$this->title       = $record['heading']->title;
		$this->description = $record['heading']->description;
		$this->properties  = $record['definition']->properties;
		$this->jsonld      = $record['definition']->jsonld;
	
	}//end __construct()

	/**
	 * Requested property names not present on the source type.
	 *
	 * @return array<int, string> The names.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function unknownRequested(): array {
		return $this->unknownRequested;
	}//end unknownRequested()

	/**
	 * Render the schema payload ready for SchemaMapper hydration / upload.
	 *
	 * Merges the jsonld + importSource fragments under `configuration`,
	 * preserving any caller-supplied configuration.
	 *
	 * @param array<string, mixed> $baseConfiguration Existing configuration to merge into (e.g. on update).
	 *
	 * @return array<string, mixed> The schema array (title, description, properties, configuration).
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function toSchemaArray(array $baseConfiguration = []): array {
		$configuration = array_replace($baseConfiguration, $this->configuration);

		if ($this->jsonld !== []) {
			$configuration['jsonld'] = $this->jsonld;
		}

		$configuration['importSource'] = $this->importSource;

		$source = array_filter(['source' => (new ProvenanceBlock())->sourceUrl(importSource: $this->importSource)]);
		return [
			'title' => $this->title,
			'description' => $this->description,
			'properties' => $this->properties,
			'configuration' => $configuration,
		] + $source;
	}//end toSchemaArray()
}//end class

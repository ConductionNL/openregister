<?php

/**
 * OpenRegister Schema Import — ObjecttypenMapping.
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
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;

/**
 * Maps one objecttype version into an imported schema: the `jsonSchema` runs through the reference
 * resolver, the objecttype's name and description are the title and description, and the version URL
 * and integer are the upstream facts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It assembles the dialect contract's value objects.
 */
class ObjecttypenMapping {

	/**
	 * Constructor.
	 *
	 * @param ObjecttypenApi       $api       The API reader.
	 * @param ObjecttypenDocuments $documents Resolves a version's references.
	 */
	public function __construct(
		private readonly ObjecttypenApi $api,
		private readonly ObjecttypenDocuments $documents
	) {
	}//end __construct()

	/**
	 * Read the objecttype and its versions, choose one and map it.
	 *
	 * @param SourceReference $source  The provider and the reference (`<uuid>` or `<uuid>@<version>`).
	 * @param ImportOptions   $options The import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the reference is malformed or no version can be imported.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException is built through its named constructor.
	 */
	public function importReference(SourceReference $source, ImportOptions $options): ImportedSchema {
		$reference  = ObjecttypeReference::parse(reference: $source->reference);
		$objecttype = $this->api->objecttype(provider: $source->provider, uuid: $reference->uuid);
		$versions   = $this->api->versions(provider: $source->provider, uuid: $reference->uuid);
		$version    = (new ObjecttypeVersions())->choose(versions: $versions, pinned: $reference->version);
		if ($version === null) {
			throw SchemaImportException::unknownReference($source->reference, DialectDetector::DIALECT_OBJECTTYPEN);
		}

		$record = ['provider' => $source->provider, 'objecttype' => $objecttype, 'version' => $version, 'reference' => $reference];

		return $this->map(selection: new ObjecttypeSelection(record: $record), options: $options);
	}//end importReference()

	/**
	 * Map a chosen version.
	 *
	 * @param ObjecttypeSelection $selection The provider, objecttype, version and reference.
	 * @param ImportOptions       $options   The import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function map(ObjecttypeSelection $selection, ImportOptions $options): ImportedSchema {
		$document   = new RefDocument(document: $selection->version['jsonSchema'], fetchUrl: $this->versionUrl(selection: $selection));
		$resolution = $this->documents->resolve(provider: $selection->provider, document: $document);
		$all        = $this->markRequired(properties: $resolution->properties, schema: $selection->version['jsonSchema']);
		$unknown    = $this->unknownRequested(properties: $all, options: $options);

		$resolution->properties = $this->subset(properties: $all, options: $options);

		return new ImportedSchema(record: $this->record(selection: $selection, resolution: $resolution) + ['unknownRequested' => $unknown]);
	}//end map()

	/**
	 * The import record without the unknown requested names.
	 *
	 * @param ObjecttypeSelection $selection  The selection.
	 * @param RefResolution       $resolution The resolution, its properties already limited to the subset.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function record(ObjecttypeSelection $selection, RefResolution $resolution): array {
		$title = (string) ($selection->objecttype['name'] ?? $selection->reference->uuid);

		return [
			'heading' => new ImportedSchemaHeading(title: $title, description: (string) ($selection->objecttype['description'] ?? '')),
			'definition' => new ImportedSchemaDefinition(properties: $resolution->properties, jsonld: []),
			'importSource' => $this->importSource(selection: $selection, properties: $resolution->properties),
			'warnings' => $resolution->warnings,
			'references' => $resolution->references,
			'license' => $selection->provider->license,
		];
	}//end record()

	/**
	 * The URL of a version: the one the API sent, else built from the API root.
	 *
	 * @param ObjecttypeSelection $selection The selection.
	 *
	 * @return string The version URL.
	 */
	private function versionUrl(ObjecttypeSelection $selection): string {
		$url = $selection->version['url'] ?? null;
		if (is_string($url) === true && $url !== '') {
			return $url;
		}

		$root = $this->api->root(provider: $selection->provider);

		return $root . '/objecttypes/' . $selection->reference->uuid . '/versions/' . (int) $selection->version['version'];
	}//end versionUrl()

	/**
	 * Mark the properties the JSON Schema lists as required.
	 *
	 * @param array<string, mixed> $properties The resolved properties.
	 * @param array<string, mixed> $schema     The version's JSON Schema.
	 *
	 * @return array<string, mixed> The properties, `required: true` on the required ones.
	 */
	private function markRequired(array $properties, array $schema): array {
		foreach ((array) ($schema['required'] ?? []) as $name) {
			if (is_string($name) === true && is_array($properties[$name] ?? null) === true) {
				$properties[$name]['required'] = true;
			}
		}

		return $properties;
	}//end markRequired()

	/**
	 * Limit the properties to the requested subset.
	 *
	 * @param array<string, mixed> $properties The properties.
	 * @param ImportOptions        $options    The options.
	 *
	 * @return array<string, mixed> The properties of the subset, or all of them without one.
	 */
	private function subset(array $properties, ImportOptions $options): array {
		if ($options->hasSubset() === false) {
			return $properties;
		}

		return array_intersect_key($properties, array_flip($options->propertySubset));
	}//end subset()

	/**
	 * The requested property names the version does not have.
	 *
	 * @param array<string, mixed> $properties The properties.
	 * @param ImportOptions        $options    The options.
	 *
	 * @return array<int, string> The unknown names.
	 */
	private function unknownRequested(array $properties, ImportOptions $options): array {
		return array_values(array_filter($options->propertySubset, static fn (string $name): bool => isset($properties[$name]) === false));
	}//end unknownRequested()

	/**
	 * The import source block: reference, upstream version facts and the baseline.
	 *
	 * @param ObjecttypeSelection  $selection  The selection.
	 * @param array<string, mixed> $properties The imported properties.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function importSource(ObjecttypeSelection $selection, array $properties): array {
		return [
			'dialect' => DialectDetector::DIALECT_OBJECTTYPEN,
			'reference' => $selection->reference->toString(),
			'upstream' => ['url' => $this->versionUrl(selection: $selection), 'version' => (string) (int) $selection->version['version']],
			'importedAt' => gmdate('c'),
			'baseline' => $properties,
		];
	}//end importSource()

}//end class

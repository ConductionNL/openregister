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

use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;

/**
 * Maps one objecttype version into an imported schema: the `jsonSchema` runs through the reference
 * resolver, the objecttype's name and description are the title and description, and the version URL
 * and integer are the upstream facts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
class ObjecttypenMapping {

	/**
	 * Constructor.
	 *
	 * @param ObjecttypenApi    $api      The API reader (for URLs).
	 * @param RefResolver       $resolver The reference resolver.
	 * @param BoundSchemaLookup $bound    Finds local schemas already imported from a URL.
	 */
	public function __construct(
		private readonly ObjecttypenApi $api,
		private readonly RefResolver $resolver,
		private readonly BoundSchemaLookup $bound
	) {
	}//end __construct()

	/**
	 * Map a chosen version.
	 *
	 * @param SchemaProvider       $provider   The provider (its licence travels with the schema).
	 * @param array<string, mixed> $objecttype The objecttype record.
	 * @param array<string, mixed> $version    The chosen version record, with its `jsonSchema`.
	 * @param ObjecttypeReference  $reference  The reference imported.
	 * @param ImportOptions        $options    The import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function map(SchemaProvider $provider, array $objecttype, array $version,
		ObjecttypeReference $reference, ImportOptions $options): ImportedSchema {
		$versionUrl = $this->versionUrl(provider: $provider, reference: $reference, version: $version);
		$resolution = $this->resolver->resolve(
			document: new RefDocument(document: $version['jsonSchema'], fetchUrl: $versionUrl),
			context: new RefContext(provider: $provider, bound: $this->bound)
		);
		$marked = $this->markRequired(properties: $resolution->properties, schema: $version['jsonSchema']);

		[$properties, $unknownRequested] = $this->subset(properties: $marked, options: $options);

		$title   = (string) ($objecttype['name'] ?? $reference->uuid);
		$heading = new ImportedSchemaHeading(title: $title, description: (string) ($objecttype['description'] ?? ''));
		$origin  = $this->importSource(reference: $reference, versionUrl: $versionUrl, version: $version, properties: $properties);

		return new ImportedSchema(
			record: [
				'heading' => $heading,
				'definition' => new ImportedSchemaDefinition(properties: $properties, jsonld: []),
				'importSource' => $origin,
				'unknownRequested' => $unknownRequested,
				'warnings' => $resolution->warnings,
				'references' => $resolution->references,
				'license' => $provider->license,
			]
		);
	}//end map()

	/**
	 * The URL of a version: the one the API sent, else built from the API root.
	 *
	 * @param SchemaProvider       $provider  The provider.
	 * @param ObjecttypeReference  $reference The reference.
	 * @param array<string, mixed> $version   The chosen version.
	 *
	 * @return string The version URL.
	 */
	private function versionUrl(SchemaProvider $provider, ObjecttypeReference $reference, array $version): string {
		if (is_string($version['url'] ?? null) === true && $version['url'] !== '') {
			return $version['url'];
		}

		return $this->api->root(provider: $provider) . '/objecttypes/' . $reference->uuid . '/versions/' . (int) $version['version'];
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
	 * @return array{0: array<string, mixed>, 1: array<int, string>} The properties and the requested names that do not exist.
	 */
	private function subset(array $properties, ImportOptions $options): array {
		if ($options->hasSubset() === false) {
			return [$properties, []];
		}

		$unknown = array_values(array_filter($options->propertySubset, static fn (string $name): bool => isset($properties[$name]) === false));

		return [array_intersect_key($properties, array_flip($options->propertySubset)), $unknown];
	}//end subset()

	/**
	 * The import source block: reference, upstream version facts and the baseline.
	 *
	 * @param ObjecttypeReference  $reference  The reference.
	 * @param string               $versionUrl The version URL.
	 * @param array<string, mixed> $version    The chosen version.
	 * @param array<string, mixed> $properties The imported properties.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function importSource(ObjecttypeReference $reference, string $versionUrl, array $version, array $properties): array {
		return [
			'dialect' => DialectDetector::DIALECT_OBJECTTYPEN,
			'reference' => $reference->toString(),
			'upstream' => ['url' => $versionUrl, 'version' => (string) (int) $version['version']],
			'importedAt' => gmdate('c'),
			'baseline' => $properties,
		];
	}//end importSource()

}//end class

<?php

/**
 * Tests for the imported schema built from a mapped JSON Schema or OpenAPI document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use OCA\OpenRegister\Service\SchemaImport\JsonSchema\MappedSchema;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MappedSchema.
 */
class MappedSchemaTest extends TestCase {

	/**
	 * A source on a provider with the given licence.
	 *
	 * @param array<string, string> $license The provider's licence block.
	 *
	 * @return SourceReference The source.
	 */
	private function source(array $license): SourceReference {
		$provider = new SchemaProvider(
			[
				'id' => 'docs',
				'preset' => null,
				'kind' => 'json-schema-url',
				'dialect' => 'json-schema',
				'title' => 'Docs',
				'enabled' => true,
				'config' => ['url' => 'https://example.org/schemas/a.json'],
				'license' => $license,
			]
		);

		return new SourceReference(provider: $provider, reference: 'schemas/person.json');
	}//end source()

	/**
	 * A resolution with these properties, references and warnings.
	 *
	 * @param array<string, mixed> $properties The resolved properties.
	 * @param array<int, mixed>    $references The references found.
	 * @param array<int, mixed>    $warnings   The warnings raised.
	 *
	 * @return RefResolution The resolution.
	 */
	private function resolution(array $properties, array $references = [], array $warnings = []): RefResolution {
		$resolution             = new RefResolution();
		$resolution->properties = $properties;
		$resolution->references = $references;
		$resolution->warnings   = $warnings;

		return $resolution;
	}//end resolution()

	/**
	 * The document's title and description, the resolved properties, references, warnings and licence end up on the schema.
	 *
	 * @return void
	 */
	public function testTheSchemaCarriesTheDocumentAndTheResolution(): void {
		$properties = ['name' => ['type' => 'string']];
		$schema     = MappedSchema::of(
			source: $this->source(['spdx' => 'CC0-1.0']),
			mapped: [
				'dialect' => 'json-schema',
				'name' => 'person',
				'target' => ['title' => 'Person', 'description' => 'A natural person.'],
				'resolution' => $this->resolution(
					properties: $properties,
					references: ['https://example.org/schemas/address.json'],
					warnings: ['unsupported keyword: if']
				),
				'fetchUrl' => 'https://example.org/schemas/person.json',
				'upstream' => 'v2',
			]
		);

		$this->assertSame('Person', $schema->title);
		$this->assertSame('A natural person.', $schema->description);
		$this->assertSame($properties, $schema->properties);
		$this->assertSame([], $schema->jsonld);
		$this->assertSame(['https://example.org/schemas/address.json'], $schema->references);
		$this->assertSame(['unsupported keyword: if'], $schema->warnings);
		$this->assertSame(['spdx' => 'CC0-1.0'], $schema->license);
		$this->assertSame([], $schema->unknownRequested);
	}//end testTheSchemaCarriesTheDocumentAndTheResolution()

	/**
	 * Without a title the document's name is the title; without a description it is empty.
	 *
	 * @return void
	 */
	public function testTheNameIsTheFallbackTitle(): void {
		$schema = MappedSchema::of(
			source: $this->source([]),
			mapped: [
				'dialect' => 'openapi',
				'name' => 'Pet',
				'target' => [],
				'resolution' => $this->resolution(properties: []),
				'fetchUrl' => 'https://example.org/openapi.json',
				'upstream' => null,
			]
		);

		$this->assertSame('Pet', $schema->title);
		$this->assertSame('', $schema->description);
	}//end testTheNameIsTheFallbackTitle()

	/**
	 * The provenance block names the dialect, the reference, the fetch URL, the upstream version,
	 * when it was imported and the resolved properties as its baseline.
	 *
	 * @return void
	 */
	public function testTheImportSourceRecordsWhereTheSchemaCameFrom(): void {
		$properties = ['id' => ['type' => 'integer']];
		$before     = time();
		$schema     = MappedSchema::of(
			source: $this->source([]),
			mapped: [
				'dialect' => 'openapi',
				'name' => 'Pet',
				'target' => ['title' => 'Pet'],
				'resolution' => $this->resolution(properties: $properties),
				'fetchUrl' => 'https://example.org/openapi.json',
				'upstream' => '1.4.0',
			]
		);
		$after = time();

		$source = $schema->importSource;
		$this->assertSame(['dialect', 'reference', 'url', 'upstream', 'importedAt', 'baseline'], array_keys($source));
		$this->assertSame('openapi', $source['dialect']);
		$this->assertSame('schemas/person.json', $source['reference']);
		$this->assertSame('https://example.org/openapi.json', $source['url']);
		$this->assertSame('1.4.0', $source['upstream']);
		$this->assertSame($properties, $source['baseline']);

		$importedAt = strtotime($source['importedAt']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $source['importedAt']);
		$this->assertGreaterThanOrEqual($before, $importedAt);
		$this->assertLessThanOrEqual($after, $importedAt);
	}//end testTheImportSourceRecordsWhereTheSchemaCameFrom()
}//end class

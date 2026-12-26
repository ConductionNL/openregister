<?php

/**
 * Unit tests for SchemaImportService — registry, dialect resolution, discovery,
 * and update-from-source orchestration over the bundled snapshots. Pure — no
 * Nextcloud/DB dependency.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\GgmUpload;
use OCA\OpenRegister\Service\SchemaImport\SourceUpdate;
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;
use PHPUnit\Framework\TestCase;

class SchemaImportServiceTest extends TestCase {
	private SchemaImportService $service;

	protected function setUp(): void {
		$this->service = new SchemaImportService(
			new DialectDetector(),
			new ThreeWayMerge()
		);
	}

	public function testRegistersBundledDialects(): void {
		$dialects = $this->service->importableDialects();
		$this->assertContains('schema.org', $dialects);
		$this->assertContains('ggm', $dialects);
	}

	public function testDiscoverSchemaOrg(): void {
		$out = $this->service->discover('schema.org', 'person');
		$this->assertSame('schema.org', $out['dialect']);
		$this->assertNotEmpty($out['snapshotVersion']);
		$this->assertNotEmpty($out['results']);
	}

	public function testDiscoverGgm(): void {
		$out = $this->service->discover('ggm', 'zaak');
		$this->assertNotEmpty($out['results']);
		$this->assertSame('ZAAK', $out['results'][0]['id']);
	}

	public function testUnknownDialectThrows404(): void {
		$this->expectException(SchemaImportException::class);
		$this->service->discover('dcat', 'x');
	}

	/**
	 * A document that detection reads as JSON Schema goes down the Schema.org path when the upload names it.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-explicit-dialect-overrides-detection
	 *
	 * @return void
	 */
	public function testResolveUploadDialectExplicitWins(): void {
		// A doc that would detect as json-schema, but explicitly schema.org.
		$doc = ['$schema' => 'x', 'type' => 'object'];
		$this->assertSame('json-schema', (new DialectDetector())->detect($doc));
		$this->assertSame('json-schema', $this->service->resolveUploadDialect($doc, null));
		$this->assertSame('schema.org', $this->service->resolveUploadDialect($doc, 'schema.org'));
	}

	public function testResolveUploadDialectDetects(): void {
		$doc = ['openapi' => '3.1.0', 'components' => []];
		$this->assertSame('openapi', $this->service->resolveUploadDialect($doc, null));
	}

	/**
	 * A plain JSON Schema document uploaded without a dialect parameter is sniffed as json-schema, which the controller ingests unchanged.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-existing-uploads-unaffected
	 *
	 * @return void
	 */
	public function testAPlainJsonSchemaWithoutADialectResolvesToJsonSchema(): void {
		$doc = ['$schema' => 'http://json-schema.org/draft-07/schema#', 'type' => 'object', 'properties' => ['name' => ['type' => 'string']]];
		$this->assertSame('json-schema', $this->service->resolveUploadDialect($doc, null));
	}

	/**
	 * JSON that matches no dialect is refused with 422, and the error names every supported dialect.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-undetectable-input-rejected
	 *
	 * @return void
	 */
	public function testResolveUploadDialectUndetectableThrows422(): void {
		$this->expectException(SchemaImportException::class);
		try {
			$this->service->resolveUploadDialect(['foo' => 'bar'], null);
		} catch (SchemaImportException $e) {
			$this->assertSame(422, $e->getHttpStatus());
			foreach (DialectDetector::supportedDialects() as $dialect) {
				$this->assertStringContainsString($dialect, $e->getMessage());
			}
			throw $e;
		}
	}

	public function testResolveUploadDialectUnsupportedExplicitThrows422(): void {
		$this->expectException(SchemaImportException::class);
		try {
			$this->service->resolveUploadDialect(['type' => 'object'], 'rdf');
		} catch (SchemaImportException $e) {
			$this->assertSame(422, $e->getHttpStatus());
			throw $e;
		}
	}

	/**
	 * The preview lists the added property and changes nothing: the service holds no store, and the schema's own properties are as they were.
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-update-from-source-previews-the-diff
	 *
	 * @return void
	 */
	public function testPreviewUpdateFromSourcePreviewsAddedProperty(): void {
		// Import Person with a subset, then simulate a local schema that lacks
		// a property the (full) source has → update-from-source should add it.
		$imported = $this->service->import('schema.org', 'Person', new ImportOptions(['propertySubset' => ['email']]));

		$diff = $this->service->previewUpdateFromSource(update: new SourceUpdate(importSource: $imported->importSource, currentProperties: $imported->properties));

		// The full Person import has more direct properties than the subset.
		$this->assertNotEmpty($diff['added']);
		$this->assertContains('givenName', $diff['added']);
		$this->assertTrue($diff['applied']);
		$this->assertArrayHasKey('givenName', $diff['merged']);
		$this->assertArrayNotHasKey('givenName', $imported->properties);
	}

	public function testPreviewUpdateFromSourceKeepsLocalAddition(): void {
		$imported = $this->service->import('schema.org', 'Person', new ImportOptions(['propertySubset' => ['email']]));

		$current = $imported->properties;
		$current['internalNote'] = ['type' => 'string'];

		$diff = $this->service->previewUpdateFromSource(update: new SourceUpdate(importSource: $imported->importSource, currentProperties: $current));

		$this->assertContains('internalNote', $diff['keptLocal']);
		$this->assertArrayHasKey('internalNote', $diff['merged']);
	}

	public function testPreviewWithoutSourceThrows(): void {
		$this->expectException(SchemaImportException::class);
		$this->service->previewUpdateFromSource(new SourceUpdate(['dialect' => '', 'reference' => ''], []));
	}

	public function testGgmUploadImport(): void {
		$normalised = json_decode(
			(string)file_get_contents(dirname(__DIR__, 4) . '/lib/Resources/ggm/ggm-snapshot.json'),
			true
		);

		$imported = $this->service->importGgmUpload(new GgmUpload($normalised, 'ZAAK'), new ImportOptions([]));
		$this->assertSame('Zaak', $imported->title);
		$this->assertSame('upload', $imported->importSource['source']);
	}
}

<?php

/**
 * SchemaImportService: snapshot versions read from (or defaulted for) the resource
 * root, registering a dialect importer, snapshot info, and a preview whose recorded
 * baseline is not a property map.
 *
 * SchemaImportServiceTest covers discovery, dialect detection and the merge preview
 * against the bundled snapshots.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader;
use OCA\OpenRegister\Service\SchemaImport\SourceUpdate;
use OCA\OpenRegister\Service\SchemaImport\BundledImporters;
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use OCA\OpenRegister\Service\SchemaImport\SchemaDialectImporter;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\SchemaImport\SchemaImportService
 * @covers \OCA\OpenRegister\Service\ServiceRegistrar
 * @uses \OCA\OpenRegister\Service\SchemaImport\BundledImporters
 * @uses \OCA\OpenRegister\Service\SchemaImport\GgmImporter
 * @uses \OCA\OpenRegister\Service\SchemaImport\GgmSnapshot
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchema
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading
 * @uses \OCA\OpenRegister\Service\SchemaImport\MergeInstruction
 * @uses \OCA\OpenRegister\Service\SchemaImport\SchemaOrgImporter
 * @uses \OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot
 * @uses \OCA\OpenRegister\Service\SchemaImport\SourceUpdate
 * @uses \OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge
 * @uses \OCA\OpenRegister\Service\SchemaImport\PresetDialectAliases
 * @uses \OCA\OpenRegister\Service\SchemaImport\GgmUploadImport
 * @uses \OCA\OpenRegister\Service\SchemaImport\BrowseQuery
 * @uses \OCA\OpenRegister\Service\SchemaImport\BrowseResult
 * @uses \OCA\OpenRegister\Service\SchemaImport\UpstreamVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\SnapshotDialectImporter
 * @uses \OCA\OpenRegister\Service\SchemaImport\SourceReference
 * @uses \OCA\OpenRegister\Service\SchemaImport\ProbeResult
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets
 */
class SchemaImportServiceRegistryTest extends TestCase {

	private string $root;

	protected function setUp(): void {
		parent::setUp();
		$this->root = sys_get_temp_dir() . '/or-schema-import-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/schemaorg', 0777, true);
		mkdir($this->root . '/ggm', 0777, true);
	}

	protected function tearDown(): void {
		foreach (['schemaorg/version.json', 'ggm/version.json'] as $file) {
			if (is_file($this->root . '/' . $file) === true) {
				unlink($this->root . '/' . $file);
			}
		}

		rmdir($this->root . '/schemaorg');
		rmdir($this->root . '/ggm');
		rmdir($this->root);
		parent::tearDown();
	}

	private function service(): SchemaImportService {
		$service = new SchemaImportService(new DialectDetector(), new ThreeWayMerge());
		foreach (BundledImporters::at($this->root) as $importer) {
			$service->register($importer);
		}

		return $service;
	}

	public function testAMissingVersionFileFallsBackToUnknown(): void {
		$this->assertSame(
			['dialect' => 'schema.org', 'snapshotVersion' => 'schemaorg-unknown', 'upstreamVersion' => ['version' => 'schemaorg-unknown', 'url' => 'https://schema.org/version/latest/schemaorg-current-https.jsonld']],
			$this->service()->snapshotInfo('schema.org')
		);
	}

	public function testAVersionFileWithoutAStringVersionFallsBackToUnknown(): void {
		file_put_contents($this->root . '/schemaorg/version.json', json_encode(['version' => 3]));

		$this->assertSame('schemaorg-unknown', $this->service()->snapshotInfo('schema.org')['snapshotVersion']);
	}

	public function testAVersionFileNamesTheSnapshot(): void {
		file_put_contents($this->root . '/schemaorg/version.json', json_encode(['version' => 'schemaorg-29.0']));

		$this->assertSame('schemaorg-29.0', $this->service()->snapshotInfo('schema.org')['snapshotVersion']);
	}

	/**
	 * REQ-SIE-010: the container-injected RDF importer registers under the dialect rdf.
	 */
	public function testTheInjectedRdfImporterRegistersUnderRdf(): void {
		$rdf     = new RdfImporter(new RdfSourceReader($this->createMock(SchemaDocumentFetcher::class)));
		$service = new SchemaImportService(new DialectDetector(), new ThreeWayMerge(), $rdf);

		$this->assertContains('rdf', $service->importableDialects());
		$this->assertSame($rdf, $service->importerFor('rdf'));
	}

	/**
	 * REQ-SIE-010: the service the app container builds carries the RDF importer, so rdf
	 * providers and uploads reach it in production and not only in tests.
	 */
	public function testTheContainerBuiltServiceRegistersTheRdfImporter(): void {
		$rdf       = new RdfImporter(new RdfSourceReader($this->createMock(SchemaDocumentFetcher::class)));
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->with(RdfImporter::class)->willReturn($rdf);

		$build   = new \ReflectionMethod(\OCA\OpenRegister\Service\ServiceRegistrar::class, 'buildSchemaImportService');
		$service = $build->invoke(null, $container);

		$this->assertSame($rdf, $service->importerFor('rdf'));
	}

	/**
	 * REQ-SIE-010: a provider of an RDF kind (the schema.org preset) is read by the rdf importer when one is registered.
	 */
	public function testAnRdfKindProviderRoutesToTheRdfImporter(): void {
		$rdf     = new RdfImporter(new RdfSourceReader($this->createMock(SchemaDocumentFetcher::class)));
		$with    = new ProviderImportService(new SchemaImportService(new DialectDetector(), new ThreeWayMerge(), $rdf));
		$without = new ProviderImportService($this->service());
		$preset  = (new SchemaProviderPresets())->get('schemaorg');

		$this->assertSame($rdf, $with->importerFor($preset));
		$this->assertSame('schema.org', $without->importerFor($preset)->dialect());
	}

	public function testARegisteredImporterAnswersForItsDialectAndReplacesASameNamedOne(): void {
		$service = $this->service();
		$importer = $this->importer('schema.org', 'custom-1');
		$service->register($importer);

		$this->assertSame(['schema.org', 'ggm'], $service->importableDialects());
		$this->assertSame($importer, $service->importerFor('schema.org'));
		$this->assertSame('custom-1', $service->snapshotInfo('schema.org')['snapshotVersion']);
	}

	public function testAPreviewWithANonMapBaselineMergesAgainstNoBaseline(): void {
		$service = $this->service();
		$service->register($this->importer('fake', 'v1'));

		$preview = $service->previewUpdateFromSource(new SourceUpdate(['dialect' => 'fake', 'reference' => 'Thing', 'baseline' => 'corrupt'], ['name' => ['type' => 'string']]));

		$this->assertSame(['dialect' => 'fake', 'reference' => 'Thing'], $preview['incomingSource']);
		$this->assertSame(['@type' => 'Thing'], $preview['jsonld']);
		$this->assertSame($preview, $preview + (new ThreeWayMerge())->compute(new MergeInstruction([], ['name' => ['type' => 'string']], ['name' => ['type' => 'string'], 'url' => ['type' => 'string']])));
	}

	private function importer(string $dialect, string $version): SchemaDialectImporter {
		$importer = $this->createMock(SchemaDialectImporter::class);
		$importer->method('dialect')->willReturn($dialect);
		$importer->method('upstreamVersion')->willReturn(new UpstreamVersion(['version' => $version]));
		$importer->method('import')->willReturn(new ImportedSchema([
			'heading' => new ImportedSchemaHeading('Thing', ''),
			'definition' => new ImportedSchemaDefinition(['name' => ['type' => 'string'], 'url' => ['type' => 'string']], ['@type' => 'Thing']),
			'importSource' => ['dialect' => $dialect, 'reference' => 'Thing'],
		]));
		return $importer;
	}
}

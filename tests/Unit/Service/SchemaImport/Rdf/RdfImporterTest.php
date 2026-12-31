<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: the live RDF importer probes, browses and imports over a fetched document.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter
 * @uses \OCA\OpenRegister\Service\SchemaImport\DialectFromConstant
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassDraft
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSchemaBuilder
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassResolver
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentFacts
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\BrowseQuery
 * @uses \OCA\OpenRegister\Service\SchemaImport\BrowseResult
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchema
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading
 * @uses \OCA\OpenRegister\Service\SchemaImport\ProbeResult
 * @uses \OCA\OpenRegister\Service\SchemaImport\SourceReference
 * @uses \OCA\OpenRegister\Service\SchemaImport\UpstreamVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfReleaseIndex
 * @uses \OCA\OpenRegister\Exception\SchemaImportException
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfImporterTest extends TestCase {

	private const EX  = 'https://example.org/vocab/trees#';
	private const URL = 'https://example.org/vocab/trees.ttl';

	private function provider(array $config=[]): SchemaProvider {
		return SchemaProvider::fromArray([
			'id' => 'trees',
			'kind' => 'rdf-vocabulary',
			'title' => 'Trees',
			'config' => $config + ['url' => self::URL],
			'allowedHosts' => ['example.org'],
		]);
	}

	private function importer(string $fixture='trees.ttl'): RdfImporter {
		$body    = (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$fixture);
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturn(new FetchedDocument([
			'url' => self::URL, 'body' => $body, 'contentType' => 'text/turtle',
			'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
		]));
		return new RdfImporter(new RdfSourceReader($fetcher));
	}

	public function testDialectIsRdf(): void {
		$this->assertSame('rdf', $this->importer()->dialect());
	}

	public function testProbeCountsClasses(): void {
		$result = $this->importer()->probe($this->provider());

		$this->assertTrue($result->reachable);
		$this->assertSame(3, $result->detail['classes']);
	}

	public function testBrowseListsClassesAndFilters(): void {
		$all = $this->importer()->browse($this->provider(), BrowseQuery::fromArray([]));
		$one = $this->importer()->browse($this->provider(), BrowseQuery::fromArray(['q' => 'perceel']));

		$this->assertCount(3, $all->items);
		$this->assertCount(1, $one->items);
		$this->assertSame(self::EX.'Perceel', $one->items[0]['id']);
	}

	public function testImportMapsAClassWithProvenance(): void {
		$source = new SourceReference($this->provider(), self::EX.'Boom');
		$result = $this->importer()->import($source, new ImportOptions([]));

		$this->assertSame('Boom', $result->title);
		$this->assertArrayHasKey('soort', $result->properties);
		$this->assertSame('rdf', $result->importSource['dialect']);
		$this->assertSame(self::EX.'Boom', $result->importSource['reference']);
		$this->assertSame(hash('sha256', (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl')), $result->importSource['upstream']['sha256']);
		$this->assertSame($result->properties, $result->importSource['baseline']);
	}

	public function testAShapeMinCountReachesTheImportedSchemaAsRequired(): void {
		$source = new SourceReference($this->provider(), self::EX.'Boom');
		$result = $this->importer('trees-shapes.ttl')->import($source, new ImportOptions([]));

		$this->assertTrue($result->properties['soort']['required'] ?? false);
		$this->assertArrayNotHasKey('required', $result->properties['plantdatum']);
	}

	public function testTheClassIriReachesTheSchemaConfiguration(): void {
		$source = new SourceReference($this->provider(), self::EX.'Boom');
		$schema = $this->importer()->import($source, new ImportOptions([]))->toSchemaArray();

		$this->assertSame(self::EX.'Boom', $schema['configuration']['x-rdf-class']);
		$this->assertSame('rdf', $schema['configuration']['importSource']['dialect']);
	}

	public function testImportAcceptsABareClassName(): void {
		$result = $this->importer()->import(new SourceReference($this->provider(), 'Boom'), new ImportOptions([]));

		$this->assertSame(self::EX.'Boom', $result->importSource['reference']);
	}

	public function testPropertySubsetReportsUnknownNames(): void {
		$options = ImportOptions::fromArray(['propertySubset' => ['soort', 'bestaatNiet']]);
		$result  = $this->importer()->import(new SourceReference($this->provider(), self::EX.'Boom'), $options);

		$this->assertSame(['soort'], array_keys($result->properties));
		$this->assertSame(['bestaatNiet'], $result->unknownRequested);
	}

	public function testUnknownClassIsRefused(): void {
		$this->expectException(SchemaImportException::class);

		$this->importer()->import(new SourceReference($this->provider(), self::EX.'Niets'), new ImportOptions([]));
	}

	public function testSyntaxErrorAnswersParseFailedWithTheLine(): void {
		try {
			$this->importer('trees-broken-line-42.ttl')->probe($this->provider());
			$this->fail('A syntax error must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertStringContainsString('42', $exception->getMessage());
		}
	}

	public function testUpstreamVersionFallsBackToTheEtag(): void {
		$version = $this->importer()->upstreamVersion($this->provider());

		$this->assertNotSame('', $version->version);
		$this->assertSame(self::URL, $version->url);
	}

	public function testTheSchemaOrgPresetCarriesItsLicenceIntoTheImport(): void {
		$preset = (new SchemaProviderPresets())->get('schemaorg');
		$result = $this->importer('trees.jsonld')->import(new SourceReference($preset, self::EX.'Boom'), new ImportOptions([]));

		$this->assertSame('CC-BY-SA-3.0', $result->license['spdx']);
	}

	public function testTheSchemaOrgPresetPinsLatestToTheReleaseItsReleasePageNames(): void {
		$fixtures = __DIR__.'/../../../../fixtures/schema-import/rdf/';
		$fetcher  = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(
			static function (SchemaProvider $provider, string $url) use ($fixtures): FetchedDocument {
				$file = str_ends_with($url, 'releases.html') ? 'schemaorg-releases.html' : 'trees.jsonld';
				return new FetchedDocument([
					'url' => $url, 'body' => (string) file_get_contents($fixtures.$file), 'contentType' => null,
					'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
				]);
			}
		);

		$version = (new RdfImporter(new RdfSourceReader($fetcher)))->upstreamVersion((new SchemaProviderPresets())->get('schemaorg'));

		$this->assertSame('30.1', $version->version);
		$this->assertSame('https://schema.org/version/30.1/schemaorg-current-https.jsonld', $version->url);
	}

	public function testTheReleaseIndexIsNotAskedWhenTheDocumentNamesItsVersion(): void {
		$body    = "@prefix owl: <http://www.w3.org/2002/07/owl#> .\n<https://example.org/vocab/trees> a owl:Ontology ; owl:versionInfo \"2.1\" .\n";
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->expects($this->once())->method('get')->willReturn(new FetchedDocument([
			'url' => self::URL, 'body' => $body, 'contentType' => 'text/turtle',
			'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
		]));
		$provider = $this->provider(['versionIndexUrl' => 'https://example.org/releases', 'versionPattern' => '/v([0-9.]+)/']);

		$version = (new RdfImporter(new RdfSourceReader($fetcher)))->upstreamVersion($provider);

		$this->assertSame('2.1', $version->version);
	}

	public function testAnUnreachableProviderPropagatesTheFetchError(): void {
		$fetcher = $this->createMock(SchemaDocumentFetcher::class);
		$fetcher->method('get')->willThrowException(new SchemaFetchException([
			'errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'schema.org did not answer.',
		]));

		try {
			(new RdfImporter(new RdfSourceReader($fetcher)))->probe($this->provider());
			$this->fail('An unreachable provider must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertSame(502, $exception->httpStatus);
			$this->assertSame('provider_unreachable', $exception->errorCode);
		}
	}
}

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
		$fetcher = $this->createMock(type: SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturn(new FetchedDocument(record: [
			'url' => self::URL, 'body' => $body, 'contentType' => 'text/turtle',
			'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
		]));
		return new RdfImporter(reader: new RdfSourceReader(fetcher: $fetcher));
	}

	public function testDialectIsRdf(): void {
		$this->assertSame(expected: 'rdf', actual: $this->importer()->dialect());
	}

	public function testProbeCountsClasses(): void {
		$result = $this->importer()->probe($this->provider());

		$this->assertTrue(condition: $result->reachable);
		$this->assertSame(expected: 3, actual: $result->detail['classes']);
	}

	public function testBrowseListsClassesAndFilters(): void {
		$all = $this->importer()->browse($this->provider(), BrowseQuery::fromArray([]));
		$one = $this->importer()->browse($this->provider(), BrowseQuery::fromArray(['q' => 'perceel']));

		$this->assertCount(expectedCount: 3, haystack: $all->items);
		$this->assertCount(expectedCount: 1, haystack: $one->items);
		$this->assertSame(expected: self::EX.'Perceel', actual: $one->items[0]['id']);
	}

	public function testImportMapsAClassWithProvenance(): void {
		$source = new SourceReference(provider: $this->provider(), reference: self::EX.'Boom');
		$result = $this->importer()->import($source, new ImportOptions(record: []));

		$this->assertSame(expected: 'Boom', actual: $result->title);
		$this->assertArrayHasKey(key: 'soort', array: $result->properties);
		$this->assertSame(expected: 'rdf', actual: $result->importSource['dialect']);
		$this->assertSame(expected: self::EX.'Boom', actual: $result->importSource['reference']);
		$this->assertSame(expected: hash('sha256', (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl')), actual: $result->importSource['upstream']['sha256']);
		$this->assertSame(expected: $result->properties, actual: $result->importSource['baseline']);
	}

	public function testAShapeMinCountReachesTheImportedSchemaAsRequired(): void {
		$source = new SourceReference(provider: $this->provider(), reference: self::EX.'Boom');
		$result = $this->importer(fixture: 'trees-shapes.ttl')->import($source, new ImportOptions(record: []));

		$this->assertTrue(condition: $result->properties['soort']['required'] ?? false);
		$this->assertArrayNotHasKey(key: 'required', array: $result->properties['plantdatum']);
	}

	public function testTheClassIriReachesTheSchemaConfiguration(): void {
		$source = new SourceReference(provider: $this->provider(), reference: self::EX.'Boom');
		$schema = $this->importer()->import($source, new ImportOptions(record: []))->toSchemaArray();

		$this->assertSame(expected: self::EX.'Boom', actual: $schema['configuration']['x-rdf-class']);
		$this->assertSame(expected: 'rdf', actual: $schema['configuration']['importSource']['dialect']);
	}

	public function testImportAcceptsABareClassName(): void {
		$result = $this->importer()->import(new SourceReference(provider: $this->provider(), reference: 'Boom'), new ImportOptions(record: []));

		$this->assertSame(expected: self::EX.'Boom', actual: $result->importSource['reference']);
	}

	public function testPropertySubsetReportsUnknownNames(): void {
		$options = ImportOptions::fromArray(['propertySubset' => ['soort', 'bestaatNiet']]);
		$result  = $this->importer()->import(new SourceReference(provider: $this->provider(), reference: self::EX.'Boom'), $options);

		$this->assertSame(expected: ['soort'], actual: array_keys($result->properties));
		$this->assertSame(expected: ['bestaatNiet'], actual: $result->unknownRequested);
	}

	public function testUnknownClassIsRefused(): void {
		$this->expectException(exception: SchemaImportException::class);

		$this->importer()->import(new SourceReference(provider: $this->provider(), reference: self::EX.'Niets'), new ImportOptions(record: []));
	}

	public function testSyntaxErrorAnswersParseFailedWithTheLine(): void {
		try {
			$this->importer(fixture: 'trees-broken-line-42.ttl')->probe($this->provider());
			$this->fail(message: 'A syntax error must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertStringContainsString(needle: '42', haystack: $exception->getMessage());
		}
	}

	public function testUpstreamVersionFallsBackToTheEtag(): void {
		$version = $this->importer()->upstreamVersion($this->provider());

		$this->assertNotSame(expected: '', actual: $version->version);
		$this->assertSame(expected: self::URL, actual: $version->url);
	}

	public function testTheSchemaOrgPresetCarriesItsLicenceIntoTheImport(): void {
		$preset = (new SchemaProviderPresets())->get('schemaorg');
		$result = $this->importer(fixture: 'trees.jsonld')->import(new SourceReference(provider: $preset, reference: self::EX.'Boom'), new ImportOptions(record: []));

		$this->assertSame(expected: 'CC-BY-SA-3.0', actual: $result->license['spdx']);
	}

	public function testTheSchemaOrgPresetPinsLatestToTheReleaseItsReleasePageNames(): void {
		$fixtures = __DIR__.'/../../../../fixtures/schema-import/rdf/';
		$fetcher  = $this->createMock(type: SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(
			static function (SchemaProvider $provider, string $url) use ($fixtures): FetchedDocument {
				$file = str_ends_with($url, 'releases.html') ? 'schemaorg-releases.html' : 'trees.jsonld';
				return new FetchedDocument(record: [
					'url' => $url, 'body' => (string) file_get_contents($fixtures.$file), 'contentType' => null,
					'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
				]);
			}
		);

		$version = (new RdfImporter(reader: new RdfSourceReader(fetcher: $fetcher)))->upstreamVersion((new SchemaProviderPresets())->get('schemaorg'));

		$this->assertSame(expected: '30.1', actual: $version->version);
		$this->assertSame(expected: 'https://schema.org/version/30.1/schemaorg-current-https.jsonld', actual: $version->url);
	}

	public function testTheReleaseIndexIsNotAskedWhenTheDocumentNamesItsVersion(): void {
		$body    = "@prefix owl: <http://www.w3.org/2002/07/owl#> .\n<https://example.org/vocab/trees> a owl:Ontology ; owl:versionInfo \"2.1\" .\n";
		$fetcher = $this->createMock(type: SchemaDocumentFetcher::class);
		$fetcher->expects($this->once())->method('get')->willReturn(new FetchedDocument(record: [
			'url' => self::URL, 'body' => $body, 'contentType' => 'text/turtle',
			'etag' => '"abc"', 'lastModified' => null, 'source' => 'live',
		]));
		$provider = $this->provider(config: ['versionIndexUrl' => 'https://example.org/releases', 'versionPattern' => '/v([0-9.]+)/']);

		$version = (new RdfImporter(reader: new RdfSourceReader(fetcher: $fetcher)))->upstreamVersion($provider);

		$this->assertSame(expected: '2.1', actual: $version->version);
	}

	public function testAnUnreachableProviderPropagatesTheFetchError(): void {
		$fetcher = $this->createMock(type: SchemaDocumentFetcher::class);
		$fetcher->method('get')->willThrowException(new SchemaFetchException(record: [
			'errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'schema.org did not answer.',
		]));

		try {
			(new RdfImporter(reader: new RdfSourceReader(fetcher: $fetcher)))->probe($this->provider());
			$this->fail(message: 'An unreachable provider must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertSame(expected: 502, actual: $exception->httpStatus);
			$this->assertSame(expected: 'provider_unreachable', actual: $exception->errorCode);
		}
	}
}

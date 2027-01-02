<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentFacts;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-007 and REQ-SIE-010: the version a document names, a floating schema.org URL pinned to it,
 * and the class list in the provider's label language.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentFacts
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSchemaBuilder
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\UpstreamVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDocumentFactsTest extends TestCase {

	private function document(string $url, string $body): FetchedDocument {
		return new FetchedDocument(record: [
			'url' => $url, 'body' => $body, 'contentType' => null, 'etag' => '"e1"', 'lastModified' => null, 'source' => 'live',
		]);
	}

	public function testALatestUrlIsPinnedToTheVersionTheDocumentNames(): void {
		$body  = "@prefix schema: <https://schema.org/> .\n<https://schema.org/> schema:schemaVersion \"30.1\" .\n";
		$doc   = $this->document(url: 'https://schema.org/version/latest/schemaorg-current-https.jsonld', body: $body);
		$graph = (new RdfDocumentParser())->parse($body);

		$version = (new RdfDocumentFacts())->version($doc, $graph);

		$this->assertSame(expected: '30.1', actual: $version->version);
		$this->assertSame(expected: 'https://schema.org/version/30.1/schemaorg-current-https.jsonld', actual: $version->url);
	}

	public function testWithoutAVersionTheEtagIsTheVersionAndTheUrlStaysFloating(): void {
		$body  = "@prefix ex: <https://example.org/> .\nex:a ex:b ex:c .\n";
		$doc   = $this->document(url: 'https://schema.org/version/latest/x.jsonld', body: $body);
		$graph = (new RdfDocumentParser())->parse($body);

		$version = (new RdfDocumentFacts())->version($doc, $graph);

		$this->assertSame(expected: '"e1"', actual: $version->version);
		$this->assertSame(expected: 'https://schema.org/version/latest/x.jsonld', actual: $version->url);
	}

	public function testAKnownVersionPinsTheLatestUrl(): void {
		$doc = $this->document(url: 'https://schema.org/version/latest/schemaorg-current-https.jsonld', body: 'x');

		$version = (new RdfDocumentFacts())->pinnedVersion($doc, '30.1');

		$this->assertSame(expected: '30.1', actual: $version->version);
		$this->assertSame(expected: 'https://schema.org/version/30.1/schemaorg-current-https.jsonld', actual: $version->url);
	}

	public function testWithoutAKnownVersionTheEtagIsTheVersion(): void {
		$doc = $this->document(url: 'https://schema.org/version/latest/x.jsonld', body: 'x');

		$version = (new RdfDocumentFacts())->pinnedVersion($doc, null);

		$this->assertSame(expected: '"e1"', actual: $version->version);
		$this->assertSame(expected: 'https://schema.org/version/latest/x.jsonld', actual: $version->url);
	}

	public function testClassesAreListedForAProvider(): void {
		$body  = (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl');
		$graph = (new RdfDocumentParser())->parse($body);

		$rows = (new RdfDocumentFacts())->index((new SchemaProviderPresets())->get('schemaorg'))->search($graph, '');

		$this->assertCount(expectedCount: 3, haystack: $rows);
	}
}

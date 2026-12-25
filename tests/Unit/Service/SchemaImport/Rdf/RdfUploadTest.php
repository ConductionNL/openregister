<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProvenanceBlock;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfUpload;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: an uploaded Turtle file is imported with upload provenance (provider upload,
 * upstream.sha256, upstream.fileName), a parse error names its line, and a body over 8 MiB is refused.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfUpload
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter
 * @covers \OCA\OpenRegister\Service\SchemaImport\ProvenanceBlock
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
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\PositionedTurtleParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchema
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition
 * @uses \OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading
 * @uses \OCA\OpenRegister\Service\SchemaImport\SourceReference
 * @uses \OCA\OpenRegister\Service\SchemaImport\UpstreamVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfUploadTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function body(string $name='trees.ttl'): string {
		return (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$name);
	}

	private function importer(): RdfImporter {
		return new RdfImporter(new RdfSourceReader($this->createMock(SchemaDocumentFetcher::class)));
	}

	public function testUploadedTurtleCarriesUploadProvenance(): void {
		$provider = (new RdfUpload())->provider($this->body(), '/tmp/../bomen.ttl');
		$imported = $this->importer()->import(new SourceReference($provider, self::EX.'Boom'), new ImportOptions([]));
		$block    = (new ProvenanceBlock())->build($provider, ['reference' => self::EX.'Boom', 'upstream' => $imported->importSource['upstream']]);

		$this->assertSame('upload', $block['provider']);
		$this->assertSame('rdf', $block['dialect']);
		$this->assertSame(hash('sha256', $this->body()), $block['upstream']['sha256']);
		$this->assertSame('bomen.ttl', $block['upstream']['fileName']);
		$this->assertArrayHasKey('soort', $imported->properties);
	}

	public function testSyntaxErrorOnLine42IsRefusedWithTheLine(): void {
		$provider = (new RdfUpload())->provider($this->body('trees-broken-line-42.ttl'), 'kapot.ttl');

		try {
			$this->importer()->probe($provider);
			$this->fail('A syntax error must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertSame('rdf_parse_failed', $exception->errorCode);
			$this->assertSame(422, $exception->httpStatus);
			$this->assertStringContainsString('42', $exception->getMessage());
		}
	}

	public function testABodyOverEightMebibytesIsRefused(): void {
		$this->expectException(SchemaFetchException::class);

		(new RdfUpload())->provider(str_repeat('a', RdfUpload::MAX_BYTES + 1), 'groot.ttl');
	}

	public function testAnEmptyFileIsRefused(): void {
		try {
			(new RdfUpload())->provider("  \n", 'leeg.ttl');
			$this->fail('An empty file must be refused.');
		} catch (SchemaFetchException $exception) {
			$this->assertSame('rdf_parse_failed', $exception->errorCode);
		}
	}
}

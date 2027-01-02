<?php

/**
 * Direct unit tests for the RDF source reader and the SHACL property mapper (REQ-SIE-010).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: the source reader's shapes and release, and the SHACL constraints of a property.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfSourceReader
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfReleaseIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument
 * @uses \OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfSourceAndShapePropertyTest extends TestCase {

	/**
	 * A provider with the given extra config.
	 *
	 * @param array<string, mixed> $config The extra config.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(array $config=[]): SchemaProvider {
		return SchemaProvider::fromArray(
			[
				'id' => 'trees',
				'kind' => 'rdf-vocabulary',
				'title' => 'Trees',
				'config' => $config + ['url' => 'https://example.org/v.ttl'],
				'allowedHosts' => ['example.org'],
			]
		);
	}

	/**
	 * A fetcher that answers every request with the body.
	 *
	 * @param string $body The document body.
	 *
	 * @return SchemaDocumentFetcher The fetcher.
	 */
	private function fetcher(string $body): SchemaDocumentFetcher {
		$fetcher = $this->createMock(type: SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(
			static fn (SchemaProvider $provider, string $url): FetchedDocument => new FetchedDocument(
				record: ['url' => $url, 'body' => $body, 'contentType' => 'text/turtle', 'etag' => null, 'lastModified' => null, 'source' => 'live']
			)
		);
		return $fetcher;
	}

	/**
	 * Without a shapesUrl there is no shapes graph, and with one the shapes are parsed.
	 *
	 * @return void
	 */
	public function testShapesAreReadOnlyWithAShapesUrl(): void {
		$turtle = '@prefix ex: <https://example.org/v#> . ex:a ex:b ex:c .';
		$reader = new RdfSourceReader(fetcher: $this->fetcher(body: $turtle));

		$this->assertNull(actual: $reader->shapes($this->provider()));
		$this->assertNull(actual: $reader->shapes($this->provider(config: ['shapesUrl' => ''])));
		$this->assertInstanceOf(expected: Graph::class, actual: $reader->shapes($this->provider(config: ['shapesUrl' => 'https://example.org/s.ttl'])));
	}

	/**
	 * The document is fetched and parsed into a graph.
	 *
	 * @return void
	 */
	public function testLoadReturnsTheDocumentAndItsGraph(): void {
		$turtle = '@prefix ex: <https://example.org/v#> . ex:a ex:b ex:c .';
		[$document, $graph] = (new RdfSourceReader(fetcher: $this->fetcher(body: $turtle)))->load($this->provider(config: ['format' => 'turtle']));

		$this->assertSame(expected: $turtle, actual: $document->body);
		$this->assertTrue(condition: $graph->hasProperty('https://example.org/v#a', 'https://example.org/v#b'));
	}

	/**
	 * A provider without a release index names no release.
	 *
	 * @return void
	 */
	public function testReleasedIsNullWithoutAReleaseIndex(): void {
		$reader = new RdfSourceReader(fetcher: $this->fetcher(body: ''));

		$this->assertNull(actual: $reader->released($this->provider()));
	}

	/**
	 * Read the mapped property of the shape at the given path.
	 *
	 * @param string $shape The property shape in Turtle, without the sh:path.
	 *
	 * @return array<string, mixed> The mapped property.
	 */
	private function mapped(string $shape): array {
		$graph = new Graph();
		$graph->parse(
			'@prefix sh: <http://www.w3.org/ns/shacl#> . @prefix xsd: <http://www.w3.org/2001/XMLSchema#> . @prefix ex: <https://example.org/v#> .'
			.' ex:S sh:property [ sh:path ex:leaf ; '.$shape.' ] .',
			'turtle'
		);
		$property = $graph->resource('https://example.org/v#S')->getResource('<http://www.w3.org/ns/shacl#property>');
		$mapped   = (new RdfShapeProperty())->of($property);
		$this->assertNotNull(actual: $mapped);
		return $mapped;
	}

	/**
	 * The pattern and the length limits become schema keywords on a single-valued property.
	 *
	 * @return void
	 */
	public function testPatternAndLengthConstraintsBecomeSchemaKeywords(): void {
		$mapped = $this->mapped(shape: 'sh:datatype xsd:string ; sh:maxCount 1 ; sh:pattern "^[a-z]+$" ; sh:minLength 2 ; sh:maxLength 9');

		$this->assertSame(expected: '^[a-z]+$', actual: $mapped['schema']['pattern']);
		$this->assertSame(expected: 2, actual: $mapped['schema']['minLength']);
		$this->assertSame(expected: 9, actual: $mapped['schema']['maxLength']);
		$this->assertFalse(condition: $mapped['array']);
	}

	/**
	 * An sh:in list becomes the enum.
	 *
	 * @return void
	 */
	public function testShInBecomesTheEnum(): void {
		$mapped = $this->mapped(shape: 'sh:datatype xsd:string ; sh:maxCount 1 ; sh:in ( "oak" "ash" )');

		$this->assertSame(expected: ['oak', 'ash'], actual: $mapped['schema']['enum']);
	}

	/**
	 * A required property has sh:minCount of at least one.
	 *
	 * @return void
	 */
	public function testMinCountMakesThePropertyRequired(): void {
		$this->assertTrue(condition: $this->mapped(shape: 'sh:datatype xsd:string ; sh:minCount 1')['required']);
		$this->assertFalse(condition: $this->mapped(shape: 'sh:datatype xsd:string')['required']);
	}

}//end class

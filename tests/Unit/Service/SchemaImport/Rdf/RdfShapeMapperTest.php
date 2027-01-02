<?php

/**
 * Unit test for the SHACL path of the RDF import (L5.3).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeMapper;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: a node shape's property shapes become properties: sh:minCount fills required,
 * sh:maxCount absent makes an array, sh:in, sh:pattern and the lengths become constraints,
 * sh:class becomes a reference, sh:or takes its first member with a warning.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeMapper
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfShapeMapperTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function graph(): Graph {
		return (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees-shapes.ttl'));
	}

	/**
	 * Scenario: SHACL cardinality becomes required and array.
	 */
	public function testShaclCardinalityBecomesRequiredAndArray(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(expected: ['soort', 'staatOp'], actual: $draft['required']);
		$this->assertSame(expected: ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[A-Z]+$', 'minLength' => 2]], actual: $draft['properties']['kenmerk']);
		$this->assertSame(expected: 'string', actual: $draft['properties']['soort']['type']);
	}

	public function testConstraintsAndHeadingsComeFromTheShapeAndThePath(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(
			expected: ['type' => 'string', 'maxLength' => 40, 'enum' => ['eik', 'beuk', 'linde'], 'title' => 'soort', 'description' => 'De boomsoort.'],
			actual: $draft['properties']['soort']
		);
		$this->assertSame(expected: ['type' => 'string', 'format' => 'date', 'title' => 'Plantdatum'], actual: $draft['properties']['plantdatum']);
		$this->assertSame(expected: 'Boom', actual: $draft['title']);
		$this->assertSame(expected: ['x-rdf-class' => self::EX.'Boom'], actual: $draft['configuration']);
	}

	public function testShClassBecomesASingleReference(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(
			expected: [['property' => 'staatOp', 'array' => false, 'ref' => self::EX.'Perceel', 'resolvedUrl' => self::EX.'Perceel', 'title' => 'Perceel', 'suggested' => 'imported']],
			actual: $draft['references']
		);
		$this->assertArrayNotHasKey(key: 'staatOp', array: $draft['properties']);
	}

	public function testShOrTakesTheFirstMemberWithAWarning(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(expected: ['type' => 'number'], actual: $draft['properties']['hoogte']);
		$this->assertContains(needle: ['path' => 'properties.hoogte', 'message' => 'sh:or offers alternatives; the first is used.'], haystack: $draft['warnings']);
	}

	/**
	 * A fetched document whose sh:or list points back at its own shape is typed as text
	 * with a warning, instead of recursing until the request runs out of memory.
	 */
	public function testACyclicShOrIsTypedAsTextWithAWarning(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <https://example.org/v#> .\n"
			."ex:A a sh:NodeShape ; sh:property _:p .\n_:p sh:path ex:x ; sh:maxCount 1 ; sh:or ( _:p ) .",
			['format' => 'turtle']
		);
		$draft = (new RdfShapeMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame(expected: ['type' => 'string'], actual: $draft['properties']['x']);
		$this->assertContains(needle: ['path' => 'properties.x', 'message' => 'sh:or nests too deep or loops; the property is typed as text.'], haystack: $draft['warnings']);
		$this->assertCount(expectedCount: 2, haystack: $draft['warnings']);
$this->assertContains(needle: ['path' => 'properties.x', 'message' => 'sh:or offers alternatives; the first is used.'], haystack: $draft['warnings']);
	}

	public function testAComplexPathIsLeftOutWithAWarning(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertCount(expectedCount: 4, haystack: $draft['properties']);
		$this->assertContains(needle: ['path' => 'properties', 'message' => 'A property shape with a complex sh:path was left out.'], haystack: $draft['warnings']);
	}

	public function testAClassWithoutAShapeHasNoShapeDraft(): void {
		$this->assertNull(actual: (new RdfShapeMapper())->map($this->graph(), self::EX.'Perceel'));
	}

	public function testAClassThatIsItselfANodeShapeIsItsOwnShape(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <https://example.org/v#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n"
			."ex:A a sh:NodeShape ; sh:property [ sh:path ex:naam ; sh:datatype xsd:string ; sh:maxCount 1 ; sh:minCount 1 ] .",
			['format' => 'turtle']
		);
		$draft = (new RdfShapeMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame(expected: ['naam'], actual: $draft['required']);
		$this->assertSame(expected: ['type' => 'string'], actual: $draft['properties']['naam']);
		$this->assertSame(expected: 'A', actual: $draft['title']);
	}

	/**
	 * REQ-SIE-007: the SHACL draft carries the same JSON-LD context as the RDFS draft: @vocab, type and the term map.
	 */
	public function testTheShapeDraftCarriesTheJsonLdContext(): void {
		$graph = (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl'));
		$graph->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees-shapes.ttl'), 'turtle');

		$draft = (new RdfShapeMapper())->map($graph, 'https://example.org/vocab/trees#Boom');

		$this->assertSame(expected: 'https://example.org/vocab/trees#', actual: $draft['jsonld']['@vocab']);
		$this->assertSame(expected: 'https://example.org/vocab/trees#Boom', actual: $draft['jsonld']['type']);
		$this->assertSame(expected: 'https://example.org/vocab/trees#soort', actual: $draft['jsonld']['properties']['soort']);
	}
}

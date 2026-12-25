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
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\PositionedTurtleParser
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

		$this->assertSame(['soort', 'staatOp'], $draft['required']);
		$this->assertSame(['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[A-Z]+$', 'minLength' => 2]], $draft['properties']['kenmerk']);
		$this->assertSame('string', $draft['properties']['soort']['type']);
	}

	public function testConstraintsAndHeadingsComeFromTheShapeAndThePath(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(
			['type' => 'string', 'maxLength' => 40, 'enum' => ['eik', 'beuk', 'linde'], 'title' => 'soort', 'description' => 'De boomsoort.'],
			$draft['properties']['soort']
		);
		$this->assertSame(['type' => 'string', 'format' => 'date', 'title' => 'Plantdatum'], $draft['properties']['plantdatum']);
		$this->assertSame('Boom', $draft['title']);
		$this->assertSame(['x-rdf-class' => self::EX.'Boom'], $draft['configuration']);
	}

	public function testShClassBecomesASingleReference(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(
			[['property' => 'staatOp', 'array' => false, 'ref' => self::EX.'Perceel', 'resolvedUrl' => self::EX.'Perceel', 'title' => 'Perceel', 'suggested' => 'imported']],
			$draft['references']
		);
		$this->assertArrayNotHasKey('staatOp', $draft['properties']);
	}

	public function testShOrTakesTheFirstMemberWithAWarning(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertSame(['type' => 'number'], $draft['properties']['hoogte']);
		$this->assertContains(['path' => 'properties.hoogte', 'message' => 'sh:or offers alternatives; the first is used.'], $draft['warnings']);
	}

	public function testAComplexPathIsLeftOutWithAWarning(): void {
		$draft = (new RdfShapeMapper())->map($this->graph(), self::EX.'Boom');

		$this->assertCount(4, $draft['properties']);
		$this->assertContains(['path' => 'properties', 'message' => 'A property shape with a complex sh:path was left out.'], $draft['warnings']);
	}

	public function testAClassWithoutAShapeHasNoShapeDraft(): void {
		$this->assertNull((new RdfShapeMapper())->map($this->graph(), self::EX.'Perceel'));
	}

	public function testAClassThatIsItselfANodeShapeIsItsOwnShape(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <https://example.org/v#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n"
			."ex:A a sh:NodeShape ; sh:property [ sh:path ex:naam ; sh:datatype xsd:string ; sh:maxCount 1 ; sh:minCount 1 ] .",
			['format' => 'turtle']
		);
		$draft = (new RdfShapeMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame(['naam'], $draft['required']);
		$this->assertSame(['type' => 'string'], $draft['properties']['naam']);
		$this->assertSame('A', $draft['title']);
	}

	/**
	 * REQ-SIE-007: the SHACL draft carries the same JSON-LD context as the RDFS draft: @vocab, type and the term map.
	 */
	public function testTheShapeDraftCarriesTheJsonLdContext(): void {
		$graph = (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl'));
		$graph->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees-shapes.ttl'), 'turtle');

		$draft = (new RdfShapeMapper())->map($graph, 'https://example.org/vocab/trees#Boom');

		$this->assertSame('https://example.org/vocab/trees#', $draft['jsonld']['@vocab']);
		$this->assertSame('https://example.org/vocab/trees#Boom', $draft['jsonld']['type']);
		$this->assertSame('https://example.org/vocab/trees#soort', $draft['jsonld']['properties']['soort']);
	}
}

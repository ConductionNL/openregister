<?php

/**
 * Unit test for the SHACL and RDFS paths giving the same schema (REQ-SIE-010).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassDraft;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: the draft of a class is the same through SHACL and through RDFS.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassDraft
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeMapper
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfEnumeration
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfImportConsistencyTest extends TestCase {

	private const PREFIXES = "@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n"
		."@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n"
		."@prefix owl: <http://www.w3.org/2002/07/owl#> .\n"
		."@prefix sh: <http://www.w3.org/ns/shacl#> .\n"
		."@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n"
		."@prefix ex: <https://example.org/v#> .\n";

	/**
	 * Parse a Turtle fragment behind the shared prefixes.
	 *
	 * @param string $turtle The statements.
	 *
	 * @return Graph The graph.
	 */
	private function graph(string $turtle): Graph {
		$graph = new Graph();
		$graph->parse(self::PREFIXES.$turtle, 'turtle');
		return $graph;
	}

	/**
	 * A separate shapes file keeps the class title and description.
	 *
	 * @return void
	 */
	public function testASeparateShapesFileKeepsTheClassTitleAndDescription(): void {
		$vocabulary = $this->graph(turtle: 'ex:Tree a rdfs:Class ; rdfs:label "Tree" ; rdfs:comment "A woody plant." .');
		$shapes     = $this->graph(
			turtle: 'ex:TreeShape a sh:NodeShape ; sh:targetClass ex:Tree ;'
			.' sh:property [ sh:path ex:height ; sh:datatype xsd:integer ; sh:maxCount 1 ] .'
		);

		$draft = (new RdfClassDraft(options: new RdfDraftOptions(record: ['shapes' => $shapes])))
			->draft($vocabulary, 'https://example.org/v#Tree');

		$this->assertSame(expected: 'Tree', actual: $draft['title']);
		$this->assertSame(expected: 'A woody plant.', actual: $draft['description']);
		$this->assertArrayHasKey(key: 'height', array: $draft['properties']);
	}

	/**
	 * An unbounded property is single-valued on both paths when arraysWhenUnbounded is off.
	 *
	 * @return void
	 */
	public function testUnboundedPropertiesAreSingleOnBothPathsWhenArraysWhenUnboundedIsOff(): void {
		$graph = $this->graph(
			turtle: 'ex:Tree a rdfs:Class, sh:NodeShape ; sh:property [ sh:path ex:leaf ; sh:datatype xsd:string ] .'
			.' ex:leaf a rdf:Property ; rdfs:domain ex:Tree ; rdfs:range xsd:string .'
		);

		$shaped = (new RdfClassDraft(options: new RdfDraftOptions(record: ['arraysWhenUnbounded' => false])))->draft($graph, 'https://example.org/v#Tree');
		$off    = new RdfDraftOptions(record: ['arraysWhenUnbounded' => false, 'preferShapes' => false]);
		$rdfs   = (new RdfClassDraft(options: $off))->draft($graph, 'https://example.org/v#Tree');

		$this->assertSame(expected: 'string', actual: $shaped['properties']['leaf']['type']);
		$this->assertSame(expected: 'string', actual: $rdfs['properties']['leaf']['type']);
	}

	/**
	 * An unbounded shape property is an array when arraysWhenUnbounded is on.
	 *
	 * @return void
	 */
	public function testUnboundedShapePropertyIsAnArrayWhenArraysWhenUnboundedIsOn(): void {
		$graph = $this->graph(turtle: 'ex:Tree a rdfs:Class, sh:NodeShape ; sh:property [ sh:path ex:leaf ; sh:datatype xsd:string ] .');

		$draft = (new RdfClassDraft(options: new RdfDraftOptions(record: ['arraysWhenUnbounded' => true])))->draft($graph, 'https://example.org/v#Tree');

		$this->assertSame(expected: 'array', actual: $draft['properties']['leaf']['type']);
	}

	/**
	 * A blank-node range is text with a warning and no reference.
	 *
	 * @return void
	 */
	public function testABlankNodeRangeIsTextWithAWarningAndNoReference(): void {
		$graph = $this->graph(
			turtle: 'ex:Tree a rdfs:Class .'
			.' ex:owner a rdf:Property ; rdfs:domain ex:Tree ; rdfs:range [ owl:unionOf ( ex:Person ex:Company ) ] .'
		);

		$draft = (new RdfClassDraft())->draft($graph, 'https://example.org/v#Tree');

		$this->assertSame(expected: 'string', actual: $draft['properties']['owner']['type']);
		$this->assertNotSame(expected: [], actual: $draft['warnings']);
		foreach ($draft['references'] as $reference) {
			$this->assertStringNotContainsString(needle: '_:', haystack: (string) $reference['ref']);
		}
	}

	/**
	 * An enumeration without members has no empty enum and a warning.
	 *
	 * @return void
	 */
	public function testAnEnumerationWithoutMembersHasNoEmptyEnum(): void {
		$graph = $this->graph(
			turtle: '@prefix s: <https://schema.org/> . ex:Tree a rdfs:Class .'
			.' ex:Kind a rdfs:Class ; rdfs:subClassOf s:Enumeration .'
			.' ex:kind a rdf:Property ; rdfs:domain ex:Tree ; rdfs:range ex:Kind .'
		);

		$draft = (new RdfClassDraft())->draft($graph, 'https://example.org/v#Tree');

		$this->assertArrayNotHasKey(key: 'enum', array: $draft['properties']['kind']);
		$this->assertNotSame(expected: [], actual: $draft['warnings']);
	}

	/**
	 * An empty node shape does not hide the RDFS properties.
	 *
	 * @return void
	 */
	public function testAnEmptyNodeShapeDoesNotHideTheRdfsProperties(): void {
		$graph = $this->graph(
			turtle: 'ex:Tree a rdfs:Class, sh:NodeShape .'
			.' ex:height a rdf:Property ; rdfs:domain ex:Tree ; rdfs:range xsd:integer .'
		);

		$draft = (new RdfClassDraft(options: new RdfDraftOptions(record: ['preferShapes' => true])))->draft($graph, 'https://example.org/v#Tree');

		$this->assertArrayHasKey(key: 'height', array: $draft['properties']);
	}

}//end class

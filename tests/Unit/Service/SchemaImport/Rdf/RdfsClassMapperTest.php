<?php

/**
 * Unit test for the RDFS and OWL path of the RDF import (L5.3).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper;
use OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: a class from Turtle or JSON-LD becomes a draft with its datatype properties,
 * class ranges as references, subClassOf parents for allOf (stop classes left out), labels in
 * the provider's language order and the x-rdf-class marker.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfEnumeration
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\PositionedTurtleParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\InlineJsonLdLoader
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfsClassMapperTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private const PREFIXES = "@prefix ex: <https://example.org/v#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n"
		."@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n";

	private function fixtureGraph(string $name): Graph {
		$body = (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$name);
		return (new RdfDocumentParser())->parse($body);
	}

	private function turtle(string $statements): Graph {
		return (new RdfDocumentParser())->parse(self::PREFIXES.$statements, ['format' => 'turtle']);
	}

	/**
	 * Scenario: Import a class from a Turtle URL (the mapping half).
	 */
	public function testATurtleClassBecomesADraftWithPropertiesAndAReference(): void {
		$draft = (new RdfsClassMapper())->map($this->fixtureGraph('trees.ttl'), self::EX.'Boom');

		$this->assertSame('Boom', $draft['title']);
		$this->assertSame('Een boom in de openbare ruimte.', $draft['description']);
		$this->assertSame(['x-rdf-class' => self::EX.'Boom'], $draft['configuration']);
		$this->assertSame(['plantdatum', 'soort'], array_keys($draft['properties']));
		$this->assertSame(['type' => 'string', 'format' => 'date', 'title' => 'plantdatum'], $draft['properties']['plantdatum']);
		$this->assertSame(['type' => 'string', 'title' => 'soort'], $draft['properties']['soort']);
		$this->assertSame(
			[['property' => 'staatOp', 'array' => false, 'ref' => self::EX.'Perceel', 'resolvedUrl' => self::EX.'Perceel', 'title' => 'Perceel', 'suggested' => 'imported']],
			$draft['references']
		);
		$this->assertSame([], $draft['parents']);
		$this->assertSame([], $draft['warnings']);
	}

	public function testTheJsonLdVariantMapsTheSameClass(): void {
		$draft = (new RdfsClassMapper())->map($this->fixtureGraph('trees.jsonld'), self::EX.'Boom');

		$this->assertSame('Boom', $draft['title']);
		$this->assertSame(['type' => 'string'], $draft['properties']['soort']);
		$this->assertSame('staatOp', $draft['references'][0]['property']);
	}

	/**
	 * Scenario: A parent class in Turtle becomes allOf (the parent list the plan takes).
	 */
	public function testASubClassListsItsParent(): void {
		$this->assertSame([self::EX.'Boom'], (new RdfsClassMapper())->map($this->fixtureGraph('trees.ttl'), self::EX.'Loofboom')['parents']);
	}

	public function testStopClassesAreNotParents(): void {
		$graph = $this->turtle("ex:A a owl:Class ; rdfs:subClassOf owl:Thing , rdfs:Resource , <https://schema.org/Thing> , ex:B .\nex:B a owl:Class .");

		$this->assertSame(['https://example.org/v#B'], (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['parents']);
	}

	/**
	 * Scenario: Labels follow the language order.
	 */
	public function testLabelsFollowTheLanguageOrder(): void {
		$graph  = $this->fixtureGraph('trees.ttl');
		$mapper = new RdfsClassMapper(new XsdDatatypeMap(), new RdfLabels(['en', 'nl']));
		$draft  = $mapper->map($graph, self::EX.'Boom');

		$this->assertSame('Tree', $draft['title']);
		$this->assertSame('A tree in public space.', $draft['description']);
		$this->assertSame('planting date', $draft['properties']['plantdatum']['title']);
	}

	public function testALabelInAnotherLanguageIsUsedWhenNoneMatches(): void {
		$graph = $this->turtle("ex:A a owl:Class ; rdfs:label \"Arbre\"@fr .");

		$this->assertSame('Arbre', (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['title']);
	}

	public function testAClassWithoutALabelIsTitledByItsLocalName(): void {
		$this->assertSame('Perceelgrens', (new RdfsClassMapper())->map($this->turtle('ex:Perceelgrens a owl:Class .'), 'https://example.org/v#Perceelgrens')['title']);
	}

	public function testSchemaOrgDomainAndRangeIncludesAreRead(): void {
		$graph = $this->turtle("@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\nex:A a rdfs:Class .\nex:naam a rdf:Property ; <https://schema.org/domainIncludes> ex:A ; <https://schema.org/rangeIncludes> xsd:date .");

		$this->assertSame(['type' => 'string', 'format' => 'date'], (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['properties']['naam']);
	}

	public function testAResourceThatIsNotTypedAsAPropertyIsLeftOut(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:los rdfs:domain ex:A ; rdfs:range xsd:string .");

		$this->assertSame([], (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['properties']);
	}

	public function testRangesThatMixDatatypesAndClassesBecomeTextWithAWarning(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:B a owl:Class .\nex:p a owl:ObjectProperty ; rdfs:domain ex:A ; rdfs:range ex:B , xsd:string .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame(['type' => 'string'], $draft['properties']['p']);
		$this->assertSame([], $draft['references']);
		$this->assertSame('properties.p', $draft['warnings'][0]['path']);
		$this->assertStringContainsString('mixes datatypes and classes', $draft['warnings'][0]['message']);
	}

	public function testDisagreeingDatatypesBecomeTextWithAWarning(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:p a owl:DatatypeProperty ; rdfs:domain ex:A ; rdfs:range xsd:integer , xsd:date .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame(['type' => 'string'], $draft['properties']['p']);
		$this->assertStringContainsString('several datatypes', $draft['warnings'][0]['message']);
	}

	public function testAgreeingDatatypesKeepTheirType(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:p a owl:DatatypeProperty ; rdfs:domain ex:A ; rdfs:range xsd:int , xsd:integer .");

		$this->assertSame(['type' => 'integer'], (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['properties']['p']);
	}

	public function testSeveralClassRangesTakeTheFirstWithAWarning(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:p a owl:ObjectProperty ; rdfs:domain ex:A ; rdfs:range ex:Z , ex:B .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame('https://example.org/v#B', $draft['references'][0]['resolvedUrl']);
		$this->assertStringContainsString('several classes', $draft['warnings'][0]['message']);
	}

	public function testUntypedLiteralAndGeometryRangesAreDatatypes(): void {
		$graph = $this->turtle("ex:A a owl:Class .\nex:p a owl:DatatypeProperty ; rdfs:domain ex:A ; rdfs:range rdfs:Literal .\n"
			."ex:g a owl:DatatypeProperty ; rdfs:domain ex:A ; rdfs:range <http://www.opengis.net/ont/geosparql#wktLiteral> .\n"
			."ex:d a rdfs:Datatype .\nex:q a owl:DatatypeProperty ; rdfs:domain ex:A ; rdfs:range ex:d .\nex:n a owl:DatatypeProperty ; rdfs:domain ex:A .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame('http://www.opengis.net/ont/geosparql#wktLiteral', $draft['properties']['g']['x-source-datatype']);
		$this->assertSame('string', $draft['properties']['p']['type']);
		$this->assertSame('https://example.org/v#d', $draft['properties']['q']['x-source-datatype']);
		$this->assertSame(['type' => 'string'], $draft['properties']['n']);
		$this->assertSame([], $draft['references']);
	}

	public function testLocalNamesAreCamelCased(): void {
		$mapper = new RdfsClassMapper();

		$this->assertSame('ligtInBuurt', $mapper->localName('https://example.org/nummeraanduiding/ligt-in-buurt'));
		$this->assertSame('staatOp', $mapper->localName('https://example.org/v#staatOp'));
		$this->assertSame('Boom', $mapper->localName('https://example.org/v/Boom/'));
	}

	public function testTitlesFallBackToSkosAndDcterms(): void {
		$graph = $this->turtle("@prefix skos: <http://www.w3.org/2004/02/skos/core#> .\n@prefix dct: <http://purl.org/dc/terms/> .\n"
			."ex:A a owl:Class ; skos:prefLabel \"Boom\"@nl ; dct:description \"Een boom.\"@nl .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://example.org/v#A');

		$this->assertSame('Boom', $draft['title']);
		$this->assertSame('Een boom.', $draft['description']);
	}

	public function testSchemaOrgDatatypeRangesAreDatatypesAndClassRangesReferences(): void {
		$graph = $this->turtle("@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n@prefix s: <https://schema.org/> .\n"
			."s:Person a rdfs:Class .\ns:PostalAddress a rdfs:Class .\ns:Distance a rdfs:Class , s:DataType .\n"
			."s:name a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:Text .\n"
			."s:birthDate a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:Date .\n"
			."s:height a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:Distance .\n"
			."s:address a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:PostalAddress , s:Text .\n"
			."s:homeLocation a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:PostalAddress .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://schema.org/Person');

		$this->assertSame(['type' => 'string'], $draft['properties']['name']);
		$this->assertSame(['type' => 'string', 'format' => 'date'], $draft['properties']['birthDate']);
		$this->assertSame(['type' => 'string', 'x-source-datatype' => 'https://schema.org/Distance'], $draft['properties']['height']);
		$this->assertSame(['type' => 'string'], $draft['properties']['address']);
		$this->assertSame(['homeLocation'], array_column($draft['references'], 'property'));
	}

	/**
	 * Schema.org requirement: Enumeration members become enum.
	 */
	public function testAnEnumerationRangeBecomesAStringWithItsMembers(): void {
		$graph = $this->turtle("@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n@prefix s: <https://schema.org/> .\n"
			."s:Offer a rdfs:Class .\ns:ItemAvailability a rdfs:Class ; rdfs:subClassOf s:Enumeration .\ns:PreOrderAvailability a rdfs:Class ; rdfs:subClassOf s:ItemAvailability .\n"
			."s:InStock a s:ItemAvailability .\ns:OutOfStock a s:ItemAvailability .\ns:PreSale a s:PreOrderAvailability .\n"
			."s:availability a rdf:Property ; s:domainIncludes s:Offer ; s:rangeIncludes s:ItemAvailability .\n"
			."s:preorder a rdf:Property ; s:domainIncludes s:Offer ; s:rangeIncludes s:PreOrderAvailability .\n"
			."s:seller a rdf:Property ; s:domainIncludes s:Offer ; s:rangeIncludes s:ItemAvailability , s:Offer .");
		$draft = (new RdfsClassMapper())->map($graph, 'https://schema.org/Offer');

		$this->assertSame(['type' => 'string', 'enum' => ['https://schema.org/InStock', 'https://schema.org/OutOfStock']], $draft['properties']['availability']);
		$this->assertSame(['type' => 'string', 'enum' => ['https://schema.org/PreSale']], $draft['properties']['preorder']);
		$this->assertSame(['seller'], array_column($draft['references'], 'property'));
	}

	public function testASchemaOrgClassCarriesTheSchemaOrgMarker(): void {
		$graph = $this->turtle("ex:A a owl:Class .\n<https://schema.org/Person> a rdfs:Class .");

		$this->assertSame(['x-rdf-class' => 'https://schema.org/Person', 'x-schema-org' => 'schema:Person'], (new RdfsClassMapper())->map($graph, 'https://schema.org/Person')['configuration']);
		$this->assertSame(['x-rdf-class' => 'https://example.org/v#A'], (new RdfsClassMapper())->map($graph, 'https://example.org/v#A')['configuration']);
	}

	public function testASupersededPropertyIsLeftOut(): void {
		$graph = $this->turtle("@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n@prefix s: <https://schema.org/> .\n"
			."s:Person a rdfs:Class .\ns:oud a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:Text ; s:supersededBy s:nieuw .\n"
			."s:nieuw a rdf:Property ; s:domainIncludes s:Person ; s:rangeIncludes s:Text .");

		$this->assertSame(['nieuw'], array_keys((new RdfsClassMapper())->map($graph, 'https://schema.org/Person')['properties']));
	}

	public function testTheDraftCarriesTheJsonLdContext(): void {
		$draft = (new RdfsClassMapper())->map($this->fixtureGraph('trees.ttl'), self::EX.'Boom');

		$this->assertSame(
			[
				'@vocab' => self::EX,
				'type' => self::EX.'Boom',
				'properties' => ['plantdatum' => self::EX.'plantdatum', 'soort' => self::EX.'soort', 'staatOp' => self::EX.'staatOp'],
			],
			$draft['jsonld']
		);
	}

	/**
	 * REQ-SIE-010: with arraysWhenUnbounded, a property that is no owl:FunctionalProperty becomes an array.
	 */
	public function testArraysWhenUnboundedLeavesFunctionalPropertiesSingle(): void {
		$graph = (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl'));
		$graph->parse('@prefix owl: <http://www.w3.org/2002/07/owl#> . <'.self::EX.'soort> a owl:FunctionalProperty .', 'turtle');

		$single = (new RdfsClassMapper())->map($graph, self::EX.'Boom');
		$many   = (new RdfsClassMapper(cardinality: RdfsClassMapper::CARDINALITY_MANY))->map($graph, self::EX.'Boom');

		$this->assertSame('string', $single['properties']['soort']['type']);
		$this->assertFalse($single['references'][0]['array']);
		$this->assertSame('string', $many['properties']['soort']['type']);
		$this->assertSame('array', $many['properties']['plantdatum']['type']);
		$this->assertSame('date', $many['properties']['plantdatum']['items']['format']);
		$this->assertTrue($many['references'][0]['array']);
	}
}

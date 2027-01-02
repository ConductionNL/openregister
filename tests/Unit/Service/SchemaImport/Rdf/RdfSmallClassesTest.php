<?php

/**
 * Direct unit tests for the small RDF import helpers (REQ-SIE-010).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassResolver;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfEnumeration;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: local names, labels, draft options, enumerations and class references.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfEnumeration
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassResolver
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper
 * @uses \OCA\OpenRegister\Exception\SchemaImportException
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfSmallClassesTest extends TestCase {

	private const PREFIXES = "@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n"
		."@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n"
		."@prefix s: <https://schema.org/> .\n"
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
	 * The local name is camelCased over hyphens, underscores and spaces.
	 *
	 * @return void
	 */
	public function testLocalNameIsTheCamelCasedLastSegment(): void {
		$names = new RdfLocalName();

		$this->assertSame(expected: 'Boom', actual: $names->of(iri: 'https://example.org/v#Boom'));
		$this->assertSame(expected: 'ligtInBuurt', actual: $names->of(iri: 'https://example.org/v/ligt-in-buurt'));
		$this->assertSame(expected: 'aBC', actual: $names->of(iri: 'https://example.org/v#a_b_c'));
		$this->assertSame(expected: 'Boom', actual: $names->of(iri: 'https://example.org/v/Boom/'));
	}

	/**
	 * The title follows the language order, then falls back to a literal without a language.
	 *
	 * @return void
	 */
	public function testLabelsFollowTheLanguageOrder(): void {
		$graph = $this->graph(
			turtle: 'ex:Tree rdfs:label "Tree"@en, "Boom"@nl ; rdfs:comment "A plant."@en .'
			.' ex:Bare rdfs:label "Plain" .'
			.' ex:Nothing a rdfs:Class .'
		);

		$dutchFirst   = new RdfLabels(languages: ['nl', 'en']);
		$englishFirst = new RdfLabels(languages: ['en', 'nl']);

		$this->assertSame(expected: 'Boom', actual: $dutchFirst->title($graph->resource('https://example.org/v#Tree')));
		$this->assertSame(expected: 'Tree', actual: $englishFirst->title($graph->resource('https://example.org/v#Tree')));
		$this->assertSame(expected: 'A plant.', actual: $dutchFirst->description($graph->resource('https://example.org/v#Tree')));
		$this->assertSame(expected: 'Plain', actual: $dutchFirst->title($graph->resource('https://example.org/v#Bare')));
		$this->assertNull(actual: $dutchFirst->title($graph->resource('https://example.org/v#Nothing')));
		$this->assertNull(actual: $dutchFirst->description($graph->resource('https://example.org/v#Nothing')));
	}

	/**
	 * The options default to shapes first, single-valued properties and the nl, en order.
	 *
	 * @return void
	 */
	public function testDraftOptionsDefaults(): void {
		$options = new RdfDraftOptions();

		$this->assertTrue(condition: $options->preferShapes);
		$this->assertNull(actual: $options->shapes);
		$this->assertFalse(condition: $options->includeAncestors);
		$this->assertFalse(condition: $options->arraysWhenUnbounded);
		$this->assertSame(expected: [], actual: $options->profiles);
		$this->assertSame(expected: RdfsClassMapper::CARDINALITY_SINGLE, actual: $options->cardinality());
	}

	/**
	 * The options read each field, and only a profile object counts as a profile.
	 *
	 * @return void
	 */
	public function testDraftOptionsReadTheRecord(): void {
		$options = new RdfDraftOptions(
			record: ['preferShapes' => false, 'includeAncestors' => true, 'arraysWhenUnbounded' => true, 'profiles' => ['nope']]
		);

		$this->assertFalse(condition: $options->preferShapes);
		$this->assertTrue(condition: $options->includeAncestors);
		$this->assertSame(expected: [], actual: $options->profiles);
		$this->assertSame(expected: RdfsClassMapper::CARDINALITY_MANY, actual: $options->cardinality());
	}

	/**
	 * A class that is not an enumeration has no members; one with members lists them sorted.
	 *
	 * @return void
	 */
	public function testEnumerationMembers(): void {
		$graph = $this->graph(
			turtle: 'ex:Plain a rdfs:Class . ex:Kind a rdfs:Class ; rdfs:subClassOf s:Enumeration .'
			.' ex:oak a ex:Kind . ex:ash a ex:Kind . ex:Empty a rdfs:Class ; rdfs:subClassOf s:Enumeration .'
		);
		$enumeration = new RdfEnumeration();

		$this->assertNull(actual: $enumeration->members(class: $graph->resource('https://example.org/v#Plain')));
		$this->assertSame(
			expected: ['https://example.org/v#ash', 'https://example.org/v#oak'],
			actual: $enumeration->members(class: $graph->resource('https://example.org/v#Kind'))
		);
		$this->assertSame(expected: [], actual: $enumeration->members(class: $graph->resource('https://example.org/v#Empty')));
	}

	/**
	 * A class reference resolves by full IRI or by bare name, and an unknown one throws.
	 *
	 * @return void
	 */
	public function testClassResolverResolvesByIriAndByName(): void {
		$graph    = $this->graph(turtle: 'ex:Tree a rdfs:Class .');
		$resolver = new RdfClassResolver();

		$this->assertSame(expected: 'https://example.org/v#Tree', actual: $resolver->resolve($graph, 'https://example.org/v#Tree'));
		$this->assertSame(expected: 'https://example.org/v#Tree', actual: $resolver->resolve($graph, 'Tree'));

		$this->expectException(exception: \OCA\OpenRegister\Exception\SchemaImportException::class);
		$resolver->resolve($graph, 'Missing');
	}

}//end class

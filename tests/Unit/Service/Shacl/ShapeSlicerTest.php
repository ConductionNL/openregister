<?php

/**
 * ShapeSlicerTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\ShapeSlicer;
use PHPUnit\Framework\TestCase;

/**
 * Only the shapes reachable from the shape that targets the schema's class are
 * kept (shacl-validation REQ-SHV-001, design 3.1).
 *
 * @covers \OCA\OpenRegister\Service\Shacl\ShapeSlicer
 * @covers \OCA\OpenRegister\Service\Shacl\ShapeTriples
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Db\Schema\ShaclConfigurationException
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapeSlicerTest extends TestCase
{

	private const NUMMERAANDUIDING = 'https://lod.gemeentelijkgegevensmodel.nl/kern/bag/nummeraanduiding';

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n@prefix ex: <https://example.org/> .\n";

	/**
	 * A Turtle document as a graph.
	 *
	 * @param string $turtle The document.
	 *
	 * @return Graph The graph.
	 */
	private static function graph(string $turtle): Graph {
		return (new RdfDocumentParser())->parse(body: $turtle, options: ['format' => 'turtle']);
	}//end graph()

	/**
	 * The subjects of a slice that are IRIs.
	 *
	 * @param string $body The slice.
	 *
	 * @return list<string> The IRI subjects.
	 */
	private static function namedSubjects(string $body): array {
		$subjects = array_keys(self::graph(turtle: $body)->toRdfPhp());
		$named    = array_values(array_filter($subjects, static fn (string $subject): bool => str_starts_with($subject, '_:') === false));
		sort($named);

		return $named;
	}//end namedSubjects()

	/**
	 * The recorded GGM excerpt slices to the Nummeraanduiding shapes alone.
	 *
	 * @return void
	 */
	public function testTheGgmNummeraanduidingSliceKeepsOnlyItsShapes(): void {
		$excerpt = (string) file_get_contents(__DIR__.'/../../../fixtures/shacl/ggm-nummeraanduiding-excerpt.ttl');

		$slice = (new ShapeSlicer())->slice(shapes: self::graph(turtle: $excerpt), classIri: self::NUMMERAANDUIDING);

		$this->assertSame([self::NUMMERAANDUIDING], $slice['targetIris']);
		$this->assertSame(23, $slice['shapeCount'], 'measured on GGM v3.0.0: one node shape and 22 property shapes');
		$this->assertLessThan(50, $slice['shapeCount']);
		$this->assertLessThan(65536, strlen($slice['body']));
		$this->assertSame(['https://lod.gemeentelijkgegevensmodel.nl/shapes/kern/bag/nummeraanduiding'], self::namedSubjects(body: $slice['body']));
		$this->assertStringContainsString('@prefix sh: <http://www.w3.org/ns/shacl#>', $slice['body']);
		$this->assertStringNotContainsString('shapes/kern/bag/woonplaats>', $slice['body'], 'the excerpt\'s other classes stay out');
	}//end testTheGgmNummeraanduidingSliceKeepsOnlyItsShapes()

	/**
	 * Shapes reached through every link predicate are kept, an unrelated shape is not.
	 *
	 * @return void
	 */
	public function testEveryShapeLinkIsFollowed(): void {
		$turtle = self::PREFIXES.<<<'TTL'
ex:PersonShape a sh:NodeShape ; sh:targetClass ex:Person ;
  sh:property ex:NameShape ;
  sh:node ex:NodeShape ;
  sh:and ( ex:AndShape ) ;
  sh:or ( ex:OrA ex:OrB ) ;
  sh:xone ( ex:XoneShape ) ;
  sh:not ex:NotShape ;
  sh:property [ sh:path ex:knows ; sh:qualifiedValueShape ex:QualifiedShape ; sh:qualifiedMinCount 1 ] .
ex:NameShape a sh:PropertyShape ; sh:path ex:name ; sh:in ( "a" "b" ) ; sh:node ex:DeepShape .
ex:NodeShape a sh:NodeShape .
ex:AndShape a sh:NodeShape .
ex:OrA a sh:NodeShape .
ex:OrB a sh:NodeShape .
ex:XoneShape a sh:NodeShape .
ex:NotShape a sh:NodeShape .
ex:QualifiedShape a sh:NodeShape .
ex:DeepShape a sh:NodeShape .
ex:OrganisationShape a sh:NodeShape ; sh:targetClass ex:Organisation .
TTL;

		$slice = (new ShapeSlicer())->slice(shapes: self::graph(turtle: $turtle), classIri: 'https://example.org/Person');

		$expected = ['AndShape', 'DeepShape', 'NameShape', 'NodeShape', 'NotShape', 'OrA', 'OrB', 'PersonShape', 'QualifiedShape', 'XoneShape'];
		$this->assertSame(array_map(static fn (string $name): string => 'https://example.org/'.$name, $expected), self::namedSubjects(body: $slice['body']));
		$this->assertSame(11, $slice['shapeCount'], 'ten named shapes and the blank property shape');
		$this->assertStringContainsString('"b"', $slice['body'], 'the sh:in list travels with its shape');
	}//end testEveryShapeLinkIsFollowed()

	/**
	 * A shape that is also the class, and a sh:targetNode on the class IRI, both target it.
	 *
	 * @return void
	 */
	public function testImplicitAndTargetNodeTargetsAreRoots(): void {
		$turtle = self::PREFIXES.<<<'TTL'
ex:Person a rdfs:Class, sh:NodeShape ; sh:property [ sh:path ex:name ; sh:minCount 1 ] .
ex:ExtraShape a sh:NodeShape ; sh:targetNode ex:Person .
TTL;

		$slice = (new ShapeSlicer())->slice(shapes: self::graph(turtle: $turtle), classIri: 'https://example.org/Person');

		$this->assertSame(['https://example.org/ExtraShape', 'https://example.org/Person'], self::namedSubjects(body: $slice['body']));
		$this->assertSame(3, $slice['shapeCount']);
	}//end testImplicitAndTargetNodeTargetsAreRoots()

	/**
	 * A shape typed only owl:Class is not its own class target, as the engine reads it (#20888).
	 *
	 * @return void
	 */
	public function testAnOwlClassAloneIsNotAnImplicitTarget(): void {
		$turtle = self::PREFIXES.'@prefix owl: <http://www.w3.org/2002/07/owl#> .'."\n"
			.'ex:Person a owl:Class, sh:NodeShape ; sh:property [ sh:path ex:name ; sh:minCount 1 ] .'."\n";

		try {
			(new ShapeSlicer())->slice(shapes: self::graph(turtle: $turtle), classIri: 'https://example.org/Person');
			$this->fail('A shape that only an owl:Class type makes a target was kept as a root.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame('shapes_no_target', $refusal->getErrorCode());
		}
	}//end testAnOwlClassAloneIsNotAnImplicitTarget()

	/**
	 * A file that targets another class is refused, naming the class and what it does target.
	 *
	 * @return void
	 */
	public function testAFileTargetingAnotherClassIsRefused(): void {
		$turtle = self::PREFIXES.'ex:OrganisationShape a sh:NodeShape ; sh:targetClass <https://example.org/Organisation> .'."\n";

		try {
			(new ShapeSlicer())->slice(shapes: self::graph(turtle: $turtle), classIri: 'https://example.org/Person');
			$this->fail('A file without a shape for the class was sliced.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame('shapes_no_target', $refusal->getErrorCode());
			$this->assertSame(
				['classIri' => 'https://example.org/Person', 'targetsFound' => ['https://example.org/Organisation']],
				$refusal->getDetail()
			);
		}
	}//end testAFileTargetingAnotherClassIsRefused()

	/**
	 * A shape cycle ends; each shape is counted once.
	 *
	 * @return void
	 */
	public function testACycleOfShapesEnds(): void {
		$turtle = self::PREFIXES.'ex:A a sh:NodeShape ; sh:targetClass ex:Person ; sh:node ex:B . ex:B a sh:NodeShape ; sh:node ex:A .'."\n";

		$slice = (new ShapeSlicer())->slice(shapes: self::graph(turtle: $turtle), classIri: 'https://example.org/Person');

		$this->assertSame(2, $slice['shapeCount']);
	}//end testACycleOfShapesEnds()
}//end class

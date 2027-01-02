<?php

/**
 * ShapeUnion: the generated shape plus the attached slices, no constraint twice per path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Shacl\ContextTermIri;
use OCA\OpenRegister\Service\Shacl\PropertyShapeInput;
use OCA\OpenRegister\Service\Shacl\PropertyShapeTerms;
use OCA\OpenRegister\Service\Shacl\ShapeTermSet;
use OCA\OpenRegister\Service\Shacl\ShapeGraphBuilder;
use OCA\OpenRegister\Service\Shacl\ShapeNode;
use OCA\OpenRegister\Service\Shacl\ShapeProperty;
use OCA\OpenRegister\Service\Shacl\ShapeSubject;
use OCA\OpenRegister\Service\Shacl\ShapeUnion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShapeUnion::class)]
#[UsesClass(ShapeGraphBuilder::class)]
#[UsesClass(PropertyShapeTerms::class)]
#[UsesClass(PropertyShapeInput::class)]
#[UsesClass(ShapeTermSet::class)]
#[UsesClass(ShapeNode::class)]
#[UsesClass(ShapeProperty::class)]
#[UsesClass(ShapeSubject::class)]
#[UsesClass(ContextTermIri::class)]
final class ShapeUnionTest extends TestCase {
	private const SH = 'http://www.w3.org/ns/shacl#';

	private const URL = 'https://nc.example/apps/openregister/api/shapes/bag/adres';

	private const POSTCODE = 'https://data.example/def/postcode';

	private const SLICE = <<<'TTL'
@prefix sh: <http://www.w3.org/ns/shacl#> .
<https://data.example/shapes#Adres> a sh:NodeShape ;
    sh:targetClass <https://data.example/def/Adres> ;
    sh:property [ sh:path <https://data.example/def/postcode> ; sh:maxCount 1 ; sh:pattern "^[1-9][0-9]{3}[A-Z]{2}$" ] .
TTL;

	/**
	 * @param array<string, mixed> $configuration The schema configuration.
	 */
	private static function adres(array $configuration): Schema {
		$schema = new Schema();
		$schema->setTitle('Adres');
		$schema->setConfiguration($configuration);
		$schema->setProperties(['postcode' => ['type' => 'string', 'maxLength' => 6], 'huisnummer' => ['type' => 'integer']]);

		return $schema;
	}//end adres()

	private static function serve(Schema $schema): Graph {
		$generated = (new ShapeGraphBuilder())->build(
			subject: new ShapeSubject(
				schema: $schema,
				context: ['postcode' => self::POSTCODE, 'huisnummer' => 'https://data.example/def/huisnummer'],
				classIri: 'https://data.example/def/Adres',
				shapeUrl: self::URL
			)
		);

		return (new ShapeUnion())->serve(generated: $generated, schema: $schema);
	}//end serve()

	/**
	 * Every value of one predicate on every property shape for a path.
	 *
	 * @return list<mixed>
	 */
	private static function valuesFor(Graph $graph, string $path, string $predicate): array {
		$values = [];
		foreach ($graph->resourcesMatching(property: self::SH.'path') as $node) {
			if ($node->getResource(property: '<'.self::SH.'path'.'>')?->getUri() !== $path) {
				continue;
			}

			foreach ($node->all(property: '<'.self::SH.$predicate.'>') as $value) {
				$values[] = $value->getValue();
			}
		}

		return $values;
	}//end valuesFor()

	public function testNoDuplicateConstraintPerPath(): void {
		$union = self::serve(schema: self::adres(configuration: ['shacl' => ['shapes' => [['format' => 'turtle', 'body' => self::SLICE]]]]));

		self::assertSame(expected: [1], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'maxCount'), message: 'one sh:maxCount for postcode');
		self::assertSame(expected: [6], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'maxLength'), message: 'what the slice does not state stays');
		self::assertSame(expected: ['^[1-9][0-9]{3}[A-Z]{2}$'], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'pattern'));
		self::assertSame(expected: [1], actual: self::valuesFor(graph: $union, path: 'https://data.example/def/huisnummer', predicate: 'maxCount'));
	}//end testNoDuplicateConstraintPerPath()

	public function testBothNodeShapesAreServed(): void {
		$union = self::serve(schema: self::adres(configuration: ['shacl' => ['shapes' => [['body' => self::SLICE]]]]));

		$shapes = array_map(static fn ($shape): string => $shape->getUri(), $union->allOfType(type: self::SH.'NodeShape'));
		sort($shapes);
		self::assertSame(expected: ['https://data.example/shapes#Adres', self::URL.'#Shape'], actual: $shapes);
	}//end testBothNodeShapesAreServed()

	public function testASliceWithAnUnknownFormatIsReadAsTurtle(): void {
		$union = self::serve(schema: self::adres(configuration: ['shacl' => ['shapes' => [['format' => 'rdfxml-ish', 'body' => self::SLICE]]]]));

		self::assertSame(expected: [1], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'maxCount'));
		self::assertCount(expectedCount: 2, haystack: $union->allOfType(type: self::SH.'NodeShape'));
	}//end testASliceWithAnUnknownFormatIsReadAsTurtle()

	/**
	 * A stored slice that does not parse is left out; the generated shape and the good slice are still served.
	 *
	 * @return void
	 */
	public function testASliceThatDoesNotParseIsLeftOut(): void {
		$union = self::serve(
			schema: self::adres(
				configuration: ['shacl' => ['shapes' => [['format' => 'turtle', 'body' => '<unclosed'], ['format' => 'turtle', 'body' => self::SLICE]]]]
			)
		);

		self::assertSame(expected: [1], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'maxCount'));
		self::assertCount(expectedCount: 2, haystack: $union->allOfType(type: self::SH.'NodeShape'));
	}//end testASliceThatDoesNotParseIsLeftOut()

	public function testWithoutSlicesTheGeneratedShapeIsServedAsIs(): void {
		$union = self::serve(schema: self::adres(configuration: []));

		self::assertSame(expected: [1], actual: self::valuesFor(graph: $union, path: self::POSTCODE, predicate: 'maxCount'));
		self::assertCount(expectedCount: 1, haystack: $union->allOfType(type: self::SH.'NodeShape'));
	}//end testWithoutSlicesTheGeneratedShapeIsServedAsIs()
}//end class

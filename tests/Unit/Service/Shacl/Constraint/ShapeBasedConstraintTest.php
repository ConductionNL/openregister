<?php

/**
 * NodeConstraint and QualifiedCountConstraint: sh:node and sh:qualifiedValueShape with its counts and siblings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\Shacl\Constraint\NestedShapes;
use OCA\OpenRegister\Service\Shacl\Constraint\NodeConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\QualifiedCountConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

#[CoversClass(NodeConstraint::class)]
#[CoversClass(QualifiedCountConstraint::class)]
#[UsesClass(NestedShapes::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class ShapeBasedConstraintTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ggm: <http://example.org/ggm#> .\n"
		."@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n@prefix obj: <http://example.org/objects/> .\n";

	/**
	 * Validate data against the shapes.
	 *
	 * @param string $shapes The shape document without prefixes.
	 * @param string $data   The data document without prefixes.
	 *
	 * @return ShaclReport
	 */
	private function report(string $shapes, string $data): ShaclReport {
		$shapeGraph = new Graph();
		$shapeGraph->parse(self::PREFIXES.$shapes, 'turtle');
		$graph = new Graph();
		$graph->parse(self::PREFIXES.$data, 'turtle');

		return (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapeGraph), $graph);
	}//end report()

	/**
	 * The results as component and value text, in order.
	 *
	 * @param ShaclReport $report The report.
	 *
	 * @return list<string>
	 */
	private function summary(ShaclReport $report): array {
		$lines = [];
		foreach ($report->results() as $result) {
			$lines[] = str_replace('http://www.w3.org/ns/shacl#', 'sh:', $result->component).' '.($result->value['value'] ?? '-');
		}

		sort($lines);
		return $lines;
	}//end summary()

	/**
	 * sh:node reports each value node that does not conform to the node shape.
	 *
	 * @return void
	 */
	public function testNode(): void {
		$shapes = 'ggm:Straat sh:property [ sh:path ggm:naam ; sh:minCount 1 ] . '
			.'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:ligtAan ; sh:node ggm:Straat ] .';
		$data   = 'obj:a1 a ggm:Adres ; ggm:ligtAan obj:s1, obj:s2 . obj:s1 ggm:naam "Dorpsstraat" .';

		$this->assertSame(['sh:NodeConstraintComponent http://example.org/objects/s2'], $this->summary($this->report($shapes, $data)));
	}//end testNode()

	/**
	 * The conforming value nodes are counted against qualifiedMinCount and qualifiedMaxCount.
	 *
	 * @return void
	 */
	public function testQualifiedCounts(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Zaak ; sh:property [ sh:path ggm:rol ; '
			.'sh:qualifiedValueShape [ sh:class ggm:Behandelaar ] ; sh:qualifiedMinCount 1 ; sh:qualifiedMaxCount 1 ] .';

		$one = 'obj:z1 a ggm:Zaak ; ggm:rol obj:r1, obj:r2 . obj:r1 a ggm:Behandelaar . obj:r2 a ggm:Initiator .';
		$this->assertSame([], $this->report($shapes, $one)->results());

		$none = 'obj:z1 a ggm:Zaak ; ggm:rol obj:r2 . obj:r2 a ggm:Initiator .';
		$this->assertSame(['sh:QualifiedMinCountConstraintComponent -'], $this->summary($this->report($shapes, $none)));

		$two = 'obj:z1 a ggm:Zaak ; ggm:rol obj:r1, obj:r2 . obj:r1 a ggm:Behandelaar . obj:r2 a ggm:Behandelaar .';
		$this->assertSame(['sh:QualifiedMaxCountConstraintComponent -'], $this->summary($this->report($shapes, $two)));
	}//end testQualifiedCounts()

	/**
	 * With qualifiedValueShapesDisjoint, a value node that also fits a sibling's shape is not counted.
	 *
	 * @return void
	 */
	public function testDisjointSiblingsAreNotCounted(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Hand ; '
			.'sh:property [ sh:path ggm:vinger ; sh:qualifiedValueShape [ sh:class ggm:Duim ] ; '
			.'sh:qualifiedMinCount 1 ; sh:qualifiedValueShapesDisjoint true ] ; '
			.'sh:property [ sh:path ggm:vinger ; sh:qualifiedValueShape [ sh:class ggm:Wijsvinger ] ; '
			.'sh:qualifiedMinCount 1 ; sh:qualifiedValueShapesDisjoint true ] .';

		$apart = 'obj:h1 a ggm:Hand ; ggm:vinger obj:d, obj:w . obj:d a ggm:Duim . obj:w a ggm:Wijsvinger .';
		$this->assertSame([], $this->report($shapes, $apart)->results());

		$both = 'obj:h1 a ggm:Hand ; ggm:vinger obj:x . obj:x a ggm:Duim, ggm:Wijsvinger .';
		$this->assertSame(
			['sh:QualifiedMinCountConstraintComponent -', 'sh:QualifiedMinCountConstraintComponent -'],
			$this->summary($this->report($shapes, $both))
		);

		$overlapAllowed = str_replace('sh:qualifiedValueShapesDisjoint true', 'sh:qualifiedValueShapesDisjoint false', $shapes);
		$this->assertSame([], $this->report($overlapAllowed, $both)->results());
	}//end testDisjointSiblingsAreNotCounted()

	/**
	 * The qualified count IRIs, and an unknown parameter is refused.
	 *
	 * @return void
	 */
	public function testIriAndUnknownParameter(): void {
		$maxCount = new QualifiedCountConstraint(parameter: 'qualifiedMaxCount');
		$this->assertSame('http://www.w3.org/ns/shacl#QualifiedMaxCountConstraintComponent', $maxCount->iri());
		$this->assertSame(['http://www.w3.org/ns/shacl#node'], (new NodeConstraint())->shapeParameters());

		$this->expectException(InvalidArgumentException::class);
		new QualifiedCountConstraint(parameter: 'qualifiedCount');
	}//end testIriAndUnknownParameter()
}//end class

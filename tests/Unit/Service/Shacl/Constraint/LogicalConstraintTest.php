<?php

/**
 * LogicalConstraint: sh:not, sh:and, sh:or and sh:xone over nested shapes, with the depth cap.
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
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;
use OCA\OpenRegister\Service\Shacl\Constraint\LogicalConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\NestedShapes;
use OCA\OpenRegister\Service\Shacl\PathLimitExceededException;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;
use LogicException;

#[CoversClass(LogicalConstraint::class)]
#[CoversClass(NestedShapes::class)]
#[UsesClass(ConstraintInput::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
#[UsesClass(PathLimitExceededException::class)]
final class LogicalConstraintTest extends TestCase {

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
	 * sh:not reports a focus node that conforms to the negated shape.
	 *
	 * @return void
	 */
	public function testNot(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:not [ sh:property [ sh:path ggm:vervallen ; sh:minCount 1 ] ] .';

		$this->assertSame([], $this->report($shapes, 'obj:a1 a ggm:Adres .')->results());
		$this->assertSame(
			['sh:NotConstraintComponent http://example.org/objects/a1'],
			$this->summary($this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:vervallen true .'))
		);
	}//end testNot()

	/**
	 * sh:and, sh:or and sh:xone count the member shapes a value node conforms to.
	 *
	 * @return void
	 */
	public function testAndOrXone(): void {
		$members = '( [ sh:datatype xsd:integer ] [ sh:minInclusive 10 ] )';
		$shapes  = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Telling ; sh:property [ sh:path ggm:aantal ; sh:KEY '.$members.' ] .';
		$data    = 'obj:t1 a ggm:Telling ; ggm:aantal 12, 3, "x", 10.5 .';

		$and = $this->summary($this->report(str_replace('KEY', 'and', $shapes), $data));
		$this->assertSame(['sh:AndConstraintComponent 10.5', 'sh:AndConstraintComponent 3', 'sh:AndConstraintComponent x'], $and);

		$or = $this->summary($this->report(str_replace('KEY', 'or', $shapes), $data));
		$this->assertSame(['sh:OrConstraintComponent x'], $or);

		$xone = $this->summary($this->report(str_replace('KEY', 'xone', $shapes), $data));
		$this->assertSame(['sh:XoneConstraintComponent 12', 'sh:XoneConstraintComponent x'], $xone);
	}//end testAndOrXone()

	/**
	 * A named member shape is compiled and used, even without targets of its own.
	 *
	 * @return void
	 */
	public function testNamedMemberShape(): void {
		$shapes = 'ggm:Positief sh:minExclusive 0 . ggm:S a sh:NodeShape ; sh:targetClass ggm:Telling ; '
			.'sh:property [ sh:path ggm:aantal ; sh:or ( ggm:Positief [ sh:hasValue -1 ] ) ] .';

		$report = $this->report($shapes, 'obj:t1 a ggm:Telling ; ggm:aantal 4, -1, -2 .');

		$this->assertSame(['sh:OrConstraintComponent -2'], $this->summary($report));
	}//end testNamedMemberShape()

	/**
	 * Each value of a logical parameter is a constraint of its own; an empty sh:or fails.
	 *
	 * @return void
	 */
	public function testEachValueIsItsOwnConstraint(): void {
		$twoOrs = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Telling ; sh:property [ sh:path ggm:aantal ; '
			.'sh:or ( [ sh:hasValue 1 ] [ sh:hasValue 2 ] ) ; sh:or ( [ sh:hasValue 3 ] [ sh:hasValue 4 ] ) ] .';
		$this->assertSame(['sh:OrConstraintComponent 1'], $this->summary($this->report($twoOrs, 'obj:t1 a ggm:Telling ; ggm:aantal 1 .')));

		$twoNots = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Telling ; sh:property [ sh:path ggm:aantal ; '
			.'sh:not [ sh:hasValue 1 ] ; sh:not [ sh:datatype xsd:integer ] ] .';
		$this->assertSame(
			['sh:NotConstraintComponent 1', 'sh:NotConstraintComponent 1'],
			$this->summary($this->report($twoNots, 'obj:t1 a ggm:Telling ; ggm:aantal 1 .'))
		);

		$emptyOr = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Telling ; sh:property [ sh:path ggm:aantal ; sh:or () ] .';
		$this->assertSame(['sh:OrConstraintComponent 1'], $this->summary($this->report($emptyOr, 'obj:t1 a ggm:Telling ; ggm:aantal 1 .')));

		$emptyAnd = str_replace('sh:or ()', 'sh:and ()', $emptyOr);
		$this->assertSame([], $this->report($emptyAnd, 'obj:t1 a ggm:Telling ; ggm:aantal 1 .')->results());
	}//end testEachValueIsItsOwnConstraint()

	/**
	 * A shape that negates itself stops at the depth cap instead of recursing without end.
	 *
	 * @return void
	 */
	public function testCyclicNestingStopsAtTheCap(): void {
		$this->expectException(PathLimitExceededException::class);
		$this->expectExceptionMessage('32 nested shapes');

		$this->report('ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:not ggm:S .', 'obj:a1 a ggm:Adres .');
	}//end testCyclicNestingStopsAtTheCap()

	/**
	 * The IRI and parameters follow the parameter; validate() without nested shapes and an unknown parameter are refused.
	 *
	 * @return void
	 */
	public function testIriAndRefusals(): void {
		$component = new LogicalConstraint(parameter: 'xone');
		$this->assertSame('http://www.w3.org/ns/shacl#XoneConstraintComponent', $component->iri());
		$this->assertSame(['http://www.w3.org/ns/shacl#xone'], $component->shapeParameters());

		try {
			$node  = new Resource('http://example.org/x');
			$input = (new ConstraintInput(data: new Graph()))->at(focus: $node, values: [$node]);
			$xone  = ['http://www.w3.org/ns/shacl#xone' => [['type' => 'uri', 'value' => 'http://example.org/S']]];
			$component->validate($input->withParameters(parameters: $xone));
			$this->fail('validate() without nested shapes should refuse.');
		} catch (LogicException $exception) {
			$this->assertStringContainsString('nested shapes', $exception->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		new LogicalConstraint(parameter: 'nand');
	}//end testIriAndRefusals()
}//end class

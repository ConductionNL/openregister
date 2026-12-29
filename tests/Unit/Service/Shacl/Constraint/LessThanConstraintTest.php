<?php

/**
 * LessThanConstraint: sh:lessThan and sh:lessThanOrEquals between two properties of one object.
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
use OCA\OpenRegister\Service\Shacl\Constraint\LiteralOrder;
use OCA\OpenRegister\Service\Shacl\Constraint\PropertyPairConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyPairConstraint::class)]
#[UsesClass(LiteralOrder::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class LessThanConstraintTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ggm: <http://example.org/ggm#> .\n"
		."@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n@prefix obj: <http://example.org/objects/> .\n";

	private const LESS_THAN = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Periode ; sh:property [ sh:path ggm:begindatum ; sh:lessThan ggm:einddatum ] .';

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
	 * A begin date after the end date is one result naming the begin date.
	 *
	 * @return void
	 */
	public function testDates(): void {
		$report = $this->report(
			self::LESS_THAN,
			'obj:p1 a ggm:Periode ; ggm:begindatum "2026-02-01"^^xsd:date ; ggm:einddatum "2026-01-01"^^xsd:date .'
		);

		$this->assertCount(1, $report->results());
		$this->assertSame('http://www.w3.org/ns/shacl#LessThanConstraintComponent', $report->results()[0]->component);
		$this->assertSame(
			['type' => 'literal', 'value' => '2026-02-01', 'datatype' => 'http://www.w3.org/2001/XMLSchema#date'],
			$report->results()[0]->value
		);
	}//end testDates()

	/**
	 * A begin date before the end date conforms; an equal one fails sh:lessThan only.
	 *
	 * @return void
	 */
	public function testEqualDatesFailLessThanButPassLessThanOrEquals(): void {
		$before = $this->report(self::LESS_THAN, 'obj:p1 a ggm:Periode ; ggm:begindatum "2026-01-01"^^xsd:date ; ggm:einddatum "2026-02-01"^^xsd:date .');
		$this->assertSame([], $before->results());

		$equal = 'obj:p1 a ggm:Periode ; ggm:begindatum "2026-01-01"^^xsd:date ; ggm:einddatum "2026-01-01"^^xsd:date .';
		$this->assertSame(['sh:LessThanConstraintComponent 2026-01-01'], $this->summary($this->report(self::LESS_THAN, $equal)));
		$orEquals = str_replace('sh:lessThan', 'sh:lessThanOrEquals', self::LESS_THAN);
		$this->assertSame([], $this->report($orEquals, $equal)->results());
	}//end testEqualDatesFailLessThanButPassLessThanOrEquals()

	/**
	 * A pair that does not compare, a number against a date, is a result; no other value is none.
	 *
	 * @return void
	 */
	public function testIncomparablePairIsAResultAndMissingOtherIsNone(): void {
		$mixed = 'obj:p1 a ggm:Periode ; ggm:begindatum 5 ; ggm:einddatum "2026-01-01"^^xsd:date .';
		$this->assertSame(['sh:LessThanConstraintComponent 5'], $this->summary($this->report(self::LESS_THAN, $mixed)));

		$open = 'obj:p1 a ggm:Periode ; ggm:begindatum "2026-01-01"^^xsd:date .';
		$this->assertSame([], $this->report(self::LESS_THAN, $open)->results());
	}//end testIncomparablePairIsAResultAndMissingOtherIsNone()

	/**
	 * Each failing pair is one result, so a value above two others is two results.
	 *
	 * @return void
	 */
	public function testOneResultPerFailingPair(): void {
		$report = $this->report(self::LESS_THAN, 'obj:p1 a ggm:Periode ; ggm:begindatum 10 ; ggm:einddatum 3, 4, 20 .');

		$this->assertSame(['sh:LessThanConstraintComponent 10', 'sh:LessThanConstraintComponent 10'], $this->summary($report));
	}//end testOneResultPerFailingPair()
}//end class

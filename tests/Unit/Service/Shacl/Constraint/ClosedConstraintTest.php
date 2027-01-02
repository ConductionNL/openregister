<?php

/**
 * ClosedConstraint: sh:closed with sh:ignoredProperties, each result naming its predicate.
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
use OCA\OpenRegister\Service\Shacl\Constraint\ClosedConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\PathedValue;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClosedConstraint::class)]
#[CoversClass(PathedValue::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class ClosedConstraintTest extends TestCase {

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
	 * A closed shape allows its property paths and the ignored properties; any other triple is a result.
	 *
	 * @return void
	 */
	public function testClosedReportsEachOtherTripleWithItsPredicate(): void {
		$shapes = '@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> . '
			.'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:closed true ; sh:ignoredProperties ( rdf:type ) ; '
			.'sh:property [ sh:path ggm:straat ] ; sh:property [ sh:path ggm:huisnummer ] .';

		$this->assertSame([], $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:straat "Dorpsstraat" ; ggm:huisnummer 3 .')->results());

		$report = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:straat "Dorpsstraat" ; ggm:kleur "rood", "blauw" .');
		$this->assertSame(['sh:ClosedConstraintComponent blauw', 'sh:ClosedConstraintComponent rood'], $this->summary($report));
		$this->assertSame(['predicate' => 'http://example.org/ggm#kleur'], $report->results()[0]->path);
	}//end testClosedReportsEachOtherTripleWithItsPredicate()

	/**
	 * Without sh:closed true, or without ignoring rdf:type, the shape behaves accordingly.
	 *
	 * @return void
	 */
	public function testOpenShapeAndTypeNotIgnored(): void {
		$open = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:closed false ; sh:property [ sh:path ggm:straat ] .';
		$this->assertSame([], $this->report($open, 'obj:a1 a ggm:Adres ; ggm:kleur "rood" .')->results());

		$strict = str_replace('sh:closed false', 'sh:closed true', $open);
		$this->assertSame(
			['sh:ClosedConstraintComponent http://example.org/ggm#Adres'],
			$this->summary($this->report($strict, 'obj:a1 a ggm:Adres ; ggm:straat "Dorpsstraat" .'))
		);
	}//end testOpenShapeAndTypeNotIgnored()
}//end class

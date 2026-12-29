<?php

/**
 * ShaclReport and ReportTerms: the W3C report in Turtle and JSON-LD, and the results cap.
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

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\Shacl\ReportTerms;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShaclReport::class)]
#[CoversClass(ReportTerms::class)]
#[UsesClass(ShaclResult::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class ShaclReportTest extends TestCase {

	private const SH = 'http://www.w3.org/ns/shacl#';

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ggm: <http://example.org/ggm#> .\n"
		."@prefix obj: <http://example.org/objects/> .\n";

	/**
	 * Validate data against shapes.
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
	 * A failing sh:minCount is one sh:ValidationResult in Turtle, naming the component and the focus node.
	 *
	 * @return void
	 */
	public function testTurtleSerialisation(): void {
		$report = $this->report(
			'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:postcode ; sh:minCount 1 ] .',
			'obj:a1 a ggm:Adres .'
		);

		$graph = new Graph();
		$graph->parse($report->toTurtle(), 'turtle');

		$reports = $graph->allOfType(self::SH.'ValidationReport');
		$this->assertCount(1, $reports);
		$this->assertFalse($graph->getLiteral($reports[0]->getUri(), '<'.self::SH.'conforms>')->getValue());

		$results = $graph->allOfType(self::SH.'ValidationResult');
		$this->assertCount(1, $results);
		$result = $results[0]->getUri();
		$this->assertSame(self::SH.'MinCountConstraintComponent', $graph->getResource($result, '<'.self::SH.'sourceConstraintComponent>')->getUri());
		$this->assertSame('http://example.org/objects/a1', $graph->getResource($result, '<'.self::SH.'focusNode>')->getUri());
		$this->assertSame('http://example.org/ggm#postcode', $graph->getResource($result, '<'.self::SH.'resultPath>')->getUri());
		$this->assertSame(self::SH.'Violation', $graph->getResource($result, '<'.self::SH.'resultSeverity>')->getUri());
		$this->assertNull($graph->get($result, '<'.self::SH.'value>'));
	}//end testTurtleSerialisation()

	/**
	 * A conforming report says so; the value and a complex path are written as the W3C terms.
	 *
	 * @return void
	 */
	public function testConformsValueAndInversePath(): void {
		$conforming = new Graph();
		$conforming->parse((new ShaclReport())->toTurtle(), 'turtle');
		$this->assertTrue($conforming->getLiteral($conforming->allOfType(self::SH.'ValidationReport')[0]->getUri(), '<'.self::SH.'conforms>')->getValue());

		$report = $this->report(
			'ggm:S a sh:NodeShape ; sh:targetNode obj:w1 ; sh:property [ sh:path [ sh:inversePath ggm:ligtIn ] ; sh:maxCount 0 ] .',
			'obj:a1 ggm:ligtIn obj:w1 .'
		);
		$graph  = new Graph();
		$graph->parse($report->toTurtle(), 'turtle');
		$result = $graph->allOfType(self::SH.'ValidationResult')[0]->getUri();
		$path   = $graph->getResource($result, '<'.self::SH.'resultPath>');

		$this->assertTrue($path->isBNode());
		$this->assertSame('http://example.org/ggm#ligtIn', $graph->getResource($path->getUri(), '<'.self::SH.'inversePath>')->getUri());
	}//end testConformsValueAndInversePath()

	/**
	 * The JSON-LD form carries the same result terms.
	 *
	 * @return void
	 */
	public function testJsonLd(): void {
		$report = $this->report(
			'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:land ; sh:in ( "NL" ) ] .',
			'obj:a1 a ggm:Adres ; ggm:land "BE" .'
		);

		$json = json_encode($report->toJsonLd());
		$this->assertIsString($json);
		$this->assertStringContainsString('"http:\/\/www.w3.org\/ns\/shacl#InConstraintComponent"', $json);
		$this->assertStringContainsString('{"@value":"BE"}', $json);
		$this->assertArrayNotHasKey('omittedResults', $report->toJsonLd());
	}//end testJsonLd()

	/**
	 * Past the cap the results are counted, not listed, and the report still does not conform.
	 *
	 * @return void
	 */
	public function testResultsCap(): void {
		$result  = new ShaclResult(
			focusNode: ['type' => 'uri', 'value' => 'http://example.org/objects/a1'],
			component: self::SH.'MinCountConstraintComponent',
			shape: 'http://example.org/ggm#S',
			severity: self::SH.'Violation'
		);
		$report = new ShaclReport(results: array_fill(0, 10, $result), cap: 3);

		$this->assertCount(3, $report->results());
		$this->assertSame(7, $report->omitted());
		$this->assertFalse($report->conforms());
		$this->assertSame(7, $report->toJsonLd()['omittedResults']);
		$this->assertSame(5000, ShaclReport::RESULT_CAP);
		$this->assertSame(0, (new ShaclReport(results: array_fill(0, 10, $result)))->omitted());
	}//end testResultsCap()
}//end class

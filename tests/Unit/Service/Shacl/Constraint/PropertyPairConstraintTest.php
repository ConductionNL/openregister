<?php

/**
 * PropertyPairConstraint: sh:equals and sh:disjoint between two properties of one object.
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
use InvalidArgumentException;

#[CoversClass(PropertyPairConstraint::class)]
#[UsesClass(LiteralOrder::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class PropertyPairConstraintTest extends TestCase {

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
	 * sh:equals reports each value present on one side only.
	 *
	 * @return void
	 */
	public function testEqualsReportsValuesOnOneSideOnly(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:postcode ; sh:equals ggm:postcodeKopie ] .';

		$same = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:postcode "1234AB" ; ggm:postcodeKopie "1234AB" .');
		$this->assertSame([], $same->results());

		$differ = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:postcode "1234AB", "9999ZZ" ; ggm:postcodeKopie "1234AB", "5678CD" .');
		$this->assertSame(['sh:EqualsConstraintComponent 5678CD', 'sh:EqualsConstraintComponent 9999ZZ'], $this->summary($differ));
	}//end testEqualsReportsValuesOnOneSideOnly()

	/**
	 * A literal and an IRI with the same text are different terms for sh:equals.
	 *
	 * @return void
	 */
	public function testEqualsComparesTermsNotText(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:bron ; sh:equals ggm:bronKopie ] .';
		$report = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:bron <http://example.org/x> ; ggm:bronKopie "http://example.org/x" .');

		$this->assertCount(2, $report->results());
	}//end testEqualsComparesTermsNotText()

	/**
	 * sh:disjoint reports each value the other property shares.
	 *
	 * @return void
	 */
	public function testDisjointReportsSharedValues(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Persoon ; sh:property [ sh:path ggm:voornaam ; sh:disjoint ggm:achternaam ] .';

		$apart = $this->report($shapes, 'obj:p1 a ggm:Persoon ; ggm:voornaam "Jan" ; ggm:achternaam "Jansen" .');
		$this->assertSame([], $apart->results());

		$shared = $this->report($shapes, 'obj:p1 a ggm:Persoon ; ggm:voornaam "Jan", "Piet" ; ggm:achternaam "Piet" .');
		$this->assertSame(['sh:DisjointConstraintComponent Piet'], $this->summary($shared));
	}//end testDisjointReportsSharedValues()

	/**
	 * The component IRI and parameter follow the parameter; an unknown one is refused.
	 *
	 * @return void
	 */
	public function testIriParametersAndUnknownParameter(): void {
		$component = new PropertyPairConstraint(parameter: 'lessThanOrEquals');
		$this->assertSame('http://www.w3.org/ns/shacl#LessThanOrEqualsConstraintComponent', $component->iri());
		$this->assertSame(['http://www.w3.org/ns/shacl#lessThanOrEquals'], $component->parameters());

		$this->expectException(InvalidArgumentException::class);
		new PropertyPairConstraint(parameter: 'greaterThan');
	}//end testIriParametersAndUnknownParameter()
}//end class

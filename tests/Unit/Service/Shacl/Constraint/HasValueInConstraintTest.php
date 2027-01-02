<?php

/**
 * HasValueConstraint and InConstraint: sh:hasValue and sh:in on a property.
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
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\HasValueConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\InConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\SameTerm;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HasValueConstraint::class)]
#[CoversClass(InConstraint::class)]
#[CoversClass(SameTerm::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class HasValueInConstraintTest extends TestCase {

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
	 * sh:hasValue passes when one value is the term, else one result without a value.
	 *
	 * @return void
	 */
	public function testHasValue(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:land ; sh:hasValue "NL" ] .';

		$this->assertSame([], $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:land "BE", "NL" .')->results());

		$missing = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:land "BE" .');
		$this->assertSame(['sh:HasValueConstraintComponent -'], $this->summary($missing));
		$this->assertNull($missing->results()[0]->value);

		$this->assertSame(['sh:HasValueConstraintComponent -'], $this->summary($this->report($shapes, 'obj:a1 a ggm:Adres .')));

		$both = str_replace('sh:hasValue "NL"', 'sh:hasValue "NL", "BE"', $shapes);
		$this->assertSame(['sh:HasValueConstraintComponent -'], $this->summary($this->report($both, 'obj:a1 a ggm:Adres ; ggm:land "NL" .')));
	}//end testHasValue()

	/**
	 * sh:in reports each value that is not a list member, comparing terms, not text.
	 *
	 * @return void
	 */
	public function testIn(): void {
		$shapes = 'ggm:S a sh:NodeShape ; sh:targetClass ggm:Adres ; sh:property [ sh:path ggm:status ; sh:in ( "actief" ggm:Ingetrokken 3 ) ] .';

		$this->assertSame([], $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:status "actief", ggm:Ingetrokken, 3 .')->results());

		$report = $this->report($shapes, 'obj:a1 a ggm:Adres ; ggm:status "gesloten", "http://example.org/ggm#Ingetrokken", "3" .');
		$this->assertSame(
			['sh:InConstraintComponent 3', 'sh:InConstraintComponent gesloten', 'sh:InConstraintComponent http://example.org/ggm#Ingetrokken'],
			$this->summary($report)
		);
	}//end testIn()

	/**
	 * A language-tagged literal is a different term from the plain one.
	 *
	 * @return void
	 */
	public function testSameTermHonoursLanguageAndDatatype(): void {
		$same = new SameTerm();
		$this->assertTrue($same->matches(node: new Literal('a', 'nl'), term: ['lang' => 'nl', 'value' => 'a', 'type' => 'literal']));
		$this->assertFalse($same->matches(node: new Literal('a', 'nl'), term: ['type' => 'literal', 'value' => 'a']));
		$this->assertFalse($same->among(node: new Resource('http://example.org/a'), terms: [['type' => 'literal', 'value' => 'http://example.org/a']]));
	}//end testSameTermHonoursLanguageAndDatatype()
}//end class

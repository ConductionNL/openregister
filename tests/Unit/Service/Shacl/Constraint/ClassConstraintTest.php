<?php

/**
 * ClassConstraint: sh:class on a relation, with subclasses in the data graph.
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
use OCA\OpenRegister\Service\Shacl\Constraint\ClassConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "sh:class on a relation" of #17103.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(ClassConstraint::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\ConstraintRegistry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\DatatypeConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\LanguageInConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\MaxCountConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\MaxLengthConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\MinCountConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\MinLengthConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\NodeKindConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\PatternConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\ShippedConstraints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\UniqueLangConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\Constraint\ValueRangeConstraint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\PropertyPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\ShaclReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\ShaclResult::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Shacl\TargetResolver::class)]
final class ClassConstraintTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ggm: <http://example.org/ggm#> .\n"
		."@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n@prefix obj: <http://example.org/objects/> .\n";

	private const SHAPES = self::PREFIXES.<<<'TTL'
ggm:NummeraanduidingShape a sh:NodeShape ;
	sh:targetClass ggm:Nummeraanduiding ;
	sh:property [ sh:path ggm:ligtAan ; sh:class ggm:OpenbareRuimte ] .
TTL;

	/**
	 * Validate data against SHAPES.
	 *
	 * @param string $data The data document without prefixes.
	 *
	 * @return ShaclReport
	 */
	private function report(string $data): ShaclReport {
		$shapes = new Graph();
		$shapes->parse(self::SHAPES, 'turtle');
		$graph = new Graph();
		$graph->parse(self::PREFIXES.$data, 'turtle');

		return (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapes), $graph);
	}//end report()

	/**
	 * A relation to an object of another schema is one result naming its IRI.
	 *
	 * @return void
	 */
	public function testARelationToAnotherClassIsOneResult(): void {
		$report = $this->report('obj:n1 a ggm:Nummeraanduiding ; ggm:ligtAan obj:w1 . obj:w1 a ggm:Woonplaats .');

		$this->assertCount(1, $report->results());
		$this->assertSame('http://www.w3.org/ns/shacl#ClassConstraintComponent', $report->results()[0]->component);
		$this->assertSame(['type' => 'uri', 'value' => 'http://example.org/objects/w1'], $report->results()[0]->value);
	}//end testARelationToAnotherClassIsOneResult()

	/**
	 * The class itself, a subclass in the data graph, and a missing type.
	 *
	 * @return void
	 */
	public function testInstancesAndSubclassesConform(): void {
		$this->assertTrue($this->report('obj:n1 a ggm:Nummeraanduiding ; ggm:ligtAan obj:r1 . obj:r1 a ggm:OpenbareRuimte .')->conforms());
		$this->assertTrue(
			$this->report('obj:n1 a ggm:Nummeraanduiding ; ggm:ligtAan obj:r1 . obj:r1 a ggm:Straat . ggm:Straat rdfs:subClassOf ggm:Weg . ggm:Weg rdfs:subClassOf ggm:OpenbareRuimte .')->conforms()
		);
		$this->assertFalse($this->report('obj:n1 a ggm:Nummeraanduiding ; ggm:ligtAan obj:unknown .')->conforms());
		$this->assertFalse($this->report('obj:n1 a ggm:Nummeraanduiding ; ggm:ligtAan "a literal" .')->conforms());
	}//end testInstancesAndSubclassesConform()
}//end class

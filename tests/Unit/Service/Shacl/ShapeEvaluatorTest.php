<?php

/**
 * ShapeCompiler and ShapeEvaluator: shapes from Turtle, a report on data.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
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
use InvalidArgumentException;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MinCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\NodeValueConstraints;
use OCA\OpenRegister\Service\Shacl\Constraint\OtherConstraints;
use OCA\OpenRegister\Service\Shacl\Constraint\ShippedConstraints;
use OCA\OpenRegister\Service\Shacl\ConstraintRegistry;
use OCA\OpenRegister\Service\Shacl\PropertyPath;
use OCA\OpenRegister\Service\Shacl\ShaclReport;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use OCA\OpenRegister\Service\Shacl\TargetResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A shapes graph compiles to a plain array, and the evaluator reports what
 * the cardinality components find.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
#[CoversClass(ShapeCompiler::class)]
#[CoversClass(ShapeEvaluator::class)]
#[CoversClass(ConstraintRegistry::class)]
#[CoversClass(ShippedConstraints::class)]
#[CoversClass(NodeValueConstraints::class)]
#[CoversClass(OtherConstraints::class)]
#[CoversClass(ShaclReport::class)]
#[CoversClass(ShaclResult::class)]
#[CoversClass(MinCountConstraint::class)]
#[CoversClass(MaxCountConstraint::class)]
#[CoversClass(TargetResolver::class)]
#[CoversClass(PropertyPath::class)]
final class ShapeEvaluatorTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n";

	/**
	 * A Nummeraanduiding has exactly one postcode, and one or two streets.
	 */
	private const SHAPES = self::PREFIXES.<<<'TTL'
ex:NummeraanduidingShape a sh:NodeShape ;
	sh:targetClass ex:Nummeraanduiding ;
	sh:property ex:postcodeShape , [ sh:path ex:ligtAan ; sh:maxCount 2 ] .
ex:postcodeShape sh:path ex:postcode ; sh:minCount 1 ; sh:maxCount 1 .
ex:OffShape a sh:NodeShape ; sh:targetClass ex:Nummeraanduiding ; sh:deactivated true ;
	sh:property [ sh:path ex:nothing ; sh:minCount 1 ] .
TTL;

	/**
	 * Parse Turtle into a graph.
	 *
	 * @param string $turtle The document.
	 *
	 * @return Graph
	 */
	private function graph(string $turtle): Graph {
		$graph = new Graph();
		$graph->parse($turtle, 'turtle');

		return $graph;
	}//end graph()

	/**
	 * Validate data against SHAPES.
	 *
	 * @param string $data The data document without prefixes.
	 *
	 * @return ShaclReport
	 */
	private function report(string $data): ShaclReport {
		$compiled = (new ShapeCompiler())->compile($this->graph(self::SHAPES));

		return (new ShapeEvaluator())->validate($compiled, $this->graph(self::PREFIXES.$data));
	}//end report()

	/**
	 * The compiled tree holds each shape with its path and constraints.
	 *
	 * @return void
	 */
	public function testTheShapesCompileToAPlainArray(): void {
		$compiled = (new ShapeCompiler())->compile($this->graph(self::SHAPES));
		$postcode = $compiled['shapes']['http://example.org/postcodeShape'];

		$this->assertSame(['predicate' => 'http://example.org/postcode'], $postcode['path']);
		$this->assertSame(
			['http://www.w3.org/ns/shacl#MinCountConstraintComponent', 'http://www.w3.org/ns/shacl#MaxCountConstraintComponent'],
			array_column($postcode['constraints'], 0)
		);
		$this->assertCount(2, $compiled['shapes']['http://example.org/NummeraanduidingShape']['properties']);
		$this->assertCount(5, $compiled['shapes']);
		$this->assertSame($compiled, unserialize(serialize($compiled)));
	}//end testTheShapesCompileToAPlainArray()

	/**
	 * Conforming data gives an empty report.
	 *
	 * @return void
	 */
	public function testConformingDataConforms(): void {
		$report = $this->report('ex:n1 a ex:Nummeraanduiding ; ex:postcode "1234AB" ; ex:ligtAan ex:s1 .');

		$this->assertTrue($report->conforms());
		$this->assertSame([], $report->results());
	}//end testConformingDataConforms()

	/**
	 * Each cardinality breach is one result with the focus node, path and shape.
	 *
	 * @return void
	 */
	public function testCardinalityBreachesAreReported(): void {
		$report = $this->report('ex:n1 a ex:Nummeraanduiding ; ex:ligtAan ex:s1 , ex:s2 , ex:s3 . ex:n2 a ex:Nummeraanduiding ; ex:postcode "1" , "2" .');
		$found  = array_map(
			static fn (ShaclResult $result): array => [$result->focusNode['value'], $result->component, $result->path, $result->value, $result->severity],
			$report->results()
		);

		$this->assertFalse($report->conforms());
		$this->assertSame(
			[
				['http://example.org/n1', 'http://www.w3.org/ns/shacl#MinCountConstraintComponent', ['predicate' => 'http://example.org/postcode'], null, 'http://www.w3.org/ns/shacl#Violation'],
				['http://example.org/n1', 'http://www.w3.org/ns/shacl#MaxCountConstraintComponent', ['predicate' => 'http://example.org/ligtAan'], null, 'http://www.w3.org/ns/shacl#Violation'],
				['http://example.org/n2', 'http://www.w3.org/ns/shacl#MaxCountConstraintComponent', ['predicate' => 'http://example.org/postcode'], null, 'http://www.w3.org/ns/shacl#Violation'],
			],
			$found
		);
		$this->assertSame('http://example.org/postcodeShape', $report->results()[0]->shape);
	}//end testCardinalityBreachesAreReported()

	/**
	 * The registry lists its components and refuses one it does not know.
	 *
	 * @return void
	 */
	public function testTheRegistryTable(): void {
		$registry = new ConstraintRegistry();

		$this->assertSame(
			[
				'http://www.w3.org/ns/shacl#MinCountConstraintComponent'   => ['http://www.w3.org/ns/shacl#minCount'],
				'http://www.w3.org/ns/shacl#MaxCountConstraintComponent'   => ['http://www.w3.org/ns/shacl#maxCount'],
				'http://www.w3.org/ns/shacl#ClassConstraintComponent'      => ['http://www.w3.org/ns/shacl#class'],
				'http://www.w3.org/ns/shacl#DatatypeConstraintComponent'   => ['http://www.w3.org/ns/shacl#datatype'],
				'http://www.w3.org/ns/shacl#NodeKindConstraintComponent'   => ['http://www.w3.org/ns/shacl#nodeKind'],
				'http://www.w3.org/ns/shacl#MinExclusiveConstraintComponent' => ['http://www.w3.org/ns/shacl#minExclusive'],
				'http://www.w3.org/ns/shacl#MinInclusiveConstraintComponent' => ['http://www.w3.org/ns/shacl#minInclusive'],
				'http://www.w3.org/ns/shacl#MaxExclusiveConstraintComponent' => ['http://www.w3.org/ns/shacl#maxExclusive'],
				'http://www.w3.org/ns/shacl#MaxInclusiveConstraintComponent' => ['http://www.w3.org/ns/shacl#maxInclusive'],
				'http://www.w3.org/ns/shacl#MinLengthConstraintComponent'  => ['http://www.w3.org/ns/shacl#minLength'],
				'http://www.w3.org/ns/shacl#MaxLengthConstraintComponent'  => ['http://www.w3.org/ns/shacl#maxLength'],
				'http://www.w3.org/ns/shacl#PatternConstraintComponent'    => ['http://www.w3.org/ns/shacl#pattern', 'http://www.w3.org/ns/shacl#flags'],
				'http://www.w3.org/ns/shacl#LanguageInConstraintComponent' => ['http://www.w3.org/ns/shacl#languageIn'],
				'http://www.w3.org/ns/shacl#UniqueLangConstraintComponent' => ['http://www.w3.org/ns/shacl#uniqueLang'],
				'http://www.w3.org/ns/shacl#EqualsConstraintComponent' => ['http://www.w3.org/ns/shacl#equals'],
				'http://www.w3.org/ns/shacl#DisjointConstraintComponent' => ['http://www.w3.org/ns/shacl#disjoint'],
				'http://www.w3.org/ns/shacl#LessThanConstraintComponent' => ['http://www.w3.org/ns/shacl#lessThan'],
				'http://www.w3.org/ns/shacl#LessThanOrEqualsConstraintComponent' => ['http://www.w3.org/ns/shacl#lessThanOrEquals'],
				'http://www.w3.org/ns/shacl#HasValueConstraintComponent' => ['http://www.w3.org/ns/shacl#hasValue'],
				'http://www.w3.org/ns/shacl#InConstraintComponent' => ['http://www.w3.org/ns/shacl#in'],
				'http://www.w3.org/ns/shacl#ClosedConstraintComponent' => ['http://www.w3.org/ns/shacl#closed', 'http://www.w3.org/ns/shacl#ignoredProperties'],
				'http://www.w3.org/ns/shacl#NotConstraintComponent' => ['http://www.w3.org/ns/shacl#not'],
				'http://www.w3.org/ns/shacl#AndConstraintComponent' => ['http://www.w3.org/ns/shacl#and'],
				'http://www.w3.org/ns/shacl#OrConstraintComponent' => ['http://www.w3.org/ns/shacl#or'],
				'http://www.w3.org/ns/shacl#XoneConstraintComponent' => ['http://www.w3.org/ns/shacl#xone'],
				'http://www.w3.org/ns/shacl#NodeConstraintComponent' => ['http://www.w3.org/ns/shacl#node'],
				'http://www.w3.org/ns/shacl#QualifiedMinCountConstraintComponent' => [
					'http://www.w3.org/ns/shacl#qualifiedMinCount',
					'http://www.w3.org/ns/shacl#qualifiedValueShape',
					'http://www.w3.org/ns/shacl#qualifiedValueShapesDisjoint',
				],
				'http://www.w3.org/ns/shacl#QualifiedMaxCountConstraintComponent' => [
					'http://www.w3.org/ns/shacl#qualifiedMaxCount',
					'http://www.w3.org/ns/shacl#qualifiedValueShape',
					'http://www.w3.org/ns/shacl#qualifiedValueShapesDisjoint',
				],
			],
			$registry->table()
		);
		$this->expectException(InvalidArgumentException::class);
		$registry->component('http://www.w3.org/ns/shacl#SparqlConstraintComponent');
	}//end testTheRegistryTable()
}//end class

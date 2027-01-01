<?php

/**
 * TargetResolver: shape targets from Turtle, focus nodes in a data graph.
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
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\TargetResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each target kind selects the focus nodes the recommendation names.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.2
 */
#[CoversClass(TargetResolver::class)]
final class TargetResolverTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n"
		."@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n";

	private const DATA = self::PREFIXES.<<<'TTL'
ex:amsterdam a ex:Woonplaats .
ex:damrak a ex:OpenbareRuimte ; ex:ligtIn ex:amsterdam .
ex:straat a ex:Straat .
ex:nr1 ex:ligtAan ex:damrak .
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
	 * The targets of ex:shape in a shapes document.
	 *
	 * @param string $shapes The shapes document without prefixes.
	 *
	 * @return array<string, mixed>
	 */
	private function targets(string $shapes): array {
		$graph = $this->graph(self::PREFIXES.$shapes);

		return (new TargetResolver())->targets($graph, $graph->resource('http://example.org/shape'));
	}//end targets()

	/**
	 * The focus nodes of ex:shape, as local names or literal values.
	 *
	 * @param string $shapes The shapes document without prefixes.
	 *
	 * @return array<int, string>
	 */
	private function focus(string $shapes): array {
		return array_map(
			static fn (Resource|Literal $node): string => $node instanceof Resource ? str_replace('http://example.org/', '', $node->getUri()) : (string)$node->getValue(),
			(new TargetResolver())->focusNodes($this->graph(self::DATA), $this->targets($shapes))
		);
	}//end focus()

	/**
	 * Each target kind with the focus nodes it selects.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function targetCases(): array {
		return [
			'a target class'                  => ['ex:shape a sh:NodeShape ; sh:targetClass ex:Woonplaats .', ['amsterdam']],
			'a subclass in the shapes graph'  => ['ex:shape sh:targetClass ex:Ruimte . ex:OpenbareRuimte rdfs:subClassOf ex:Ruimte . ex:Straat rdfs:subClassOf ex:OpenbareRuimte .', ['damrak', 'straat']],
			'an implicit class target'        => ['ex:shape a sh:NodeShape , rdfs:Class .', []],
			'a target node outside the data'  => ['ex:shape sh:targetNode ex:elsewhere , "literal" .', ['elsewhere', 'literal']],
			'subjects of a predicate'         => ['ex:shape sh:targetSubjectsOf ex:ligtAan .', ['nr1']],
			'objects of a predicate'          => ['ex:shape sh:targetObjectsOf ex:ligtIn , ex:ligtAan .', ['amsterdam', 'damrak']],
			'several kinds, each node once'   => ['ex:shape sh:targetClass ex:OpenbareRuimte ; sh:targetObjectsOf ex:ligtAan .', ['damrak']],
			'a shape without a target'        => ['ex:shape a sh:NodeShape .', []],
		];
	}//end targetCases()

	/**
	 * A target selects exactly its focus nodes.
	 *
	 * @param string             $shapes   The shapes document.
	 * @param array<int, string> $expected The focus nodes.
	 *
	 * @return void
	 */
	#[DataProvider('targetCases')]
	public function testATargetSelectsItsFocusNodes(string $shapes, array $expected): void {
		$this->assertSame($expected, $this->focus($shapes));
	}//end testATargetSelectsItsFocusNodes()

	/**
	 * A shape that is also a class targets its own instances.
	 *
	 * @return void
	 */
	public function testAShapeThatIsAClassTargetsItsInstances(): void {
		$targets = $this->targets('ex:shape a sh:NodeShape , rdfs:Class .');
		$data    = $this->graph(self::PREFIXES.'ex:x a ex:shape .');

		$this->assertSame(['http://example.org/shape'], $targets['class']);
		$this->assertSame(['http://example.org/x'], array_map(static fn (Resource $node): string => $node->getUri(), (new TargetResolver())->focusNodes($data, $targets)));
	}//end testAShapeThatIsAClassTargetsItsInstances()

	/**
	 * A deactivated shape keeps its targets but has no focus node.
	 *
	 * @return void
	 */
	public function testDeactivatedShapesAreSkipped(): void {
		$targets = $this->targets('ex:shape sh:targetClass ex:Woonplaats ; sh:deactivated true .');

		$this->assertTrue($targets['deactivated']);
		$this->assertSame(['http://example.org/Woonplaats'], $targets['class']);
		$this->assertSame([], (new TargetResolver())->focusNodes($this->graph(self::DATA), $targets));
	}//end testDeactivatedShapesAreSkipped()

	/**
	 * The severity is the declared one, else sh:Violation.
	 *
	 * @return void
	 */
	public function testTheSeverityDefaultsToViolation(): void {
		$this->assertSame('http://www.w3.org/ns/shacl#Violation', $this->targets('ex:shape sh:targetClass ex:Woonplaats .')['severity']);
		$this->assertSame('http://www.w3.org/ns/shacl#Warning', $this->targets('ex:shape sh:severity sh:Warning .')['severity']);
		$this->assertFalse($this->targets('ex:shape sh:deactivated false .')['deactivated']);
	}//end testTheSeverityDefaultsToViolation()
}//end class

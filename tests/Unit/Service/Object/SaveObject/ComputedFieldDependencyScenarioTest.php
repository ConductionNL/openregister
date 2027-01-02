<?php

/**
 * Scenario tests for the computed-field dependency graph: identifier extraction, graph edges, cycles and signatures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldCycleWalk;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\TwigVariableScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each scenario of the dependency-graph requirements, with the spec's own expressions and graphs.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)]
#[CoversClass(TwigVariableScan::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldCycleWalk::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ComputedFieldDependencyScenarioTest extends TestCase {

	/**
	 * The handler without its collaborators; the graph code reads none of them.
	 *
	 * @return ComputedFieldHandler
	 */
	private function handler(): ComputedFieldHandler {
		return (new ReflectionClass(ComputedFieldHandler::class))->newInstanceWithoutConstructor();
	}//end handler()

	/**
	 * Identifiers the extractor finds in an expression.
	 *
	 * @param string $expression The Twig expression.
	 *
	 * @return array<int, string>
	 */
	private function identifiers(string $expression): array {
		return (new TwigVariableScan())->variables(expression: $expression);
	}//end identifiers()

	/**
	 * A computed property definition.
	 *
	 * @param string $expression The expression.
	 *
	 * @return array<string, mixed>
	 */
	private static function computed(string $expression): array {
		return ['type' => 'number', 'computed' => ['expression' => $expression]];
	}//end computed()

	/**
	 * The graph the handler builds for a property set.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function graph(array $properties): array {
		$names = [];
		foreach ($properties as $name => $property) {
			if (isset($property['computed']) === true) {
				$names[$name] = true;
			}
		}

		$method = new ReflectionMethod(ComputedFieldHandler::class, 'dependencyGraph');
		return $method->invoke($this->handler(), $properties, $names);
	}//end graph()

	/**
	 * The canonical signature of a cycle path.
	 *
	 * @param array<int, string> $path The cycle path, closing node duplicated.
	 *
	 * @return string
	 */
	private function signature(array $path): string {
		$walk   = new ComputedFieldCycleWalk(graph: []);
		$method = new ReflectionMethod(ComputedFieldCycleWalk::class, 'signature');
		return $method->invoke($walk, $path);
	}//end signature()

	/**
	 * Both names of a two-name expression are found and no keyword is.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-identifier-extracted-from-a-simple-expression
	 * @e2e computed-fields::identifier-extracted-from-a-simple-expression
	 *
	 * @return void
	 */
	public function testIdentifierExtractedFromASimpleExpression(): void {
		$this->assertSame(['voornaam', 'achternaam'], $this->identifiers('{{ voornaam }} {{ achternaam }}'));
		$this->assertSame(['a', 'b'], $this->identifiers('{% if a and b %}{% endif %}'));
	}//end testIdentifierExtractedFromASimpleExpression()

	/**
	 * A dotted reference yields only its top-level word.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-top-level-identifier-of-a-dotted-reference
	 * @e2e computed-fields::top-level-identifier-of-a-dotted-reference
	 *
	 * @return void
	 */
	public function testTopLevelIdentifierOfADottedReference(): void {
		$this->assertSame(['klant'], $this->identifiers('{{ klant.naam }}'));
	}//end testTopLevelIdentifierOfADottedReference()

	/**
	 * The cross-object _ref prefix is not a dependency.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-cross-object-reference-prefix-is-stripped
	 * @e2e computed-fields::cross-object-reference-prefix-is-stripped
	 *
	 * @return void
	 */
	public function testCrossObjectReferencePrefixIsStripped(): void {
		$found = $this->identifiers('{{ _ref.klant.naam }}');
		$this->assertNotContains('_ref', $found);
		$this->assertSame([], $found);
	}//end testCrossObjectReferencePrefixIsStripped()

	/**
	 * Text outside the Twig blocks is not scanned.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-plain-text-content-outside-twig-blocks-is-ignored
	 * @e2e computed-fields::plain-text-content-outside-twig-blocks-is-ignored
	 *
	 * @return void
	 */
	public function testPlainTextContentOutsideTwigBlocksIsIgnored(): void {
		$this->assertSame(['name'], $this->identifiers('Hello {{ name }} world'));
	}//end testPlainTextContentOutsideTwigBlocksIsIgnored()

	/**
	 * An expression without any Twig block yields an empty array.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-empty-expression-yields-empty-result
	 * @e2e computed-fields::empty-expression-yields-empty-result
	 *
	 * @return void
	 */
	public function testEmptyExpressionYieldsEmptyResult(): void {
		$this->assertSame([], $this->identifiers('just words, no blocks'));
		$this->assertSame([], $this->identifiers(''));
	}//end testEmptyExpressionYieldsEmptyResult()

	/**
	 * Plain inputs give an empty edge list and no node of their own.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-non-computed-property-reference-is-filtered-from-graph
	 * @e2e computed-fields::non-computed-property-reference-is-filtered-from-graph
	 *
	 * @return void
	 */
	public function testNonComputedPropertyReferenceIsFilteredFromGraph(): void {
		$graph = $this->graph([
			'aantal'  => ['type' => 'number'],
			'prijs'   => ['type' => 'number'],
			'korting' => ['type' => 'number'],
			'totaal'  => self::computed('{{ aantal * prijs - korting }}'),
		]);
		$this->assertSame(['totaal' => []], $graph);
	}//end testNonComputedPropertyReferenceIsFilteredFromGraph()

	/**
	 * A computed property reading another computed property gets an edge to it.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-to-computed-reference-becomes-a-graph-edge
	 * @e2e computed-fields::computed-to-computed-reference-becomes-a-graph-edge
	 *
	 * @return void
	 */
	public function testComputedToComputedReferenceBecomesAGraphEdge(): void {
		$graph = $this->graph([
			'aantal'    => ['type' => 'number'],
			'prijs'     => ['type' => 'number'],
			'korting'   => ['type' => 'number'],
			'subtotaal' => self::computed('{{ aantal * prijs }}'),
			'totaal'    => self::computed('{{ subtotaal - korting }}'),
		]);
		$this->assertSame(['subtotaal' => [], 'totaal' => ['subtotaal']], $graph);
	}//end testComputedToComputedReferenceBecomesAGraphEdge()

	/**
	 * Without computed properties the detector returns an empty list at once.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-schema-with-no-computed-properties-yields-an-empty-graph
	 * @e2e computed-fields::schema-with-no-computed-properties-yields-an-empty-graph
	 *
	 * @return void
	 */
	public function testSchemaWithNoComputedPropertiesYieldsAnEmptyGraph(): void {
		$schema = new Schema();
		$schema->setProperties(['naam' => ['type' => 'string'], 'leeftijd' => ['type' => 'integer']]);
		$this->assertSame([], $this->handler()->detectCircularDependencies($schema));
	}//end testSchemaWithNoComputedPropertiesYieldsAnEmptyGraph()

	/**
	 * A missing or empty expression leaves the node in the graph with no outgoing edges.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-property-with-empty-expression-has-empty-edge-list
	 * @e2e computed-fields::computed-property-with-empty-expression-has-empty-edge-list
	 *
	 * @return void
	 */
	public function testComputedPropertyWithEmptyExpressionHasEmptyEdgeList(): void {
		$graph = $this->graph([
			'leeg'    => self::computed(''),
			'zonder'  => ['type' => 'number', 'computed' => []],
			'andere'  => self::computed('{{ leeg }}'),
		]);
		$this->assertSame(['leeg' => [], 'zonder' => [], 'andere' => ['leeg']], $graph);
	}//end testComputedPropertyWithEmptyExpressionHasEmptyEdgeList()

	/**
	 * A field reading itself is recorded as the cycle a, a.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-self-loop-is-detected-as-a-length-1-cycle
	 * @e2e computed-fields::self-loop-is-detected-as-a-length-1-cycle
	 *
	 * @return void
	 */
	public function testSelfLoopIsDetectedAsALengthOneCycle(): void {
		$this->assertSame([['a', 'a']], (new ComputedFieldCycleWalk(graph: ['a' => ['a']]))->cycles());
	}//end testSelfLoopIsDetectedAsALengthOneCycle()

	/**
	 * Edges a to b and b to a record the cycle a, b, a.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-two-node-cycle-is-detected-from-either-starting-node
	 * @e2e computed-fields::two-node-cycle-is-detected-from-either-starting-node
	 *
	 * @return void
	 */
	public function testTwoNodeCycleIsDetectedFromEitherStartingNode(): void {
		$this->assertSame([['a', 'b', 'a']], (new ComputedFieldCycleWalk(graph: ['a' => ['b'], 'b' => ['a']]))->cycles());
		$this->assertSame([['b', 'a', 'b']], (new ComputedFieldCycleWalk(graph: ['b' => ['a'], 'a' => ['b']]))->cycles());
	}//end testTwoNodeCycleIsDetectedFromEitherStartingNode()

	/**
	 * A chain with no back-edge reports nothing.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-acyclic-graph-produces-no-cycles
	 * @e2e computed-fields::acyclic-graph-produces-no-cycles
	 *
	 * @return void
	 */
	public function testAcyclicGraphProducesNoCycles(): void {
		$this->assertSame([], (new ComputedFieldCycleWalk(graph: ['subtotaal' => [], 'totaal' => ['subtotaal']]))->cycles());
	}//end testAcyclicGraphProducesNoCycles()

	/**
	 * The cycle a, b entered from either start is reported once, with signature a->b.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-same-cycle-entered-from-two-starts-yields-one-report
	 * @e2e computed-fields::same-cycle-entered-from-two-starts-yields-one-report
	 *
	 * @return void
	 */
	public function testSameCycleEnteredFromTwoStartsYieldsOneReport(): void {
		$this->assertCount(1, (new ComputedFieldCycleWalk(graph: ['b' => ['a'], 'a' => ['b']]))->cycles());
		$this->assertSame('a->b', $this->signature(['b', 'a', 'b']));
		$this->assertSame('a->b', $this->signature(['a', 'b', 'a']));
	}//end testSameCycleEnteredFromTwoStartsYieldsOneReport()

	/**
	 * The closing node is dropped and the body rotated so the smallest name leads.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-cycle-rotated-to-lexicographically-smallest-start
	 * @e2e computed-fields::cycle-rotated-to-lexicographically-smallest-start
	 *
	 * @return void
	 */
	public function testCycleRotatedToLexicographicallySmallestStart(): void {
		$this->assertSame('a->b->c', $this->signature(['c', 'a', 'b', 'c']));
	}//end testCycleRotatedToLexicographicallySmallestStart()

	/**
	 * A self-loop has the single-name signature.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-single-node-self-loop-produces-a-single-name-signature
	 * @e2e computed-fields::single-node-self-loop-produces-a-single-name-signature
	 *
	 * @return void
	 */
	public function testSingleNodeSelfLoopProducesASingleNameSignature(): void {
		$this->assertSame('a', $this->signature(['a', 'a']));
	}//end testSingleNodeSelfLoopProducesASingleNameSignature()

	/**
	 * An empty path has the empty signature.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-empty-cycle-returns-empty-signature
	 * @e2e computed-fields::empty-cycle-returns-empty-signature
	 *
	 * @return void
	 */
	public function testEmptyCycleReturnsEmptySignature(): void {
		$this->assertSame('', $this->signature([]));
	}//end testEmptyCycleReturnsEmptySignature()
}//end class

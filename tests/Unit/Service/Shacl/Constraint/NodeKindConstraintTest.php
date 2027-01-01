<?php

/**
 * Unit tests for NodeKindConstraint: sh:nodeKind refuses a value of another kind.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use OCA\OpenRegister\Service\Shacl\Constraint\NodeKindConstraint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The kinds sh:nodeKind allows, checked on literal, IRI and blank value nodes.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(NodeKindConstraint::class)]
final class NodeKindConstraintTest extends TestCase {

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The component names its IRI and the one parameter it reads.
	 *
	 * @return void
	 */
	public function testItNamesItsComponentAndParameter(): void {
		$constraint = new NodeKindConstraint();

		$this->assertSame(self::SH.'NodeKindConstraintComponent', $constraint->iri());
		$this->assertSame([self::SH.'nodeKind'], $constraint->parameters());
	}//end testItNamesItsComponentAndParameter()

	/**
	 * Which of the three value nodes (literal, IRI, blank node) each kind refuses.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function kinds(): array {
		return [
			'BlankNode'          => ['BlankNode', ['literal', 'iri']],
			'IRI'                => ['IRI', ['literal', 'blank']],
			'Literal'            => ['Literal', ['iri', 'blank']],
			'BlankNodeOrIRI'     => ['BlankNodeOrIRI', ['literal']],
			'BlankNodeOrLiteral' => ['BlankNodeOrLiteral', ['iri']],
			'IRIOrLiteral'       => ['IRIOrLiteral', ['blank']],
		];
	}//end kinds()

	/**
	 * Every kind refuses exactly the nodes outside it, and returns them unchanged.
	 *
	 * @param string            $kind    The local name of the sh:nodeKind value.
	 * @param array<int,string> $refused The nodes that must come back.
	 *
	 * @return void
	 */
	#[DataProvider('kinds')]
	public function testEachKindRefusesTheOtherNodes(string $kind, array $refused): void {
		$graph   = new Graph();
		$nodes   = [
			'literal' => new Literal('text'),
			'iri'     => $graph->resource('http://example.org/a'),
			'blank'   => $graph->newBNode(),
		];
		$parameters = [self::SH.'nodeKind' => [['type' => 'uri', 'value' => self::SH.$kind]]];

		$result = $this->validateNodes($graph, $nodes['iri'], array_values($nodes), $parameters);

		$expected = array_map(static fn (string $name) => $nodes[$name], $refused);
		$this->assertSame($expected, $result);
	}//end testEachKindRefusesTheOtherNodes()

	/**
	 * An unknown kind allows nothing, so every value node is a result.
	 *
	 * @return void
	 */
	public function testAnUnknownKindRefusesEveryValue(): void {
		$graph  = new Graph();
		$values = [new Literal('text'), $graph->resource('http://example.org/a')];

		$result = $this->validateNodes(
			$graph,
			$values[1],
			$values,
			[self::SH.'nodeKind' => [['type' => 'uri', 'value' => self::SH.'Nonsense']]]
		);

		$this->assertSame($values, $result);
	}//end testAnUnknownKindRefusesEveryValue()

	/**
	 * No values means no results.
	 *
	 * @return void
	 */
	public function testNoValuesIsNoResults(): void {
		$graph = new Graph();

		$result = $this->validateNodes(
			$graph,
			$graph->resource('http://example.org/a'),
			[],
			[self::SH.'nodeKind' => [['type' => 'uri', 'value' => self::SH.'IRI']]]
		);

		$this->assertSame([], $result);
	}//end testNoValuesIsNoResults()

	/**
	 * Run the constraint through whichever signature this branch carries.
	 *
	 * Main passes a ConstraintInput; this branch may still pass the graph, focus and values.
	 *
	 * @param Graph                $data       The data graph.
	 * @param mixed                $focus      The focus node.
	 * @param array<int, mixed>    $values     The value nodes.
	 * @param array<string, mixed> $parameters The constraint parameters.
	 *
	 * @return array<int, mixed>
	 */
	private function validateNodes(Graph $data, mixed $focus, array $values, array $parameters): array {
		$constraint = new NodeKindConstraint();
		if (class_exists(\OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput::class) === true) {
			$input = new \OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput(
				$data,
				new \OCA\OpenRegister\Service\Shacl\Constraint\ValueNodes($focus, $values)
			);
			return $constraint->validate($input, $parameters);
		}

		return $constraint->validate($data, $focus, $values, $parameters);
	}//end validateNodes()
}

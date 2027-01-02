<?php

/**
 * Tests for ConstraintInput and ValueNodes.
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
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ValueNodes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A constraint component reads the data graph, the focus node and the value nodes from its input.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(ConstraintInput::class)]
#[CoversClass(ValueNodes::class)]
#[UsesClass(MaxCountConstraint::class)]
final class ConstraintInputTest extends TestCase {

	/**
	 * The input hands back the graph, the focus node and the value nodes it was given.
	 *
	 * @return void
	 */
	public function testInputReturnsWhatItWasGiven(): void {
		$graph  = new Graph();
		$focus  = $graph->resource('http://example.org/n1');
		$values = [new Literal('a'), new Literal('b')];
		$input  = new ConstraintInput(data: $graph, nodes: new ValueNodes(focus: $focus, values: $values));

		self::assertSame($graph, $input->data());
		self::assertSame($focus, $input->focus());
		self::assertSame($values, $input->values());
	}//end testInputReturnsWhatItWasGiven()

	/**
	 * A component counts the value nodes of the input it is given.
	 *
	 * @return void
	 */
	public function testComponentReadsTheValueNodes(): void {
		$graph      = new Graph();
		$focus      = $graph->resource('http://example.org/n1');
		$parameters = ['http://www.w3.org/ns/shacl#maxCount' => [['type' => 'literal', 'value' => '1']]];
		$component  = new MaxCountConstraint();

		$one = new ConstraintInput(data: $graph, nodes: new ValueNodes(focus: $focus, values: [new Literal('a')]));
		$two = new ConstraintInput(data: $graph, nodes: new ValueNodes(focus: $focus, values: [new Literal('a'), new Literal('b')]));

		self::assertSame([], $component->validate($one, $parameters));
		self::assertSame([null], $component->validate($two, $parameters));
	}//end testComponentReadsTheValueNodes()
}//end class

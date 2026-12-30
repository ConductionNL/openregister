<?php

/**
 * ConstraintInput: the copies per focus node and per constraint, and its refusals.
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
use LogicException;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;
use OCA\OpenRegister\Service\Shacl\Constraint\NestedShapes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ConstraintInput.
 */
#[CoversClass(ConstraintInput::class)]
#[UsesClass(NestedShapes::class)]
final class ConstraintInputTest extends TestCase {

	/**
	 * at() and withParameters() return copies; the input they came from keeps its own state.
	 *
	 * @return void
	 */
	public function testCopiesLeaveTheOriginalAlone(): void {
		$graph  = new Graph();
		$focus  = new Resource('http://example.org/a');
		$value  = new Literal('1');
		$base   = new ConstraintInput(data: $graph);
		$atA    = $base->at(focus: $focus, values: [3 => $value]);
		$params = ['http://www.w3.org/ns/shacl#minCount' => [['type' => 'literal', 'value' => '1']]];
		$withP  = $atA->withParameters(parameters: $params);

		$this->assertSame($graph, $withP->data);
		$this->assertSame($focus, $withP->focus());
		$this->assertSame([$value], $withP->values(), 'The value nodes are re-indexed as a list.');
		$this->assertSame($params, $withP->parameters());
		$this->assertSame([], $atA->parameters());
		$this->assertSame([], $base->values());

		$other = $withP->at(focus: new Resource('http://example.org/b'), values: []);
		$this->assertSame('http://example.org/b', $other->focus()->getUri());
		$this->assertSame($params, $other->parameters(), 'A new focus node keeps the parameters.');
		$this->assertSame('http://example.org/a', $withP->focus()->getUri());
	}//end testCopiesLeaveTheOriginalAlone()

	/**
	 * The nested shapes are handed through as given.
	 *
	 * @return void
	 */
	public function testShapesAreHandedThrough(): void {
		$shapes = new NestedShapes(conforms: static fn (string $shapeId, Resource|Literal $node): bool => $shapeId === 'http://example.org/S');
		$input  = (new ConstraintInput(data: new Graph(), shapes: $shapes))->at(focus: new Resource('http://example.org/a'), values: []);

		$this->assertSame($shapes, $input->shapes());
		$this->assertTrue($input->shapes()->conforms(shape: ['type' => 'uri', 'value' => 'http://example.org/S'], node: $input->focus()));
		$this->assertFalse($input->shapes()->conforms(shape: ['type' => 'uri', 'value' => 'http://example.org/T'], node: $input->focus()));
	}//end testShapesAreHandedThrough()

	/**
	 * An input without nested shapes refuses shapes().
	 *
	 * @return void
	 */
	public function testShapesWithoutNestedShapesIsRefused(): void {
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('nested shapes');

		(new ConstraintInput(data: new Graph()))->shapes();
	}//end testShapesWithoutNestedShapesIsRefused()

	/**
	 * An input without a focus node refuses focus().
	 *
	 * @return void
	 */
	public function testFocusBeforeAtIsRefused(): void {
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('focus node');

		(new ConstraintInput(data: new Graph()))->focus();
	}//end testFocusBeforeAtIsRefused()
}//end class

<?php

/**
 * Unit tests for TripleSlot and NodeVisit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\Update\ObjectPatch;
use OCA\OpenRegister\Service\Sparql\PropertyShape;
use OCA\OpenRegister\Service\Sparql\Update\NodeShape;
use OCA\OpenRegister\Service\Sparql\Update\NodeVisit;
use OCA\OpenRegister\Service\Sparql\Update\TripleSlot;
use PHPUnit\Framework\TestCase;

/**
 * TripleSlot knows whether its property is a list, which shape a value takes,
 * and adds operations on its path; NodeVisit carries a node's walk inputs.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
class TripleSlotTest extends TestCase {

	/**
	 * A fresh patch for an existing object.
	 *
	 * @return ObjectPatch
	 */
	private static function patch(): ObjectPatch {
		return new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: false);
	}//end patch()

	/**
	 * A list property gives its item shape for one value; a scalar its own shape.
	 *
	 * @return void
	 */
	public function testListAndValueShape(): void {
		$list   = new TripleSlot(patch: self::patch(), triple: [], path: '/tags', shape: new PropertyShape(definition: ['type' => 'array', 'items' => ['type' => 'integer']]));
		$scalar = new TripleSlot(patch: self::patch(), triple: [], path: '/naam', shape: new PropertyShape(definition: ['type' => 'string']));
		$this->assertTrue(condition: $list->isList());
		$this->assertSame(expected: 'integer', actual: $list->valueShape()->get(key: 'type'));
		$this->assertFalse(condition: $scalar->isList());
		$this->assertSame(expected: 'string', actual: $scalar->valueShape()->get(key: 'type'));
		$this->assertNull(actual: $scalar->child);
	}//end testListAndValueShape()

	/**
	 * Add puts an operation on the slot's own path in its patch.
	 *
	 * @return void
	 */
	public function testAddUsesTheSlotPath(): void {
		$patch = self::patch();
		$slot  = new TripleSlot(patch: $patch, triple: [], path: '/adres/straat', shape: new PropertyShape(definition: ['type' => 'string']));
		$slot->add(op: 'set', value: 'Kerkstraat');
		$this->assertSame(expected: [['op' => 'set', 'path' => '/adres/straat', 'value' => 'Kerkstraat']], actual: $patch->operations());
	}//end testAddUsesTheSlotPath()

	/**
	 * NodeVisit keeps what it was given.
	 *
	 * @return void
	 */
	public function testNodeVisitCarriesItsInputs(): void {
		$patch = self::patch();
		$node  = new NodeShape(predicates: [], properties: []);
		$visit = new NodeVisit(patch: $patch, node: $node, pointer: '/adres', triples: []);
		$this->assertSame(expected: $patch, actual: $visit->patch);
		$this->assertSame(expected: $node, actual: $visit->node);
		$this->assertSame(expected: '/adres', actual: $visit->pointer);
		$this->assertSame(expected: [], actual: $visit->triples);
	}//end testNodeVisitCarriesItsInputs()

	/**
	 * A slot given a child shape returns a new slot that holds it; the original is unchanged.
	 *
	 * @return void
	 */
	public function testWithChildReturnsANewSlotHoldingTheChild(): void
	{
		$shape = new PropertyShape(definition: ['type' => 'object']);
		$slot  = new TripleSlot(patch: self::patch(), triple: [], path: '/adres', shape: $shape);
		$child = new NodeShape(predicates: [], properties: []);

		$with = $slot->withChild(child: $child);

		$this->assertNotSame(expected: $slot, actual: $with);
		$this->assertSame(expected: $child, actual: $with->child);
		$this->assertNull(actual: $slot->child);
		$this->assertSame(expected: '/adres', actual: $with->path);
	}//end testWithChildReturnsANewSlotHoldingTheChild()
}//end class

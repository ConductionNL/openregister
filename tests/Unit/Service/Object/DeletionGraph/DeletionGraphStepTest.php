<?php

/**
 * DeletionGraphStepTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\DeletionGraph
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\DeletionGraph;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphNode;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphStep;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One step of a deletion walk: the chain of the node it starts from, plus the reference it follows.
 */
#[CoversClass(DeletionGraphStep::class)]
#[UsesClass(DeletionGraphNode::class)]
#[UsesClass(DeletionGraphWalk::class)]
#[UsesClass(ObjectEntity::class)]
class DeletionGraphStepTest extends TestCase {

	private static function entity(string $uuid): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		return $entity;
	}//end entity()

	public function testAStepFromTheRootStartsTheChainWithTheReference(): void {
		$node = new DeletionGraphNode(object: self::entity('parent'), walk: new DeletionGraphWalk());
		$step = new DeletionGraphStep(node: $node, dep: ['onDelete' => 'CASCADE'], referencing: self::entity('child'));

		$this->assertSame(['parent → child (CASCADE)'], $step->chain);
	}//end testAStepFromTheRootStartsTheChainWithTheReference()

	public function testAStepAppendsToTheChainOfItsNode(): void {
		$node = new DeletionGraphNode(
			object: self::entity('child'),
			walk: new DeletionGraphWalk(),
			chain: ['parent → child (CASCADE)'],
			depth: 1
		);
		$step = new DeletionGraphStep(node: $node, dep: ['onDelete' => 'SET_NULL'], referencing: self::entity('grandchild'));

		$this->assertSame(['parent → child (CASCADE)', 'child → grandchild (SET_NULL)'], $step->chain);
		$this->assertSame(['parent → child (CASCADE)'], $node->chain);
	}//end testAStepAppendsToTheChainOfItsNode()

	public function testAStepKeepsTheNodeTheDependencyAndTheReferencingObject(): void {
		$node        = new DeletionGraphNode(object: self::entity('a'), walk: new DeletionGraphWalk());
		$dep         = ['onDelete' => 'RESTRICT'];
		$referencing = self::entity('b');
		$step        = new DeletionGraphStep(node: $node, dep: $dep, referencing: $referencing);

		$this->assertSame($node, $step->node);
		$this->assertSame($dep, $step->dep);
		$this->assertSame($referencing, $step->referencing);
	}//end testAStepKeepsTheNodeTheDependencyAndTheReferencingObject()
}//end class

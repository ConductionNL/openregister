<?php

/**
 * The object-change bundle hands out its three nodes in registration order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener\FlowNodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

use OCA\OpenRegister\Listener\FlowNodes\ObjectChangeFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TransitionNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ObjectChangeFlowNodes: write, then transition, then tag.
 */
#[CoversClass(ObjectChangeFlowNodes::class)]
class ObjectChangeFlowNodesTest extends TestCase {
	/**
	 * The nodes come back as the exact instances given, in registration order.
	 *
	 * @return void
	 */
	public function testNodesAreTheGivenInstancesInRegistrationOrder(): void {
		$write      = $this->createStub(originalClassName: ObjectWriteNodeInterface::class);
		$transition = $this->createStub(originalClassName: TransitionNodeInterface::class);
		$tag        = $this->createStub(originalClassName: TagObjectNodeInterface::class);

		$bundle = new ObjectChangeFlowNodes(objectWrite: $write, transition: $transition, tagObject: $tag);
		$nodes  = $bundle->nodes();

		self::assertCount(expectedCount: 3, haystack: $nodes);
		self::assertSame(expected: $write, actual: $nodes[0]);
		self::assertSame(expected: $transition, actual: $nodes[1]);
		self::assertSame(expected: $tag, actual: $nodes[2]);
		self::assertSame(expected: [0, 1, 2], actual: array_keys(array: $nodes));
	}//end testNodesAreTheGivenInstancesInRegistrationOrder()

	/**
	 * Asking twice gives the same list: the bundle holds no state that changes.
	 *
	 * @return void
	 */
	public function testNodesIsStableAcrossCalls(): void {
		$bundle = new ObjectChangeFlowNodes(
			objectWrite: $this->createStub(originalClassName: ObjectWriteNodeInterface::class),
			transition: $this->createStub(originalClassName: TransitionNodeInterface::class),
			tagObject: $this->createStub(originalClassName: TagObjectNodeInterface::class),
		);

		self::assertSame(expected: $bundle->nodes(), actual: $bundle->nodes());
	}//end testNodesIsStableAcrossCalls()
}//end class

<?php

/**
 * Tests for ObjectFlowNodes: the steps that write, transition, link and read objects, in registration order.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Listener\FlowNodes\EnrichFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ObjectChangeFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ObjectFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ObjectInteractionFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ObjectLookupFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\EntityReadNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TransitionNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectFlowNodes::class)]
#[UsesClass(ObjectChangeFlowNodes::class)]
#[UsesClass(ObjectInteractionFlowNodes::class)]
#[UsesClass(ObjectLookupFlowNodes::class)]
#[UsesClass(EnrichFlowNodes::class)]
final class ObjectFlowNodesTest extends TestCase {

	/**
	 * The object steps register as one flat list: change, then interaction, then lookup, each in its own order.
	 *
	 * @return void
	 */
	public function testTheNodesRegisterChangeThenInteractionThenLookup(): void {
		$write       = $this->createMock(ObjectWriteNodeInterface::class);
		$transition  = $this->createMock(TransitionNodeInterface::class);
		$tag         = $this->createMock(TagObjectNodeInterface::class);
		$note        = $this->createMock(ObjectNoteNodeInterface::class);
		$follow      = $this->createMock(ObjectFollowNodeInterface::class);
		$link        = $this->createMock(LinkObjectNodeInterface::class);
		$read        = $this->createMock(ObjectReadNodeInterface::class);
		$auditTrail  = $this->createMock(AuditTrailNodeInterface::class);
		$extendInput = $this->createMock(ExtendInputNodeInterface::class);
		$entityRead  = $this->createMock(EntityReadNodeInterface::class);

		$bundle = new ObjectFlowNodes(
			objectChange: new ObjectChangeFlowNodes(objectWrite: $write, transition: $transition, tagObject: $tag),
			objectInteraction: new ObjectInteractionFlowNodes(objectNote: $note, objectFollow: $follow),
			objectLookup: new ObjectLookupFlowNodes(
				linkObject: $link,
				objectRead: $read,
				auditTrail: $auditTrail,
				enrich: new EnrichFlowNodes(extendInput: $extendInput, entityRead: $entityRead)
			)
		);

		$nodes = $bundle->nodes();

		$this->assertTrue(array_is_list($nodes), 'the nodes are a list, not keyed by bundle');
		$this->assertCount(10, $nodes);
		$expected = [$write, $transition, $tag, $note, $follow, $link, $read, $auditTrail, $extendInput, $entityRead];
		foreach ($expected as $position => $node) {
			$this->assertSame($node, $nodes[$position], 'node ' . $position . ' registers in its place');
		}
	}//end testTheNodesRegisterChangeThenInteractionThenLookup()
}//end class

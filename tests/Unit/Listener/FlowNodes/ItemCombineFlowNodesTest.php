<?php

/**
 * Unit tests for ItemCombineFlowNodes and JoinFlowNodes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

use OCA\OpenRegister\Listener\FlowNodes\ItemCombineFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ItemListFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\JoinFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CollectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExplodeNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FilterNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The item-list steps register explode, filter, aggregate, anti-join, join, collect, whatever bundle holds them.
 *
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ItemCombineFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\JoinFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ItemListFlowNodes::class)]
class ItemCombineFlowNodesTest extends TestCase {

	/**
	 * The joins come anti-join first.
	 *
	 * @return void
	 */
	public function testTheJoinsComeAntiJoinFirst(): void {
		$antiJoin = $this->createMock(AntiJoinNodeInterface::class);
		$join     = $this->createMock(JoinNodeInterface::class);

		$this->assertSame([$antiJoin, $join], (new JoinFlowNodes($antiJoin, $join))->nodes());
	}//end testTheJoinsComeAntiJoinFirst()

	/**
	 * Aggregate comes before the joins.
	 *
	 * @return void
	 */
	public function testAggregateComesBeforeTheJoins(): void {
		$aggregate = $this->createMock(AggregateNodeInterface::class);
		$antiJoin  = $this->createMock(AntiJoinNodeInterface::class);
		$join      = $this->createMock(JoinNodeInterface::class);

		$this->assertSame([$aggregate, $antiJoin, $join], (new ItemCombineFlowNodes($aggregate, new JoinFlowNodes($antiJoin, $join)))->nodes());
	}//end testAggregateComesBeforeTheJoins()

	/**
	 * The whole item list keeps the order it had before the split.
	 *
	 * @return void
	 */
	public function testTheItemListKeepsItsOrder(): void {
		$explode   = $this->createMock(ExplodeNodeInterface::class);
		$filter    = $this->createMock(FilterNodeInterface::class);
		$aggregate = $this->createMock(AggregateNodeInterface::class);
		$antiJoin  = $this->createMock(AntiJoinNodeInterface::class);
		$join      = $this->createMock(JoinNodeInterface::class);
		$collect   = $this->createMock(CollectNodeInterface::class);

		$list = new ItemListFlowNodes($explode, $filter, new ItemCombineFlowNodes($aggregate, new JoinFlowNodes($antiJoin, $join)), $collect);

		$this->assertSame([$explode, $filter, $aggregate, $antiJoin, $join, $collect], $list->nodes());
	}//end testTheItemListKeepsItsOrder()
}//end class

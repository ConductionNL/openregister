<?php

/**
 * Merge points, their firing rule and branch labels.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowInclusiveJoin;
use OCA\OpenRegister\Service\Flow\FlowMergeNodes;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowPerArrivalMerges;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowMergeNodes
 * @covers \OCA\OpenRegister\Service\Flow\FlowPerArrivalMerges
 */
class FlowMergeNodesTest extends TestCase {

	/**
	 * Two branches meeting on `meet`, then `tail`.
	 *
	 * @param array $meet The meeting node.
	 * @param array $tail The node after it.
	 *
	 * @return array The flow.
	 */
	private static function flow(array $meet, array $tail = ['id' => 'tail', 'type' => 'openregister.aggregate']): array {
		return [
			'nodes' => [
				['id' => 'start', 'type' => 'pass'],
				['id' => 'a', 'type' => 'pass'],
				['id' => 'b', 'type' => 'pass'],
				$meet,
				$tail,
				['id' => 'lone', 'type' => 'pass'],
			],
			'edges' => [
				['id' => 's-a', 'from' => 'start', 'to' => 'a'],
				['id' => 's-b', 'from' => 'start', 'to' => ['b', 'lone']],
				['id' => 'a-m', 'from' => 'a', 'to' => $meet['id'], 'branch' => 'left'],
				['id' => 'b-m', 'from' => 'b', 'to' => $meet['id']],
				['id' => 'm-t', 'from' => $meet['id'], 'to' => $tail['id']],
			],
		];
	}//end flow()

	public function testANodeTwoEdgesLeadToIsAMergeThatWaits(): void {
		$flow   = self::flow(meet: ['id' => 'meet', 'type' => 'pass']);
		$merges = new FlowMergeNodes();

		$this->assertTrue($merges->isMerge(flow: $flow, nodeId: 'meet'));
		$this->assertFalse($merges->isMerge(flow: $flow, nodeId: 'lone'), 'one edge, reached through a multi-target edge');
		$this->assertSame(['meet'], $merges->waitingNodeIds(flow: $flow));
	}//end testANodeTwoEdgesLeadToIsAMergeThatWaits()

	public function testAPerArrivalMergeAndAnAndJoinDoNotWait(): void {
		$merges = new FlowMergeNodes();

		$this->assertSame([], $merges->waitingNodeIds(flow: self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'])));
		$andJoin = self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'join' => true]);
		$this->assertFalse($merges->isMerge(flow: $andJoin, nodeId: 'meet'));
		$this->assertSame([], $merges->waitingNodeIds(flow: $andJoin));
	}//end testAPerArrivalMergeAndAnAndJoinDoNotWait()

	public function testAJoinStepWaitsWithOneEdge(): void {
		$flow = [
			'nodes' => [['id' => 'a', 'type' => 'pass'], ['id' => 'j', 'type' => FlowInclusiveJoin::NODE_TYPE, 'merge' => 'each']],
			'edges' => [['id' => 'a-j', 'from' => 'a', 'to' => 'j']],
		];

		$this->assertSame(['j'], (new FlowMergeNodes())->waitingNodeIds(flow: $flow));
	}//end testAJoinStepWaitsWithOneEdge()

	public function testTheBranchIsTheEdgeLabelOrTheSourceNode(): void {
		$flow   = self::flow(meet: ['id' => 'meet', 'type' => 'pass']);
		$merges = new FlowMergeNodes();

		$this->assertSame(['meet' => 'left'], $merges->branchesInto(flow: $flow, fromNode: 'a'));
		$this->assertSame(['meet' => 'b'], $merges->branchesInto(flow: $flow, fromNode: 'b'));
		$this->assertSame([], $merges->branchesInto(flow: $flow, fromNode: 'start'), 'no merge after start');
	}//end testTheBranchIsTheEdgeLabelOrTheSourceNode()

	/**
	 * The preflight warns about an aggregate behind a per-arrival merge.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-the-preflight-names-a-stream-consuming-step-after-a-per-arrival-merge
	 *
	 * @return void
	 */
	public function testAPerArrivalMergeBeforeAStreamConsumerIsWarnedAbout(): void {
		$merges  = new FlowMergeNodes();
		$flow    = self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each']);
		$warning = (new FlowPerArrivalMerges())->perArrivalWarnings(flow: $flow);

		$this->assertCount(1, $warning);
		$this->assertSame('tail', $warning[0]['step']);
		$this->assertSame(FlowNodePreflight::REASON_PER_ARRIVAL_MERGE, $warning[0]['reason']);
		$this->assertStringContainsString('"meet"', $warning[0]['detail']);

		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalWarnings(flow: self::flow(meet: ['id' => 'meet', 'type' => 'pass'])), 'a waiting merge is fine');
		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalWarnings(flow: self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'], tail: ['id' => 'tail', 'type' => 'pass'])));
	}//end testAPerArrivalMergeBeforeAStreamConsumerIsWarnedAbout()

	public function testAWaitingStepEndsThePerArrivalStretch(): void {
		$flow = self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'], tail: ['id' => 'tail', 'type' => FlowInclusiveJoin::NODE_TYPE]);
		$flow['nodes'][] = ['id' => 'sum', 'type' => 'openregister.aggregate'];
		$flow['edges'][] = ['id' => 't-s', 'from' => 'tail', 'to' => 'sum'];

		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow));
	}//end testAWaitingStepEndsThePerArrivalStretch()

}//end class

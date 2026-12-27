<?php

/**
 * Token semantics of fork, branch, merge, join and route, end to end.
 *
 * Every test runs a flow document as a stored run, through the real engine,
 * stream walk and firing commit ({@see StoredFlowRunHarness}), with the real
 * aggregate, merge, join, anti-join and route steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowMergeNodes;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateNode;
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode;
use OCA\OpenRegister\Service\Flow\Nodes\CollectNode;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNode;
use OCA\OpenRegister\Service\Flow\Nodes\MergeNode;
use OCA\OpenRegister\Service\Flow\Nodes\RouterNode;
use OCA\OpenRegister\Tests\Unit\Service\Flow\Harness\HarnessNodeDispatcher;
use OCA\OpenRegister\Tests\Unit\Service\Flow\Harness\StoredFlowRunHarness;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Stored runs with parallel streams.
 */
class FlowTokenSemanticsEndToEndTest extends TestCase {
	use StoredFlowRunHarness;

	/**
	 * A dispatcher over the real logic steps.
	 *
	 * @return HarnessNodeDispatcher The dispatcher.
	 */
	private function dispatcher(): HarnessNodeDispatcher {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$urls = $this->createMock(IURLGenerator::class);

		return new HarnessNodeDispatcher(
			nodes: [
				'openregister.aggregate' => new AggregateNode($l10n, $urls),
				'openregister.anti-join' => new AntiJoinNode($l10n, $urls),
				'openregister.collect' => new CollectNode($l10n, $urls),
				'openregister.join' => new JoinNode($l10n, $urls),
				'openregister.merge' => new MergeNode($l10n, $urls),
				'openregister.route' => new RouterNode($l10n, $urls),
			]
		);
	}//end dispatcher()

	/**
	 * A fork into a short and a long branch that meet on one node.
	 *
	 * @param array $meet The node both branches lead to.
	 * @param array $tail Nodes after it, each fed by the previous one.
	 *
	 * @return array The flow.
	 */
	private function forkFlow(array $meet, array $tail = []): array {
		$nodes = [
			['id' => 'trigger', 'type' => 'passthrough'],
			['id' => 'short', 'type' => 'emit', 'config' => ['records' => [['k' => 'a', 'side' => 'short'], ['k' => 'b', 'side' => 'short'], ['k' => 'c', 'side' => 'short']]]],
			['id' => 'long-1', 'type' => 'emit', 'config' => ['records' => [['k' => 'a', 'side' => 'long'], ['k' => 'b', 'side' => 'long']]]],
			['id' => 'long-2', 'type' => 'passthrough'],
			$meet,
		];
		$edges = [
			['id' => 't-s', 'from' => 'trigger', 'to' => 'short'],
			['id' => 't-l', 'from' => 'trigger', 'to' => 'long-1'],
			['id' => 'l-l', 'from' => 'long-1', 'to' => 'long-2'],
			['id' => 's-m', 'from' => 'short', 'to' => $meet['id']],
			['id' => 'l-m', 'from' => 'long-2', 'to' => $meet['id']],
		];
		$previous = $meet['id'];
		foreach ($tail as $node) {
			$nodes[] = $node;
			$edges[] = ['id' => $previous . '-' . $node['id'], 'from' => $previous, 'to' => $node['id']];
			$previous = $node['id'];
		}

		return ['id' => 'fork', 'nodes' => $nodes, 'edges' => $edges];
	}//end forkFlow()

	/**
	 * An aggregate where two branches meet fires once, with both branches.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-an-aggregate-after-a-merge-sees-every-branch-once
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-the-harness-reads-back-what-a-stored-run-wrote
	 *
	 * @return void
	 */
	public function testAnAggregateAfterAMergeSeesEveryBranchOnce(): void {
		$dispatcher = $this->dispatcher();
		$flow = $this->forkFlow(
			meet: ['id' => 'count', 'type' => 'openregister.aggregate', 'config' => ['groupBy' => [], 'reducers' => ['n' => ['op' => 'count']]]],
			tail: [['id' => 'after', 'type' => 'passthrough']]
		);

		$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame([5], $dispatcher->calls['count'], 'the aggregate fires once with all five records');
		$this->assertSame([1], $dispatcher->calls['after'], 'the step after it fires once, never again with 0 items');
		$this->assertSame(5, $dispatcher->received['after'][0]['n']);
		$this->assertSame([], $this->storedMarking(), 'no token is left behind');
		$this->assertSame([], $this->liveStreamPlaces(), 'every stream ended');
	}//end testAnAggregateAfterAMergeSeesEveryBranchOnce()

	/**
	 * `merge: each` keeps firing per arriving branch, for flows that rely on it.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-a-per-arrival-merge-keeps-the-older-rule
	 *
	 * @return void
	 */
	public function testAPerArrivalMergeStillFiresOncePerBranch(): void {
		$dispatcher = $this->dispatcher();
		$flow = $this->forkFlow(meet: ['id' => 'meet', 'type' => 'passthrough', 'merge' => 'each'], tail: [['id' => 'after', 'type' => 'passthrough']]);

		$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame(5, array_sum($dispatcher->calls['meet']), 'every record still arrives');
		$this->assertNotContains(0, $dispatcher->calls['meet'], 'no firing with 0 items');
		$this->assertNotContains(0, $dispatcher->calls['after'], 'no empty re-fire downstream');
		$this->assertSame([], $this->storedMarking());
	}//end testAPerArrivalMergeStillFiresOncePerBranch()

	/**
	 * Two branches that arrive before the merge fires leave no token behind,
	 * so nothing after the merge fires again with 0 items, under either rule.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-arrivals-merged-into-one-firing-leave-no-token-behind
	 *
	 * @return void
	 */
	public function testArrivalsMergedIntoOneFiringLeaveNoTokenBehind(): void {
		foreach ([FlowMergeNodes::MERGE_EACH, FlowMergeNodes::MERGE_ALL] as $rule) {
			$dispatcher = $this->dispatcher();
			$flow = $this->forkFlow(meet: ['id' => 'meet', 'type' => 'passthrough', 'merge' => $rule], tail: [['id' => 'after', 'type' => 'passthrough']]);
			$flow['nodes'][3] = ['id' => 'long-2', 'type' => 'emit', 'config' => ['records' => [['k' => 'z']]]];
			$flow['edges'][2] = ['id' => 'l-l', 'from' => 'trigger', 'to' => 'long-2'];
			$flow['nodes'] = array_values(array_filter($flow['nodes'], static fn (array $node): bool => $node['id'] !== 'long-1'));
			$flow['edges'] = array_values(array_filter($flow['edges'], static fn (array $edge): bool => $edge['id'] !== 't-l'));

			$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

			$this->assertSame(FlowRun::STATUS_COMPLETED, $status, $rule);
			$this->assertNotContains(0, $dispatcher->calls['meet'], $rule . ': the merge never fires empty');
			$this->assertNotContains(0, $dispatcher->calls['after'], $rule . ': nothing after it fires empty');
			$this->assertSame(4, array_sum($dispatcher->calls['after']), $rule);
			$this->assertSame([], $this->storedMarking(), $rule . ': no token is left behind');
		}
	}//end testArrivalsMergedIntoOneFiringLeaveNoTokenBehind()

	/**
	 * A merge waits for a branch that parks, and fires once it comes back.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-a-merge-waits-for-a-parked-branch
	 *
	 * @return void
	 */
	public function testAMergeWaitsForAParkedBranch(): void {
		$dispatcher = $this->dispatcher();
		$flow = $this->forkFlow(meet: ['id' => 'count', 'type' => 'openregister.aggregate', 'config' => ['groupBy' => [], 'reducers' => ['n' => ['op' => 'count']]]]);
		$flow['nodes'][3]['type'] = 'park';

		$status = $this->runStored(
			flow: $flow,
			dispatcher: $dispatcher,
			items: [['n' => 1]],
			onSuspend: function (int $pass) use ($dispatcher): bool {
				$this->assertArrayNotHasKey('count', $dispatcher->calls, 'the aggregate does not run while a branch is parked');
				$dispatcher->release('long-2');
				return $pass === 1;
			}
		);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->passStatuses[0]);
		$this->assertSame([5], $dispatcher->calls['count']);
		$this->assertSame([], $this->storedMarking());
	}//end testAMergeWaitsForAParkedBranch()

	/**
	 * A route that tags items for two declared exits sends each exit its items.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-items-for-two-exits-reach-both
	 *
	 * @return void
	 */
	public function testARouteTakesEveryExitItsItemsAreTaggedFor(): void {
		$dispatcher = $this->dispatcher();
		$flow = [
			'id' => 'route',
			'nodes' => [
				['id' => 'trigger', 'type' => 'emit', 'config' => ['records' => [['kind' => 'bug'], ['kind' => 'story'], ['kind' => 'bug'], ['kind' => 'task']]]],
				[
					'id' => 'route',
					'type' => 'openregister.route',
					'config' => ['rules' => [
						['output' => 'bugs', 'condition' => ['==' => [['var' => 'json.kind'], 'bug']]],
						['output' => 'stories', 'condition' => ['==' => [['var' => 'json.kind'], 'story']]],
					]],
					'exits' => [['id' => 'bugs'], ['id' => 'stories'], ['id' => 'rest']],
				],
				['id' => 'on-bug', 'type' => 'passthrough'],
				['id' => 'on-story', 'type' => 'passthrough'],
				['id' => 'on-rest', 'type' => 'passthrough'],
			],
			'edges' => [
				['id' => 't-r', 'from' => 'trigger', 'to' => 'route'],
				['id' => 'r-b', 'from' => 'route', 'fromExit' => 'bugs', 'to' => 'on-bug'],
				['id' => 'r-s', 'from' => 'route', 'fromExit' => 'stories', 'to' => 'on-story'],
				['id' => 'r-r', 'from' => 'route', 'fromExit' => 'rest', 'to' => 'on-rest'],
			],
		];

		$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame([2], $dispatcher->calls['on-bug']);
		$this->assertSame([1], $dispatcher->calls['on-story']);
		$this->assertArrayNotHasKey('on-rest', $dispatcher->calls, 'an exit no item is tagged for is not taken');
		$this->assertSame([], $this->storedMarking());
	}//end testARouteTakesEveryExitItsItemsAreTaggedFor()

	/**
	 * A merge after a route that took one branch does not wait for the other.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-a-merge-does-not-wait-for-a-branch-a-route-did-not-take
	 *
	 * @return void
	 */
	public function testAMergeDoesNotWaitForABranchARouteDidNotTake(): void {
		$dispatcher = $this->dispatcher();
		$flow = [
			'id' => 'route-merge',
			'nodes' => [
				['id' => 'trigger', 'type' => 'emit', 'config' => ['records' => [['kind' => 'bug'], ['kind' => 'bug']]]],
				[
					'id' => 'route',
					'type' => 'openregister.route',
					'config' => ['rules' => [['output' => 'bugs', 'condition' => ['==' => [['var' => 'json.kind'], 'bug']]]], 'default' => 'rest'],
					'exits' => [['id' => 'bugs'], ['id' => 'rest']],
				],
				['id' => 'on-bug', 'type' => 'passthrough'],
				['id' => 'on-rest', 'type' => 'passthrough'],
				['id' => 'count', 'type' => 'openregister.aggregate', 'config' => ['groupBy' => [], 'reducers' => ['n' => ['op' => 'count']]]],
			],
			'edges' => [
				['id' => 't-r', 'from' => 'trigger', 'to' => 'route'],
				['id' => 'r-b', 'from' => 'route', 'fromExit' => 'bugs', 'to' => 'on-bug'],
				['id' => 'r-r', 'from' => 'route', 'fromExit' => 'rest', 'to' => 'on-rest'],
				['id' => 'b-c', 'from' => 'on-bug', 'to' => 'count'],
				['id' => 'r-c', 'from' => 'on-rest', 'to' => 'count'],
			],
		];

		$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame([2], $dispatcher->calls['count']);
		$this->assertSame([], $this->storedMarking());
	}//end testAMergeDoesNotWaitForABranchARouteDidNotTake()

	/**
	 * A merge records each item's branch, so an anti-join needs no side field.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-an-anti-join-after-a-merge-needs-no-side-field
	 *
	 * @return void
	 */
	public function testAnAntiJoinReadsTheBranchTheMergeRecorded(): void {
		$dispatcher = $this->dispatcher();
		$flow = $this->forkFlow(
			meet: ['id' => 'together', 'type' => 'openregister.merge', 'config' => []],
			tail: [
				['id' => 'gone', 'type' => 'openregister.anti-join', 'config' => ['leftKey' => 'k', 'rightValue' => 'long-2', 'emit' => 'unmatched']],
				['id' => 'after', 'type' => 'passthrough'],
			]
		);

		$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $status);
		$this->assertSame([5], $dispatcher->calls['together']);
		$this->assertSame([1], $dispatcher->calls['after'], 'one left item has no match on the long branch');
		$this->assertSame('c', $dispatcher->received['after'][0]['k']);
	}//end testAnAntiJoinReadsTheBranchTheMergeRecorded()

	/**
	 * An edge `branch` label names the branch, and `branchField` writes it.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-an-edge-label-names-the-branch
	 *
	 * @return void
	 */
	public function testAnEdgeLabelNamesTheBranchAndBranchFieldRecordsIt(): void {
		$dispatcher = $this->dispatcher();
		$flow = $this->forkFlow(
			meet: ['id' => 'together', 'type' => 'openregister.join', 'config' => ['branchField' => 'origin']],
			tail: [['id' => 'after', 'type' => 'passthrough']]
		);
		$flow['edges'][3]['branch'] = 'source';
		$flow['edges'][4]['branch'] = 'register';

		$this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

		$origins = array_count_values(array_column($dispatcher->received['after'], 'origin'));
		$this->assertSame(['source' => 3, 'register' => 2], $origins);
	}//end testAnEdgeLabelNamesTheBranchAndBranchFieldRecordsIt()
	/**
	 * Every fanned-out item reaches a per-item step after a merge exactly once,
	 * under either merge rule, so a sub-flow behind it starts one child per item.
	 *
	 * @return void
	 */
	public function testAFanOutBehindAMergeReachesTheNextStepOncePerItem(): void {
		foreach ([FlowMergeNodes::MERGE_EACH, FlowMergeNodes::MERGE_ALL] as $rule) {
			$dispatcher = $this->dispatcher();
			$flow = $this->forkFlow(
				meet: ['id' => 'together', 'type' => 'passthrough', 'merge' => $rule],
				tail: [['id' => 'child', 'type' => 'passthrough']]
			);

			$status = $this->runStored(flow: $flow, dispatcher: $dispatcher, items: [['n' => 1]]);

			$keys = array_map(static fn (array $json): string => $json['side'] . '-' . $json['k'], $dispatcher->received['child']);
			$this->assertSame(FlowRun::STATUS_COMPLETED, $status, $rule);
			sort($keys);
			$this->assertSame(['long-a', 'long-b', 'short-a', 'short-b', 'short-c'], $keys, $rule . ': every item once, none twice');
			$this->assertSame([], $this->storedMarking(), $rule . ': no token is left behind');
		}
	}//end testAFanOutBehindAMergeReachesTheNextStepOncePerItem()
}//end class

<?php

/**
 * A join step rejoins conditional branches: it waits for every branch that is
 * still running, does not wait for a branch the route did not take, and the
 * step after it runs once with everything that came through.
 *
 * Drives the real FlowEngine, FlowDefinitionBuilder and Symfony marking store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowInclusiveJoin;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/** Subject carrying the marking. */
class InclusiveJoinSubject {
	public array $marking = [];
}

/**
 * Records every firing per node id; `stamp:<v>` steps set `via=<v>`, the join
 * passes its items on, everything else passes through.
 */
class FiringRecorder implements FlowStepDispatcher {
	/** @var array<string, array<int, array<int, array>>> Node id => the item list of each firing. */
	public array $firings = [];

	public function dispatch(array $step, array $items, array $context): array {
		$this->firings[(string)$step['id']][] = $items;
		$type = (string)($step['type'] ?? '');
		if (str_starts_with($type, 'stamp:') === false) {
			return $items;
		}

		$out = [];
		foreach ($items as $i => $item) {
			$json = (array)($item['json'] ?? []);
			$json['via'] = substr($type, 6);
			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: [], fromItemIndex: $i));
		}

		return $out;
	}
}

class FlowInclusiveJoinTest extends TestCase {

	/**
	 * A split into a short and a long branch that meet at `meet`, then `tail`.
	 *
	 * `meet` and `tail` are declared before the long branch, so the walk, which
	 * fires the first enabled step in declaration order, reaches them while the
	 * long branch is still running.
	 *
	 * @param string $meetType The type of the meeting node.
	 * @param array  $meetKeys Further keys of the meeting node.
	 *
	 * @return array The flow.
	 */
	private static function splitFlow(string $meetType, array $meetKeys = []): array {
		return [
			'id' => 'split',
			'nodes' => [
				['id' => 'trigger', 'type' => 'passthrough'],
				['id' => 'short', 'type' => 'stamp:short'],
				['id' => 'meet', 'type' => $meetType] + $meetKeys,
				['id' => 'tail', 'type' => 'sink'],
				['id' => 'long1', 'type' => 'pass'],
				['id' => 'long2', 'type' => 'pass'],
				['id' => 'long3', 'type' => 'stamp:long'],
			],
			'edges' => [
				['id' => 't-s', 'from' => 'trigger', 'to' => 'short'],
				['id' => 't-l', 'from' => 'trigger', 'to' => 'long1'],
				['id' => 'l1', 'from' => 'long1', 'to' => 'long2'],
				['id' => 'l2', 'from' => 'long2', 'to' => 'long3'],
				['id' => 's-m', 'from' => 'short', 'to' => 'meet'],
				['id' => 'l-m', 'from' => 'long3', 'to' => 'meet'],
				['id' => 'm-t', 'from' => 'meet', 'to' => 'tail'],
			],
		];
	}

	/**
	 * A route with a condition: `n > 10` goes high, everything else low; both meet at `meet`.
	 *
	 * @return array The flow.
	 */
	private static function routedFlow(): array {
		return [
			'id' => 'routed',
			'nodes' => [
				['id' => 'trigger', 'type' => 'passthrough'],
				[
					'id' => 'route',
					'type' => 'switch',
					'exits' => [
						['id' => 'high', 'condition' => ['>' => [['var' => 'json.n'], 10]]],
						['id' => 'low'],
					],
				],
				['id' => 'hi', 'type' => 'stamp:high'],
				['id' => 'lo1', 'type' => 'pass'],
				['id' => 'lo2', 'type' => 'stamp:low'],
				['id' => 'meet', 'type' => FlowInclusiveJoin::NODE_TYPE],
				['id' => 'tail', 'type' => 'sink'],
			],
			'edges' => [
				['id' => 't-r', 'from' => 'trigger', 'to' => 'route'],
				['id' => 'r-h', 'from' => 'route', 'fromExit' => 'high', 'to' => 'hi'],
				['id' => 'r-l', 'from' => 'route', 'fromExit' => 'low', 'to' => 'lo1'],
				['id' => 'l-l', 'from' => 'lo1', 'to' => 'lo2'],
				['id' => 'h-m', 'from' => 'hi', 'to' => 'meet'],
				['id' => 'l-m', 'from' => 'lo2', 'to' => 'meet'],
				['id' => 'm-t', 'from' => 'meet', 'to' => 'tail'],
			],
		];
	}

	/**
	 * Run a flow from one item and return what was recorded.
	 *
	 * @param array $flow The flow.
	 * @param array $json The seed record.
	 *
	 * @return array{0: FiringRecorder, 1: array} The recorder and the run result.
	 */
	private function runFlow(array $flow, array $json): array {
		$recorder = new FiringRecorder();
		$engine   = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));
		$result   = $engine->run(
			start: new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: new InclusiveJoinSubject(), dispatcher: $recorder),
			origin: new FlowRunOrigin(items: [FlowItems::item(json: $json)])
		);

		return [$recorder, $result];
	}

	/**
	 * The `via` stamps of the items of every firing of a node that carried items.
	 *
	 * @param FiringRecorder $recorder The recorder.
	 * @param string         $node     The node id.
	 *
	 * @return array<int, array<int, string>> One list of stamps per firing with items.
	 */
	private static function stampsPerFiring(FiringRecorder $recorder, string $node): array {
		$out = [];
		foreach (($recorder->firings[$node] ?? []) as $items) {
			if ($items === []) {
				continue;
			}

			$stamps = array_map(static fn (array $item): string => (string)($item['json']['via'] ?? ''), $items);
			sort($stamps);
			$out[] = $stamps;
		}

		return $out;
	}

	public function testAPerArrivalMergeRunsTheTailOncePerBranch(): void {
		[$recorder] = $this->runFlow(self::splitFlow('pass', ['merge' => 'each']), ['n' => 1]);

		$this->assertSame([['short'], ['long']], self::stampsPerFiring($recorder, 'tail'), 'the control: merge "each" hands the tail each branch apart');
	}

	/**
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function testAnOrdinaryMergeWaitsLikeAJoinAndRunsTheTailOnce(): void {
		[$recorder, $result] = $this->runFlow(self::splitFlow('pass'), ['n' => 1]);

		$this->assertSame('completed', $result['status']);
		$this->assertSame([['long', 'short']], self::stampsPerFiring($recorder, 'meet'), 'the merge fires once with both branches');
		$this->assertSame([['long', 'short']], self::stampsPerFiring($recorder, 'tail'));
	}

	public function testAJoinWaitsForTheLongerBranchAndRunsTheTailOnce(): void {
		[$recorder, $result] = $this->runFlow(self::splitFlow(FlowInclusiveJoin::NODE_TYPE), ['n' => 1]);

		$this->assertSame('completed', $result['status']);
		$this->assertSame([['long', 'short']], self::stampsPerFiring($recorder, 'tail'));
		$this->assertSame([['long', 'short']], self::stampsPerFiring($recorder, 'meet'), 'the join fires once with both branches');
	}

	public function testAJoinDoesNotWaitForABranchTheRouteDidNotTake(): void {
		[$recorder, $result] = $this->runFlow(self::routedFlow(), ['n' => 50]);

		$this->assertSame('completed', $result['status']);
		$this->assertArrayNotHasKey('lo1', $recorder->firings, 'the low branch never ran');
		$this->assertSame([['high']], self::stampsPerFiring($recorder, 'tail'));
	}

	public function testAJoinPassesTheOtherBranchWhenTheRouteTakesIt(): void {
		[$recorder, $result] = $this->runFlow(self::routedFlow(), ['n' => 2]);

		$this->assertSame('completed', $result['status']);
		$this->assertArrayNotHasKey('hi', $recorder->firings);
		$this->assertSame([['low']], self::stampsPerFiring($recorder, 'tail'));
	}

	public function testAFlowWithoutAJoinStepIsUntouched(): void {
		$enabled = [new \Symfony\Component\Workflow\Transition('a', ['a'], ['b'])];
		$flow    = ['nodes' => [['id' => 'a', 'type' => 'pass']]];
		$subject = new InclusiveJoinSubject();
		$workflow = new \Symfony\Component\Workflow\Workflow(
			new \Symfony\Component\Workflow\Definition(['a', 'b'], $enabled, ['a']),
			new MethodMarkingStore(false, 'marking')
		);

		$this->assertSame($enabled, (new FlowInclusiveJoin())->ready(enabled: $enabled, flow: $flow, workflow: $workflow, subject: $subject));
	}

	public function testAJoinDoesNotWaitOnTokensItsOwnLoopPutDownstream(): void {
		$transitions = [
			new \Symfony\Component\Workflow\Transition('j', ['j'], ['after']),
			new \Symfony\Component\Workflow\Transition('after', ['after'], ['back']),
			new \Symfony\Component\Workflow\Transition('back', ['back'], ['j']),
		];
		$flow     = ['nodes' => [['id' => 'j', 'type' => FlowInclusiveJoin::NODE_TYPE], ['id' => 'after', 'type' => 'pass'], ['id' => 'back', 'type' => 'pass']]];
		$subject  = new InclusiveJoinSubject();
		$subject->marking = ['j' => 1, 'back' => 1];
		$workflow = new \Symfony\Component\Workflow\Workflow(
			new \Symfony\Component\Workflow\Definition(['j', 'after', 'back'], $transitions, ['j']),
			new MethodMarkingStore(false, 'marking')
		);

		$ready = (new FlowInclusiveJoin())->ready(enabled: [$transitions[0]], flow: $flow, workflow: $workflow, subject: $subject);

		$this->assertSame([$transitions[0]], $ready);
	}

	public function testAJoinWaitsWhileATokenUpstreamCanStillReachIt(): void {
		$transitions = [
			new \Symfony\Component\Workflow\Transition('up', ['up'], ['j']),
			new \Symfony\Component\Workflow\Transition('j', ['j'], ['end']),
		];
		$flow     = ['nodes' => [['id' => 'up', 'type' => 'pass'], ['id' => 'j', 'type' => FlowInclusiveJoin::NODE_TYPE]]];
		$subject  = new InclusiveJoinSubject();
		$subject->marking = ['up' => 1, 'j' => 1];
		$workflow = new \Symfony\Component\Workflow\Workflow(
			new \Symfony\Component\Workflow\Definition(['up', 'j', 'end'], $transitions, ['up']),
			new MethodMarkingStore(false, 'marking')
		);

		$ready = (new FlowInclusiveJoin())->ready(enabled: $transitions, flow: $flow, workflow: $workflow, subject: $subject);

		$this->assertSame([$transitions[0]], $ready, 'the upstream step may fire; the join waits');
	}

	public function testAStreamPassDoesNotCountAWaitingJoinAsWorkLeft(): void {
		$transitions = [
			new \Symfony\Component\Workflow\Transition('up', ['up'], ['j']),
			new \Symfony\Component\Workflow\Transition('j', ['j'], ['end']),
		];
		$flow     = ['nodes' => [['id' => 'up', 'type' => 'openregister.user-task'], ['id' => 'j', 'type' => FlowInclusiveJoin::NODE_TYPE]]];
		$subject  = new InclusiveJoinSubject();
		$subject->marking = ['up' => 1, 'j' => 1];
		$store    = new MethodMarkingStore(false, 'marking');
		$workflow = new \Symfony\Component\Workflow\Workflow(new \Symfony\Component\Workflow\Definition(['up', 'j', 'end'], $transitions, ['up']), $store);

		$streams = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowStreamWalk::class);
		$streams->expects($this->once())->method('workRemains')
			->with($this->callback(static fn (array $offered): bool => array_map(static fn ($t): string => $t->getName(), $offered) === ['up']))
			->willReturn(false);
		$streams->method('finalize')->willReturn('suspended');
		$streams->method('run')->willReturn(new \OCA\OpenRegister\Db\FlowRun());

		$start = (new FlowRunStart(flow: $flow, store: $store, subject: $subject, dispatcher: new FiringRecorder()))->withStreams($streams);
		$start->streamPass(workflow: $workflow, streams: $streams)->finish();
	}
}

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowHopRouting;
use OCA\OpenRegister\Service\Flow\FlowItemPlacement;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamHop;
use OCA\OpenRegister\Service\Flow\FlowStreamPass;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowTaskMootness;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use OCA\OpenRegister\Service\Flow\PlacesPruning;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * FlowHopRouting::plan and ::advance called directly over a real router and placement:
 * a hop's step is the flow node named like its transition and its items are those waiting
 * on the transition's input places; an advance fires the transition, moves the items to the
 * exits taken, and withdraws and reports the exits not taken.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowHopRoutingDirectTest extends TestCase {

	private Workflow&MockObject $workflow;

	protected function setUp(): void {
		parent::setUp();
		$this->workflow = $this->createMock(Workflow::class);
	}//end setUp()

	private function pass(array $flow): FlowStreamPass {
		$start = new FlowRunStart($flow, $this->createMock(MarkingStoreInterface::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
		return $start->streamPass($this->workflow, $this->createMock(FlowStreamWalk::class));
	}//end pass()

	private function routing(?FlowTaskMootness $mootness = null): FlowHopRouting {
		return new FlowHopRouting(new FlowEngineServices(router: new FlowTokenRouter(), placement: new FlowItemPlacement(), mootness: $mootness));
	}//end routing()

	public function testPlanFindsTheStepAndTheItemsWaitingOnItsInputs(): void {
		$pass = $this->pass(['nodes' => ['not a node', ['id' => 'other'], ['id' => ' check ', 'type' => 'set']]]);
		$pass->placeItems = ['a' => [['json' => ['n' => 1]]], 'b' => [['json' => ['n' => 2]]], 'c' => [['json' => ['n' => 3]]]];
		$transition = new Transition('check', ['a', 'b'], ['d']);

		$plan = $this->routing()->plan($transition, $pass);

		$this->assertSame($transition, $plan->transition);
		$this->assertSame(['id' => ' check ', 'type' => 'set'], $plan->step);
		$this->assertSame([['json' => ['n' => 1]], ['json' => ['n' => 2]]], $plan->itemsIn);
		$this->assertSame([], $this->routing()->plan(new Transition('unknown', 'c', 'd'), $pass)->step);
	}//end testPlanFindsTheStepAndTheItemsWaitingOnItsInputs()

	public function testAnAdvanceWithOneExitFiresAndMovesTheItems(): void {
		$pass = $this->pass(['nodes' => [['id' => 'check']]]);
		$item = ['json' => ['n' => 1]];
		$pass->items = [$item];
		$pass->placeItems = ['a' => [$item]];
		$this->workflow->expects($this->once())->method('apply')->with($pass->subject, 'check');
		$this->workflow->expects($this->never())->method('getMarkingStore');
		$mootness = $this->createMock(FlowTaskMootness::class);
		$mootness->expects($this->never())->method('placesPruned');

		$hop = new FlowStreamHop($pass, new FlowHopPlan(new Transition('check', 'a', 'b'), ['id' => 'check'], [$item]), 's-1', ['a' => 1]);
		$advance = $this->routing($mootness)->advance($hop);

		$this->assertSame(['b'], $advance->taken);
		$this->assertSame([$item], $advance->items);
		$this->assertArrayNotHasKey('a', $advance->placeItems);
		$this->assertCount(1, $advance->placeItems['b']);
	}//end testAnAdvanceWithOneExitFiresAndMovesTheItems()

	public function testAnExitNotTakenIsWithdrawnAndReported(): void {
		$flow = [
			'nodes' => [['id' => 'check', 'exits' => [['id' => 'yes']]]],
			'edges' => [['from' => 'check', 'to' => 'b', 'fromExit' => 'yes'], ['from' => 'check', 'to' => 'c', 'fromExit' => 'no']],
		];
		$pass = $this->pass($flow);
		$pass->items = [['json' => []]];
		$marking = new Marking(['b' => 1, 'c' => 1]);
		$this->workflow->method('getMarking')->willReturn($marking);
		$store = $this->createMock(MarkingStoreInterface::class);
		$store->expects($this->once())->method('setMarking')->with($pass->subject, $marking);
		$this->workflow->method('getMarkingStore')->willReturn($store);
		$mootness = $this->createMock(FlowTaskMootness::class);
		$mootness->expects($this->once())->method('placesPruned')->with(
			$pass->context,
			$this->callback(static fn (PlacesPruning $p): bool => $p->places === ['c'] && $p->byTransition === 'check')
		)->willReturn(0);

		$hop = new FlowStreamHop($pass, new FlowHopPlan(new Transition('check', 'a', ['b', 'c']), $flow['nodes'][0], []), 's-1', ['a' => 1]);
		$advance = $this->routing($mootness)->advance($hop);

		$this->assertSame(['b'], $advance->taken);
		$this->assertTrue($marking->has('b'));
		$this->assertFalse($marking->has('c'));
	}//end testAnExitNotTakenIsWithdrawnAndReported()
}//end class

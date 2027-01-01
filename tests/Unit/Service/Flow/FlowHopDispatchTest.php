<?php

/**
 * Unit tests for FlowHopDispatch: the frame, the dispatch and the items of one hop.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunFrame;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Workflow;

/**
 * One hop of a one-step flow, framed and dispatched by FlowHopDispatch on its own.
 *
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHopDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkParts::class)]
class FlowHopDispatchTest extends TestCase {

	/**
	 * The first hop of a one-step flow, with the parts that would walk it.
	 *
	 * @return array{0: FlowWalkParts, 1: FlowWalkHop}
	 */
	private function firstHop(FlowEngineServices $services, FlowStepDispatcher $dispatcher): array {
		$flow  = [
			'id'    => 'one',
			'nodes' => [['id' => 'only', 'type' => 'test.step']],
			'edges' => [],
		];
		$parts = new FlowWalkParts(services: $services, logger: new NullLogger());

		$subject = new class {
			public $marking = [];
		};
		$start   = (new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: $subject, dispatcher: $dispatcher))->startingAt(node: null);
		$start->items = FlowItems::fromSubject(subject: $subject);

		$workflow = new Workflow(definition: (new FlowDefinitionBuilder())->build(flow: $flow), markingStore: $start->store, name: 'one');
		$start->placeItems = $services->placement->seedRun(start: $start, workflow: $workflow);
		$pass = $start->walkPass(workflow: $workflow);

		$enabled = $workflow->getEnabledTransitions(subject: $subject);
		$plan    = $parts->routing->plan(transition: $enabled[0], pass: $pass);

		return [$parts, new FlowWalkHop(pass: $pass, plan: $plan)];
	}//end firstHop()

	public function testTheStepIsDispatchedAndItsOutputBecomesTheItems(): void {
		$dispatcher = $this->createMock(FlowStepDispatcher::class);
		$dispatcher->expects($this->once())
			->method('dispatch')
			->with($this->callback(fn (array $step): bool => ($step['id'] ?? null) === 'only'))
			->willReturn([FlowItems::item(json: ['done' => true])]);

		[$parts, $hop] = $this->firstHop(new FlowEngineServices(), $dispatcher);
		$entry = $parts->steps->dispatchStep(hop: $hop);

		$this->assertSame('completed', $entry['status']);
		$this->assertSame(1, $entry['itemsOut']);
		$this->assertSame(['done' => true], $hop->pass->items[0]['json']);
	}//end testTheStepIsDispatchedAndItsOutputBecomesTheItems()

	public function testEnteringAHopPushesItsFrameAndLeavingPopsIt(): void {
		$context = $this->createMock(FlowRunContext::class);
		$context->expects($this->once())
			->method('push')
			->with($this->callback(fn (FlowRunFrame $frame): bool => $frame->nodeId === 'only'));
		$context->expects($this->once())->method('pop');

		[$parts, $hop] = $this->firstHop(new FlowEngineServices(runContext: $context), $this->createMock(FlowStepDispatcher::class));
		$parts->steps->enterHop(hop: $hop);
		$parts->steps->leaveHop();
	}//end testEnteringAHopPushesItsFrameAndLeavingPopsIt()
}//end class

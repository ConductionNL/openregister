<?php

/**
 * Unit tests for FlowStreamPassWalker, driven directly over a stubbed stream store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamPassWalker;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowWalkParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Workflow;

/**
 * The stream walk ends a run at the ceiling, and leaves the verdict to finalize() when no stream can advance.
 *
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamPassWalker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkParts::class)]
class FlowStreamPassWalkerTest extends TestCase {

	/**
	 * Set a run up as FlowEngine does, and hand it to the stream walk.
	 */
	private function walk(FlowStreamWalk $streams, FlowStepDispatcher $dispatcher): array {
		$flow = [
			'id'    => 'one',
			'nodes' => [['id' => 'only', 'type' => 'test.step']],
			'edges' => [],
		];
		$services = new FlowEngineServices();
		$walker   = new FlowStreamPassWalker(parts: new FlowWalkParts(services: $services, logger: new NullLogger()));

		$subject = new class {
			public $marking = [];
		};
		$start   = (new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: $subject, dispatcher: $dispatcher))->startingAt(node: null);
		$start->items = FlowItems::fromSubject(subject: $subject);

		$workflow = new Workflow(definition: (new FlowDefinitionBuilder())->build(flow: $flow), markingStore: $start->store, name: 'one');
		$start->placeItems = $services->placement->seedRun(start: $start, workflow: $workflow);

		return $walker->walkStreams(pass: $start->streamPass(workflow: $workflow, streams: $streams));
	}//end walk()

	private function neverDispatched(): FlowStepDispatcher&MockObject {
		$dispatcher = $this->createMock(FlowStepDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatch');
		return $dispatcher;
	}//end neverDispatched()

	public function testAtTheCeilingTheRunFailsWithoutDispatchingAnything(): void {
		$streams = $this->createMock(FlowStreamWalk::class);
		$streams->method('budgetSpent')->willReturn(false);
		$streams->method('nextStream')->willReturn('stream-1');
		$streams->method('firings')->willReturn(FlowEngine::MAX_TRANSITIONS);
		$streams->expects($this->once())->method('finalize')->with(false, FlowEngine::STATUS_FAILED)->willReturn(FlowEngine::STATUS_FAILED);

		$result = $this->walk($streams, $this->neverDispatched());

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertArrayHasKey('error', $result);
	}//end testAtTheCeilingTheRunFailsWithoutDispatchingAnything()

	public function testWithNoStreamToAdvanceFinalizeDecidesTheStatus(): void {
		$streams = $this->createMock(FlowStreamWalk::class);
		$streams->method('budgetSpent')->willReturn(false);
		$streams->method('nextStream')->willReturn(null);
		$streams->method('workRemains')->willReturn(true);
		$streams->expects($this->once())->method('finalize')->with(true)->willReturn(FlowEngine::STATUS_QUEUED);

		$result = $this->walk($streams, $this->neverDispatched());

		$this->assertSame(FlowEngine::STATUS_QUEUED, $result['status']);
	}//end testWithNoStreamToAdvanceFinalizeDecidesTheStatus()
}//end class

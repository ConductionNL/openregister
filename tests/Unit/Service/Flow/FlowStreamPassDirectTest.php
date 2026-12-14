<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowFiringResult;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamHop;
use OCA\OpenRegister\Service\Flow\FlowStreamPass;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * The stream pass's public methods no test naming their class called:
 * FlowRunStart::streamPass, FlowStreamPass::candidatesFor and ::finish, FlowStreamHop::settle.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowStreamPassDirectTest extends TestCase {

	private FlowStreamWalk&MockObject $streams;

	private Workflow&MockObject $workflow;

	protected function setUp(): void {
		parent::setUp();
		$this->streams  = $this->createMock(FlowStreamWalk::class);
		$this->workflow = $this->createMock(Workflow::class);
	}//end setUp()

	private function start(): FlowRunStart {
		return new FlowRunStart(['id' => 'f-1'], $this->createMock(MarkingStoreInterface::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
	}//end start()

	public function testStreamPassCarriesTheStartsItemsAndStreams(): void {
		$start = $this->start();
		$start->items = [['json' => ['a' => 1]]];
		$start->placeItems = ['p' => [['json' => ['a' => 1]]]];

		$pass = $start->streamPass($this->workflow, $this->streams);

		$this->assertSame($start->items, $pass->items);
		$this->assertSame($start->placeItems, $pass->placeItems);
		$this->assertSame($this->streams, $pass->streams);
		$this->assertSame($this->workflow, $pass->workflow);
	}//end testStreamPassCarriesTheStartsItemsAndStreams()

	public function testCandidatesAreTheEnabledTransitionsLeavingTheStreamsPlace(): void {
		$fromA = new Transition('fromA', 'a', 'b');
		$fromB = new Transition('fromB', 'b', 'c');
		$join  = new Transition('join', ['c', 'a'], 'd');
		$this->workflow->method('getEnabledTransitions')->willReturn([$fromA, $fromB, $join]);
		$this->streams->method('placeOf')->willReturnMap([['s-1', 'a'], ['s-2', null]]);

		$pass = $this->start()->streamPass($this->workflow, $this->streams);

		$this->assertSame([$fromA, $join], $pass->candidatesFor('s-1'));
		$this->assertSame([], $pass->candidatesFor('s-2'));
	}//end testCandidatesAreTheEnabledTransitionsLeavingTheStreamsPlace()

	public function testFinishReportsTheFinalStatus(): void {
		$enabled = [new Transition('t', 'a', 'b')];
		$this->workflow->method('getEnabledTransitions')->willReturn($enabled);
		$this->streams->expects($this->once())->method('workRemains')->with($enabled)->willReturn(false);
		$this->streams->expects($this->once())->method('finalize')->with(false)->willReturn(FlowEngine::STATUS_COMPLETED);

		$pass = $this->start()->streamPass($this->workflow, $this->streams);
		$pass->log = [['status' => 'completed']];
		$result = $pass->finish();

		$this->assertSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame([['status' => 'completed']], $result['log']);
		$this->assertArrayNotHasKey('resumeAt', $result);
	}//end testFinishReportsTheFinalStatus()

	public function testASuspendedFinishSaysWhenItResumes(): void {
		$resumeAt = new DateTime('2026-12-07T09:00:00+00:00');
		$run = new FlowRun();
		$run->setResumeAt($resumeAt);
		$this->workflow->method('getEnabledTransitions')->willReturn([]);
		$this->streams->method('workRemains')->willReturn(true);
		$this->streams->method('finalize')->with(true)->willReturn(FlowEngine::STATUS_SUSPENDED);
		$this->streams->method('run')->willReturn($run);

		$result = $this->start()->streamPass($this->workflow, $this->streams)->finish();

		$this->assertSame(FlowEngine::STATUS_SUSPENDED, $result['status']);
		$this->assertSame($resumeAt, $result['resumeAt']);
	}//end testASuspendedFinishSaysWhenItResumes()

	public function testSettleTakesTheFiringsItemsPerPlace(): void {
		$pass = $this->start()->streamPass($this->workflow, $this->streams);
		$pass->placeItems = ['a' => [['json' => ['old' => true]]]];
		$hop = new FlowStreamHop($pass, new FlowHopPlan(new Transition('t', 'a', 'b'), ['type' => 'set'], []), 's-1', ['a' => 1]);

		$hop->settle(new FlowFiringResult(['b' => 1], ['b' => [['json' => ['new' => true]]]], [], 1));

		$this->assertSame(['b' => [['json' => ['new' => true]]]], $pass->placeItems);
	}//end testSettleTakesTheFiringsItemsPerPlace()
}//end class

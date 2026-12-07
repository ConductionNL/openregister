<?php

/**
 * Unit tests for a started flow run: pending or finished, and the body each answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowStart;
use PHPUnit\Framework\TestCase;

class ObjectActionFlowStartTest extends TestCase {

	/**
	 * A start of a run in a state.
	 *
	 * @param string $status The run status.
	 * @param bool   $sync   Whether it was advanced.
	 *
	 * @return ObjectActionFlowStart The start.
	 */
	private function start(string $status, bool $sync): ObjectActionFlowStart {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);

		return new ObjectActionFlowStart($run, 'flow-1', $sync);
	}//end start()

	public function testAnAsyncRunIsQueuedAndASuspendedSyncRunIsSuspended(): void {
		$async     = $this->start(FlowRun::STATUS_COMPLETED, false);
		$suspended = $this->start(FlowRun::STATUS_SUSPENDED, true);
		$done      = $this->start(FlowRun::STATUS_COMPLETED, true);

		$this->assertTrue($async->isPending());
		$this->assertSame(FlowRun::STATUS_QUEUED, $async->pendingStatus());
		$this->assertTrue($suspended->isPending());
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $suspended->pendingStatus());
		$this->assertFalse($done->isPending());
		$this->assertTrue($done->isCompleted());
	}//end testAnAsyncRunIsQueuedAndASuspendedSyncRunIsSuspended()

	public function testTheBodiesNameTheRunAndItsLink(): void {
		$definition = ObjectActionDefinition::fromDeclaration('publish', ['steps' => []]);
		$links      = ['run' => '/api/flow-runs/run-1'];

		$this->assertSame(
			['run' => 'run-1', 'status' => 'queued', 'action' => 'publish', 'kind' => 'steps', 'links' => $links],
			$this->start(FlowRun::STATUS_QUEUED, false)->pendingBody($definition)
		);
		$this->assertSame(
			['error' => 'The run ended failed.', 'run' => 'run-1', 'outcome' => 'failed', 'action' => 'publish', 'links' => $links],
			$this->start(FlowRun::STATUS_FAILED, true)->endedBody('publish')
		);
		$this->assertSame(
			['run' => 'run-1', 'outcome' => 'completed', 'action' => 'publish', 'kind' => 'steps', 'next' => 'stay', 'links' => $links],
			$this->start(FlowRun::STATUS_COMPLETED, true)->completedBody($definition, 'stay')
		);
	}//end testTheBodiesNameTheRunAndItsLink()

	/**
	 * A run that ended on a step refusing with details answers them; the last such step wins.
	 *
	 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
	 *
	 * @return void
	 */
	public function testTheEndedBodyCarriesTheRefusalsDetails(): void {
		$details = ['blockers' => [['code' => 'rights-not-confirmed', 'id' => 'c-1', 'name' => 'Rekenen']]];
		$run     = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError('This course cannot be shared yet.');
		$run->setLog([
			['transition' => 'check', 'status' => 'failed', 'error' => 'earlier', 'details' => ['blockers' => []]],
			['transition' => 'start', 'status' => 'completed', 'details' => 'not a failure'],
			['transition' => 'publish', 'status' => 'failed', 'error' => 'This course cannot be shared yet.', 'details' => $details],
		]);

		$body = (new ObjectActionFlowStart($run, 'flow-1', true))->endedBody('publish');

		$this->assertSame('This course cannot be shared yet.', $body['error']);
		$this->assertSame($details, $body['details']);
		$this->assertSame('/api/flow-runs/run-1', $body['links']['run']);
	}//end testTheEndedBodyCarriesTheRefusalsDetails()

	public function testACleanStopAtTheEndNodeIsACompletedRun(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus(FlowRun::STATUS_STOPPED);
		$run->setLog([['transition' => 'end', 'type' => 'openregister.end', 'status' => 'stopped', 'checkId' => null]]);
		$start = new ObjectActionFlowStart($run, 'flow-1', true);

		$this->assertTrue($start->isCompleted(), 'lowered steps end at an End node, which stops the run cleanly');
		$this->assertSame('completed', $start->completedBody(ObjectActionDefinition::fromDeclaration('publish', ['steps' => []]), 'stay')['outcome']);
	}//end testACleanStopAtTheEndNodeIsACompletedRun()

	public function testAStopByACheckIsNoCompletedRun(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus(FlowRun::STATUS_STOPPED);
		$run->setLog([['transition' => 'guard', 'type' => 'openregister.end', 'status' => 'stopped', 'checkId' => 'check-1']]);

		$this->assertFalse((new ObjectActionFlowStart($run, 'flow-1', true))->isCompleted());
		$this->assertFalse($this->start(FlowRun::STATUS_FAILED, true)->isCompleted());
	}//end testAStopByACheckIsNoCompletedRun()

	public function testTheOutcomeCarriesTheRunUuid(): void {
		$outcome = $this->start(FlowRun::STATUS_COMPLETED, true)->outcome('completed', [['step' => 's', 'kind' => 'write']]);

		$this->assertSame(['run-1', [['step' => 's', 'kind' => 'write']], 'completed'], [$outcome->run, $outcome->changes, $outcome->outcome]);
	}//end testTheOutcomeCarriesTheRunUuid()
}//end class

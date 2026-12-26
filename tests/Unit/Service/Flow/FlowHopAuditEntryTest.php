<?php

/**
 * FlowHopAuditEntry: the audit entry one flow step writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\AuditFlowAttributionInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Service\Flow\FlowHopAuditEntry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowHopAuditEntry
 * @uses   \OCA\OpenRegister\Db\FlowRun
 * @uses   \OCA\OpenRegister\Db\FlowRunStep
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Core\AuditChange
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Core\AuditActor
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowHopAuditEntryTest extends TestCase {

	/**
	 * A run and a finished step.
	 *
	 * @return array{0: FlowRun, 1: FlowRunStep}
	 */
	private function runAndStep(): array {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-7');
		$run->setOrganisation('org-2');
		$run->setSubjectUuid('subject-3');
		$run->setTriggeredBy('alice');

		$step = new FlowRunStep();
		$step->setNodeId('node-a');
		$step->setSequence(4);
		$step->setNodeType('sendEmail');
		$step->setStatus('completed');
		$step->setDurationMs(12);
		$step->setOutput(['itemsIn' => 3, 'itemsOut' => 2]);

		return [$run, $step];
	}//end runAndStep()

	/**
	 * The entry is a hop, attributed to the run's user, naming the run, node and step, with the step's facts.
	 *
	 * @return void
	 */
	public function testTheEntryDescribesTheHop(): void {
		[$run, $step] = $this->runAndStep();

		$entry = (new FlowHopAuditEntry())->of(run: $run, step: $step);

		$this->assertSame(AuditFlowAttributionInterface::ACTION_HOP, $entry->change->action);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', $entry->uuid);
		$this->assertSame('alice', $entry->actor->user);
		$this->assertSame('alice', $entry->actor->userName);
		$this->assertSame('run-1', $entry->flowHop->run);
		$this->assertSame('node-a', $entry->flowHop->node);
		$this->assertSame(4, $entry->flowHop->step);
		$this->assertSame(
			[
				'flow' => 'flow-7',
				'organisation' => 'org-2',
				'subject' => 'subject-3',
				'nodeType' => 'sendEmail',
				'status' => 'completed',
				'durationMs' => 12,
				'failed' => false,
				'itemsIn' => 3,
				'itemsOut' => 2,
			],
			$entry->change->changed,
			'facts that are null (stream, check) are left out'
		);
	}//end testTheEntryDescribesTheHop()

	/**
	 * The run-as user wins over the trigger, and a failed step says so.
	 *
	 * @return void
	 */
	public function testRunAsWinsAndAFailedStepIsMarked(): void {
		[$run, $step] = $this->runAndStep();
		$run->setRunAs('service-account');
		$step->setError('boom');

		$entry = (new FlowHopAuditEntry())->of(run: $run, step: $step);

		$this->assertSame('service-account', $entry->actor->user);
		$this->assertTrue($entry->change->changed['failed']);
	}//end testRunAsWinsAndAFailedStepIsMarked()

	/**
	 * A run with no user is attributed to the system.
	 *
	 * @return void
	 */
	public function testARunWithoutAUserIsTheSystem(): void {
		[$run, $step] = $this->runAndStep();
		$run->setTriggeredBy(null);

		$entry = (new FlowHopAuditEntry())->of(run: $run, step: $step);

		$this->assertSame('system', $entry->actor->user);
		$this->assertSame('System', $entry->actor->userName);
	}//end testARunWithoutAUserIsTheSystem()
}//end class

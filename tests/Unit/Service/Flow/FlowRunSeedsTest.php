<?php

/**
 * Unit tests for FlowRunSeeds, the flow engine's seed port for runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCA\OpenRegister\Service\Flow\FlowTaskBridge;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowRunSeedsTest extends TestCase {

	/**
	 * @var FlowRunMapperInterface&MockObject
	 */
	private FlowRunMapperInterface $runs;

	/**
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface $flows;

	/**
	 * The port under test.
	 *
	 * @var FlowRunSeeds
	 */
	private FlowRunSeeds $seeds;

	/**
	 * Build the port over mocks, with one stored flow.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runs  = $this->createMock(FlowRunMapperInterface::class);
		$this->flows = $this->createMock(FlowMapperInterface::class);
		$flow        = new Flow();
		$flow->setUuid('flow-1');
		$flow->setTrigger('object.created');
		$flow->setOrganisation('org-1');
		$this->flows->method('findByUuid')->with('flow-1')->willReturn($flow);
		$this->seeds = new FlowRunSeeds(runs: $this->runs, flows: $this->flows);
	}//end setUp()

	/**
	 * A finished run takes the flow's trigger and organisation and its declared moments.
	 *
	 * @return void
	 */
	public function testSeedStoresAFinishedRun(): void {
		$stored = null;
		$this->runs->expects($this->once())->method('insert')->willReturnCallback(static function (FlowRun $run) use (&$stored): FlowRun {
			$stored = $run;
			return $run;
		});

		$uuid = $this->seeds->seed(run: ['flow' => 'flow-1', 'flowVersion' => '2', 'status' => 'completed', 'subject' => 'obj-1', 'created' => '2026-01-02T10:00:00+00:00']);

		$this->assertInstanceOf(FlowRun::class, $stored);
		$this->assertSame($uuid, $stored->getUuid());
		$this->assertSame('flow-1', $stored->getFlowId());
		$this->assertSame(2, $stored->getFlowVersion());
		$this->assertSame('object.created', $stored->getTrigger());
		$this->assertSame('org-1', $stored->getOrganisation());
		$this->assertSame('obj-1', $stored->getSubjectUuid());
		$this->assertSame($stored->getCreated()?->format('c'), $stored->getUpdated()?->format('c'));
		$this->assertNull($stored->getMarking());
	}//end testSeedStoresAFinishedRun()

	/**
	 * A suspended run is parked on its step, with an empty slot.
	 *
	 * @return void
	 */
	public function testSeedParksASuspendedRun(): void {
		$stored = null;
		$this->runs->method('insert')->willReturnCallback(static function (FlowRun $run) use (&$stored): FlowRun {
			$stored = $run;
			return $run;
		});

		$this->seeds->seed(run: ['flow' => 'flow-1', 'status' => FlowRun::STATUS_SUSPENDED, 'subject' => 'obj-1', 'node' => 'ask', 'triggeredBy' => 'alice', 'trigger' => 'manual']);

		$this->assertInstanceOf(FlowRun::class, $stored);
		$this->assertSame(['ask' => 1], $stored->getMarking());
		$this->assertSame('alice', $stored->getRunAs());
		$this->assertSame('manual', $stored->getTrigger());
		$this->assertSame(['ask' => []], $stored->getContext()[FlowResumeState::CONTEXT_KEY]);
		$this->assertNull($stored->getResumeAt());
	}//end testSeedParksASuspendedRun()

	/**
	 * Parked means: there, and suspended.
	 *
	 * @return void
	 */
	public function testIsParked(): void {
		$parked = new FlowRun();
		$parked->setStatus(FlowRun::STATUS_SUSPENDED);
		$done = new FlowRun();
		$done->setStatus('completed');
		$this->runs->method('findByUuid')->willReturnOnConsecutiveCalls($parked, $done, $this->throwException(new DoesNotExistException('gone')));

		$this->assertTrue($this->seeds->isParked(runUuid: 'a'));
		$this->assertFalse($this->seeds->isParked(runUuid: 'b'));
		$this->assertFalse($this->seeds->isParked(runUuid: 'c'));
	}//end testIsParked()

	/**
	 * A task goes into the slot of the run that waits on it; without a run nothing is read.
	 *
	 * @return void
	 */
	public function testHoldTaskFillsTheSlot(): void {
		$run = new FlowRun();
		$run->setContext([FlowResumeState::CONTEXT_KEY => ['ask' => ['extra' => 1]]]);
		$this->runs->expects($this->once())->method('findByUuid')->with('run-1')->willReturn($run);
		$this->runs->expects($this->once())->method('update')->with($run)->willReturn($run);

		$this->seeds->holdTask(slot: ['run' => '', 'node' => 'ask', 'task' => 't']);
		$this->seeds->holdTask(slot: ['run' => 'run-1', 'node' => 'ask', 'task' => 'task-1']);

		$slot = $run->getContext()[FlowResumeState::CONTEXT_KEY]['ask'];
		$this->assertSame('task-1', $slot[FlowTaskBridge::SLOT_TASK_UUID]);
		$this->assertArrayHasKey(FlowTaskBridge::SLOT_ASKED_AT, $slot);
		$this->assertSame(1, $slot['extra']);
		$this->assertNotNull($run->getResumeAt());
	}//end testHoldTaskFillsTheSlot()
}//end class

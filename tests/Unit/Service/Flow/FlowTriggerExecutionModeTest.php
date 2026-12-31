<?php

/**
 * Tests for whether a triggered flow is queued or run inline.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowTriggerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowInlineRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTrigger::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerFilter::class)]
class FlowTriggerExecutionModeTest extends TestCase {

	/**
	 * Resolves flows wired to an event.
	 *
	 * @var FlowLocator
	 */
	private FlowLocator $resolvers;

	/**
	 * Queues and executes runs.
	 *
	 * @var FlowRunService
	 */
	private FlowRunService $runs;

	/**
	 * The service under test.
	 *
	 * @var FlowTriggerService
	 */
	private FlowTriggerService $service;

	/**
	 * Build the service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolvers = $this->createMock(FlowLocator::class);
		$this->runs = $this->createMock(FlowRunService::class);

		$this->service = new FlowTriggerService(
			new \OCA\OpenRegister\Service\Flow\FlowExecution($this->resolvers, $this->runs, $this->createMock(LoggerInterface::class))
		);

		$this->resolvers->method('flowsForEvent')->willReturn(['flow-1']);
		$this->runs->method('queueRun')->willReturn(new FlowRun());
		$this->resolvers->method('resolveObject')->willReturn(new stdClass());

	}//end setUp()

	/**
	 * A flow that declares nothing keeps today's behaviour: queued only.
	 *
	 * @return void
	 */
	public function testAFlowWithoutAModeIsOnlyQueued(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'edges' => []]);
		$this->runs->expects($this->never())->method('executePass');

		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testAFlowWithoutAModeIsOnlyQueued()

	/**
	 * An explicit async flow is queued.
	 *
	 * @return void
	 */
	public function testAnAsyncFlowIsOnlyQueued(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'async']);
		$this->runs->expects($this->never())->method('executePass');

		// The run is queued (and counted) when the trigger returns; nothing of it ran.
		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testAnAsyncFlowIsOnlyQueued()

	/**
	 * A mode that is neither value falls back to queueing rather than refusing.
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md#scenario-an-invalid-execution-mode-falls-back-to-async
	 *
	 * @return void
	 */
	public function testAnInvalidModeFallsBackToQueueing(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'immediately']);
		$this->runs->expects($this->never())->method('executePass');
		$this->runs->expects($this->once())->method('queueRun')->willReturn(new FlowRun());

		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testAnInvalidModeFallsBackToQueueing()

	/**
	 * A sync flow is executed within the triggering call.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md#scenario-a-sync-flow-completes-before-the-trigger-returns
	 */
	public function testASyncFlowIsExecutedInline(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$this->runs->expects($this->once())->method('executePass')->willReturn(new FlowRun());

		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testASyncFlowIsExecutedInline()

	/**
	 * A sync flow that suspends part-way returns to the caller after its one inline pass: the
	 * trigger neither waits for the suspension nor runs the flow again, and the queued,
	 * suspended run is left for the run worker to resume.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md#scenario-a-suspended-sync-flow-defers-to-the-worker
	 */
	public function testASuspendedSyncFlowReturnsAndLeavesTheRunForTheWorker(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$this->runs->expects($this->once())->method('executePass')->willReturnCallback(function (): FlowRun {
			$run = new FlowRun();
			$run->setStatus(FlowRun::STATUS_SUSPENDED);
			return $run;
		});

		$started = microtime(as_float: true);
		$fired   = $this->service->fire(event: 'object.created', subject: ['uuid' => 'u-1']);
		$elapsed = (microtime(as_float: true) - $started);

		$this->assertSame(expected: 1, actual: $fired);
		$this->assertLessThan(maximum: 1.0, actual: $elapsed, message: 'the trigger waited for the suspension');

	}//end testASuspendedSyncFlowReturnsAndLeavesTheRunForTheWorker()

	/**
	 * Inside a save's transaction the sync run waits for the commit, then runs.
	 *
	 * @return void
	 */
	public function testASyncFlowInsideASaveRunsAfterTheCommit(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$ran = 0;
		$this->runs->method('executePass')->willReturnCallback(function () use (&$ran): FlowRun {
			$ran++;
			return new FlowRun();
		});

		(new AfterCommitQueue())->open();
		try {
			$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));
			$this->assertSame(0, $ran, 'the sync run started inside the transaction');
		} finally {
			(new AfterCommitQueue())->commit();
		}

		$this->assertSame(1, $ran);

	}//end testASyncFlowInsideASaveRunsAfterTheCommit()

	/**
	 * A save that rolls back runs no sync flow.
	 *
	 * @return void
	 */
	public function testASyncFlowOfARolledBackSaveNeverRuns(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$this->runs->expects($this->never())->method('executePass');

		(new AfterCommitQueue())->open();
		$this->service->fire('object.created', ['uuid' => 'u-1']);
		(new AfterCommitQueue())->rollBack();

	}//end testASyncFlowOfARolledBackSaveNeverRuns()

	/**
	 * An inline failure after the commit is logged, not thrown into the save.
	 *
	 * @return void
	 */
	public function testAFailingSyncRunAfterTheCommitDoesNotThrow(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$this->runs->method('executePass')->willThrowException(new RuntimeException('boom'));

		(new AfterCommitQueue())->open();
		$this->service->fire('object.created', ['uuid' => 'u-1']);
		(new AfterCommitQueue())->commit();
		$this->addToAssertionCount(1);

	}//end testAFailingSyncRunAfterTheCommitDoesNotThrow()

	/**
	 * The mode is read case-insensitively, so "Sync" is not silently async.
	 *
	 * @return void
	 */
	public function testTheModeIsCaseInsensitive(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => ' SYNC ']);
		$this->runs->expects($this->once())->method('executePass')->willReturn(new FlowRun());

		$this->service->fire('object.created', ['uuid' => 'u-1']);

	}//end testTheModeIsCaseInsensitive()

	/**
	 * A throwing sync flow never unwinds the action that triggered it.
	 *
	 * This is the guarantee that makes inline execution safe to offer at all:
	 * the flow runs on a user's save, and a broken flow must not break the save.
	 *
	 * The count is ONE, not zero: by the time inline execution fails the run
	 * has been queued and the worker will drain it, so reporting zero would be
	 * the instrument lying about a run that exists. (It also used to abort the
	 * fan-out for every later flow on the event, which is the D6 poisoning.)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md#scenario-a-failing-sync-flow-does-not-unwind-the-caller
	 */
	public function testAThrowingSyncFlowDoesNotEscapeTheTrigger(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => 'sync']);
		$this->runs->method('executePass')->willThrowException(new RuntimeException('step blew up'));

		// Swallowed; the queued run is still counted, because it still runs.
		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testAThrowingSyncFlowDoesNotEscapeTheTrigger()

	/**
	 * A flow no resolver owns is left queued for the worker's defensive path.
	 *
	 * @return void
	 */
	public function testAnUnresolvableFlowIsLeftForTheWorker(): void {
		$this->resolvers->method('resolveFlow')->willReturn(null);
		$this->runs->expects($this->never())->method('executePass');

		$this->assertSame(1, $this->service->fire('object.created', ['uuid' => 'u-1']));

	}//end testAnUnresolvableFlowIsLeftForTheWorker()
}//end class

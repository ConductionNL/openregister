<?php

/**
 * The constants the Processes ports carry are the values the Processes classes use.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\BackgroundJob\FlowCalendarWorker;
use OCA\OpenRegister\BackgroundJob\FlowRunWorker;
use OCA\OpenRegister\BackgroundJob\FlowScheduleWorker;
use OCA\OpenRegister\BackgroundJob\FlowTimerWorker;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ExpressionEvaluationFailureInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\OperationsRuns;
use OCA\OpenRegister\Service\Party\PartyService;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
final class ProcessPortConstantsTest extends TestCase {

	/**
	 * A seeded run's statuses read through the port are the entity's own.
	 *
	 * @return void
	 */
	public function testFlowRunStatusesOnThePortAreTheEntitys(): void {
		$this->assertSame(FlowRun::STATUS_SUSPENDED, FlowRunSeedInterface::STATUS_SUSPENDED);
		$this->assertSame(FlowRun::TERMINAL, FlowRunSeedInterface::TERMINAL);
	}//end testFlowRunStatusesOnThePortAreTheEntitys()

	/**
	 * A definition without an execution mode defaults to the entity's async mode.
	 *
	 * @return void
	 */
	public function testDefaultExecutionModeOnThePortIsTheEntitys(): void {
		$this->assertSame(Flow::MODE_ASYNC, FlowDefinitionsInterface::MODE_ASYNC);
	}//end testDefaultExecutionModeOnThePortIsTheEntitys()

	/**
	 * The task's starting state is declared once, on the contract, and the entity inherits it.
	 *
	 * @return void
	 */
	public function testTaskStartingStateIsTheContractsAndTheEntitysFirstState(): void {
		$this->assertSame('available', TaskInterface::STATE_AVAILABLE);
		$this->assertSame(TaskInterface::STATE_AVAILABLE, Task::STATE_AVAILABLE);
		$this->assertSame(TaskInterface::STATE_AVAILABLE, Task::STATES[0]);
	}//end testTaskStartingStateIsTheContractsAndTheEntitysFirstState()

	/**
	 * The console observes, through the port, exactly the job the bulk job service enqueues.
	 *
	 * @return void
	 */
	public function testObservedJobsThroughThePortAreTheEnqueuedBulkJob(): void {
		$runs = (new ReflectionClass(OperationsRuns::class))->newInstanceWithoutConstructor();
		$this->assertSame(
			[
				ProcessesJobHandlesInterface::BULK_JOB_RUNNER,
				FlowRunWorker::class,
				FlowScheduleWorker::class,
				FlowTimerWorker::class,
				FlowCalendarWorker::class,
			],
			$runs->observedJobs(),
			'The bulk job runner and the four flow workers, whose runs are kept in the flow run history.'
		);
	}//end testObservedJobsThroughThePortAreTheEnqueuedBulkJob()

	/**
	 * The evaluator is reachable through the Kernel port, and what it throws is the Kernel failure.
	 *
	 * @return void
	 */
	public function testEvaluatorAndItsFailureAreReachedThroughKernel(): void {
		$this->assertTrue(is_subclass_of(CalculationEvaluatorInterface::class, ExpressionEvaluatorInterface::class));
		$this->assertInstanceOf(ExpressionEvaluationFailureInterface::class, new EvaluationException('bad'));
	}//end testEvaluatorAndItsFailureAreReachedThroughKernel()

	/**
	 * The trusted object read is the party service's own unscoped lookup.
	 *
	 * @return void
	 */
	public function testTrustedObjectReadIsThePartyServicesLookup(): void {
		$this->assertTrue(is_subclass_of(TrustedPartyReaderInterface::class, TrustedObjectReadInterface::class));
		$this->assertTrue(is_subclass_of(PartyService::class, TrustedObjectReadInterface::class));
	}//end testTrustedObjectReadIsThePartyServicesLookup()
}//end class

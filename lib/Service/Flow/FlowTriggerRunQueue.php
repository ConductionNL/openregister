<?php

/**
 * Queues one flow's run for a firing and defers a `sync` flow's inline execution.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues the run of one flow wired to a fired event.
 */
class FlowTriggerRunQueue {

	/**
	 * Queues the runs.
	 *
	 * @var FlowRunServiceInterface
	 */
	private readonly FlowRunServiceInterface $runner;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Runs a queued `sync` flow inline once the save commits.
	 *
	 * @var FlowSyncRun
	 */
	private readonly FlowSyncRun $syncRun;

	/**
	 * Constructor.
	 *
	 * @param FlowExecution $execution The locator, run service and logger.
	 */
	public function __construct(FlowExecution $execution) {
		$this->runner  = $execution->runner;
		$this->logger  = $execution->logger;
		$this->syncRun = new FlowSyncRun(execution: $execution);
	}//end __construct()

	/**
	 * Queue one flow's run for the firing, and defer its inline execution.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return bool Whether a run was queued.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares
	 * by design; an injected instance would split it.
	 */
	public function queueOne(string $flowId, FlowTrigger $trigger): bool {
		$run = $this->queueRunFor(flowId: $flowId, trigger: $trigger);
		if ($run === null) {
			return false;
		}

		// A `sync` flow runs inside the call that triggered it, so its
		// effects are done before the caller's save returns. It is still
		// queued first and executed second — one persistence path means
		// history, retry and resume treat it exactly like a drained run.
		// A sync flow that suspends is simply left for the worker; the
		// inline call never blocks on a wait.
		//
		// Its OWN catch, separate from the queue's: by this point the
		// run EXISTS and the worker will drain it, so an inline failure
		// neither uncounts this flow's run nor skips its siblings.
		//
		// Held until the save's transaction commits: the engine claims
		// its places outside any transaction, and the subject is only
		// readable once committed. Outside a save this runs at once.
		(new AfterCommitQueue())->defer(fn () => $this->runInlineLogged(run: $run, flowId: $flowId, trigger: $trigger));
		return true;

	}//end queueOne()

	/**
	 * Queue the flow's run; a refusal is logged against that flow and yields null.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return FlowRun|null The queued run, or null when this flow refused.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	private function queueRunFor(string $flowId, FlowTrigger $trigger): ?FlowRun {
		try {
			return $this->runner->queueRun(flowId: $flowId, options: $this->queueOptions(trigger: $trigger));
		} catch (Throwable $one) {
			$this->logger->error(
				message: '[FlowTriggerService] Failed to queue a flow run for an event; '
					. 'the event\'s other flows still queue: ' . $one->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event, 'flow' => $flowId]
			);
			return null;
		}

	}//end queueRunFor()

	/**
	 * The queue options a firing hands every run it queues.
	 *
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return FlowRunQueueOptions
	 */
	private function queueOptions(FlowTrigger $trigger): FlowRunQueueOptions {
		return new FlowRunQueueOptions(
			subject: $trigger->subject,
			trigger: $trigger->event,
			context: $trigger->context,
			user: $trigger->user
		);

	}//end queueOptions()

	/**
	 * Run a sync flow inline; a failure is logged and the queued run left to the worker.
	 *
	 * @param FlowRun     $run     The run just queued.
	 * @param string      $flowId  The flow's id.
	 * @param FlowTrigger $trigger The event that queued it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	private function runInlineLogged(FlowRun $run, string $flowId, FlowTrigger $trigger): void {
		try {
			$this->syncRun->runInline(run: $run, flowId: $flowId, subject: $trigger->subject);
		} catch (Throwable $inline) {
			$this->logger->error(
				message: '[FlowTriggerService] Inline execution of a sync flow failed; '
					. 'the run stays queued and the worker takes over: ' . $inline->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event, 'flow' => $flowId, 'run' => $run->getUuid()]
			);
		}
	}//end runInlineLogged()
}//end class

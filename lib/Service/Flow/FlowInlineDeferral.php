<?php

/**
 * Holds a just-queued `sync` flow's inline execution until the triggering save commits.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Defers the inline run of a queued flow to after the commit, and logs a failure instead of throwing.
 *
 * A `sync` flow runs inside the call that triggered it, so its effects are done
 * before the caller's save returns. It is still queued first and executed
 * second: one persistence path means history, retry and resume treat it exactly
 * like a drained run. A sync flow that suspends is left for the worker; the
 * inline call never blocks on a wait.
 *
 * The inline run has its OWN catch, separate from the queue's: by this point
 * the run EXISTS and the worker will drain it, so an inline failure neither
 * uncounts the flow's run nor skips its siblings.
 *
 * It is held until the save's transaction commits: the engine claims its places
 * outside any transaction, and the subject is only readable once committed.
 * Outside a save it runs at once.
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */
final class FlowInlineDeferral {

	/**
	 * Constructor.
	 *
	 * @param FlowInlineRun   $inline Runs a just-queued `sync` flow.
	 * @param LoggerInterface $logger Records an inline failure.
	 */
	public function __construct(
		private readonly FlowInlineRun $inline,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the queued flow inline once the current save commits (at once outside a save).
	 *
	 * @param FlowRun     $run     The run just queued.
	 * @param string      $flowId  Its flow.
	 * @param FlowTrigger $trigger The event that queued it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares
	 * by design; an injected instance would split it.
	 */
	public function defer(FlowRun $run, string $flowId, FlowTrigger $trigger): void {
		(new AfterCommitQueue())->defer(fn () => $this->runLogged(queued: new QueuedFlowRun(run: $run, flowId: $flowId), trigger: $trigger));
	}//end defer()

	/**
	 * Run a sync flow inline; a failure is logged and the queued run left to the worker.
	 *
	 * @param QueuedFlowRun $queued  The run just queued and its flow's id.
	 * @param FlowTrigger   $trigger The event that queued it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	private function runLogged(QueuedFlowRun $queued, FlowTrigger $trigger): void {
		try {
			$this->inline->runInline(queued: $queued, subject: $trigger->subject);
		} catch (Throwable $inline) {
			$this->logger->error(
				message: '[FlowTriggerService] Inline execution of a sync flow failed; '
					. 'the run stays queued and the worker takes over: ' . $inline->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event, 'flow' => $queued->flowId, 'run' => $queued->run->getUuid()]
			);
		}
	}//end runLogged()
}//end class

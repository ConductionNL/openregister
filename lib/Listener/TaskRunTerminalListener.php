<?php

/**
 * Cancellation propagation: a terminal run empties its inboxes.
 *
 * Listens for {@see FlowRunTerminalEvent} and TERMINATES (never deletes)
 * every non-terminal task carrying that `run_uuid`, with the reason and the
 * propagation source recorded — orphaned inbox entries are the classic
 * retrofit bug, and this is the built-in that prevents it (design D-8).
 *
 * Idempotent by construction: the event can fire more than once for one run
 * (the stale-run reaper races completing runs), and the service only selects
 * non-terminal tasks. A task with `run_uuid` null is structurally out of
 * reach — nothing about it derives from a run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\TaskManagerInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Terminates a terminal run's open tasks.
 *
 * @template-implements IEventListener<FlowRunTerminalEvent>
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */
class TaskRunTerminalListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param TaskManagerInterface $tasks The task lifecycle.
	 * @param LoggerInterface $logger Failure reporting.
	 */
	public function __construct(
		private readonly TaskManagerInterface $tasks,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Handle the event.
	 *
	 * A propagation failure is logged, not rethrown: the run's own terminal
	 * write must never be unwound by task bookkeeping, and the propagation
	 * re-fires on the next observation of terminality.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof FlowRunTerminalEvent) {
			$this->propagate(event: $event);
		}
	}//end handle()

	/**
	 * Terminate the run's tasks; a failure is logged, never rethrown into the run's write.
	 *
	 * @param FlowRunTerminalEvent $event The terminal-run event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	private function propagate(FlowRunTerminalEvent $event): void {
		try {
			$this->terminateTasksOf(event: $event);
		} catch (Throwable $failure) {
			$this->logger->error(
				'[TaskRunTerminalListener] Cancellation propagation failed: ' . $failure->getMessage(),
				['run' => $event->getRunUuid(), 'exception' => $failure]
			);
		}
	}//end propagate()

	/**
	 * Terminate the run's open tasks and note how many there were.
	 *
	 * @param FlowRunTerminalEvent $event The terminal-run event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	private function terminateTasksOf(FlowRunTerminalEvent $event): void {
		$runUuid = $event->getRunUuid();
		$status = $event->getStatus();
		$terminated = $this->tasks->terminateForRun(runUuid: $runUuid, runStatus: $status);
		if ($terminated > 0) {
			$this->logger->info(
				sprintf('[TaskRunTerminalListener] Terminated %d task(s) of run %s (%s).', $terminated, $runUuid, $status)
			);
		}
	}//end terminateTasksOf()
}//end class

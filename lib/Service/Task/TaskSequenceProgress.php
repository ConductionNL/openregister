<?php

/**
 * The ordered task sequence: provision, advance, reject, terminate.
 *
 * The task equivalent of the twenty lines at the retired
 * `ApprovalService.php:193-204`, made explicit, authorized and audited
 * (flow-approval-consolidation design D-1). A sequence is ordinal on
 * purpose: no branching, no parallelism, no timers of its own. An approval
 * that needs a graph uses `openregister.user-task` nodes in a real flow.
 *
 * Every task mutation goes through {@see TaskService}'s lifecycle verbs;
 * this service never writes a task row directly. Progression is driven by
 * {@see \OCA\OpenRegister\Listener\TaskSequenceProgressListener} observing
 * committed task terminality, so the next position is enabled in the SAME
 * request as the completing decision.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Progresses a task sequence when one of its tasks reaches a terminal state.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState is the published, stateless
 * state vocabulary.
 */
final class TaskSequenceProgress {
	/**
	 * Closes sequences.
	 *
	 * @var TaskSequenceCloser
	 */
	private readonly TaskSequenceCloser $closer;

	/**
	 * Constructor.
	 *
	 * @param TaskSequenceServices $services The sequence rows, position reader, task lifecycle and dispatcher.
	 * @param LoggerInterface      $logger   Diagnostics.
	 */
	public function __construct(
		private readonly TaskSequenceServices $services,
		private readonly LoggerInterface $logger,
	) {
		$this->closer = new TaskSequenceCloser(services: $services, logger: $logger);
	}//end __construct()

	/**
	 * Progress a sequence after one of its tasks reached a terminal state.
	 *
	 * Called in the SAME request as the completing decision, after the
	 * task's own transaction committed. Three paths:
	 *
	 * - an approving completion enables the next position, or completes the
	 *   sequence and dispatches {@see TaskSequenceCompletedEvent}
	 * - a rejecting completion closes the sequence as rejected (KEPT, never
	 *   deleted; design D-5) and terminates every remaining task with a
	 *   reason naming the rejecting position
	 * - a completion that neither approves nor rejects closes the sequence as
	 *   undecided, terminates the remainder and dispatches
	 *   {@see TaskSequenceUndecidedEvent}
	 * - any other terminal end (cancelled, terminated, disabled) closes the
	 *   sequence as terminated and terminates the remainder
	 *
	 * An outcome approves only when it is in the frozen template's
	 * `approvingOutcomes`, or in {@see TaskState::APPROVING_OUTCOMES} when the
	 * template declares none.
	 *
	 * Idempotent: a terminal sequence absorbs every further report, which is
	 * exactly what the remainder-termination fan-out produces.
	 *
	 * @param Task $task The sequence task as persisted in a terminal state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-rejection-terminates-the-sequence-and-every-task-it-still-owns
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
	 */
	public function onTaskTerminal(Task $task): void {
		$sequence = $this->runningSequenceOf(task: $task);
		if ($sequence === null) {
			return;
		}

		if ((string)$task->getState() !== Task::STATE_COMPLETED) {
			$this->closer->closeTerminated(sequence: $sequence, task: $task);

			return;
		}

		$this->decide(sequence: $sequence, task: $task);
	}//end onTaskTerminal()

	/**
	 * The still-running sequence a task belongs to, or null.
	 *
	 * @param Task $task The task.
	 *
	 * @return TaskSequence|null The sequence; null outside any sequence,
	 *                           for a dangling reference, or once terminal.
	 */
	private function runningSequenceOf(Task $task): ?TaskSequence {
		$sequenceUuid = trim((string)$task->getSequenceUuid());
		if ($sequenceUuid === '') {
			return null;
		}

		$sequence = $this->findSequence(task: $task, sequenceUuid: $sequenceUuid);
		if ($sequence === null || $sequence->isTerminal() === true) {
			return null;
		}

		return $sequence;
	}//end runningSequenceOf()

	/**
	 * The sequence a task names, or null (logged) when it does not resolve.
	 *
	 * @param Task $task The task naming it.
	 * @param string $sequenceUuid The sequence uuid.
	 *
	 * @return TaskSequence|null The sequence.
	 */
	private function findSequence(Task $task, string $sequenceUuid): ?TaskSequence {
		try {
			return $this->services->sequences->findByUuid(uuid: $sequenceUuid);
		} catch (Throwable $missing) {
			$this->logger->warning(
				'[TaskSequenceService] Task ' . (string)$task->getUuid() . ' names sequence '
				. $sequenceUuid . ', which does not resolve: ' . $missing->getMessage()
			);

			return null;
		}
	}//end findSequence()

	/**
	 * Act on a completed position: reject, advance, or close as undecided.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $task The completed position.
	 *
	 * @return void
	 */
	private function decide(TaskSequence $sequence, Task $task): void {
		if (TaskState::isRejectingOutcome(outcome: $task->getOutcome()) === true) {
			$this->closer->closeRejected(sequence: $sequence, task: $task);

			return;
		}

		if (TaskState::isApprovingOutcome(outcome: $task->getOutcome(), approving: $this->approvingOutcomes(sequence: $sequence)) === true) {
			$this->advance(sequence: $sequence, completed: $task);

			return;
		}

		$this->closer->closeUndecided(sequence: $sequence, task: $task);
	}//end decide()

	/**
	 * Enable the next position, or complete the sequence.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $completed The position that just completed approvingly.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	private function advance(TaskSequence $sequence, Task $completed): void {
		$next = $this->nextPosition(sequence: $sequence, completed: $completed);
		if ($next !== null) {
			$this->enableNext(sequence: $sequence, advance: new PositionAdvance(completed: $completed, next: $next));

			return;
		}

		$this->closer->completeSequence(sequence: $sequence, completed: $completed);
	}//end advance()

	/**
	 * The first later position that is not terminal yet, or null.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $completed The position that just completed.
	 *
	 * @return Task|null The next position.
	 */
	private function nextPosition(TaskSequence $sequence, Task $completed): ?Task {
		foreach ($this->services->taskReader->findBySequence(sequenceUuid: (string)$sequence->getUuid()) as $candidate) {
			$later = ((int)$candidate->getSequencePosition() > (int)$completed->getSequencePosition());
			if ($later === true && $candidate->isInTerminalState() === false) {
				return $candidate;
			}
		}

		return null;
	}//end nextPosition()

	/**
	 * Enable the next position and move the cursor onto it.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param PositionAdvance $advance The completed position and the next one.
	 *
	 * @return void
	 */
	private function enableNext(TaskSequence $sequence, PositionAdvance $advance): void {
		$source = TaskSequenceService::ACTOR_PREFIX . (string)$sequence->getUuid();
		$this->services->tasks->enable(uuid: (string)$advance->next->getUuid(), trigger: new TaskTrigger(source: $source, reason: $advance->reason()));
		$sequence->setPositionCursor((int)$advance->next->getSequencePosition());
		$this->services->sequences->update($sequence);
	}//end enableNext()

	/**
	 * The approving set frozen onto a sequence.
	 *
	 * @param TaskSequence $sequence The sequence whose snapshot to read.
	 *
	 * @return array<int, string> The declared set, or the default set when none is usable.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	private function approvingOutcomes(TaskSequence $sequence): array {
		return TaskState::approvingSetOrDefault(declared: (($sequence->getTemplateSnapshot() ?? [])['approvingOutcomes'] ?? null));
	}//end approvingOutcomes()
}//end class

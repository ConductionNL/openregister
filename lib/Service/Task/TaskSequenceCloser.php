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
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Event\TaskSequenceUndecidedEvent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Closes a task sequence, announces how it ended and terminates the tasks it still owns.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState is the published, stateless
 * state vocabulary.
 */
final class TaskSequenceCloser {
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
	}//end __construct()

	/**
	 * Close a sequence whose position ended without a decision.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $task The position that ended cancelled, terminated or disabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-rejection-terminates-the-sequence-and-every-task-it-still-owns
	 */
	public function closeTerminated(TaskSequence $sequence, Task $task): void {
		$this->close(closure: new SequenceClosure(
			sequence: $sequence,
			status: TaskSequence::STATUS_TERMINATED,
			outcome: 'terminated',
			reason: sprintf(
				"Position %d ended as '%s' without a decision.",
				(int)$task->getSequencePosition(),
				(string)$task->getState()
			)
		));
	}//end closeTerminated()

	/**
	 * Close a sequence whose position rejected.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $task The rejecting position.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-rejection-terminates-the-sequence-and-every-task-it-still-owns
	 */
	public function closeRejected(TaskSequence $sequence, Task $task): void {
		$this->close(closure: new SequenceClosure(
			sequence: $sequence,
			status: TaskSequence::STATUS_REJECTED,
			outcome: $this->statusOnReject(sequence: $sequence, position: (int)$task->getSequencePosition()),
			reason: sprintf(
				'Rejected at position %d by %s.',
				(int)$task->getSequencePosition(),
				(string)($task->getCompletedBy() ?? 'an unnamed decider')
			)
		));

		// Announced after the close, like the undecided end: what waited on the
		// approval (a held change) is discarded by its own listener.
		$this->services->dispatcher->dispatchTyped(new TaskSequenceRejectedEvent(sequence: $sequence, task: $task));
	}//end closeRejected()

	/**
	 * Complete the sequence after its last position approved, and announce it.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $completed The final position.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public function completeSequence(TaskSequence $sequence, Task $completed): void {
		$statusOnApprove = $this->statusOnApprove(sequence: $sequence, position: (int)$completed->getSequencePosition());
		$sequence->closeAs(status: TaskSequence::STATUS_COMPLETED, outcome: $statusOnApprove);
		$persisted = $this->services->sequences->update($sequence);

		$this->services->dispatcher->dispatchTyped(
			new TaskSequenceCompletedEvent(
				sequence: $persisted,
				finalTask: $completed,
				decider: $completed->getCompletedBy(),
				statusOnApprove: $statusOnApprove
			)
		);
	}//end completeSequence()

	/**
	 * Close a sequence whose position completed without a decision.
	 *
	 * @param TaskSequence $sequence The running sequence.
	 * @param Task $task The position that completed with an outcome that
	 *                   neither approves nor rejects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
	 */
	public function closeUndecided(TaskSequence $sequence, Task $task): void {
		$this->close(closure: new SequenceClosure(
			sequence: $sequence,
			status: TaskSequence::STATUS_UNDECIDED,
			outcome: TaskSequence::STATUS_UNDECIDED,
			reason: sprintf(
				"Position %d completed with outcome '%s', which neither approves nor rejects.",
				(int)$task->getSequencePosition(),
				(string)$task->getOutcome()
			)
		));

		$this->services->dispatcher->dispatchTyped(new TaskSequenceUndecidedEvent(sequence: $sequence, task: $task));
	}//end closeUndecided()

	/**
	 * Close a sequence and terminate every task it still owns.
	 *
	 * The sequence row is closed FIRST, so the terminality events the
	 * remainder-termination raises find a terminal sequence and no-op. The
	 * closed sequence, its tasks, its decisions and its audit remain
	 * readable indefinitely: nothing here deletes (design D-5).
	 *
	 * @param SequenceClosure $closure The sequence to close, its terminal status, the recorded outcome,
	 *                                 and why (written onto every terminated task's audit).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-rejection-terminates-the-sequence-and-every-task-it-still-owns
	 */
	private function close(SequenceClosure $closure): void {
		$sequence = $closure->sequence;
		$sequence->closeAs(status: $closure->status, outcome: $closure->outcome);
		$this->services->sequences->update($sequence);

		foreach ($this->services->taskReader->findBySequence(sequenceUuid: (string)$sequence->getUuid()) as $sibling) {
			if ($sibling->isInTerminalState() === false) {
				$this->terminateMoot(closure: $closure, sibling: $sibling);
			}
		}
	}//end close()

	/**
	 * Terminate one remaining task of a closed sequence.
	 *
	 * Terminating the remainder must not fail the decision that closed the
	 * sequence; a missed task is logged and left to the terminal sweep.
	 *
	 * @param SequenceClosure $closure The closed sequence, and why (written onto the task's audit).
	 * @param Task            $sibling The task it still owns.
	 *
	 * @return void
	 */
	private function terminateMoot(SequenceClosure $closure, Task $sibling): void {
		$sequence = $closure->sequence;
		try {
			$this->services->tasks->terminateAsMoot(
				uuid: (string)$sibling->getUuid(),
				trigger: new TaskTrigger(source: TaskSequenceService::ACTOR_PREFIX . (string)$sequence->getUuid(), reason: $closure->reason)
			);
		} catch (Throwable $failure) {
			$this->logger->error(
				'[TaskSequenceService] Could not terminate task ' . (string)$sibling->getUuid()
				. ' of closed sequence ' . (string)$sequence->getUuid() . ': ' . $failure->getMessage(),
				['exception' => $failure]
			);
		}
	}//end terminateMoot()

	/**
	 * The `statusOnApprove` the frozen declaration resolves for a position.
	 *
	 * @param TaskSequence $sequence The sequence.
	 * @param int $position The final position's ordinal.
	 *
	 * @return string The resolved status; `approved` when undeclared.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#req-010
	 */
	private function statusOnApprove(TaskSequence $sequence, int $position): string {
		return (self::firstDeclared(entries: self::declaredAt(sequence: $sequence, position: $position), key: 'statusOnApprove') ?? 'approved');
	}//end statusOnApprove()

	/**
	 * The `statusOnReject` the frozen declaration resolves for a position.
	 *
	 * @param TaskSequence $sequence The sequence.
	 * @param int $position The rejecting position's ordinal.
	 *
	 * @return string The resolved status; `rejected` when undeclared.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#req-007
	 */
	private function statusOnReject(TaskSequence $sequence, int $position): string {
		return (self::firstDeclared(entries: self::declaredAt(sequence: $sequence, position: $position), key: 'statusOnReject') ?? 'rejected');
	}//end statusOnReject()

	/**
	 * The declared entries of one position: the resolved tier's, else the template snapshot's.
	 *
	 * @param TaskSequence $sequence The sequence whose snapshot to read.
	 * @param int          $position The position's ordinal.
	 *
	 * @return array<int, array<string, mixed>> The entries declaring that ordinal, in declared order.
	 */
	private static function declaredAt(TaskSequence $sequence, int $position): array {
		$snapshot = ($sequence->getTemplateSnapshot() ?? []);
		$declared = ($sequence->getResolvedTier()['positions'] ?? ($snapshot['positions'] ?? []));

		return array_values(
			array_filter(
				(array)$declared,
				static fn (mixed $entry): bool => is_array($entry) === true && (int)($entry['order'] ?? 0) === $position
			)
		);
	}//end declaredAt()

	/**
	 * The first non-empty value an entry declares under a key.
	 *
	 * @param array<int, array<string, mixed>> $entries The position's declared entries.
	 * @param string                           $key     `statusOnApprove` or `statusOnReject`.
	 *
	 * @return string|null The value, or null when none declares one (the vocabulary default then applies).
	 */
	private static function firstDeclared(array $entries, string $key): ?string {
		foreach ($entries as $entry) {
			$value = trim((string)($entry[$key] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		return null;
	}//end firstDeclared()
}//end class

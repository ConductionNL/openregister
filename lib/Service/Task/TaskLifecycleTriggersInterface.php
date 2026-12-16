<?php

/**
 * TaskLifecycleTriggersInterface: one role of TaskServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;

/**
 * Move tasks on from outside: a run that ends, a trigger that makes one moot, consumes or enables it, a timer outcome.
 *
 * A role of {@see \OCA\OpenRegister\Service\Task\TaskServiceInterface}, which extends it.
 */
interface TaskLifecycleTriggersInterface {

	/**
	 * Cancellation propagation: a run reached a terminal status.
	 *
	 * Terminates every NON-TERMINAL task carrying that `run_uuid`, with a
	 * reason naming the run and its status, audited with the propagation
	 * source as actor. Idempotent by construction — the read only selects
	 * non-terminal tasks, so observing terminality twice (the reaper races a
	 * completing run) terminates nothing twice. A task with `run_uuid` null
	 * is structurally unreachable: nothing about it derives from a run.
	 *
	 * @param string $runUuid The terminal run's uuid.
	 * @param string $runStatus Its terminal status.
	 *
	 * @return int How many tasks were terminated.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function terminateForRun(string $runUuid, string $runStatus): int;

	/**
	 * Explicit propagation: a branch decision made this task moot.
	 *
	 * @param string      $uuid    The task uuid.
	 * @param TaskTrigger $trigger The propagation source recorded as actor, and what made it moot: recorded,
	 *                             because "why did this disappear from my inbox" must stay answerable.
	 *
	 * @return Task The terminated task, or the task untouched when already terminal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function terminateAsMoot(string $uuid, TaskTrigger $trigger): Task;

	/**
	 * Consume an approving decision: record that the work it authorized ran.
	 *
	 * The home of openconnector's `consumedAt` semantic
	 * (flow-approval-consolidation, HITL retirement inventory): an approved
	 * but unconsumed request must not silently re-authorize a later run. A
	 * TRUSTED in-process verb: the actor is the consuming system
	 * (`sync-run:<uuid>`, `flow-run:<uuid>`), recorded on the audit.
	 *
	 * Refused on a task that is not completed with an approving outcome, and
	 * refused AGAIN on one already consumed — the second refusal is the
	 * whole point. An outcome approves only when it is in the task's declared
	 * `approvingOutcomes`, or in {@see TaskState::APPROVING_OUTCOMES} when the
	 * task declares none; a completion that neither approves nor rejects is
	 * refused as undecided.
	 *
	 * @param string      $uuid    The decided task's uuid.
	 * @param TaskTrigger $trigger The consuming identity recorded as actor, and what relied on the approval.
	 *
	 * @return Task The task with its consumption recorded.
	 *
	 * @throws TaskConflictException When not an unconsumed approving decision.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 */
	public function consume(string $uuid, TaskTrigger $trigger): Task;

	/**
	 * Enable a position: the sequence's own promotion verb.
	 *
	 * The task-sequence equivalent of the twenty lines at the retired
	 * `ApprovalService.php:193-204` — a waiting position becomes the one
	 * position a person can act on. A TRUSTED in-process verb like
	 * {@see terminateAsMoot()}: the actor is a system source
	 * (`task-sequence:<uuid>`), recorded on the audit, and the caller is
	 * {@see TaskSequenceService}, which owns WHEN a position may be enabled.
	 * Not reachable over HTTP.
	 *
	 * Refused on a terminal task (the reason names its terminal state) and a
	 * no-op on a task that is already enabled or active.
	 *
	 * @param string      $uuid    The task uuid.
	 * @param TaskTrigger $trigger The enabling identity recorded as actor, and why, recorded on the audit.
	 *
	 * @return Task The enabled task.
	 *
	 * @throws TaskConflictException When the task is terminal, or closed concurrently.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public function enable(string $uuid, TaskTrigger $trigger): Task;

	/**
	 * A business timer's ENFORCING outcome, applied as a named task action.
	 *
	 * The four outcomes leave the subject in four DISTINCT observable states
	 * (flow-business-timers design D-3): `skip` completes the task with
	 * outcome `skipped` so the process continues past the step; `error`
	 * terminates it with outcome `failed`; `dead_letter` disables it with
	 * outcome `dead_letter`, parked for an operator; `transition:<action>`
	 * completes it with `<action>` as outcome and audited action. One code
	 * path, one audit trail, and the audit names the timer as actor.
	 *
	 * Idempotent on an already-terminal task, and a lost race against a
	 * concurrent completion surfaces as {@see TaskConflictException}, which
	 * the sweep treats as "nothing to do".
	 *
	 * @param string       $uuid    The task uuid.
	 * @param TimerOutcome $outcome `skip`, `error`, `dead_letter` or `transition:<action>`, and the timer identity
	 *                              recorded as actor (`flow-timer:<uuid>`) with why, recorded on the audit.
	 *
	 * @return Task The task as left by the outcome, or untouched when already terminal.
	 *
	 * @throws TaskValidationException On an outcome outside the vocabulary.
	 * @throws TaskConflictException When the row was closed concurrently.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-advisory-due-date-notifies-an-enforcing-expiry-transitions
	 */
	public function applyTimerOutcome(string $uuid, TimerOutcome $outcome): Task;
}//end interface

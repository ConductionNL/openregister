<?php

/**
 * TaskLifecycleInterface: creates, reads, edits, resolves and cancels tasks, and ends the tasks of a finished run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Value\ChecklistTick;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskResolution;

/**
 * Creates, reads, edits, resolves and cancels tasks, and ends the tasks of a finished run.
 */
interface TaskLifecycleInterface {

	/**
	 * Create a task.
	 *
	 * Validation happens at THIS boundary, through the published
	 * vocabularies: a legacy status resolves through {@see TaskState} (an
	 * unmapped one is refused naming itself), priority through
	 * {@see TaskPriority}, `expires_at` earlier than `due_at` is refused,
	 * and the checklist must be a typed array. The template, when named, is
	 * FROZEN: `template_snapshot` is written now and all later evaluation
	 * reads it, never the live template.
	 *
	 * This is the HTTP path: unless the actor is an administrator, the
	 * requester is pinned to the actor and a terminal creation state is
	 * refused. In-process callers that need either use {@see import()}.
	 *
	 * @param array<string, mixed> $data The task fields, canonical or legacy.
	 * @param string|null $actor The creating identity.
	 *
	 * @return TaskInterface The created task, with candidates indexed and creation audited.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException On any refused value.
	 * @throws \OCA\OpenRegister\Exception\TaskAccessDeniedException Without an acting identity.
	 * @throws \OCA\OpenRegister\Exception\TaskSubjectNotFoundException When the caller may not read an
	 *                                                                  object the payload attaches the
	 *                                                                  task to.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-only-be-created-on-an-object-its-creator-may-read
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function create(array $data, ?string $actor): TaskInterface;

	/**
	 * Fetch a task by uuid.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return TaskInterface The task.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such task exists.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	public function get(string $uuid): TaskInterface;

	/**
	 * Edit a task's own fields: title, description, due date, priority.
	 *
	 * Authorization runs first (the assignee, a pool member or an
	 * administrator; a denial is audited and writes nothing), then the
	 * values are validated, then the change and its audit entry are written
	 * in one transaction. An edit that changes nothing writes nothing.
	 *
	 * @param TaskActorRef         $ref     The task and the editing identity.
	 * @param array<string, mixed> $changes The new values by field.
	 *
	 * @return TaskInterface The task as it now stands.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When a field is unknown or invalid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
	 */
	public function edit(TaskActorRef $ref, array $changes): TaskInterface;

	/**
	 * Annotate a terminal task with metadata keys, without moving it.
	 *
	 * Authorization runs first (the requester or an administrator; a denial
	 * is audited and writes nothing). An open task is refused with a
	 * conflict, and the engine's own metadata keys are refused. The change
	 * and its audit entry are written in one transaction.
	 *
	 * @param TaskActorRef         $ref      The task and the annotating identity.
	 * @param array<string, mixed> $metadata The metadata keys to set, or null to remove.
	 *
	 * @return TaskInterface The task as it now stands.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When the annotation is empty, not a map or names an engine key.
	 * @throws \OCA\OpenRegister\Exception\TaskConflictException When the task is still open.
	 *
	 * @spec openspec/changes/task-annotate/specs/flow-tasks/spec.md
	 */
	public function annotate(TaskActorRef $ref, array $metadata): TaskInterface;

	/**
	 * Resolve: the assignee finishes the work with a `resolved` outcome.
	 *
	 * @param TaskActorRef   $ref        The task and the resolving identity, which must be the assignee.
	 * @param TaskResolution $resolution The result text and comment.
	 *
	 * @return TaskInterface The resolved task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function resolve(TaskActorRef $ref, TaskResolution $resolution): TaskInterface;

	/**
	 * Cancel: the requester (or an administrator) terminates the task.
	 *
	 * @param TaskActorRef $ref    The task and the cancelling identity.
	 * @param string|null  $reason Why the task is cancelled.
	 *
	 * @return TaskInterface The terminated task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function cancel(TaskActorRef $ref, ?string $reason): TaskInterface;

	/**
	 * Check or uncheck ONE checklist item, addressed by its id.
	 *
	 * @param TaskActorRef  $ref  The task and the acting identity, which must be the assignee.
	 * @param ChecklistTick $tick The checklist item id and the flag it is set to.
	 *
	 * @return TaskInterface The task with the one item changed.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When no item carries that id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-templated-task-freezes-its-template-at-creation
	 */
	public function checkChecklistItem(TaskActorRef $ref, ChecklistTick $tick): TaskInterface;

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
}//end interface

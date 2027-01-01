<?php

/**
 * TaskCreationInterface: one role of TaskServiceInterface.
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
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskSubjectNotFoundException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;

/**
 * Bring a task into being: create, import, offer it to a pool, and edit it.
 *
 * A role of {@see \OCA\OpenRegister\Service\Task\TaskServiceInterface}, which extends it.
 */
interface TaskCreationInterface {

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
	 * Sequence fields are refused for every caller: only the task sequence
	 * sets them, through {@see import()}.
	 *
	 * @param array<string, mixed> $data The task fields, canonical or legacy.
	 * @param string|null $actor The creating identity.
	 *
	 * @return Task The created task, with candidates indexed and creation audited.
	 *
	 * @throws TaskValidationException On any refused value.
	 * @throws TaskAccessDeniedException Without an acting identity.
	 * @throws TaskSubjectNotFoundException When the caller may not read an
	 *                                      object the payload attaches the
	 *                                      task to.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-only-be-created-on-an-object-its-creator-may-read
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 * @spec openspec/specs/flow-approval-consolidation/spec.md
	 */
	public function create(array $data, ?string $actor): Task;

	/**
	 * Create a task on the TRUSTED path: migrations and in-process callers
	 * (the user-task node) that may name a requester and may import a task
	 * that is already closed (a completed approval carried over from a
	 * legacy shape). Not reachable over HTTP; the controller calls create().
	 *
	 * @param array<string, mixed> $data  The task fields, canonical or legacy.
	 * @param string|null          $actor The creating identity.
	 *
	 * @return Task The created task, with candidates indexed and creation audited.
	 *
	 * @throws TaskValidationException On any refused value.
	 * @throws TaskAccessDeniedException Without an acting identity.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public function import(array $data, ?string $actor): Task;

	/**
	 * Create a task on the trusted path (see import()), with the blocker rule
	 * create() passes for an ordinary user and the creation moment of a task
	 * carried over from elsewhere, which stamps the task and its create audit entry.
	 *
	 * @param TaskImport $import The task fields, the creating identity, the blocker rule and the creation moment.
	 *
	 * @return Task The created task, with candidates indexed and creation audited.
	 *
	 * @throws TaskValidationException On any refused value.
	 * @throws TaskAccessDeniedException Without an acting identity.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function importTask(TaskImport $import): Task;

	/**
	 * Offer a task to a candidate pool, optionally routing it.
	 *
	 * Rewrites the pool (JSON and index together), runs the routing strategy,
	 * and either assigns its answer or leaves the task pooled — NEVER
	 * implicitly assigned. A strategy that finds nobody, with no fallback,
	 * is a pooled task, full stop.
	 *
	 * @param TaskActorRef         $ref  The task and the offering identity.
	 * @param array<string, mixed> $pool candidateUsers / candidateGroups / candidateRole / routingStrategy / routingFallback, each optional.
	 *
	 * @return Task The offered task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	public function offer(TaskActorRef $ref, array $pool): Task;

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
	 * @return Task The task as it now stands.
	 *
	 * @throws TaskValidationException When a field is unknown or invalid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
	 */
	public function edit(TaskActorRef $ref, array $changes): Task;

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
	 * @return Task The task as it now stands.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When the annotation is empty, not a map or names an engine key.
	 * @throws \OCA\OpenRegister\Exception\TaskConflictException When the task is still open.
	 *
	 * @spec openspec/changes/task-annotate/specs/flow-tasks/spec.md
	 */
	public function annotate(TaskActorRef $ref, array $metadata): Task;
}//end interface

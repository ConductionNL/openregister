<?php

/**
 * TaskCompletionInterface: one role of TaskServiceInterface.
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
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\ChecklistTick;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskResolution;

/**
 * Finish a task: resolve, complete with an answer, cancel, tick a checklist item, record a refused completion.
 *
 * A role of {@see \OCA\OpenRegister\Service\Task\TaskServiceInterface}, which extends it.
 */
interface TaskCompletionInterface {

	/**
	 * Resolve: the assignee finishes the work with a `resolved` outcome.
	 *
	 * @param TaskActorRef   $ref        The task and the resolving identity, which must be the assignee.
	 * @param TaskResolution $resolution The result text and comment.
	 *
	 * @return Task The resolved task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function resolve(TaskActorRef $ref, TaskResolution $resolution): Task;

	/**
	 * Complete: the assignee finishes the work with an explicit outcome.
	 *
	 * A rejecting or returning outcome REQUIRES a non-empty comment; without
	 * one the verb is refused and the task keeps its pre-call state.
	 *
	 * @param string      $uuid   The task uuid.
	 * @param TaskAnswer  $answer The outcome (`approved`, `done`, `rejected`, ...), free-text result,
	 *                            comment and, when the completion carries them, the submitted answer
	 *                            fields and references to the files ALREADY stored for it (never bytes).
	 * @param string|null $actor  The completing identity — must be the assignee.
	 *
	 * @return Task The completed task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function completeWithAnswer(string $uuid, TaskAnswer $answer, ?string $actor): Task;

	/**
	 * Complete a task that ended `expired` with a late answer: it is reopened
	 * and completed as `received`; any other terminal task stays closed.
	 *
	 * @param string      $uuid   The task uuid.
	 * @param TaskAnswer  $answer The late answer.
	 * @param string|null $actor  The answering identity, who must be the assignee.
	 *
	 * @return Task The task, completed as `received`.
	 *
	 * @spec openspec/changes/late-answer-reopens-expired-task/specs/task-expiry-and-outcomes/spec.md
	 */
	public function completeLate(string $uuid, TaskAnswer $answer, ?string $actor): Task;

	/**
	 * Cancel: the requester (or an administrator) terminates the task.
	 *
	 * @param TaskActorRef $ref    The task and the cancelling identity.
	 * @param string|null  $reason Why the task is cancelled.
	 *
	 * @return Task The terminated task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function cancel(TaskActorRef $ref, ?string $reason): Task;

	/**
	 * Check or uncheck ONE checklist item, addressed by its id.
	 *
	 * @param TaskActorRef  $ref  The task and the acting identity, which must be the assignee.
	 * @param ChecklistTick $tick The checklist item id and the flag it is set to.
	 *
	 * @return Task The task with the one item changed.
	 *
	 * @throws TaskValidationException When no item carries that id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-templated-task-freezes-its-template-at-creation
	 */
	public function checkChecklistItem(TaskActorRef $ref, ChecklistTick $tick): Task;

	/**
	 * Record that a completion was attempted and refused, without completing anything.
	 *
	 * Its own action name, so a refused attempt and a completion are
	 * distinguishable in the trail; `authorized` stays true because the caller
	 * WAS allowed to try and it was the payload that was refused. Outside any
	 * transaction, because nothing else changed. "The performer tried three
	 * times" is the signal that a form is wrong, which is why it is kept.
	 *
	 * @param Task $task The task the attempt was made on, unchanged.
	 * @param TaskAct $attempt The attempting identity and why the attempt was refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-validation-failure-names-its-fields-and-completes-nothing
	 */
	public function recordRefusedCompletion(Task $task, TaskAct $attempt): void;
}//end interface

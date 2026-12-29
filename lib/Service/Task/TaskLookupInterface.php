<?php

/**
 * TaskLookupInterface: one role of TaskServiceInterface.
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
use OCA\OpenRegister\Exception\TaskConflictException;

/**
 * Find a task by uuid or key, or open one for an act, checking the actor may.
 *
 * A role of {@see \OCA\OpenRegister\Service\Task\TaskServiceInterface}, which extends it.
 */
interface TaskLookupInterface {

	/**
	 * Fetch a task by uuid.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return Task The task.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such task exists.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	public function get(string $uuid): Task;

	/**
	 * Every task carrying this external key, terminal ones included.
	 *
	 * A task added once per thing is looked up by its key before it is added
	 * again; a completed or cancelled one still counts as added.
	 *
	 * @param string $key The external key.
	 *
	 * @return array<int, Task> The tasks; empty for a blank key.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function findByKey(string $key): array;

	/**
	 * The open tasks of one kind, oldest first, at most `$limit` of them.
	 *
	 * Unscoped by caller, like {@see findByKey()}: the kind is the creator's
	 * own label, and the creator decides what it does with its own work.
	 *
	 * @param string $kind  The kind, as the creator named it.
	 * @param int    $limit The most tasks to return, between 1 and 500.
	 *
	 * @return array<int, Task> The open tasks; empty for a blank kind.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-open-tasks-of-one-kind-can-be-listed-outside-an-inbox
	 */
	public function findOpenByKind(string $kind, int $limit=100): array;

	/**
	 * Resolve, authorize and audit a verb's task WITHOUT running the verb.
	 *
	 * For a caller that must do work between the authorization and the
	 * verb: the portal completion stores uploads on the case object before it
	 * records the completion, and a stranger must be refused, and the refusal
	 * audited, BEFORE any byte lands on a case that is not theirs. Same three
	 * checks in the same order as every verb (exists, authorized, open), so a
	 * denial here reads in the audit exactly as a denial from the verb would.
	 *
	 * @param TaskAct $act  The verb about to be attempted and the acting identity.
	 * @param string  $uuid The task uuid.
	 *
	 * @return Task The open, authorized task.
	 *
	 * @throws TaskAccessDeniedException When authorization denies (audited).
	 * @throws TaskConflictException When the task is already terminal.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such task exists.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-only-the-matched-party-completes-fail-closed
	 */
	public function openFor(TaskAct $act, string $uuid): Task;

	/**
	 * A verb's task, resolved for a caller that writes something else FIRST.
	 *
	 * The task-form completion writes the subject object before it completes
	 * the task, and the task verb's authorization must be settled before a
	 * byte reaches the subject. This is {@see openTaskFor()} made reachable
	 * for that one caller: exists, authorized (a denial audited), open.
	 *
	 * @param TaskAct $act The verb about to be attempted and the acting identity.
	 * @param string $uuid The task uuid.
	 *
	 * @return Task The open, authorized task.
	 *
	 * @throws TaskConflictException When the task is already terminal.
	 * @throws TaskAccessDeniedException When authorization denies (audited).
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function authorizedOpenTask(TaskAct $act, string $uuid): Task;
}//end interface

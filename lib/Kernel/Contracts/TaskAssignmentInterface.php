<?php

/**
 * TaskAssignmentInterface: assigns, offers, delegates, claims and releases tasks.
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

use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskDelegation;

/**
 * Assigns, offers, delegates, claims and releases tasks.
 */
interface TaskAssignmentInterface {

	/**
	 * Assign a task to a performer directly.
	 *
	 * @param TaskActorRef $ref      The task and the assigning identity (requester or admin).
	 * @param string       $assignee The new assignee.
	 *
	 * @return TaskInterface The assigned task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function assign(TaskActorRef $ref, string $assignee): TaskInterface;

	/**
	 * Reassign a task to a different performer.
	 *
	 * @param TaskActorRef $ref      The task and the reassigning identity (requester or admin).
	 * @param string       $assignee The new assignee.
	 *
	 * @return TaskInterface The reassigned task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function reassign(TaskActorRef $ref, string $assignee): TaskInterface;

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
	 * @return TaskInterface The offered task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	public function offer(TaskActorRef $ref, array $pool): TaskInterface;

	/**
	 * Delegate: the assignee hands the task to a delegate, with a mandate.
	 *
	 * The delegate becomes the assignee; `on_behalf_of` names the original
	 * performer and `mandate` the authority relied on. Every later action by
	 * the delegate carries both identities into the audit — a delegated
	 * completion is NEVER recorded as the original performer acting.
	 *
	 * @param TaskActorRef   $ref        The task and the delegating identity, which must be the assignee.
	 * @param TaskDelegation $delegation The identity taking over and the mandate (the authority relied on).
	 *
	 * @return TaskInterface The delegated task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	public function delegate(TaskActorRef $ref, TaskDelegation $delegation): TaskInterface;

	/**
	 * Claim: assign IF still unassigned — the database decides the race.
	 *
	 * Authorization (pool membership) runs first; then ONE conditional
	 * UPDATE either wins or affects nothing. The loser receives a conflict
	 * naming the current holder's existence, never a silent overwrite.
	 *
	 * @param string $uuid The task uuid.
	 * @param string|null $actor The claiming identity.
	 *
	 * @return TaskInterface The claimed task.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskConflictException When another claimer won, or the task is terminal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function claim(string $uuid, ?string $actor): TaskInterface;

	/**
	 * Unclaim: the assignee returns the task to its pool.
	 *
	 * @param string $uuid The task uuid.
	 * @param string|null $actor The returning identity — must be the assignee.
	 *
	 * @return TaskInterface The pooled task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function unclaim(string $uuid, ?string $actor): TaskInterface;
}//end interface

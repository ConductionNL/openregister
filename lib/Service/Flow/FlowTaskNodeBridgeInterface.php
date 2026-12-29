<?php

/**
 * FlowTaskNodeBridgeInterface: the flow/task bridge as the user-task and portal-task nodes reach it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskAuditEntry;

/**
 * What a task-raising node needs from the bridge: create its task, record facts on it, read it back,
 * and the keys of the resume slot the node keeps the task in.
 *
 * The nodes, the run seeds and the mootness check type against this role, not against FlowTaskBridge.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
 */
interface FlowTaskNodeBridgeInterface {

	/**
	 * Resume-slot key holding the created task's uuid.
	 *
	 * @var string
	 */
	public const SLOT_TASK_UUID = 'taskUuid';

	/**
	 * Resume-slot key holding when the task was created. Written ONCE.
	 *
	 * @var string
	 */
	public const SLOT_ASKED_AT = 'askedAt';

	/**
	 * Resume-slot key holding the node's stored `advance` budget.
	 *
	 * @var string
	 */
	public const SLOT_ADVANCE = 'advance';

	/**
	 * Prefix of the actor a propagation records itself as.
	 *
	 * @var string
	 */
	public const ACTOR_PREFIX = 'flow-run:';

	/**
	 * Create the node's task through the trusted intake, then route it.
	 *
	 * @param array<string, mixed> $data    The task fields the node assembled.
	 * @param string               $runUuid The run raising the task.
	 * @param string               $nodeId  The node raising it.
	 * @param string|null          $actor   The run's acting identity; the task's requester.
	 *
	 * @return Task The persisted task.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When the task builder refuses a value.
	 * @throws \OCA\OpenRegister\Exception\TaskAccessDeniedException Without an acting identity.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 */
	public function createTask(array $data, string $runUuid, string $nodeId, ?string $actor): Task;

	/**
	 * Record a fact about a task the graph raised, in its audit, without moving it.
	 *
	 * @param TaskAuditEntry $entry The task, the action, the acting identity and what is recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function record(TaskAuditEntry $entry): void;

	/**
	 * Record that a heartbeat, not the completion's signal, delivered a terminal task's answer to its run.
	 *
	 * @param Task $task The terminal task whose outcome the heartbeat applied.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-heartbeat-recovered-delivery-is-recorded-on-the-tasks-audit
	 */
	public function recordHeartbeatRecovery(Task $task): void;

	/**
	 * The task a node's resume slot points at, or null when it is gone.
	 *
	 * @param string $uuid The task uuid held in the slot.
	 *
	 * @return Task|null The task, or null when no row carries that uuid.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-run-continues-on-task-terminality-never-on-a-nudge
	 */
	public function taskOrNull(string $uuid): ?Task;
}//end interface

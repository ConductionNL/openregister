<?php
/**
 * TaskSeedInterface: writing, reading, claiming and removing a seeded task in the task engine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;

/**
 * Seeded tasks, for an area above Processes that ships example or seed data.
 *
 * The task engine's own write path, without its entity: the row carries state
 * and performer as the engine's strings, and the answer is the Kernel
 * TaskInterface. Processes implements it and binds it in its own map.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */
interface TaskSeedInterface {

	/**
	 * Import a task through the engine's trusted path, completed and waiting in its run when the row says so.
	 *
	 * The row: `fields` (what the engine imports: title, objectUuid, key, appId, state, performerType, ...),
	 * `actor` (who raises it), optional `createdAt`, `completedAt` (DateTimeInterface; set only when the
	 * imported task is terminal), `completedBy`, and `runUuid` with `nodeId` (the run slot that waits on it).
	 *
	 * @param array<string, mixed> $row The task row.
	 *
	 * @return TaskInterface The imported task.
	 *
	 * @throws \Throwable When the engine refuses the import.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function seed(array $row): TaskInterface;

	/**
	 * The task with this uuid, null when it is not there or cannot be read.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return TaskInterface|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function find(string $uuid): ?TaskInterface;

	/**
	 * Append a claim by this actor to the task's audit, dated now unless a moment is given.
	 *
	 * @param string                 $taskUuid  The task uuid.
	 * @param string                 $actor     Who claimed it.
	 * @param DateTimeInterface|null $claimedAt When it was claimed, null for now.
	 *
	 * @return void
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the task is not there.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function recordClaim(string $taskUuid, string $actor, ?DateTimeInterface $claimedAt = null): void;

	/**
	 * Delete a seeded task and the copy of it in a user's calendar.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return bool True when the task is gone (also when it already was), false when the delete failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-tasks-a-set-wrote
	 */
	public function unseed(string $uuid): bool;
	/**
	 * The uuid of a task that already holds this engine key, null when none does or the read fails.
	 *
	 * @param string $key The engine task key.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function keyHolder(string $key): ?string;

	/**
	 * Why the engine refuses this task state, '' when it maps onto one of the engine's states.
	 *
	 * @param string $state The state as a row writes it.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function stateRefusal(string $state): string;
}//end interface

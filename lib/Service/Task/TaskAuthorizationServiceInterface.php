<?php

/**
 * TaskAuthorizationServiceInterface: what the task services and controllers use of TaskAuthorizationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;

/**
 * Who may run which lifecycle verb on which task, and who may read it.
 *
 * Callers type against this interface and resolve it from the container; the
 * contract bindings bind it to TaskAuthorizationService.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
interface TaskAuthorizationServiceInterface {

	/**
	 * Assert that a caller may run a verb on a task; throw when not.
	 *
	 * @param TaskAct $act  One of the lifecycle verbs, and the acting identity (null when there is none).
	 * @param Task    $task The task acted on.
	 *
	 * @return void
	 *
	 * @throws TaskAccessDeniedException When denied, or undeterminable.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function assertMay(TaskAct $act, Task $task): void;

	/**
	 * Whether a caller may read a task; false for every undeterminable case.
	 *
	 * @param TaskInterface $task The task read.
	 * @param string|null   $uid  The reading identity.
	 *
	 * @return boolean True when visible.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function mayRead(TaskInterface $task, ?string $uid): bool;

	/**
	 * Whether a uid is an administrator; false without a group backend.
	 *
	 * @param string|null $uid The acting identity.
	 *
	 * @return boolean True only when the group backend affirms it.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function isAdministrator(?string $uid): bool;
}//end interface

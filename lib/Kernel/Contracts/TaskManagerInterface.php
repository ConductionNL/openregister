<?php

/**
 * TaskManagerInterface: the task lifecycle operations.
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

/**
 * Creates, claims, assigns, resolves and cancels tasks and records their history. Implemented by Task\TaskService.
 *
 * The operations live in three focused interfaces; this one joins them for callers that need all.
 */
interface TaskManagerInterface extends TaskAssignmentInterface, TaskLifecycleInterface, TaskAuditTrailInterface {
}//end interface

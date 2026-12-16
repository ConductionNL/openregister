<?php

/**
 * TaskServiceInterface: the public surface of TaskService, for callers to type against.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * Every public method of TaskService. Callers depend on this interface, not on the class, or on
 * the thinnest of its six roles that covers their use.
 */
interface TaskServiceInterface extends
	TaskCreationInterface,
	TaskAssignmentInterface,
	TaskCompletionInterface,
	TaskLifecycleTriggersInterface,
	TaskLookupInterface,
	TaskAuditTrailInterface
{
}//end interface

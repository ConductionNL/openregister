<?php

/**
 * A new task named a task list the caller may not write for its assignee.
 *
 * Answered 403 by the object task endpoint: the list is neither one of the
 * caller's own lists nor a list of the assignee shared with the caller with
 * write access. Nothing is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * A refused task list on task creation.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TaskListAccessDeniedException extends TaskAccessDeniedException {
}//end class

<?php
/**
 * TaskCalendarCopyRemoverInterface: removes a task's copy from its assignee's calendar.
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
 * Removes the copy of a task in its assignee's calendar, wherever it is.
 *
 * Implemented by \OCA\OpenRegister\Service\Task\TaskCalendarProjector (Processes); other components reach it only
 * through this contract (ADR-013 Rule 1).
 */
interface TaskCalendarCopyRemoverInterface {

	/**
	 * Remove a task's calendar copy; nothing happens when it has none.
	 *
	 * @param string $taskUuid The task uuid.
	 *
	 * @return void
	 */
	public function remove(string $taskUuid): void;
}//end interface

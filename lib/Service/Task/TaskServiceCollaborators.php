<?php

/**
 * OpenRegister TaskServiceCollaborators
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Refactoring without behaviour change: groups TaskService's constructor arguments.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCP\IURLGenerator;
use OCP\IUserManager;

/**
 * What TaskService needs besides the CalDAV backend, the session and the logger: deep links,
 * the write-back gate for projected VTODOs, and the user directory for assignees.
 *
 * @spec exclude Refactoring without behaviour change: groups TaskService's constructor arguments.
 */
final class TaskServiceCollaborators {

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator               $urlGenerator URL generator for deep links.
	 * @param TaskVtodoWriteBackGate|null $gate         The one path from a projected VTODO into the engine. Null keeps the
	 *                                                  service constructible bare; a projected update is then refused,
	 *                                                  never applied unchecked (fail closed).
	 * @param IUserManager|null           $userManager  Names and mail addresses of a task's assignee and organizer. Without
	 *                                                  it a task can be created for the caller only.
	 */
	public function __construct(
		public readonly IURLGenerator $urlGenerator,
		public readonly ?TaskVtodoWriteBackGate $gate = null,
		public readonly ?IUserManager $userManager = null,
	) {

	}//end __construct()
}//end class

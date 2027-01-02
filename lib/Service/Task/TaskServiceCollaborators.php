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
	 * The write-back gate; null refuses a projected update.
	 *
	 * @var TaskVtodoWriteBackGate|null
	 */
	private ?TaskVtodoWriteBackGate $gate = null;

	/**
	 * The user directory; null limits new tasks to the caller.
	 *
	 * @var IUserManager|null
	 */
	private ?IUserManager $userManager = null;

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator URL generator for deep links.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
	) {

	}//end __construct()

	/**
	 * A copy with the write-back gate: the one path from a projected VTODO into the engine.
	 *
	 * @param TaskVtodoWriteBackGate|null $gate The gate; null keeps projected updates refused (fail closed).
	 *
	 * @return self
	 */
	public function withGate(?TaskVtodoWriteBackGate $gate): self {
		$copy = clone $this;
		$copy->gate = $gate;
		return $copy;
	}//end withGate()

	/**
	 * A copy with the user directory that names a task's assignee and organizer.
	 *
	 * @param IUserManager|null $userManager The directory; null limits new tasks to the caller.
	 *
	 * @return self
	 */
	public function withUserManager(?IUserManager $userManager): self {
		$copy = clone $this;
		$copy->userManager = $userManager;
		return $copy;
	}//end withUserManager()

	/**
	 * The URL generator for deep links.
	 *
	 * @return IURLGenerator
	 */
	public function urlGenerator(): IURLGenerator {
		return $this->urlGenerator;
	}//end urlGenerator()

	/**
	 * The write-back gate, or null.
	 *
	 * @return TaskVtodoWriteBackGate|null
	 */
	public function gate(): ?TaskVtodoWriteBackGate {
		return $this->gate;
	}//end gate()

	/**
	 * The user directory, or null.
	 *
	 * @return IUserManager|null
	 */
	public function userManager(): ?IUserManager {
		return $this->userManager;
	}//end userManager()
}//end class

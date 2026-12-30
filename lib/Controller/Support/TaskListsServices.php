<?php

/**
 * OpenRegister task lists services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * The services of the task lists API.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TaskListsServices {

	/**
	 * The object task store.
	 *
	 * @var ObjectCalendarTasksInterface
	 */
	public readonly ObjectCalendarTasksInterface $tasks;

	/**
	 * Finds or makes the session user's task list.
	 *
	 * @var VtodoCalendarLocator|null
	 */
	public readonly ?VtodoCalendarLocator $locator;

	/**
	 * The session user.
	 *
	 * @var IUserSession|null
	 */
	public readonly ?IUserSession $userSession;

	/**
	 * Names a new list in the user's language.
	 *
	 * @var IL10N|null
	 */
	public readonly ?IL10N $l10n;

	/**
	 * Bundle the services.
	 *
	 * @param TaskListsStore   $store   The task store and the list locator.
	 * @param TaskListsSession $session The session user and the translator.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(TaskListsStore $store, TaskListsSession $session) {
		$this->tasks       = $store->tasks;
		$this->locator     = $store->locator;
		$this->userSession = $session->userSession;
		$this->l10n        = $session->l10n;
	}//end __construct()
}//end class

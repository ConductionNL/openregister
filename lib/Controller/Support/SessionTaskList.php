<?php

/**
 * OpenRegister SessionTaskList
 *
 * Finds or makes the session user's task list, named as the request asks or in the user's language.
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
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IL10N;
use OCP\IUserSession;

/**
 * The session user's task list, made when they have none (#977).
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */
final class SessionTaskList {

	/**
	 * Constructor.
	 *
	 * @param VtodoCalendarLocator $locator     Finds or makes a user's task list.
	 * @param IUserSession         $userSession The session user.
	 * @param IL10N                $l10n        Names a new list in the user's language.
	 */
	public function __construct(
		private readonly VtodoCalendarLocator $locator,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The session user's task list, made now when they have none.
	 *
	 * @param string $name The name the request gives the list; blank for the translated default.
	 *
	 * @return array<string, mixed>|null `{id, uri, created}`, or null without a session user.
	 *
	 * @throws Exception When the list cannot be found or made.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
	 */
	public function ensure(string $name): ?array {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return null;
		}

		return $this->locator->ensureForUser(uid: $uid, name: $this->listName(name: $name));
	}//end ensure()

	/**
	 * The name the request gives the list, else the translated default.
	 *
	 * @param string $name The requested name.
	 *
	 * @return string
	 */
	private function listName(string $name): string {
		$name = trim($name);
		if ($name !== '') {
			return $name;
		}

		return $this->l10n->t('Tasks');
	}//end listName()
}//end class

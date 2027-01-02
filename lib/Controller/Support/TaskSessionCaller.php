<?php

/**
 * OpenRegister TaskSessionCaller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\TaskInboxAudience;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * The session user of a TaskController request: the uid, and the inbox
 * audience with the user's groups and admin standing.
 *
 * Fail-closed: without a group backend the groups are empty and the user
 * is not an administrator.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskSessionCaller {

	/**
	 * Constructor.
	 *
	 * @param IUserSession       $userSession  The session.
	 * @param IGroupManager|null $groupManager The group backend, when there is one.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The acting identity, or null without a session.
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function uid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end uid()

	/**
	 * Who asks the inbox: the session user with their groups and admin standing, in a scope.
	 *
	 * @param string $uid   The session user.
	 * @param string $scope The audience scope.
	 *
	 * @return TaskInboxAudience The audience.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function audience(string $uid, string $scope): TaskInboxAudience {
		return new TaskInboxAudience(uid: $uid, groupIds: $this->groupIds(uid: $uid), isAdmin: $this->isAdmin(uid: $uid), scope: $scope);
	}//end audience()

	/**
	 * The caller's group ids: empty without a backend or for another uid than the session's.
	 *
	 * @param string $uid The caller.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function groupIds(string $uid): array {
		$user = $this->userSession->getUser();
		if ($this->groupManager === null || $user === null || $user->getUID() !== $uid) {
			return [];
		}

		try {
			return $this->groupManager->getUserGroupIds($user);
		} catch (Throwable) {
			return [];
		}
	}//end groupIds()

	/**
	 * Whether the caller is an administrator: false without a backend.
	 *
	 * @param string $uid The caller.
	 *
	 * @return boolean True only when the backend affirms it.
	 */
	private function isAdmin(string $uid): bool {
		if ($this->groupManager === null) {
			return false;
		}

		try {
			return $this->groupManager->isAdmin($uid);
		} catch (Throwable) {
			return false;
		}
	}//end isAdmin()
}//end class

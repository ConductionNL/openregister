<?php

/**
 * OpenRegister task inbox caller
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

use OCA\OpenRegister\Db\TaskInboxAudience;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * The session caller of the task aggregate: groups and admin fact, empty without a backend.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */
final class TaskInboxCaller {

	/**
	 * Names the caller.
	 *
	 * @var ?IUserSession
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * Resolves the caller's groups and admin fact.
	 *
	 * @var ?IGroupManager
	 */
	private readonly ?IGroupManager $groupManager;

	/**
	 * Take the session services.
	 *
	 * @param TasksControllerServices $services The tasks controller services.
	 */
	public function __construct(TasksControllerServices $services) {
		$this->userSession = $services->platform->userSession;
		$this->groupManager = $services->platform->groupManager;
	}//end __construct()

	/**
	 * The audience of one caller: their groups, admin fact and requested scope.
	 *
	 * @param string $uid   The caller.
	 * @param string $scope The requested scope.
	 *
	 * @return TaskInboxAudience The audience.
	 */
	public function audience(string $uid, string $scope): TaskInboxAudience {
		return new TaskInboxAudience(uid: $uid, groupIds: $this->groupIds(), isAdmin: $this->isAdmin(uid: $uid), scope: $scope);
	}//end audience()

	/**
	 * The caller's group ids, or none without a backend (which scopes).
	 *
	 * @return array<int, string> The group ids
	 */
	private function groupIds(): array {
		$user = $this->userSession?->getUser();
		if ($user === null) {
			return [];
		}

		try {
			return ($this->groupManager?->getUserGroupIds($user) ?? []);
		} catch (Throwable) {
			return [];
		}
	}//end groupIds()

	/**
	 * Whether the caller is an administrator; false without a backend.
	 *
	 * @param string $uid The caller
	 *
	 * @return bool True only when the backend affirms it
	 */
	private function isAdmin(string $uid): bool {
		try {
			return ($this->groupManager?->isAdmin($uid) === true);
		} catch (Throwable) {
			return false;
		}
	}//end isAdmin()
}//end class

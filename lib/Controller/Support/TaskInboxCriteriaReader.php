<?php

/**
 * OpenRegister task inbox criteria reader
 *
 * The inbox criteria of the caller: the audience (uid, groups, admin) and the
 * due window and selection of an inbox query.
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
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Throwable;

/**
 * Reads the caller's task inbox criteria from an inbox query.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxCriteriaReader {
	/**
	 * Constructor.
	 *
	 * @param TaskControllerServices $services The task, inbox, form and session services, bundled.
	 */
	public function __construct(
		private readonly TaskControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The inbox criteria of a caller's query, or why there are none.
	 *
	 * One builder for the inbox page and for counts(), so a count is the
	 * inbox's `total` for the same query by construction.
	 *
	 * @param string    $uid   The session user.
	 * @param string    $scope The audience scope.
	 * @param ListQuery $query The page, filters and sort.
	 *
	 * @return TaskInboxCriteria|string The criteria, or the message for an unparseable due instant.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function of(string $uid, string $scope, ListQuery $query): TaskInboxCriteria|string {
		// The derived-overdue filter takes its clock instant from the one
		// derivation class, so filter and projection cannot disagree.
		$overdueAt = $this->overdueAt(overdue: $query->filters['overdue']);
		$window = TaskInboxQueryReader::dueWindow(dueAfter: $query->filters['dueAfter'], dueBefore: $query->filters['dueBefore']);
		if ($window['error'] !== null) {
			return (string)$window['error'];
		}

		$audience = new TaskInboxAudience(uid: $uid, groupIds: $this->groupIds(uid: $uid), isAdmin: $this->isAdmin(uid: $uid), scope: $scope);
		$due = new TaskInboxDueWindow(overdueAt: $overdueAt, dueAfter: $window['after'], dueBefore: $window['before']);

		return new TaskInboxCriteria(audience: $audience, selection: TaskInboxQueryReader::selection(query: $query, due: $due));
	}//end of()

	/**
	 * The clock instant of the derived-overdue filter, when `overdue` is true.
	 *
	 * @param string|null $overdue The parameter.
	 *
	 * @return DateTime|null The instant, or null for no overdue filter.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function overdueAt(?string $overdue): ?DateTime {
		if (TaskInboxQueryReader::isTrue(value: $overdue) === false) {
			return null;
		}

		return $this->services->work->temporal->now();
	}//end overdueAt()

	/**
	 * The caller's group ids — empty without a backend, which scopes.
	 *
	 * @param string $uid The caller.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function groupIds(string $uid): array {
		$user = $this->services->platform->userSession->getUser();
		if ($this->services->platform->groupManager === null || $user === null || $user->getUID() !== $uid) {
			return [];
		}

		try {
			return $this->services->platform->groupManager->getUserGroupIds($user);
		} catch (Throwable) {
			return [];
		}
	}//end groupIds()

	/**
	 * Whether the caller is an administrator — false without a backend.
	 *
	 * @param string $uid The caller.
	 *
	 * @return boolean True only when the backend affirms it.
	 */
	private function isAdmin(string $uid): bool {
		if ($this->services->platform->groupManager === null) {
			return false;
		}

		try {
			return $this->services->platform->groupManager->isAdmin($uid);
		} catch (Throwable) {
			return false;
		}
	}//end isAdmin()
}//end class

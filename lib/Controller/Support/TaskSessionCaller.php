<?php

/**
 * The session caller of the task routes
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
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
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * Who asks the task inbox and what they ask for: the session user, their groups and admin
 * standing, the audience they form in a scope, and the criteria of their query.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskSessionCaller {

	/**
	 * Constructor.
	 *
	 * @param IUserSession          $userSession  The session.
	 * @param IGroupManager|null    $groupManager Resolves the caller's groups; null scopes to none.
	 * @param TaskTemporalProjection $temporal    The one derivation of the overdue clock instant.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groupManager,
		private readonly TaskTemporalProjection $temporal,
	) {
	}//end __construct()

	/**
	 * The acting identity, or null without a session.
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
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
	public function audienceOf(string $uid, string $scope): TaskInboxAudience {
		return new TaskInboxAudience(uid: $uid, groupIds: $this->groupIds(uid: $uid), isAdmin: $this->isAdmin(uid: $uid), scope: $scope);
	}//end audienceOf()

	/**
	 * The inbox criteria of a caller's query, or why there are none.
	 *
	 * One builder for the inbox page and for counts(), so a count is the
	 * inbox's `total` for the same query by construction.
	 *
	 * @param TaskInboxAudience $audience Who asks: the session user, their groups, admin or not, and the scope.
	 * @param ListQuery         $query    The page, filters and sort.
	 *
	 * @return TaskInboxCriteria|string The criteria, or the message for an unparseable due instant.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function criteriaFor(TaskInboxAudience $audience, ListQuery $query): TaskInboxCriteria|string {
		// The derived-overdue filter takes its clock instant from the one
		// derivation class, so filter and projection cannot disagree.
		$overdueAt = $this->overdueAt(overdue: $query->filters['overdue']);
		$window = TaskInboxQueryReader::dueWindow(dueAfter: $query->filters['dueAfter'], dueBefore: $query->filters['dueBefore']);
		if ($window['error'] !== null) {
			return (string)$window['error'];
		}

		$due = new TaskInboxDueWindow(overdueAt: $overdueAt, dueAfter: $window['after'], dueBefore: $window['before']);

		return new TaskInboxCriteria(audience: $audience, selection: TaskInboxQueryReader::selection(query: $query, due: $due));
	}//end inboxCriteria()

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

		return $this->temporal->now();
	}//end overdueAt()

	/**
	 * The caller's group ids — empty without a backend, which scopes.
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
	 * Whether the caller is an administrator — false without a backend.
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

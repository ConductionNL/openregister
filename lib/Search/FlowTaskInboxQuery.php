<?php

/**
 * OpenRegister FlowTaskInboxQuery
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Search\ISearchQuery;

/**
 * The inbox read a flow task search makes: the searcher's own inbox, open tasks first, one page of it.
 *
 * Split out of FlowTasksProvider (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-flow-task-search-never-shows-more-than-the-inbox
 */
final class FlowTaskInboxQuery {
	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager The searcher's groups.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The inbox read for this searcher and term (design D-1).
	 *
	 * @param IUser  $user The searcher.
	 * @param string $term The term.
	 *
	 * @return TaskInboxCriteria
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-flow-task-search-never-shows-more-than-the-inbox
	 */
	public function criteria(IUser $user, string $term): TaskInboxCriteria {
		return new TaskInboxCriteria(
			audience: new TaskInboxAudience(
				uid: $user->getUID(),
				groupIds: $this->groupManager->getUserGroupIds($user),
				isAdmin: false,
				scope: TaskInboxCriteria::SCOPE_ALL,
			),
			selection: new TaskInboxSelection(
				filter: new TaskInboxFilter(term: $term),
				order: new TaskInboxOrder(openFirst: true),
			),
		);
	}//end criteria()

	/**
	 * The page a search asks for: from its cursor, at most a provider page long.
	 *
	 * @param ISearchQuery $query The search.
	 *
	 * @return TaskInboxPage The page.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function page(ISearchQuery $query): TaskInboxPage {
		$offset = 0;
		$cursor = $query->getCursor();
		if (is_numeric($cursor) === true) {
			$offset = max(0, (int) $cursor);
		}

		return new TaskInboxPage(limit: max(1, min($query->getLimit(), FlowTasksProvider::PAGE_LIMIT)), offset: $offset);
	}//end page()
}//end class

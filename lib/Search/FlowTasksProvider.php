<?php

/**
 * OpenRegister FlowTasksProvider
 *
 * Nextcloud's search bar finds the flow tasks the user may see.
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

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IFilteringProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The flow tasks a user would see in their inbox, matched on title and description.
 *
 * 🔑 THE INBOX QUERY IS THE ACCESS RULE (design D-1). The provider asks
 * TaskInboxService with scope `all` and never decides visibility itself, so it
 * cannot show a task the inbox would not. An administrator is searched as
 * anyone else (`isAdmin: false`): their `all` would be the whole instance's
 * work, and the search bar lists what is theirs to do.
 *
 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
 */
class FlowTasksProvider implements IFilteringProvider {

	/**
	 * Results per page.
	 */
	public const PAGE_LIMIT = 10;

	/**
	 * The inbox query, resolved on the first search.
	 *
	 * @var TaskInboxServiceInterface|null
	 */
	private ?TaskInboxServiceInterface $inbox = null;

	/**
	 * Constructor.
	 *
	 * The inbox comes from the container on the first search, not here:
	 * Nextcloud's SearchComposer constructs every search provider registered
	 * before the one a request asks for, so every unified-search request for a
	 * later provider built the inbox and its object service (~10 ms).
	 *
	 * @param ContainerInterface         $container    Resolves the inbox query.
	 * @param IL10N                      $l10n         Translations.
	 * @param IURLGenerator              $urlGenerator The task page link and icon.
	 * @param FlowTaskInboxQuery         $query        The searcher's inbox read.
	 * @param FlowTaskEntries            $entries      One result per inbox row.
	 * @param AppDeepLinksInterface|null $deepLinks    The subject app's own task route, when it registered one (design D-3).
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urlGenerator,
		private readonly FlowTaskInboxQuery $query,
		private readonly FlowTaskEntries $entries,
		private readonly ?AppDeepLinksInterface $deepLinks = null,
	) {
	}//end __construct()

	/**
	 * The inbox query.
	 *
	 * @return TaskInboxServiceInterface The inbox.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private function inbox(): TaskInboxServiceInterface {
		return $this->inbox ??= $this->container->get(TaskInboxServiceInterface::class);
	}//end inbox()

	/**
	 * The provider id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister_flow_tasks';
	}//end getId()

	/**
	 * The section name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Tasks');
	}//end getName()

	/**
	 * Right after the objects.
	 *
	 * @param string               $route           The route.
	 * @param array<string, mixed> $routeParameters Its parameters.
	 *
	 * @return int|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		unset($route, $routeParameters);
		return 11;
	}//end getOrder()

	/**
	 * Only the term.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getSupportedFilters(): array {
		return ['term'];
	}//end getSupportedFilters()

	/**
	 * None.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getAlternateIds(): array {
		return [];
	}//end getAlternateIds()

	/**
	 * None.
	 *
	 * @return list<\OCP\Search\FilterDefinition>
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function getCustomFilters(): array {
		return [];
	}//end getCustomFilters()

	/**
	 * The matching tasks, open ones first, a page at a time.
	 *
	 * @param IUser        $user  The searcher.
	 * @param ISearchQuery $query The search.
	 *
	 * @return SearchResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult::complete/paginated is the Nextcloud search pattern
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim($query->getTerm());
		if ($term === '') {
			return SearchResult::complete($this->getName(), []);
		}

		$page  = $this->query->page(query: $query);
		$found = $this->inbox()->inbox(criteria: $this->query->criteria(user: $user, term: $term), page: $page);

		$entries = $this->entriesOf(rows: $found['results']);
		$next    = $page->offset + count($entries);
		if ($next < $found['total']) {
			return SearchResult::paginated($this->getName(), $entries, $next);
		}

		return SearchResult::complete($this->getName(), $entries);
	}//end search()

	/**
	 * One result per inbox row, each opening where its task opens.
	 *
	 * @param array<int, array<string, mixed>> $rows The inbox rows.
	 *
	 * @return array<int, \OCP\Search\SearchResultEntry> The results.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	private function entriesOf(array $rows): array {
		return array_map(
			fn (array $row) => $this->entries->entry(row: $row, link: $this->link(row: $row, uuid: (string) ($row['uuid'] ?? ''))),
			$rows
		);
	}//end entriesOf()

	/**
	 * The subject app's own task route when it registered one, else OpenRegister's task page (design D-3).
	 *
	 * A registry that cannot answer falls back to the task page: the link only
	 * decides where the task opens, and the task page checks access itself.
	 *
	 * @param array<string, mixed> $row  An inbox row.
	 * @param string               $uuid The task uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private function link(array $row, string $uuid): string {
		$url = $this->deepLink(row: $row);
		if ($url !== null && $url !== '') {
			return $url;
		}

		return $this->urlGenerator->linkToRoute('openregister.task.open', ['uuid' => $uuid]);
	}//end link()

	/**
	 * The app's own deep link for a task row, when a resolver is there and the row names its register and schema.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return string|null The link, or null when there is none.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private function deepLink(array $row): ?string {
		if ($this->deepLinks === null || self::namesNumericIds(row: $row) === false) {
			return null;
		}

		try {
			return $this->deepLinks->resolveTaskUrl(registerId: (int) $row['registerId'], schemaId: (int) $row['schemaId'], taskData: $row);
		} catch (Throwable) {
			return null;
		}
	}//end deepLink()

	/**
	 * Whether a task row names a numeric register id and schema id.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private static function namesNumericIds(array $row): bool {
		return is_numeric($row['registerId'] ?? null) === true && is_numeric($row['schemaId'] ?? null) === true;
	}//end namesNumericIds()
}//end class

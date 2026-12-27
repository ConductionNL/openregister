<?php

/**
 * TimelineEntryMapper: reads and writes the timeline entry record.
 *
 * Two reads matter here and they are not the same query. The timeline read is
 * one object, pinned first, newest next. The search read spans objects and is
 * narrowed by a list of object uuids the caller may read and by the visibility
 * the caller is entitled to, INSIDE the statement (D-1), because a filter
 * applied to a page that was already built silently shortens every page and
 * still leaks the count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Class TimelineEntryMapper.
 *
 * @method TimelineEntry insert(Entity $entity)
 * @method TimelineEntry update(Entity $entity)
 * @method TimelineEntry delete(Entity $entity)
 *
 * @template-extends QBMapper<TimelineEntry>
 *
 * @psalm-suppress PossiblyUnusedMethod
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TimelineEntryMapper extends QBMapper {
	use NotificationQueryTrait;


	/**
	 * The most entries one search statement will return.
	 *
	 * @var integer
	 */
	public const SEARCH_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'openregister_timeline_entries',
			entityClass: TimelineEntry::class
		);

	}//end __construct()

	/**
	 * One entry by its stable uuid.
	 *
	 * @param string $uuid The entry uuid.
	 *
	 * @return TimelineEntry|null The row, or null when there is none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function findByUuid(string $uuid): ?TimelineEntry {
		$found = $this->findFirstOrNull(qb: $this->selectWhereEquals(columns: ['uuid' => $uuid]));
		if ($found instanceof TimelineEntry) {
			return $found;
		}

		return null;
	}//end findByUuid()

	/**
	 * The record behind one Nextcloud comment.
	 *
	 * @param integer $commentId The comment id.
	 *
	 * @return TimelineEntry|null The row, or null when the comment has none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function findByComment(int $commentId): ?TimelineEntry {
		$found = $this->findFirstOrNull(qb: $this->selectWhereEquals(columns: ['comment_id' => $commentId]));
		if ($found instanceof TimelineEntry) {
			return $found;
		}

		return null;
	}//end findByComment()

	/**
	 * One object's timeline: pinned first, then newest.
	 *
	 * Four entries out of three hundred are the ones a colleague needs, and
	 * the sort is where that is delivered (D-4).
	 *
	 * @param string             $objectUuid   The object the entries hang on.
	 * @param ListQuery          $page         The limit and offset, and two filters: `visibility` keeps only entries
	 *                                         carrying that flag (absent or null returns every entry), `withdrawn`
	 *                                         true also returns the withdrawn entries the working timeline leaves out.
	 * @param array<int, string> $readerGroups The reader's groups: an entry that names groups is kept only for a member; none keeps none of them.
	 *
	 * @return array<int, TimelineEntry> The rows.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function findForObject(
		string $objectUuid,
		ListQuery $page = new ListQuery(limit: 50),
		array $readerGroups = [],
	): array {
		$qb = $this->selectWhereEquals(columns: ['object_uuid' => $objectUuid]);
		$this->whereAudienceAllows(qb: $qb, readerGroups: $readerGroups);
		$qb->orderBy('pinned', 'DESC')
			->addOrderBy('created', 'DESC')
			->setMaxResults($page->limit)
			->setFirstResult($page->offset ?? 0);

		$this->wherePageFilters(qb: $qb, page: $page);

		return $this->findEntities(query: $qb);
	}//end findForObject()

	/**
	 * A timeline page's two filters: only entries carrying the `visibility` asked for (none asked keeps
	 * every entry), and the withdrawn entries left out unless `withdrawn` is true.
	 *
	 * @param IQueryBuilder $qb   The query.
	 * @param ListQuery     $page The page and its filters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	private function wherePageFilters(IQueryBuilder $qb, ListQuery $page): void {
		$this->whereEqualsWhenGiven(qb: $qb, columns: ['visibility' => ($page->filters['visibility'] ?? null)]);
		if (($page->filters['withdrawn'] ?? false) !== true) {
			$this->whereNotWithdrawn(qb: $qb);
		}
	}//end wherePageFilters()

	/**
	 * Entries matching a term, across objects.
	 *
	 * The visibility predicate is part of the STATEMENT, never a filter on a
	 * page that was already built (D-1): filtering afterwards shortens every
	 * page by an unknown amount and still reports the unfiltered count.
	 *
	 * The scope's object list has three states, see {@see TimelineEntryScope}:
	 * null does not narrow, an EMPTY list returns nothing.
	 *
	 * @param TimelineSearch     $search       The term, the scope and the visibility the caller is entitled to.
	 * @param array<int, string> $readerGroups The reader's groups, see findForObject().
	 *
	 * @return array<int, TimelineEntry> The matching rows, newest first.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function searchEntries(TimelineSearch $search, array $readerGroups = []): array {
		if ($search->scope->narrowsToNothing() === true) {
			return [];
		}

		$qb = $this->termQuery(search: $search);
		$this->whereObjectIn(qb: $qb, objectUuids: $search->scope->objectUuids);
		$this->whereEqualsWhenGiven(qb: $qb, columns: ['visibility' => $search->visibility]);
		$this->whereNotWithdrawn(qb: $qb);
		$this->whereAudienceAllows(qb: $qb, readerGroups: $readerGroups);

		return $this->findOfKind(qb: $qb, kind: $search->scope->kind);
	}//end searchEntries()

	/**
	 * Entries whose message holds the search term, newest first, at most the scope's limit (1 to SEARCH_LIMIT).
	 *
	 * @param TimelineSearch $search The term and the scope's limit.
	 *
	 * @return IQueryBuilder The query, for the scope, visibility and audience to narrow.
	 */
	private function termQuery(TimelineSearch $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->iLike('message', $qb->createNamedParameter('%'.$this->db->escapeLikeParameter($search->term).'%')))
			->orderBy('created', 'DESC')
			->setMaxResults(min(max($search->scope->limit, 1), self::SEARCH_LIMIT));

		return $qb;
	}//end termQuery()

	/**
	 * Every open follow-up of a kind, across objects the caller may read.
	 *
	 * A callback nobody made is a property of the request, not of the case
	 * (D-3), so the list that answers "what is still open" spans cases.
	 *
	 * @param TimelineEntryScope $scope        The objects (null does not narrow, [] narrows to nothing), kind and page size.
	 * @param array<int, string> $readerGroups The reader's groups, see findForObject().
	 *
	 * @return array<int, TimelineEntry> The open rows, oldest first.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function findOpenFollowUps(TimelineEntryScope $scope, array $readerGroups = []): array {
		if ($scope->narrowsToNothing() === true) {
			return [];
		}

		$qb = $this->selectWhereEquals(columns: ['follow_up' => TimelineEntry::FOLLOW_UP_OPEN]);
		$qb->orderBy('created', 'ASC')
			->setMaxResults($scope->limit);

		$this->whereObjectIn(qb: $qb, objectUuids: $scope->objectUuids);
		$this->whereNotWithdrawn(qb: $qb);
		$this->whereAudienceAllows(qb: $qb, readerGroups: $readerGroups);

		return $this->findOfKind(qb: $qb, kind: $scope->kind);
	}//end findOpenFollowUps()

	/**
	 * Keep an entry that names groups only for a reader in one of them.
	 *
	 * Part of the STATEMENT, as the visibility predicate is (D-1), so a page
	 * and its count never include an entry the reader may not read. An entry
	 * stores its groups as `,a,b,`; a reader's group matches `%,group,%`.
	 *
	 * @param IQueryBuilder      $qb           The query.
	 * @param array<int, string> $readerGroups The reader's group ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function whereAudienceAllows(IQueryBuilder $qb, array $readerGroups): void {
		$allowed = [
			$qb->expr()->isNull('audience_groups'),
			$qb->expr()->eq('audience_groups', $qb->createNamedParameter('')),
		];
		foreach ($readerGroups as $group) {
			$allowed[] = $qb->expr()->like(
				'audience_groups',
				$qb->createNamedParameter('%,'.$this->db->escapeLikeParameter((string)$group).',%')
			);
		}

		$qb->andWhere($qb->expr()->orX(...$allowed));
	}//end whereAudienceAllows()

	/**
	 * Leave withdrawn entries out: they are in the record, not in the working views.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	private function whereNotWithdrawn(IQueryBuilder $qb): void {
		$qb->andWhere($qb->expr()->isNull('withdrawn_at'));
	}//end whereNotWithdrawn()

	/**
	 * Run the query, narrowed to one kind when one is given.
	 *
	 * @param IQueryBuilder $qb   The query.
	 * @param string|null   $kind The kind, or null for every kind.
	 *
	 * @return array<int, TimelineEntry> The entries.
	 */
	private function findOfKind(IQueryBuilder $qb, ?string $kind): array {
		$this->whereEqualsWhenGiven(qb: $qb, columns: ['kind' => $kind]);

		return $this->findEntities(query: $qb);
	}//end findOfKind()

	/**
	 * Drop every record for one object.
	 *
	 * @param string $objectUuid The object being emptied.
	 *
	 * @return integer The number of rows removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function deleteForObject(string $objectUuid): int {
		return (int)$this->deleteWhereEquals(columns: ['object_uuid' => $objectUuid])->executeStatement();
	}//end deleteForObject()

	/**
	 * Drop the record behind one comment.
	 *
	 * @param integer $commentId The comment being deleted.
	 *
	 * @return integer The number of rows removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function deleteForComment(int $commentId): int {
		return (int)$this->deleteWhereEquals(columns: ['comment_id' => $commentId])->executeStatement();
	}//end deleteForComment()
}//end class

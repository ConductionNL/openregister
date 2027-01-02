<?php

/**
 * OpenRegister SearchTrailMapper
 *
 * This file contains the mapper class for SearchTrail entities,
 * providing database operations and statistical queries for search analytics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTime;
use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Support\NameList;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IUserSession;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFiller;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterRun;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterConditions;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailPage;
use OCA\OpenRegister\Db\SearchTrail\CreatedRange;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailStatistics;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * SearchTrailMapper handles database operations for SearchTrail entities
 *
 * Provides comprehensive CRUD operations and statistical query methods
 * for search analytics and optimization.
 *
 * @package OCA\OpenRegister\Db
 *
 * @method SearchTrail insert(Entity $entity)
 * @method SearchTrail update(Entity $entity)
 * @method SearchTrail insertOrUpdate(Entity $entity)
 * @method SearchTrail delete(Entity $entity)
 * @method SearchTrail findEntity(IQueryBuilder $query)
 * @method list<SearchTrail> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<SearchTrail>
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     A QBMapper for a table the
 *          search-trail reporting reads through roughly thirty distinct query
 *          shapes, each a method here. Adding clearAllLogs() for the admin
 *          endpoint (which called a method that never existed) took the class
 *          from just under phpmd's 1000-line threshold to just over it.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Search trail tracking requires integration with many components
 */
class SearchTrailMapper extends QBMapper implements SearchTrailMapperInterface, SearchTrailCleanupInterface {

	/**
	 * The columns a grouped count may group by.
	 *
	 * @var array<int, string>
	 */
	private const GROUPABLE_COLUMNS = ['register', 'schema', 'user'];
	use TrailRetentionTrait;

	/**
	 * The trail this mapper holds, as its retention log messages name it.
	 *
	 * @var string
	 */
	private const TRAIL_NOUN = 'search trail';

	/**
	 * The search trail columns a filter may name.
	 *
	 * The names are in search-trail-filter-columns.json, beside this class, read through NameList.
	 */
	private const FILTER_COLUMNS_FILE = __DIR__ . '/search-trail-filter-columns.json';

	/**
	 * Constructor for SearchTrailMapper
	 *
	 * @param IDBConnection $db Database connection
	 * @param IRequest $request Request object for getting request data
	 * @param IUserSession $userSession User session for getting user information
	 * @param LoggerInterface $logger Logger
	 * @param AuditSessionDigest|null $sessionDigest Hashes the stored session id; autowired, and a trail is not written without it
	 */
	public function __construct(
		IDBConnection $db,
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?AuditSessionDigest $sessionDigest = null,
	) {
		parent::__construct(db: $db, tableName: 'openregister_search_trails', entityClass: SearchTrail::class);
	}//end __construct()

	/**
	 * Find a search trail by ID
	 *
	 * @param int $id The search trail ID
	 *
	 * @return SearchTrail The search trail entity
	 *
	 * @throws DoesNotExistException If the search trail is not found
	 * @throws MultipleObjectsReturnedException If multiple search trails are found
	 */
	#[\Override]
	public function find(int $id): SearchTrail {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find all search trails with optional filters
	 *
	 * @param ListQuery                $query    The page and its sort; unbounded for every row.
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return SearchTrail[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\SearchTrail>
	 */
	#[\Override]
	public function findAll(ListQuery $query, SearchTrailCriteria|null $criteria = null): array {
		$page = new SearchTrailPage(limit: $query->limitOrNull(), offset: $query->offset, sort: $query->sort);
		return $this->findMatching(criteria: ($criteria ?? new SearchTrailCriteria()), page: $page);
	}//end findAll()

	/**
	 * One ordered window of the trails matching the criteria.
	 *
	 * @param SearchTrailCriteria $criteria What the trails must match.
	 * @param SearchTrailPage     $page     The order and the window.
	 *
	 * @return SearchTrail[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\SearchTrail>
	 */
	private function findMatching(SearchTrailCriteria $criteria, SearchTrailPage $page): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName());

		$this->applyCriteria(qb: $qb, criteria: $criteria);

		$this->applySort(qb: $qb, sort: $page->sort);

		$this->applyPaging(qb: $qb, page: $page);

		return $this->findEntities(query: $qb);
	}//end findMatching()

	/**
	 * Order by the requested fields, or newest first when none are requested.
	 *
	 * @param IQueryBuilder $qb   The query.
	 * @param array         $sort Field to direction.
	 *
	 * @return void
	 */
	private function applySort(IQueryBuilder $qb, array $sort): void {
		if (empty($sort) === true) {
			$qb->orderBy('created', 'DESC');
			return;
		}

		foreach ($sort as $field => $direction) {
			// NC 35 types addOrderBy() as (string|..., string|SortDirection|null):
			// an int key (a list-shaped sort) or a non-string direction is a
			// TypeError there, so both are normalised here.
			$qb->addOrderBy((string)$field, $this->normaliseSortDirection(direction: $direction));
		}
	}//end applySort()

	/**
	 * Apply a limit and an offset, each only when given.
	 *
	 * @param IQueryBuilder   $qb   The query.
	 * @param SearchTrailPage $page The limit and the offset.
	 *
	 * @return void
	 */
	private function applyPaging(IQueryBuilder $qb, SearchTrailPage $page): void {
		if ($page->limit !== null) {
			$qb->setMaxResults($page->limit);
		}

		if ($page->offset !== null) {
			$qb->setFirstResult($page->offset);
		}
	}//end applyPaging()

	/**
	 * Apply the column filters, the search term and the created window.
	 *
	 * @param IQueryBuilder       $qb       The query.
	 * @param SearchTrailCriteria $criteria What the trails must match.
	 *
	 * @return void
	 */
	private function applyCriteria(IQueryBuilder $qb, SearchTrailCriteria $criteria): void {
		$this->applyFilters(qb: $qb, filters: $criteria->filters);

		$this->filterBySearchTerm(qb: $qb, search: $criteria->search);

		$this->filterByCreated(qb: $qb, range: [$criteria->from, $criteria->to]);
	}//end applyCriteria()

	/**
	 * Count search trails with optional filters
	 *
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return int Number of matching search trails
	 */
	#[\Override]
	public function count(SearchTrailCriteria|null $criteria = null): int {
		$qb = $this->db->getQueryBuilder();

		$qb->select($qb->func()->count('*'))
			->from($this->getTableName());

		$this->applyCriteria(qb: $qb, criteria: ($criteria ?? new SearchTrailCriteria()));

		$result = $qb->executeQuery();
		$count = $result->fetchOne();
		$result->closeCursor();

		return (int)$count;
	}//end count()

	/**
	 * Count search trails per value of a column, largest first, in one grouped query.
	 *
	 * @param string                   $column   The column to group by: `register`, `schema` or `user`.
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return array<string, int> The count per value; an entry without a value is keyed by an empty string.
	 *
	 * @throws InvalidArgumentException When the column is not one a search trail count may group by.
	 */
	#[\Override]
	public function countGrouped(string $column, SearchTrailCriteria|null $criteria = null): array {
		if (in_array($column, self::GROUPABLE_COLUMNS, true) === false) {
			throw new InvalidArgumentException(sprintf('A search trail count groups by one of: %s', implode(', ', self::GROUPABLE_COLUMNS)));
		}

		$result = $this->groupedQuery(column: $column, criteria: ($criteria ?? new SearchTrailCriteria()))->executeQuery();
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$key = (string)($row[$column] ?? '');
			$counts[$key] = (($counts[$key] ?? 0) + (int)$row['total']);
		}

		$result->closeCursor();

		return $counts;
	}//end countGrouped()

	/**
	 * The grouped count query on one column: a total per value, largest first, then by value.
	 *
	 * @param string              $column   A column from GROUPABLE_COLUMNS.
	 * @param SearchTrailCriteria $criteria Filters, search term and created window.
	 *
	 * @return IQueryBuilder
	 */
	private function groupedQuery(string $column, SearchTrailCriteria $criteria): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select($column)
			->selectAlias($qb->func()->count('*'), 'total')
			->from($this->getTableName())
			->groupBy($column)
			->orderBy('total', 'DESC')
			->addOrderBy($column, 'ASC');

		$this->applyCriteria(qb: $qb, criteria: $criteria);

		return $qb;
	}//end groupedQuery()

	/**
	 * Create a new search trail entry
	 *
	 * @param array              $searchQuery The search query parameters.
	 * @param SearchTrailOutcome $outcome     The finished outcome values of the search.
	 *
	 * @return SearchTrail The created search trail entity
	 */
	#[\Override]
	public function createSearchTrail(array $searchQuery, SearchTrailOutcome $outcome): SearchTrail {
		$searchTrail = new SearchTrail();
		$searchTrail->setResultCount($outcome->resultCount);
		$searchTrail->setTotalResults($outcome->totalResults);
		$searchTrail->setExecutionType($outcome->executionType);
		$searchTrail->setResponseTime($outcome->responseTime);
		return $this->recordSearch(searchTrail: $this->stamped(searchTrail: $searchTrail), searchQuery: $searchQuery);
	}//end createSearchTrail()

	/**
	 * The trail with a fresh uuid and the current moment as its creation time.
	 *
	 * @param SearchTrail $searchTrail The unsaved trail.
	 *
	 * @return SearchTrail The same trail.
	 */
	private function stamped(SearchTrail $searchTrail): SearchTrail {
		$searchTrail->setUuid(Uuid::v4()->toRfc4122());
		$searchTrail->setCreated(new DateTime());
		return $searchTrail;
	}//end stamped()

	/**
	 * Complete a stamped trail with the search, the request and the user, size it and insert it.
	 *
	 * @param SearchTrail $searchTrail The trail with its uuid, timing and outcome set.
	 * @param array       $searchQuery The search query parameters.
	 *
	 * @return SearchTrail The created search trail entity
	 */
	private function recordSearch(SearchTrail $searchTrail, array $searchQuery): SearchTrail {
		// Set the search parameters, the request information and the user information.
		(new SearchTrailFiller(
			request: $this->request,
			userSession: $this->userSession,
			sessionDigest: ($this->sessionDigest ?? throw new LogicException('The search trail mapper needs the session digest to store a session.'))
		))->fill(searchTrail: $searchTrail, query: $searchQuery);

		// Calculate and set the size of the search trail entry, with a minimum default of 14 bytes.
		$serializedSize = strlen(serialize($searchTrail->jsonSerialize()));
		$searchTrail->setSize(max($serializedSize, 14));

		return $this->insert(entity: $searchTrail);
	}//end recordSearch()

	/**
	 * Get search statistics for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int)[] Array of search statistics
	 *
	 * @psalm-return array{total_searches: int, total_results: int,
	 *     avg_results_per_search: float, avg_response_time: float,
	 *     non_empty_searches: int}
	 */
	#[\Override]
	public function getSearchStatistics(?DateTime $from = null, ?DateTime $to = null): array {
		return $this->statistics()->summary(range: new CreatedRange(from: $from, to: $to));
	}//end getSearchStatistics()

	/**
	 * Get most popular search terms
	 *
	 * @param int          $limit Maximum number of terms to return
	 * @param CreatedRange $range The created window; either end may be open
	 *
	 * @return (float|int|mixed)[][] Array of popular search terms with counts
	 *
	 * @psalm-return array<array{term: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	#[\Override]
	public function getPopularSearchTerms(int $limit = 10, CreatedRange $range = new CreatedRange()): array {
		return $this->statistics()->popularTerms(limit: $limit, range: $range);
	}//end getPopularSearchTerms()

	/**
	 * Get search activity by time period
	 *
	 * @param string       $interval Time interval ('hour', 'day', 'week', 'month')
	 * @param CreatedRange $range    The created window; either end may be open
	 *
	 * @return (float|int|mixed)[][] Array of search activity by time period
	 *
	 * @psalm-return array<array{period: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	#[\Override]
	public function getSearchActivityByTime(string $interval = 'day', CreatedRange $range = new CreatedRange()): array {
		return $this->statistics()->activityByTime(interval: $interval, range: $range);
	}//end getSearchActivityByTime()

	/**
	 * Get search statistics by register and schema
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int|mixed)[][] Array of search statistics by register and schema
	 *
	 * @psalm-return array<array{register: mixed, schema: mixed,
	 *     register_uuid: mixed, schema_uuid: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	#[\Override]
	public function getSearchStatisticsByRegisterSchema(?DateTime $from = null, ?DateTime $to = null): array {
		return $this->statistics()->byRegisterSchema(range: new CreatedRange(from: $from, to: $to));
	}//end getSearchStatisticsByRegisterSchema()

	/**
	 * Get user agent statistics
	 *
	 * @param int          $limit Maximum number of user agents to return
	 * @param CreatedRange $range The created window; either end may be open
	 *
	 * @return (float|int|mixed)[][] Array of user agent statistics
	 *
	 * @psalm-return array<array{user_agent: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	#[\Override]
	public function getUserAgentStatistics(int $limit = 10, CreatedRange $range = new CreatedRange()): array {
		return $this->statistics()->userAgents(limit: $limit, range: $range);
	}//end getUserAgentStatistics()

	/**
	 * Get count of unique search terms for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return int Number of unique search terms
	 *
	 * @psalm-return int<0, max>
	 */
	#[\Override]
	public function getUniqueSearchTermsCount(?DateTime $from = null, ?DateTime $to = null): int {
		return $this->statistics()->distinctCount(column: 'search_term', range: new CreatedRange(from: $from, to: $to));
	}//end getUniqueSearchTermsCount()

	/**
	 * Get count of unique users for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return int Number of unique users
	 *
	 * @psalm-return int<0, max>
	 */
	#[\Override]
	public function getUniqueUsersCount(?DateTime $from = null, ?DateTime $to = null): int {
		return $this->statistics()->distinctCount(column: 'user', range: new CreatedRange(from: $from, to: $to));
	}//end getUniqueUsersCount()

	/**
	 * Get average searches per session for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return float Average searches per session
	 */
	#[\Override]
	public function getAverageSearchesPerSession(?DateTime $from = null, ?DateTime $to = null): float {
		return $this->statistics()->searchesPerSession(range: new CreatedRange(from: $from, to: $to));
	}//end getAverageSearchesPerSession()

	/**
	 * Get average object views per session for the given time period
	 *
	 * This method queries the audit trail table to count 'read' actions per session
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return float Average object views per session
	 */
	#[\Override]
	public function getAverageObjectViewsPerSession(?DateTime $from = null, ?DateTime $to = null): float {
		return $this->statistics()->objectViewsPerSession(range: new CreatedRange(from: $from, to: $to));
	}//end getAverageObjectViewsPerSession()

	/**
	 * Clear expired search trail logs from the database
	 *
	 * This method deletes all search trail logs that have expired (i.e., their 'expires' date is
	 * earlier than the current date and time) and have the 'expires' column set. This helps maintain
	 * database performance by removing old log entries that are no longer needed.
	 *
	 * @return bool True if any logs were deleted, false otherwise
	 *
	 * @throws \Exception Database operation exceptions
	 */
	#[\Override]
	public function clearLogs(): bool {
		try {
			// Get the query builder for database operations.
			$qb = $this->db->getQueryBuilder();

			// Build the delete query to remove expired search trail logs that have the 'expires' column set.
			$qb->delete($this->getTableName())
				->where($qb->expr()->isNotNull('expires'))
				->andWhere($qb->expr()->lt('expires', $qb->createFunction('CURRENT_TIMESTAMP')));

			// Execute the query and get the number of affected rows.
			$result = $qb->executeStatement();

			// Return true if any rows were affected (i.e., any logs were deleted).
			return $result > 0;
		} catch (\Exception $e) {
			$this->rethrowLogged(failure: 'clear expired ' . self::TRAIL_NOUN . ' logs', exception: $e);
		}//end try
	}//end clearLogs()

	/**
	 * Match a search term against the search term, request uri and user agent.
	 *
	 * @param IQueryBuilder $qb     The query to narrow.
	 * @param string|null   $search The term, or null for no condition.
	 *
	 * @return void
	 */
	private function filterBySearchTerm(IQueryBuilder $qb, ?string $search): void {
		if ($search === null) {
			return;
		}

		$like = fn (string $column): string => $qb->expr()->like($column, $qb->createNamedParameter('%' . $search . '%'));
		$qb->andWhere($qb->expr()->orX($like('search_term'), $like('request_uri'), $like('user_agent')));
	}//end filterBySearchTerm()

	/**
	 * The aggregate reads over this mapper's table.
	 *
	 * @return SearchTrailStatistics
	 */
	private function statistics(): SearchTrailStatistics {
		return new SearchTrailStatistics(db: $this->db, table: $this->getTableName());
	}//end statistics()

	/**
	 * Narrow a query to rows created within a range; a null bound is open.
	 *
	 * @param IQueryBuilder                     $qb    The query to narrow.
	 * @param array{0: ?DateTime, 1: ?DateTime} $range The from and to moments.
	 *
	 * @return void
	 */
	private function filterByCreated(IQueryBuilder $qb, array $range): void {
		$this->statistics()->filterByCreated(qb: $qb, range: $range);
	}//end filterByCreated()

	/**
	 * Apply filters to the query builder
	 *
	 * Keys starting with an underscore and keys that are not a search trail
	 * column are skipped.
	 *
	 * @param IQueryBuilder $qb      The query builder
	 * @param array         $filters The filters to apply
	 *
	 * @return void
	 */
	private function applyFilters(IQueryBuilder $qb, array $filters): void {
		foreach ($filters as $field => $value) {
			if (str_starts_with($field, '_') === true || in_array($field, NameList::read(file: self::FILTER_COLUMNS_FILE)) === false) {
				continue;
			}

			(new SearchTrailFilterConditions())->apply(run: new SearchTrailFilterRun(qb: $qb, field: $field), value: $value);
		}
	}//end applyFilters()

	/**
	 * Normalise a caller-supplied sort direction to 'ASC' or 'DESC'.
	 *
	 * NC 35 types IQueryBuilder::addOrderBy()'s direction as
	 * string|SortDirection|null, so a non-string value is a TypeError there.
	 * Anything that is not a case-insensitive 'DESC' sorts ascending.
	 *
	 * @param mixed $direction The requested direction
	 *
	 * @return string 'ASC' or 'DESC'
	 */
	private function normaliseSortDirection(mixed $direction): string {
		if (is_string($direction) === true && strtoupper($direction) === 'DESC') {
			return 'DESC';
		}

		return 'ASC';
	}//end normaliseSortDirection()
}//end class

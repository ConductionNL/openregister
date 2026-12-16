<?php

/**
 * OpenRegister Endpoint Log Mapper
 *
 * Mapper for EndpointLog entities to handle database operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * EndpointLogMapper handles database operations for EndpointLog entities
 *
 * Mapper for EndpointLog entities to handle database operations for endpoint
 * execution logs. Provides methods for querying logs by endpoint, retrieving
 * statistics, and managing log entries.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @method EndpointLog insert(Entity $entity)
 * @method EndpointLog update(Entity $entity)
 * @method EndpointLog insertOrUpdate(Entity $entity)
 * @method EndpointLog delete(Entity $entity)
 * @method EndpointLog findEntity(IQueryBuilder $query)
 * @method EndpointLog[] findAll(int|null $limit=null, int|null $offset=null)
 * @method list<EndpointLog> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<EndpointLog>
 */
class EndpointLogMapper extends QBMapper implements EndpointLogMapperInterface {
	use FindAllNewestFirstTrait;

	/**
	 * Constructor
	 *
	 * Initializes mapper with database connection.
	 * Calls parent constructor to set up base mapper functionality.
	 *
	 * @param IDBConnection $db Database connection
	 *
	 * @return void
	 */
	public function __construct(IDBConnection $db) {
		// Call parent constructor to initialize base mapper with table name and entity class.
		parent::__construct(db: $db, tableName: 'openregister_endpoint_logs', entityClass: EndpointLog::class);
	}//end __construct()

	/**
	 * Find logs by endpoint ID
	 *
	 * Retrieves all execution logs for a specific endpoint with optional pagination.
	 * Results are ordered by creation date descending (newest first).
	 *
	 * @param int $endpointId Endpoint ID to filter logs by
	 * @param int|null $limit Maximum number of results to return (null = no limit)
	 * @param int|null $offset Starting offset for pagination (null = no offset)
	 *
	 * @return EndpointLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\EndpointLog>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-per-entity-statistics-and-endpoint-delivery-log-api
	 */
	#[\Override]
	public function findByEndpoint(int $endpointId, ?int $limit = null, ?int $offset = null): array {
		return $this->findByEndpoints(endpointIds: [$endpointId], query: self::page(limit: $limit, offset: $offset));
	}//end findByEndpoint()

	/**
	 * The number of logs findByEndpoints() lists unbounded, counted in the database.
	 *
	 * @param int[] $endpointIds Endpoint IDs; an empty list matches nothing
	 *
	 * @return int The number of logs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.1
	 */
	#[\Override]
	public function countByEndpoints(array $endpointIds): int {
		if ($endpointIds === []) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*)'))
			->from($this->getTableName())
			->where($this->endpointIdIn(qb: $qb, endpointIds: $endpointIds));

		$result = $qb->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countByEndpoints()

	/**
	 * The condition that matches the logs of any of the given endpoints.
	 *
	 * @param IQueryBuilder $qb          The query the condition is for; it binds the ids.
	 * @param int[]         $endpointIds The endpoint ids, at least one.
	 *
	 * @return string The condition.
	 */
	private function endpointIdIn(IQueryBuilder $qb, array $endpointIds): string {
		return $qb->expr()->in(
			'endpoint_id',
			$qb->createNamedParameter(array_values($endpointIds), IQueryBuilder::PARAM_INT_ARRAY)
		);
	}//end endpointIdIn()

	/**
	 * Find logs of any of the given endpoints, newest first
	 *
	 * @param int[]     $endpointIds Endpoint IDs to filter logs by; an empty list matches nothing
	 * @param ListQuery $query       The page; unbounded for no limit, a null offset for none
	 *
	 * @return EndpointLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\EndpointLog>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-per-entity-statistics-and-endpoint-delivery-log-api
	 */
	public function findByEndpoints(array $endpointIds, ListQuery $query): array {
		if ($endpointIds === []) {
			return [];
		}

		// Step 1: Get query builder instance.
		$qb = $this->db->getQueryBuilder();

		// Step 2: Build SELECT query with endpoint ID filter.
		$qb->select('*')
			->from($this->getTableName())
			->where($this->endpointIdIn(qb: $qb, endpointIds: $endpointIds))
			->orderBy('created', 'DESC');

		// Step 3: Apply pagination: a limit and an offset, each only when given.
		$this->applyPaging(qb: $qb, query: $query);

		// Step 4: Execute query and return entities.
		return $this->findEntities(query: $qb);
	}//end findByEndpoints()

	/**
	 * Apply a limit and an offset, each only when given.
	 *
	 * @param IQueryBuilder $qb    The query.
	 * @param ListQuery     $query The page: unbounded for no limit, a null offset for none.
	 *
	 * @return void
	 */
	private function applyPaging(IQueryBuilder $qb, ListQuery $query): void {
		$limit = $query->limitOrNull();
		if ($limit !== null) {
			$qb->setMaxResults($limit);
		}

		if ($query->offset !== null) {
			$qb->setFirstResult($query->offset);
		}
	}//end applyPaging()

	/**
	 * The listing of a limit and an offset, each optional.
	 *
	 * @param int|null $limit  Maximum rows, or null for no limit.
	 * @param int|null $offset Rows to skip, or null for none.
	 *
	 * @return ListQuery The page.
	 */
	private static function page(?int $limit, ?int $offset): ListQuery {
		return new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset);
	}//end page()

	/**
	 * One page of logs, and their total, of the given visible endpoints or of one of them
	 *
	 * @param EndpointLogScope $scope The endpoints the caller can see, optionally narrowed to one
	 * @param ListQuery        $query The page; unbounded for no limit, a null offset for none
	 *
	 * @return array{0: list<EndpointLog>, 1: int<0, max>} The page and the total; empty when the endpoint is not visible
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-per-entity-statistics-and-endpoint-delivery-log-api
	 */
	#[\Override]
	public function findPageWithin(EndpointLogScope $scope, ListQuery $query): array {
		return $this->findPage(endpointIds: $scope->endpointIds(), query: $query);
	}//end findPageWithin()

	/**
	 * One page of logs, and their total, of the given endpoints
	 *
	 * @param int[]     $endpointIds The endpoints; an empty list matches nothing
	 * @param ListQuery $query       The page; unbounded for no limit, a null offset for none
	 *
	 * @return array{0: list<EndpointLog>, 1: int<0, max>} The page and the total
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-per-entity-statistics-and-endpoint-delivery-log-api
	 */
	#[\Override]
	public function findPage(array $endpointIds, ListQuery $query): array {
		return [
			$this->findByEndpoints(endpointIds: $endpointIds, query: $query),
			$this->countByEndpoints(endpointIds: $endpointIds),
		];
	}//end findPage()

	/**
	 * Find a single log by ID
	 *
	 * Retrieves endpoint log entry by ID. Throws exception if log not found.
	 *
	 * @param int $id Log ID to find
	 *
	 * @return EndpointLog The found endpoint log entity
	 *
	 * @throws DoesNotExistException If log entry not found
	 * @throws MultipleObjectsReturnedException If multiple log entries found (should not happen)
	 */
	public function find($id): EndpointLog {
		// Step 1: Get query builder instance.
		$qb = $this->db->getQueryBuilder();

		// Step 2: Build SELECT query with ID filter.
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		// Step 3: Execute query and return single entity.
		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Get statistics for endpoint logs
	 *
	 * @param int|null $endpointId Optional endpoint ID to filter statistics
	 *
	 * @return int[]
	 *
	 * @phpstan-return array<string, int>
	 *
	 * @psalm-return array{total: int, success: int, failed: int}
	 */
	#[\Override]
	public function getStatistics(?int $endpointId = null): array {
		$total   = $this->countLogs(endpointId: $endpointId);
		$success = $this->countSuccessful(endpointId: $endpointId);

		return [
			'total'   => $total,
			'success' => $success,
			'failed'  => $total - $success,
		];
	}//end getStatistics()

	/**
	 * Count the logs, of one endpoint or of all.
	 *
	 * @param int|null $endpointId The endpoint, null for all.
	 *
	 * @return int The number of logs.
	 */
	private function countLogs(?int $endpointId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'total'))
			->from($this->getTableName());

		if ($endpointId !== null) {
			$qb->where($qb->expr()->eq('endpoint_id', $qb->createNamedParameter($endpointId, IQueryBuilder::PARAM_INT)));
		}

		return $this->fetchCount(qb: $qb, alias: 'total');
	}//end countLogs()

	/**
	 * Count the logs with a 2xx status code, of one endpoint or of all.
	 *
	 * @param int|null $endpointId The endpoint, null for all.
	 *
	 * @return int The number of successful logs.
	 */
	private function countSuccessful(?int $endpointId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'success'))
			->from($this->getTableName())
			->where($qb->expr()->gte('status_code', $qb->createNamedParameter(200, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lt('status_code', $qb->createNamedParameter(300, IQueryBuilder::PARAM_INT)));

		if ($endpointId !== null) {
			$qb->andWhere($qb->expr()->eq('endpoint_id', $qb->createNamedParameter($endpointId, IQueryBuilder::PARAM_INT)));
		}

		return $this->fetchCount(qb: $qb, alias: 'success');
	}//end countSuccessful()

	/**
	 * Run a count query and read its one value.
	 *
	 * @param IQueryBuilder $qb    The count query.
	 * @param string        $alias The alias of the counted column.
	 *
	 * @return int The count, 0 when the query returned no row.
	 */
	private function fetchCount(IQueryBuilder $qb, string $alias): int {
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		return (int)($row[$alias] ?? 0);
	}//end fetchCount()
}//end class

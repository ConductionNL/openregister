<?php

/**
 * OpenRegister Agent Mapper
 *
 * This file contains the AgentMapper class for database operations on agents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mapper
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Mcp\Db;

use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTime;
use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCA\OpenRegister\Event\AgentCreatedEvent;
use OCA\OpenRegister\Event\AgentDeletedEvent;
use OCA\OpenRegister\Event\AgentUpdatedEvent;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Kernel\Contracts\Value\AgentAudience;

/**
 * Class AgentMapper
 *
 * Mapper for Agent entities with multi-tenancy and RBAC support.
 *
 * @package OCA\OpenRegister\Db
 *
 * @template-extends QBMapper<Agent>
 * @method Agent insert(Entity $entity)
 * @method Agent update(Entity $entity)
 * @method Agent insertOrUpdate(Entity $entity)
 * @method Agent delete(Entity $entity)
 * @method Agent find(int|string $id)
 * @method Agent findEntity(IQueryBuilder $query)
 * @method list<Agent> findEntities(IQueryBuilder $query)
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AgentMapper extends QBMapper implements AgentMapperInterface {
	/**
	 * Multi-tenancy and RBAC checks, bound to this table (Core's port).
	 *
	 * @var MapperTenancyInterface
	 */
	private MapperTenancyInterface $tenancy;

	/**
	 * Event dispatcher for dispatching agent events
	 *
	 * @var IEventDispatcher
	 */
	private IEventDispatcher $eventDispatcher;

	/**
	 * Constructor
	 *
	 * @param AgentMapperPlatform    $platform Database connection and event dispatcher
	 * @param MapperTenancyInterface $tenancy  Multi-tenancy and RBAC checks (Core's port)
	 */
	public function __construct(
		AgentMapperPlatform $platform,
		MapperTenancyInterface $tenancy,
	) {
		parent::__construct(db: $platform->db, tableName: 'openregister_agents', entityClass: Agent::class);
		$this->eventDispatcher = $platform->eventDispatcher;
		// No app config and no logger: this mapper never handed the trait either, so the port gets none.
		$this->tenancy = $tenancy->forTable(tableName: 'openregister_agents');
	}//end __construct()

	/**
	 * Find an agent by its ID
	 *
	 * @param int $id Agent ID
	 *
	 * @return Agent The agent entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 */
	#[\Override]
	public function find(int $id): Agent {
		return $this->findOneBy(column: 'id', value: $id);
	}//end find()

	/**
	 * Find an agent by its UUID
	 *
	 * @param string $uuid Agent UUID
	 *
	 * @return Agent The agent entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 */
	#[\Override]
	public function findByUuid(string $uuid): Agent {
		return $this->findOneBy(column: 'uuid', value: $uuid);
	}//end findByUuid()

	/**
	 * Find the one agent whose column holds the value, inside the active organisation.
	 *
	 * Checks the read permission first. NULL organisation stays allowed for
	 * legacy and global agents. An int value binds as an integer, anything
	 * else as a string.
	 *
	 * @param string     $column The column to match.
	 * @param int|string $value  The value to match.
	 *
	 * @return Agent The agent entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 */
	private function findOneBy(string $column, int|string $value): Agent {
		$this->tenancy->verifyRbacPermission(action: 'read', entityType: 'agent');

		$type = IQueryBuilder::PARAM_STR;
		if (is_int($value) === true) {
			$type = IQueryBuilder::PARAM_INT;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)));

		$this->tenancy->applyOrganisationScope(qb: $qb, options: new OrganisationFilterOptions(columnName: 'organisation', allowNullOrg: true));

		return $this->findEntity(query: $qb);
	}//end findOneBy()

	/**
	 * Find agents accessible by a user in an organisation
	 *
	 * Filters agents based on:
	 * - Agents in the organisation
	 * - Non-private agents (is_private = false)
	 * - Private agents owned by the user
	 * - Private agents where user is invited
	 *
	 * @param AgentAudience $audience The organisation and, for access filtering, the user (null = no filtering)
	 * @param ListQuery     $page     The limit and offset.
	 *
	 * @return (Agent|OCA\OpenRegister\Mcp\Db\Agent)[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	#[\Override]
	public function findByOrganisation(AgentAudience $audience, ListQuery $page): array {
		$this->tenancy->verifyRbacPermission(action: 'read', entityType: 'agent');
		$query = $this->organisationPage(
			organisationUuid: $audience->organisationUuid,
			page: new QueryPage(limit: $page->limitOrNull(), offset: $page->offset)
		);
		// Without a user every agent in the organisation is returned; with one, only those it may access.
		return $this->filterByUserAccess(agents: $this->findEntities(query: $query), userId: $audience->userId);
	}//end findByOrganisation()

	/**
	 * The newest-first page of one organisation's agents.
	 *
	 * @param string    $organisationUuid Organisation UUID.
	 * @param QueryPage $page             The limit and offset.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function organisationPage(string $organisationUuid, QueryPage $page): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('organisation', $qb->createNamedParameter($organisationUuid, IQueryBuilder::PARAM_STR)));
		$page->applyTo(qb: $qb);
		$qb->orderBy('created', 'DESC');

		return $qb;
	}//end organisationPage()

	/**
	 * Filter agents by user access rights
	 *
	 * @param Agent[]     $agents Array of agents to filter
	 * @param string|null $userId User ID, or null to keep every agent
	 *
	 * @return Agent[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	private function filterByUserAccess(array $agents, ?string $userId): array {
		if ($userId === null) {
			return $agents;
		}

		$accessible = [];

		foreach ($agents as $agent) {
			if ($this->canUserAccessAgent(agent: $agent, userId: $userId) === true) {
				$accessible[] = $agent;
			}
		}

		return $accessible;
	}//end filterByUserAccess()

	/**
	 * Check if user can access an agent
	 *
	 * Access rules:
	 * - Non-private agents: anyone in the organisation can access
	 * - Private agents: only owner or invited users can access
	 *
	 * @param Agent $agent Agent entity
	 * @param string $userId User ID
	 *
	 * @return bool True if user can access
	 */
	#[\Override]
	public function canUserAccessAgent(Entity $agent, string $userId): bool {
		// Non-private agents are accessible to all users in the organisation.
		if ($agent->getIsPrivate() === false || $agent->getIsPrivate() === null) {
			return true;
		}

		// Owner always has access.
		if ($agent->getOwner() === $userId) {
			return true;
		}

		// Check if user is invited.
		if ($agent->hasInvitedUser($userId) === true) {
			return true;
		}

		return false;
	}//end canUserAccessAgent()

	/**
	 * Check if user can modify an agent
	 *
	 * Modification rules:
	 * - Only the owner can modify the agent
	 *
	 * @param Agent $agent Agent entity
	 * @param string $userId User ID
	 *
	 * @return bool True if user can modify
	 */
	#[\Override]
	public function canUserModifyAgent(Entity $agent, string $userId): bool {
		return $agent->getOwner() === $userId;
	}//end canUserModifyAgent()

	/**
	 * Find all agents with optional filters
	 *
	 * Takes main's ListQuery, or the release's limit, offset, filters and order, by name or by
	 * position (an int in the first slot); a ListQuery wins.
	 *
	 * @param ListQuery|int|null $query   The limit (ListQuery::unbounded() for none), offset, filter criteria and order; an int here is the
	 *                                    release's positional `$limit`.
	 * @param int|null           $offset  Offset for pagination.
	 * @param array|null         $filters Filter criteria.
	 * @param array|null         $order   Order by criteria.
	 * @param int|null           $limit   Maximum number of results; null for every agent.
	 *
	 * @return Agent[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	#[\Override]
	public function findAll(
		ListQuery|int|null $query = null,
		int|null $offset = null,
		array|null $filters = [],
		array|null $order = [],
		int|null $limit = null,
	): array {
		$query = self::listQueryOf(query: $query, positional: ['offset' => $offset, 'filters' => $filters, 'order' => $order, 'limit' => $limit]);
		$this->tenancy->verifyRbacPermission(action: 'read', entityType: 'agent');
		$qb = $this->filteredQuery(filters: $query->filters, order: $query->sort);
		(new QueryPage(limit: $query->limitOrNull(), offset: $query->offset))->applyTo(qb: $qb);
		return $this->findInOrganisation(qb: $qb);
	}//end findAll()

	/**
	 * The ListQuery findAll() reads: the one given, else one from the release's
	 * positional arguments. An int in the first slot is the positional `$limit`
	 * and wins over a `$limit` passed by name.
	 *
	 * @param ListQuery|int|null   $query      The ListQuery, the positional limit, or null.
	 * @param array<string, mixed> $positional The offset, filters, order and limit arguments.
	 *
	 * @return ListQuery The query.
	 */
	private static function listQueryOf(ListQuery|int|null $query, array $positional): ListQuery {
		if ($query instanceof ListQuery) {
			return $query;
		}

		return new ListQuery(
			limit: ($query ?? $positional['limit'] ?? ListQuery::UNBOUNDED),
			offset: $positional['offset'],
			filters: ($positional['filters'] ?? []),
			sort: ($positional['order'] ?? [])
		);
	}//end listQueryOf()

	/**
	 * An agent query with the filters and order applied.
	 *
	 * @param array|null $filters Filter criteria.
	 * @param array|null $order   Field to direction.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function filteredQuery(?array $filters, ?array $order): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->tableName);

		$this->applyAgentFilters(qb: $qb, filters: $filters);
		$this->applyAgentOrder(qb: $qb, order: $order);

		return $qb;
	}//end filteredQuery()

	/**
	 * Run an agent query inside the active organisation.
	 *
	 * NULL organisation stays allowed for legacy and global agents.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return Agent[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	private function findInOrganisation(IQueryBuilder $qb): array {
		$this->tenancy->applyOrganisationScope(qb: $qb, options: new OrganisationFilterOptions(columnName: 'organisation', allowNullOrg: true));

		return $this->findEntities(query: $qb);
	}//end findInOrganisation()

	/**
	 * Order an agent read by the given fields, or newest first when none are given.
	 *
	 * NC 35 types addOrderBy() as (string|..., string|SortDirection|null): an
	 * int key (a list-shaped sort) or a non-string direction is a TypeError
	 * there, so both are normalised here.
	 *
	 * @param IQueryBuilder $qb    The builder to order.
	 * @param array|null    $order Field to direction.
	 *
	 * @return void
	 */
	private function applyAgentOrder(IQueryBuilder $qb, ?array $order): void {
		if (empty($order) === true) {
			$qb->orderBy('created', 'DESC');
			return;
		}

		foreach ($order as $field => $direction) {
			$qb->addOrderBy((string)$field, $this->normaliseSortDirection(direction: $direction));
		}
	}//end applyAgentOrder()

	/**
	 * Insert a new agent
	 *
	 * @param Agent $entity Agent entity to insert
	 *
	 * @return Agent The inserted agent with updated ID
	 * @throws \Exception If user doesn't have create permission
	 */
	#[\Override]
	public function insert(Entity $entity): Agent {
		// Verify RBAC permission to create.
		$this->tenancy->verifyRbacPermission(
			action: 'create',
			entityType: 'agent'
		);

		/*
		 * @var Agent $entity
		 */

		if ($entity instanceof Agent) {
			$this->stampNewAgent(agent: $entity);
		}

		// Auto-set organisation from active session.
		$this->tenancy->setOrganisationOnCreate(entity: $entity);

		$entity = parent::insert(entity: $entity);

		// Dispatch creation event.
		$this->eventDispatcher->dispatchTyped(new AgentCreatedEvent(agent: $entity));

		return $entity;
	}//end insert()

	/**
	 * Give a new agent a UUID and its created and updated times, where they are not set yet.
	 *
	 * @param Agent $agent The agent about to be inserted.
	 *
	 * @return void
	 */
	private function stampNewAgent(Agent $agent): void {
		$uuid = $agent->getUuid();
		if ($uuid === null || trim($uuid) === '') {
			$agent->setUuid(\Symfony\Component\Uid\Uuid::v4()->toRfc4122());
		}

		if ($agent->getCreated() === null) {
			$agent->setCreated(new DateTime());
		}

		if ($agent->getUpdated() === null) {
			$agent->setUpdated(new DateTime());
		}
	}//end stampNewAgent()

	/**
	 * Update an existing agent
	 *
	 * @param Agent $entity Agent entity to update
	 *
	 * @return Agent The updated agent
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 */
	#[\Override]
	public function update(Entity $entity): Agent {
		// Verify RBAC permission to update.
		$this->tenancy->verifyRbacPermission(
			action: 'update',
			entityType: 'agent'
		);

		// Verify user has access to this organisation.
		$this->tenancy->verifyOrganisationAccess(entity: $entity);

		// Get old state before update.
		$oldEntity = $this->find(id: $entity->getId());

		$entity->setUpdated(new DateTime());

		$entity = parent::update(entity: $entity);

		// Dispatch update event.
		$this->eventDispatcher->dispatchTyped(new AgentUpdatedEvent(newAgent: $entity, oldAgent: $oldEntity));

		return $entity;
	}//end update()

	/**
	 * Delete an agent
	 *
	 * @param Agent $entity Agent entity to delete
	 *
	 * @return Agent The deleted agent
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		// Verify RBAC permission to delete.
		$this->tenancy->verifyRbacPermission(
			action: 'delete',
			entityType: 'agent'
		);

		// Verify user has access to this organisation.
		$this->tenancy->verifyOrganisationAccess(entity: $entity);

		$entity = parent::delete(entity: $entity);

		// Dispatch deletion event.
		$this->eventDispatcher->dispatchTyped(new AgentDeletedEvent(agent: $entity));

		return $entity;
	}//end delete()

	/**
	 * Create an agent from an array
	 *
	 * @param array $data The agent data
	 *
	 * @return Agent The created agent
	 */
	#[\Override]
	public function createFromArray(array $data): Agent {
		$agent = new Agent();
		$agent->hydrate($data);

		return $this->insert(entity: $agent);
	}//end createFromArray()

	/**
	 * Count agents with optional filters
	 *
	 * @param array|null $filters Filter criteria
	 *
	 * @return int Total count of agents
	 * @throws \Exception If user doesn't have read permission
	 */
	#[\Override]
	public function count(?array $filters = []): int {
		// Verify RBAC permission to read.
		$this->tenancy->verifyRbacPermission(
			action: 'read',
			entityType: 'agent'
		);

		$qb = $this->db->getQueryBuilder();

		$qb->select($qb->createFunction('COUNT(*)'))
			->from($this->tableName);

		$this->applyAgentFilters(qb: $qb, filters: $filters);

		// Apply organisation filter (all users including admins must have active org).
		$this->tenancy->applyOrganisationScope(qb: $qb);

		return (int)$qb->executeQuery()->fetchOne();
	}//end count()

	/**
	 * Add a condition per agent filter, skipping null values and the `_route` key.
	 *
	 * `active` compares as a boolean, a list value as IN, anything else as a string.
	 *
	 * @param IQueryBuilder $qb      The builder to add the conditions to.
	 * @param array|null    $filters Column name to value.
	 *
	 * @return void
	 */
	private function applyAgentFilters(IQueryBuilder $qb, array|null $filters): void {
		foreach ($filters ?? [] as $field => $value) {
			if ($value === null || $field === '_route') {
				continue;
			}

			if (is_array($value) === true) {
				$qb->andWhere($qb->expr()->in($field, $qb->createNamedParameter($value, IQueryBuilder::PARAM_STR_ARRAY)));
				continue;
			}

			[$bound, $type] = $this->agentFilterBinding(field: $field, value: $value);
			$qb->andWhere($qb->expr()->eq($field, $qb->createNamedParameter($bound, $type)));
		}
	}//end applyAgentFilters()

	/**
	 * How one scalar agent filter binds: `active` as a boolean, anything else as a string.
	 *
	 * @param int|string $field The column name.
	 * @param mixed      $value The filter value.
	 *
	 * @return array{0: mixed, 1: int|string} The value to bind and its parameter type.
	 */
	private function agentFilterBinding(int|string $field, mixed $value): array {
		if ($field === 'active') {
			return [(bool)$value, IQueryBuilder::PARAM_BOOL];
		}

		return [$value, IQueryBuilder::PARAM_STR];
	}//end agentFilterBinding()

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

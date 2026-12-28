<?php

/**
 * OpenRegister Organisation Mapper
 *
 * This file contains the class for the Organisation mapper.
 * Handles database operations for Organisation entities including
 * multi-tenancy user-organisation relationships.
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

namespace OCA\OpenRegister\Db;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\OrganisationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * OrganisationMapper
 *
 * Database mapper for Organisation entities with multi-tenancy support.
 * Manages CRUD operations and user-organisation relationships.
 *
 * @package OCA\OpenRegister\Db
 *
 * @method Organisation insertOrUpdate(Entity $entity)
 * @method Organisation find(int|string $id)
 * @method Organisation findEntity(IQueryBuilder $query)
 * @method list<Organisation> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Organisation>
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 */
class OrganisationMapper extends QBMapper implements OrganisationMapperInterface {

	use ColumnFiltersTrait;

	/**
	/**
	 * The users' active organisation: read, fall back to the default, write.
	 *
	 * @var OrganisationActiveSelection
	 */
	private readonly OrganisationActiveSelection $activeSelection;

	/**
	 * Parent and children chains, and the parent assignment checks.
	 *
	 * @var OrganisationHierarchy
	 */
	private readonly OrganisationHierarchy $hierarchy;

	/**
	 * Follows merge chains to the surviving organisation.
	 *
	 * @var OrganisationMergeChain
	 */
	private readonly OrganisationMergeChain $mergeChain;

	/**
	 * Checks and stamps applied before an organisation is saved.
	 *
	 * @var OrganisationSaveChecks
	 */
	private readonly OrganisationSaveChecks $saveChecks;

	/**
	 * App configuration, read for the default organisation and RBAC enforcement.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Organisation rows and parent chains shared across requests, or null to read every time.
	 *
	 * @var OrganisationReadCache|null
	 */
	private readonly ?OrganisationReadCache $reads;

	/**
	 * System configuration, read for the DB table prefix.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * OrganisationMapper constructor
	 *
	 * @param IDBConnection $db Database connection
	 * @param LoggerInterface $logger Logger interface
	 * @param OrganisationEventsInterface $entityEvents Announces organisation events
	 * @param ConfigServices $configs App configuration (default org), system configuration (DB table prefix) and the shared organisation reads
	 */
	public function __construct(
		IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly OrganisationEventsInterface $entityEvents,
		ConfigServices $configs,
	) {
		parent::__construct(db: $db, tableName: 'openregister_organisations', entityClass: Organisation::class);
		[$this->appConfig, $this->config, $this->reads] = [$configs->appConfig, $configs->config, $configs->reads];
		$this->activeSelection = new OrganisationActiveSelection($logger, $this->config, $this->getDefaultOrganisationFromConfig(...));
		$this->saveChecks = new OrganisationSaveChecks($this->findBySlug(...), $this->uuidExists(...));
		$this->mergeChain = new OrganisationMergeChain($logger, $this->findByUuid(...));
		$this->hierarchy = $this->hierarchyOf(logger: $logger);
	}//end __construct()

	/**
	 * The hierarchy of this mapper's organisations table.
	 *
	 * @param LoggerInterface $logger The logger of hierarchy failures.
	 *
	 * @return OrganisationHierarchy
	 */
	private function hierarchyOf(LoggerInterface $logger): OrganisationHierarchy {
		$database = new OrganisationHierarchyDatabase(db: $this->db, config: $this->config);
		$lookups = new OrganisationHierarchyLookups(mapper: $this, reads: $this->reads);

		return new OrganisationHierarchy(
			storage: new OrganisationHierarchyStorage(database: $database, table: $this->tableName),
			reading: new OrganisationHierarchyReading(logger: $logger, lookups: $lookups)
		);
	}//end hierarchyOf()

	/**
	 * Insert a new organisation
	 *
	 * @param Organisation $entity Organisation entity to insert
	 *
	 * @return Organisation The inserted organisation with updated ID
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		if ($entity instanceof Organisation) {
			// Generate UUID if not set.
			if (empty($entity->getUuid()) === true) {
				$entity->setUuid(Uuid::v4()->toRfc4122());
			}

			// Set timestamps.
			$entity->setCreated(new DateTime());
			$entity->setUpdated(new DateTime());
		}

		$entity = parent::insert(entity: $entity);
		$this->hierarchy->forget();
		$this->reads?->forget();

		// Dispatch creation event.
		$this->entityEvents->organisationCreated(organisation: $entity);

		return $entity;
	}//end insert()

	/**
	 * Update an existing organisation
	 *
	 * @param Organisation $entity Organisation entity to update
	 *
	 * @return Organisation The updated organisation
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		$oldEntity = $this->storedById(entity: $entity);

		if ($entity instanceof Organisation) {
			$entity->setUpdated(new DateTime());
		}

		$entity = parent::update(entity: $entity);
		$this->hierarchy->forget();
		$this->reads?->forget();

		// Dispatch update event.
		$this->entityEvents->organisationUpdated(newOrganisation: $entity, oldOrganisation: $oldEntity ?? $entity);

		return $entity;
	}//end update()

	/**
	 * The stored row of an organisation about to be updated, for the update event.
	 *
	 * Found by database ID (not UUID), so a changed UUID still resolves.
	 *
	 * @param Entity $entity The organisation being updated.
	 *
	 * @return Entity|null The stored organisation, or null when it has no ID or no row.
	 */
	private function storedById(Entity $entity): ?Entity {
		if ($entity->getId() === null) {
			return null;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($entity->getId(), IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end storedById()


	/**
	 * Delete an organisation
	 *
	 * @param Organisation $entity Organisation entity to delete
	 *
	 * @return Organisation The deleted organisation
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		$entity = parent::delete(entity: $entity);
		$this->hierarchy->forget();
		$this->reads?->forget();

		// Dispatch deletion event.
		$this->entityEvents->organisationDeleted(organisation: $entity);

		return $entity;
	}//end delete()

	/**
	 * Find organisation by UUID
	 *
	 * @param string $uuid The organisation UUID
	 *
	 * @return Organisation The organisation entity
	 *
	 * @throws DoesNotExistException If organisation not found
	 * @throws MultipleObjectsReturnedException If multiple organisations found
	 */
	#[\Override]
	public function findByUuid(string $uuid): Organisation {
		// The row is shared across requests until an organisation is written; a
		// missing organisation throws and is not held.
		$read = fn (): array => $this->findOneQuery(query: $this->uuidQuery(uuid: $uuid));
		$row  = $this->reads?->remember(question: 'uuid ' . $uuid, read: $read) ?? $read();

		return $this->mapRowToEntity(row: $row);
	}//end findByUuid()


	/**
	 * The query for one organisation by UUID.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function uuidQuery(string $uuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $qb;
	}//end uuidQuery()

	/**
	 * Find multiple organisations by UUIDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple organisations,
	 * significantly improving performance compared to individual queries.
	 *
	 * @param array $uuids Array of organisation UUIDs to find
	 *
	 * @return Entity&Organisation[]
	 *
	 * @psalm-return array<Entity&Organisation>
	 */
	#[\Override]
	public function findMultipleByUuid(array $uuids): array {
		if (empty($uuids) === true) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_organisations')
			->where(
				$qb->expr()->in('uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY))
			);

		return self::keyedByUuid(result: $qb->executeQuery());
	}//end findMultipleByUuid()

	/**
	 * The organisations of a query result, keyed by UUID.
	 *
	 * @param \OCP\DB\IResult $result The query result.
	 *
	 * @return array<string, Organisation> The organisations.
	 */
	private static function keyedByUuid(\OCP\DB\IResult $result): array {
		$organisations = [];
		while (($row = $result->fetch()) !== false) {
			$organisations[$row['uuid']] = (new Organisation())->fromRow($row);
		}

		return $organisations;
	}//end keyedByUuid()


	/**
	 * Find all organisations for a specific user
	 *
	 * @param string $userId The Nextcloud user ID
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findByUserId(string $userId): array {
		$qb = $this->db->getQueryBuilder();

		// Get database platform to determine JSON handling.
		$platform = $qb->getConnection()->getDatabasePlatform();

		$qb->select('*')
			->from($this->getTableName());

		// MySQL/MariaDB can use LIKE directly on JSON columns (default).
		$whereExpr = $qb->expr()->like('users', $qb->createNamedParameter('%"' . $userId . '"%'));
		// PostgreSQL requires explicit cast to text for LIKE on JSON columns.
		if ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
			// Cast JSON column to text for comparison.
			$whereExpr = $qb->expr()->like(
				$qb->createFunction('CAST(users AS TEXT)'),
				$qb->createNamedParameter('%"' . $userId . '"%')
			);
		}

		$qb->where($whereExpr);

		return $this->findEntities(query: $qb);
	}//end findByUserId()

	/**
	 * Get all organisations with user count
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findAllWithUserCount(): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->orderBy('name', 'ASC');

		$organisations = $this->findEntities(query: $qb);

		// Add user count to each organisation.
		foreach ($organisations as &$organisation) {
			$organisation->userCount = count($organisation->getUserIds());
		}

		return $organisations;
	}//end findAllWithUserCount()

	/**
	 * Insert or update organisation with UUID generation
	 *
	 * @param Organisation $organisation The organisation to save
	 *
	 * @return Organisation The saved organisation
	 *
	 * @throws \Exception If UUID is invalid or already exists
	 * @throws OrganisationSlugConflictException If a new organisation's slug is taken
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisationservice-must-resolve-per-user-organisation-membership-and-active-context
	 */
	#[\Override]
	public function save(Organisation $organisation): Organisation {
		$this->saveChecks->prepare(organisation: $organisation);

		if ($organisation->getId() !== null) {
			return $this->update(entity: $organisation);
		}

		// A new organisation is only ever inserted, never written over the one holding its slug.
		$this->saveChecks->refuseTakenSlug(organisation: $organisation);
		try {
			return $this->insert(entity: $organisation);
		} catch (Exception $e) {
			// The unique index catches a slug taken after the check above.
			$this->saveChecks->refuseTakenSlug(organisation: $organisation, previous: $e);
			$this->logger->error(message: '[OrganisationMapper] insert() failed: ' . $e->getMessage());
			throw $e;
		}
	}//end save()




	/**
	 * Check if a UUID already exists
	 *
	 * @param string $uuid The UUID to check
	 * @param int|null $excludeId Optional organisation ID to exclude from check (for updates)
	 *
	 * @return bool True if UUID already exists
	 */
	#[\Override]
	public function uuidExists(string $uuid, ?int $excludeId = null): bool {
		$qb = $this->db->getQueryBuilder();

		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		if ($excludeId !== null) {
			$qb->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($excludeId, IQueryBuilder::PARAM_INT)));
		}

		$result = $qb->executeQuery();
		$exists = $result->fetchOne() !== false;
		$result->closeCursor();

		return $exists;
	}//end uuidExists()


	/**
	 * Find organisations by name (case-insensitive search)
	 *
	 * @param string $name Organisation name to search for
	 *
	 * @return array Array of matching organisations
	 */

	/**
	 * Find organisations that are tenants OF THIS INSTALLATION.
	 *
	 * A named method rather than one more filter every caller must remember,
	 * because forgetting it is destructive: the tenant background jobs select on
	 * `status` alone and TenantPurgeJob PERMANENTLY DELETES what it selects, so
	 * a federated counterparty that happens to be archived would be deleted as
	 * though it were a spent tenant. The name is the guarantee, and it is
	 * greppable.
	 *
	 * 🔴 A NULL counts as a tenant. `is_local_tenant` was added by migration and
	 * every row written before it holds NULL, so a plain `= true` would make
	 * every pre-existing tenant invisible to all three jobs at once — tenants
	 * would stop being deprovisioned, purged and metered, and nothing would
	 * report it. Only a row explicitly marked false is excluded.
	 *
	 * @param int $limit Maximum number of results.
	 * @param int $offset Number of results to skip.
	 * @param array $filters Column => value equality filters.
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	#[\Override]
	public function findLocalTenants(int $limit = 50, int $offset = 0, ?array $filters = []): array {
		return $this->findLocalTenantList(query: new ListQuery(limit: $limit, offset: $offset, filters: ($filters ?? [])));
	}//end findLocalTenants()

	/**
	 * Find the organisations that are tenants of this installation, one list query at a time.
	 *
	 * The ListQuery form of {@see findLocalTenants()}; the same NULL-counts-as-tenant rule applies.
	 *
	 * @param ListQuery $query The limit, offset and column => value equality filters.
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	#[\Override]
	public function findLocalTenantList(ListQuery $query): array {
		$qb = $this->orderedPage(query: $query);

		$qb->andWhere(
			$qb->expr()->orX(
				$qb->expr()->isNull('is_local_tenant'),
				$qb->expr()->eq('is_local_tenant', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			)
		);

		$this->applyColumnFilters(qb: $qb, filters: $query->filters);

		return $this->findEntities(query: $qb);
	}//end findLocalTenantList()

	/**
	 * Find all organisations with pagination and optional column filters
	 *
	 * The `$filters` parameter is NOT optional sugar: three tenant-lifecycle
	 * background jobs (TenantDeprovisionJob, TenantPurgeJob, TenantUsageSyncJob)
	 * already call `findAll(filters: ['status' => ...])`. Until this parameter
	 * existed those calls raised `Error: Unknown named parameter $filters`, which
	 * is an `\Error` and therefore slipped straight past their `catch (\Exception)`
	 * — every run of all three jobs died uncaught. See openregister#2282.
	 *
	 * @param int $limit Maximum number of results to return (default 50)
	 * @param int $offset Number of results to skip (default 0)
	 * @param array $filters Column => value equality filters (also accepts the
	 *                       'IS NULL' / 'IS NOT NULL' sentinels used fleet-wide)
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findAll(int $limit = 50, int $offset = 0, ?array $filters = []): array {
		return $this->findList(query: new ListQuery(limit: $limit, offset: $offset, filters: ($filters ?? [])));
	}//end findAll()

	/**
	 * Find the organisations one list query asks for, ordered by name.
	 *
	 * @param ListQuery $query The limit, offset and column => value equality filters (also
	 *                         accepting the 'IS NULL' / 'IS NOT NULL' sentinels).
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findList(ListQuery $query): array {
		$qb = $this->orderedPage(query: $query);
		$this->applyColumnFilters(qb: $qb, filters: $query->filters);

		return $this->findEntities(query: $qb);
	}//end findList()

	/**
	 * Find the organisations whose name contains a pattern, one page at a time.
	 *
	 * @param string    $name  The name pattern to search for.
	 * @param ListQuery $query The limit and offset (its filters are not applied).
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findListByName(string $name, ListQuery $query): array {
		$qb = $this->orderedPage(query: $query);
		$qb->where($qb->expr()->like('name', $qb->createNamedParameter('%' . $name . '%')));

		return $this->findEntities(query: $qb);
	}//end findListByName()

	/**
	 * Start a select of this table ordered by name and paged as the list query asks.
	 *
	 * @param ListQuery $query The limit and offset.
	 *
	 * @return IQueryBuilder
	 */
	private function orderedPage(ListQuery $query): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->orderBy('name', 'ASC')
			->setMaxResults($query->limitOrNull())
			->setFirstResult(($query->offset ?? 0));

		return $qb;
	}//end orderedPage()

	/**
	 * Find an organisation by its slug
	 *
	 * @param string $slug The slug to search for
	 *
	 * @return Organisation The found organisation
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If not found
	 */
	#[\Override]
	public function findBySlug(string $slug): Organisation {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('slug', $qb->createNamedParameter($slug)))
			->setMaxResults(1);

		return $this->findEntity(query: $qb);
	}//end findBySlug()

	/**
	 * Get organisation statistics
	 *
	 * @return int[] Statistics about organisations
	 *
	 * @psalm-return array{total: int}
	 */
	#[\Override]
	public function getStatistics(): array {
		$qb = $this->db->getQueryBuilder();

		// Total organisations.
		$qb->select($qb->createFunction('COUNT(*) as total'))
			->from($this->getTableName());
		$result = $qb->executeQuery();
		$total = (int)$result->fetchOne();
		$result->closeCursor();

		return [
			'total' => $total,
		];
	}//end getStatistics()

	/**
	 * Add user to organisation by UUID
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string $userId The user ID to add
	 *
	 * @return Organisation The updated organisation
	 *
	 * @throws DoesNotExistException If organisation not found
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function addUserToOrganisation(string $organisationUuid, string $userId): Organisation {
		// Read-modify-write of the member list: always the stored row, never a shared copy.
		$organisation = $this->findEntity(query: $this->uuidQuery(uuid: $organisationUuid));
		$organisation->addUser($userId);
		return $this->update(entity: $organisation);
	}//end addUserToOrganisation()

	/**
	 * Remove user from organisation by UUID
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string $userId The user ID to remove
	 *
	 * @return Organisation The updated organisation
	 *
	 * @throws DoesNotExistException If organisation not found
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function removeUserFromOrganisation(string $organisationUuid, string $userId): Organisation {
		// Read-modify-write of the member list: always the stored row, never a shared copy.
		$organisation = $this->findEntity(query: $this->uuidQuery(uuid: $organisationUuid));
		$organisation->removeUser($userId);
		return $this->update(entity: $organisation);
	}//end removeUserFromOrganisation()

	/**
	 * Find all parent organisations recursively for a given organisation UUID
	 *
	 * Uses recursive Common Table Expression (CTE) for efficient hierarchical queries.
	 * Returns array of parent organisation UUIDs ordered from direct parent to root.
	 * Maximum depth is limited to 10 levels to prevent infinite loops.
	 *
	 * Example:
	 * - Organisation A (root)
	 * - Organisation B (parent: A)
	 * - Organisation C (parent: B)
	 *
	 * findParentChain(C) returns: [B, A]
	 *
	 * @param string $organisationUuid The starting organisation UUID
	 *
	 * @return array Array of parent organisation UUIDs ordered by level (direct parent first)
	 *
	 * @psalm-return list{0?: mixed,...}
	 */
	#[\Override]
	public function findParentChain(string $organisationUuid): array {
		return $this->hierarchy->parentChain(organisationUuid: $organisationUuid);
	}//end findParentChain()


	/**
	 * Find all child organisations recursively for a given organisation UUID
	 *
	 * Uses recursive Common Table Expression (CTE) for efficient hierarchical queries.
	 * Returns array of all child organisation UUIDs (direct and indirect children).
	 * Maximum depth is limited to 10 levels to prevent infinite loops.
	 *
	 * Example:
	 * - Organisation A (root)
	 * - Organisation B (parent: A)
	 * - Organisation C (parent: A)
	 * - Organisation D (parent: B)
	 *
	 * findChildrenChain(A) returns: [B, C, D]
	 *
	 * @param string $organisationUuid The parent organisation UUID
	 *
	 * @return array Array of child organisation UUIDs
	 *
	 * @psalm-return list{0?: mixed,...}
	 */
	#[\Override]
	public function findChildrenChain(string $organisationUuid): array {
		return $this->hierarchy->childrenChain(organisationUuid: $organisationUuid);
	}//end findChildrenChain()


	/**
	 * Validate parent assignment to prevent circular references and enforce max depth
	 *
	 * Checks that setting a parent organisation will not create:
	 * - Circular references (A -> B -> A)
	 * - Excessive depth (> 10 levels)
	 * - Self-reference (organisation pointing to itself)
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string|null $newParentUuid The new parent UUID to assign (null to remove parent)
	 *
	 * @return void
	 *
	 * @throws \Exception If validation fails (circular reference, max depth exceeded, etc.)
	 */
	#[\Override]
	public function validateParentAssignment(string $organisationUuid, ?string $newParentUuid): void {
		$this->hierarchy->validateParentAssignment(organisationUuid: $organisationUuid, newParentUuid: $newParentUuid);
	}//end validateParentAssignment()



	/**
	 * Get active organisation UUID for a user from preferences
	 *
	 * This retrieves the user's currently active organisation from user preferences.
	 * Returns null if no active organisation is set.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The active organisation UUID or null
	 */
	#[\Override]
	public function getActiveOrganisationUuidForUser(string $userId): ?string {
		return $this->activeSelection->forUser(userId: $userId);
	}//end getActiveOrganisationUuidForUser()


	/**
	 * Get active organisation with fallback to default and set on session
	 *
	 * This method retrieves the active organisation for a user from preferences.
	 * If no active organisation is set, it falls back to the default organisation
	 * from configuration and sets it as the active organisation in preferences.
	 *
	 * This consolidates the logic of getting an organisation UUID with proper fallbacks,
	 * ensuring users always have an organisation context.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The organisation UUID (active or default) or null if neither exists
	 */
	#[\Override]
	public function getActiveOrganisationWithFallback(string $userId): ?string {
		return $this->activeSelection->withFallback(userId: $userId);
	}//end getActiveOrganisationWithFallback()


	/**
	 * Set active organisation for a user in preferences
	 *
	 * @param string $userId The user ID
	 * @param string $organisationUuid The organisation UUID to set as active
	 *
	 * @return void
	 *
	 * @throws Exception If the database operation fails
	 */
	#[\Override]
	public function setActiveOrganisationForUser(string $userId, string $organisationUuid): void {
		$this->activeSelection->set(userId: $userId, organisationUuid: $organisationUuid);
	}//end setActiveOrganisationForUser()

	/**
	 * Whether entity-level RBAC enforcement is switched on for this instance.
	 *
	 * Lives here rather than in MultiTenancyTrait because the trait must not
	 * read `$this->appConfig`: it does not declare the property, and five of the
	 * twelve classes using it (Agent, Application, Configuration, Endpoint and
	 * Mapping mappers) do not declare it either. Reading it there is precisely
	 * the defect this whole change exists to fix — a property nothing supplies —
	 * and phpstan caught me doing it. OrganisationMapper already holds
	 * `IAppConfig`, and every class using the trait already holds this mapper,
	 * so the question gets one home instead of five new constructor arguments.
	 *
	 * Defaults to OFF, and only the exact string `enabled` turns it on: an unset
	 * or malformed value must keep today's behaviour rather than enable, by
	 * accident, a control that is known to break sharing until every
	 * organisation's `authorization` has been audited. See openregister#2833.
	 *
	 * @return bool True when the check should be enforced.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	#[\Override]
	public function isEntityRbacEnforcementEnabled(): bool {
		return (new OrganisationConfigDefaults(appConfig: $this->appConfig))->entityRbacEnforced();
	}//end isEntityRbacEnforcementEnabled()

	/**
	 * Get default organisation UUID from configuration
	 *
	 * @return string|null The default organisation UUID or null if not configured
	 */
	#[\Override]
	public function getDefaultOrganisationFromConfig(): ?string {
		return (new OrganisationConfigDefaults(appConfig: $this->appConfig))->defaultOrganisation();
	}//end getDefaultOrganisationFromConfig()

	/**
	 * Get organisation hierarchy (organisation + all parents)
	 *
	 * Returns an array of organisation UUIDs including the given organisation
	 * and all its parent organisations up the hierarchy.
	 *
	 * @param string $organisationUuid The organisation UUID
	 *
	 * @return string[] Array of organisation UUIDs (current + parents)
	 */
	#[\Override]
	public function getOrganisationHierarchy(string $organisationUuid): array {
		// Start with the current organisation.
		$hierarchy = [$organisationUuid];

		// Add all parent organisations.
		$parents = $this->findParentChain(organisationUuid: $organisationUuid);
		if (empty($parents) === false) {
			$hierarchy = array_merge($hierarchy, $parents);
		}

		return $hierarchy;
	}//end getOrganisationHierarchy()

	/**
	 * Follow a merge chain to the organisation that is authoritative today
	 *
	 * An organisation that was merged away no longer owns its data — the
	 * survivor does. Resolving a tenant therefore has to follow `merged_into`
	 * before the UUID is used as a scope, or every query issued against the old
	 * UUID reads the survivor's rows under a boundary that no longer applies.
	 *
	 * The walk is bounded and cycle-guarded: a merge chain is data, and data can
	 * be wrong. On a cycle or an unresolvable link this returns the LAST UUID it
	 * could actually load, never null and never a UUID it did not verify — a
	 * resolver that fails open would hand the caller an unscoped identifier.
	 *
	 * @param string $organisationUuid The (possibly merged-away) organisation UUID
	 *
	 * @return string The UUID of the surviving organisation
	 */
	#[\Override]
	public function resolveMergeTarget(string $organisationUuid): string {
		return $this->mergeChain->resolve(organisationUuid: $organisationUuid);
	}//end resolveMergeTarget()

	/**
	 * Find an organisation, following any merge to the surviving one
	 *
	 * The read counterpart of {@see resolveMergeTarget()}. Use this wherever a
	 * UUID arrives from outside (a request, a stored reference, a federation
	 * peer) and is about to be used as a tenant scope.
	 *
	 * @param string $uuid The organisation UUID
	 *
	 * @return Organisation The surviving organisation
	 *
	 * @throws DoesNotExistException If no organisation resolves
	 */
	#[\Override]
	public function findByUuidFollowingMerge(string $uuid): Organisation {
		return $this->findByUuid(uuid: $this->resolveMergeTarget(organisationUuid: $uuid));
	}//end findByUuidFollowingMerge()
}//end class

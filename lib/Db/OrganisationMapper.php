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
use RuntimeException;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\AppEntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\IResult;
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
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 */
class OrganisationMapper extends QBMapper implements OrganisationMapperInterface {

	use ColumnFiltersTrait;

	/**
	 * Maximum merge hops followed before the chain is treated as a data defect.
	 *
	 * @var int
	 */
	private const MAX_MERGE_HOPS = 16;

	/**
	 * The recursive hierarchy queries, per chain: the SQL (`{table}` is the
	 * prefixed organisations table), the debug log key, and the log noun.
	 * Each walks at most ten levels to prevent infinite loops.
	 *
	 * @var array<string, array{sql: string, key: string, noun: string}>
	 */
	private const HIERARCHY_CHAINS = [
		'parent' => [
			'sql' => '
            WITH RECURSIVE org_hierarchy AS (
                -- Base case: the organisation itself
                SELECT uuid, parent, 0 as level
                FROM {table}
                WHERE uuid = :org_uuid

                UNION ALL

                -- Recursive case: get parent organisations
                SELECT o.uuid, o.parent, oh.level + 1
                FROM {table} o
                INNER JOIN org_hierarchy oh ON o.uuid = oh.parent
                WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
            )
            SELECT uuid
            FROM org_hierarchy
            WHERE level > 0
            ORDER BY level ASC
        ',
			'key' => 'parents',
			'noun' => 'parent chain',
		],
		'children' => [
			'sql' => '
            WITH RECURSIVE org_hierarchy AS (
                -- Base case: direct children
                SELECT uuid, parent, 0 as level
                FROM {table}
                WHERE parent = :org_uuid

                UNION ALL

                -- Recursive case: children of children
                SELECT o.uuid, o.parent, oh.level + 1
                FROM {table} o
                INNER JOIN org_hierarchy oh ON o.parent = oh.uuid
                WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
            )
            SELECT uuid
            FROM org_hierarchy
            ORDER BY level ASC
        ',
			'key' => 'children',
			'noun' => 'children chain',
		],
	];

	/**
	 * Request-scoped memo of the active-organisation UUID per user id.
	 *
	 * `getActiveOrganisationUuidForUser()` is called on the hot tenant-filter path
	 * (`MultiTenancyTrait::getActiveOrganisationUuid()` runs for every mapper query),
	 * which bypasses `OrganisationService`'s session cache. A single object write fans
	 * out to ~1,000 tenant-filtered operations, each issuing an identical
	 * `SELECT configvalue FROM preferences` — ~29% of the queries for one create. This
	 * mapper is a per-request DI singleton, so this instance cache is request-scoped:
	 * one read per user per request instead of hundreds. `array_key_exists` (not
	 * `isset`) distinguishes a cached `null` (no active org) from "not yet looked up",
	 * and {@see setActiveOrganisationForUser()} keeps it coherent with in-request writes.
	 *
	 * @var array<string, string|null>
	 */
	private array $activeOrgUuidCache = [];

	/**
	 * Request-scoped parent chains by organisation uuid.
	 *
	 * Every multitenant read resolves the caller's organisation with its
	 * parents, a recursive query that ran again for each query part of one
	 * request. Dropped when this mapper writes an organisation.
	 *
	 * @var array<string, list<string>>
	 */
	private array $parentChainCache = [];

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
	 * @param AppEntityEventsInterface $entityEvents Announces organisation events
	 * @param ConfigServices $configs App configuration (default org), system configuration (DB table prefix) and the shared organisation reads
	 */
	public function __construct(
		IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly AppEntityEventsInterface $entityEvents,
		ConfigServices $configs,
	) {
		parent::__construct(db: $db, tableName: 'openregister_organisations', entityClass: Organisation::class);
		[$this->appConfig, $this->config, $this->reads] = [$configs->appConfig, $configs->config, $configs->reads];
	}//end __construct()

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
		$this->parentChainCache = [];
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
		$oldEntity = $this->findStoredState(entity: $entity);

		if ($entity instanceof Organisation) {
			$entity->setUpdated(new DateTime());
		}

		$entity = parent::update(entity: $entity);
		$this->parentChainCache = [];
		$this->reads?->forget();

		// Dispatch update event.
		$this->entityEvents->organisationUpdated(newOrganisation: $entity, oldOrganisation: $oldEntity ?? $entity);

		return $entity;
	}//end update()

	/**
	 * The stored row of an entity before its update, found by database ID (not
	 * UUID) so this works even when the UUID is being changed.
	 *
	 * @param Entity $entity The entity being updated.
	 *
	 * @return Entity|null The stored state, or null for a new or vanished row (the event then carries no old state).
	 */
	private function findStoredState(Entity $entity): ?Entity {
		if ($entity->getId() === null) {
			return null;
		}

		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->eq('id', $qb->createNamedParameter($entity->getId(), IQueryBuilder::PARAM_INT)));
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findStoredState()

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
		$this->parentChainCache = [];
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

		return $this->organisationsByUuid(result: $qb->executeQuery());
	}//end findMultipleByUuid()

	/**
	 * Hydrate every row of a result into an Organisation, keyed by UUID.
	 *
	 * @param IResult $result The query result.
	 *
	 * @return array<string, Organisation> Organisations keyed by UUID.
	 */
	private function organisationsByUuid(IResult $result): array {
		$organisations = [];
		while (($row = $result->fetch()) !== false) {
			$organisations[$row['uuid']] = (new Organisation())->fromRow($row);
		}

		return $organisations;
	}//end organisationsByUuid()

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
		// Validate UUID if provided.
		$this->validateUuid(organisation: $organisation);

		$this->stampForSave(organisation: $organisation);

		if ($organisation->getId() === null) {
			return $this->insertNew(organisation: $organisation);
		}

		return $this->update(entity: $organisation);
	}//end save()

	/**
	 * Insert a new organisation, refusing a slug another organisation holds.
	 *
	 * A new organisation is only ever inserted, never written over the one holding its slug.
	 *
	 * @param Organisation $organisation The new organisation (no id yet)
	 *
	 * @return Organisation The inserted organisation
	 *
	 * @throws \Exception If the insert fails
	 * @throws OrganisationSlugConflictException If the slug is taken
	 */
	private function insertNew(Organisation $organisation): Organisation {
		$this->refuseTakenSlug(organisation: $organisation);
		try {
			return $this->insert(entity: $organisation);
		} catch (Exception $e) {
			// The unique index catches a slug taken after the check above.
			$this->refuseTakenSlug(organisation: $organisation, previous: $e);
			$this->logger->error(
				message: '[OrganisationMapper] insert() failed: ' . $e->getMessage(),
			);
			throw $e;
		}
	}//end insertNew()

	/**
	 * Give an organisation about to be saved its UUID and timestamps
	 *
	 * A missing UUID is generated; a new organisation gets its created date; every
	 * save moves the updated date.
	 *
	 * @param Organisation $organisation The organisation being saved
	 *
	 * @return void
	 */
	private function stampForSave(Organisation $organisation): void {
		// Generate UUID if not present and not explicitly set.
		if ($organisation->getUuid() === null || $organisation->getUuid() === '') {
			$generatedUuid = $this->generateUuid();
			$organisation->setUuid($generatedUuid);
		}

		// Set timestamps.
		$now = new DateTime();
		if ($organisation->getId() === null) {
			$organisation->setCreated($now);
		}

		$organisation->setUpdated($now);
	}//end stampForSave()

	/**
	 * Throw a conflict when another organisation holds this organisation's slug.
	 *
	 * @param Organisation $organisation The new organisation.
	 * @param Exception|null $previous The insert failure, when checking after one.
	 *
	 * @return void
	 *
	 * @throws OrganisationSlugConflictException When the slug is taken.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisationservice-must-resolve-per-user-organisation-membership-and-active-context
	 */
	private function refuseTakenSlug(Organisation $organisation, ?Exception $previous = null): void {
		$slug = $organisation->getSlug();
		if ($slug === null || $slug === '') {
			return;
		}

		try {
			$this->findBySlug(slug: $slug);
		} catch (DoesNotExistException) {
			return;
		}

		throw new OrganisationSlugConflictException(slug: $slug, previous: $previous);
	}//end refuseTakenSlug()

	/**
	 * Generate a unique UUID for organisations
	 *
	 * @return string A unique UUID
	 */
	private function generateUuid(): string {
		return Uuid::v4()->toRfc4122();
	}//end generateUuid()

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
	 * Validate and ensure UUID uniqueness
	 *
	 * @param Organisation $organisation The organisation to validate
	 *
	 * @throws \Exception If UUID is invalid or already exists
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::fromString is standard Symfony UID pattern
	 */
	private function validateUuid(Organisation $organisation): void {
		$uuid = $organisation->getUuid();

		if ($uuid === null || $uuid === '') {
			return;
			// Will be generated in save method.
		}

		// Validate UUID format using Symfony UID.
		try {
			Uuid::fromString($uuid);
		} catch (\InvalidArgumentException $e) {
			throw new Exception('Invalid UUID format. UUID must be a valid RFC 4122 UUID.');
		}

		// Check for uniqueness.
		if ($this->uuidExists(uuid: $uuid, excludeId: $organisation->getId()) === true) {
			throw new Exception('UUID already exists. Please use a different UUID.');
		}
	}//end validateUuid()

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
		if (array_key_exists($organisationUuid, $this->parentChainCache) === true) {
			return $this->parentChainCache[$organisationUuid];
		}

		$parents = $this->sharedParentChain(organisationUuid: $organisationUuid);
		if ($parents === null) {
			// A failed read is not kept: a later call retries.
			return [];
		}

		$this->parentChainCache[$organisationUuid] = $parents;
		return $parents;
	}//end findParentChain()

	/**
	 * The parent chain, shared across requests until an organisation is written.
	 *
	 * A failed read is neither held nor kept: null, as findHierarchyChain() answers.
	 *
	 * @param string $organisationUuid The starting organisation UUID.
	 *
	 * @return array|null The parent UUIDs, direct parent first, or null when the read failed.
	 */
	private function sharedParentChain(string $organisationUuid): ?array {
		$read = fn (): ?array => $this->findHierarchyChain(chain: 'parent', organisationUuid: $organisationUuid);
		if ($this->reads === null) {
			return $read();
		}

		try {
			return $this->reads->remember(
				question: 'parents ' . $organisationUuid,
				read: fn (): array => $read() ?? throw new RuntimeException('parent chain not read')
			);
		} catch (RuntimeException $e) {
			return null;
		}
	}//end sharedParentChain()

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
		return ($this->findHierarchyChain(chain: 'children', organisationUuid: $organisationUuid) ?? []);
	}//end findChildrenChain()

	/**
	 * Run one recursive hierarchy query (Common Table Expression: one query
	 * instead of one per level) and log its outcome.
	 *
	 * @param string $chain            'parent' or 'children' (a HIERARCHY_CHAINS key).
	 * @param string $organisationUuid The organisation UUID.
	 *
	 * @return list<string>|null The chain's UUIDs nearest first, or null when the query failed (fail gracefully).
	 */
	private function findHierarchyChain(string $chain, string $organisationUuid): ?array {
		$query = self::HIERARCHY_CHAINS[$chain];
		$uuids = $this->tryReadHierarchyUuids(query: $query, organisationUuid: $organisationUuid);
		if ($uuids === null) {
			return null;
		}

		$this->logger->debug(
			message: '[OrganisationMapper] Found ' . $query['noun'] . ' for organisation',
			context: ['file' => __FILE__, 'line' => __LINE__, 'organisation' => $organisationUuid, $query['key'] => $uuids, 'count' => count($uuids)]
		);
		return $uuids;
	}//end findHierarchyChain()

	/**
	 * Read one hierarchy query's UUIDs, logging and swallowing a failure.
	 *
	 * @param array{sql: string, noun: string, key: string} $query            The HIERARCHY_CHAINS entry.
	 * @param string                                        $organisationUuid The organisation UUID.
	 *
	 * @return list<string>|null The UUIDs, or null when the query failed.
	 */
	private function tryReadHierarchyUuids(array $query, string $organisationUuid): ?array {
		try {
			return $this->readHierarchyUuids(sqlTemplate: $query['sql'], organisationUuid: $organisationUuid);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[OrganisationMapper] Error finding ' . $query['noun'],
				context: ['file' => __FILE__, 'line' => __LINE__, 'organisation' => $organisationUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end tryReadHierarchyUuids()

	/**
	 * Execute a hierarchy query template against the prefixed table and read its uuid column.
	 *
	 * @param string $sqlTemplate      The SQL, with `{table}` for the organisations table.
	 * @param string $organisationUuid The organisation UUID bound as :org_uuid.
	 *
	 * @return list<string> The UUIDs in result order.
	 */
	private function readHierarchyUuids(string $sqlTemplate, string $organisationUuid): array {
		$stmt = $this->db->prepare(str_replace('{table}', $this->getTablePrefix() . $this->getTableName(), $sqlTemplate));
		$stmt->bindValue(':org_uuid', $organisationUuid);
		$result = $stmt->execute();

		$uuids = [];
		$row = $result->fetch();
		while ($row !== false) {
			$uuids[] = $row['uuid'];
			$row = $result->fetch();
		}

		return $uuids;
	}//end readHierarchyUuids()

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
		// Allow setting parent to null (removing parent).
		if ($newParentUuid === null) {
			return;
		}

		$validated = $this->validatedParentAssignment(organisationUuid: $organisationUuid, newParentUuid: $newParentUuid);

		$this->logger->debug(
			message: '[OrganisationMapper] Parent assignment validated',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$validated]
		);
	}//end validateParentAssignment()

	/**
	 * Run the parent checks and describe the accepted assignment for the log.
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string $newParentUuid    The new parent UUID to assign
	 *
	 * @return array{organisation: string, newParent: string, parentChain: array, totalDepth: int}
	 *
	 * @throws \Exception If validation fails (circular reference, max depth exceeded, etc.)
	 */
	private function validatedParentAssignment(string $organisationUuid, string $newParentUuid): array {
		$parentChain = $this->refuseInvalidParent(organisationUuid: $organisationUuid, newParentUuid: $newParentUuid);

		return [
			'organisation' => $organisationUuid,
			'newParent' => $newParentUuid,
			'parentChain' => $parentChain,
			'totalDepth' => $this->refuseExcessiveDepth(organisationUuid: $organisationUuid, parentChain: $parentChain),
		];
	}//end validatedParentAssignment()

	/**
	 * Refuse a parent that is the organisation itself, does not load, or descends from it
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string $newParentUuid The new parent UUID to assign
	 *
	 * @return array The new parent's own parent chain (direct parent first)
	 *
	 * @throws \Exception If the parent is refused
	 */
	private function refuseInvalidParent(string $organisationUuid, string $newParentUuid): array {
		// Prevent self-reference.
		if ($organisationUuid === $newParentUuid) {
			throw new Exception('Organisation cannot be its own parent.');
		}

		$this->refuseMissingParent(newParentUuid: $newParentUuid);

		// Check for circular reference: if the new parent has this org in its parent chain.
		$parentChain = $this->findParentChain(organisationUuid: $newParentUuid);
		if (in_array($organisationUuid, $parentChain) === true) {
			throw new Exception(
				'Circular reference detected: The new parent organisation is already a descendant of this organisation.'
			);
		}

		return $parentChain;
	}//end refuseInvalidParent()

	/**
	 * Refuse a parent that does not load (validation only).
	 *
	 * @param string $newParentUuid The new parent UUID to assign
	 *
	 * @return void
	 *
	 * @throws \Exception If the parent organisation is not found
	 */
	private function refuseMissingParent(string $newParentUuid): void {
		try {
			$this->findByUuid(uuid: $newParentUuid);
		} catch (Exception $e) {
			throw new Exception('Parent organisation not found.');
		}
	}//end refuseMissingParent()

	/**
	 * Refuse an assignment that would make the hierarchy deeper than ten levels
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param array $parentChain The new parent's parent chain
	 *
	 * @return int The total depth after the assignment
	 *
	 * @throws \Exception If the maximum depth would be exceeded
	 */
	private function refuseExcessiveDepth(string $organisationUuid, array $parentChain): int {
		// Check max depth: current parent chain + this org + existing children chain.
		$childrenChain = $this->findChildrenChain(organisationUuid: $organisationUuid);

		// Calculate maximum depth after assignment.
		$maxDepthAbove = count($parentChain) + 1;
		// Parent chain + new parent.
		$maxDepthBelow = $this->getMaxDepthInChain(childrenUuids: $childrenChain, rootUuid: $organisationUuid);
		$totalDepth = $maxDepthAbove + $maxDepthBelow;

		if ($totalDepth > 10) {
			throw new Exception(
				"Maximum hierarchy depth exceeded. Total depth would be {$totalDepth} levels (max 10 allowed)."
			);
		}

		return $totalDepth;
	}//end refuseExcessiveDepth()

	/**
	 * Get maximum depth in a children chain
	 *
	 * Helper method to calculate the deepest level in a hierarchy chain.
	 * Used for validating maximum depth constraints.
	 *
	 * @param array $childrenUuids Array of child organisation UUIDs
	 * @param string $rootUuid The root organisation UUID
	 *
	 * @return int
	 *
	 * @psalm-return int<0, 20>
	 */
	private function getMaxDepthInChain(array $childrenUuids, string $rootUuid): int {
		if (empty($childrenUuids) === true) {
			return 0;
		}

		// Build parent map for efficient lookup.
		$parentMap = $this->buildParentMap(childrenUuids: $childrenUuids);
		// A walk stops at the root: with the root's own parent left out, it has nowhere further to go.
		unset($parentMap[$rootUuid]);

		// Calculate depth for each child.
		$maxDepth = 0;
		foreach ($childrenUuids as $childUuid) {
			$depth = $this->calculateDepthFromRoot(nodeUuid: $childUuid, parentMap: $parentMap);
			$maxDepth = max($maxDepth, $depth);
		}

		return $maxDepth;
	}//end getMaxDepthInChain()

	/**
	 * Map each loadable child with a parent to that parent's UUID
	 *
	 * @param array $childrenUuids Array of child organisation UUIDs
	 *
	 * @return array Child UUID => parent UUID
	 */
	private function buildParentMap(array $childrenUuids): array {
		$parentMap = [];
		foreach ($childrenUuids as $childUuid) {
			try {
				$child = $this->findByUuid(uuid: $childUuid);
				if ($child->getParent() !== null) {
					$parentMap[$childUuid] = $child->getParent();
				}
			} catch (Exception $e) {
				// Skip if child not found.
				continue;
			}
		}

		return $parentMap;
	}//end buildParentMap()

	/**
	 * Calculate depth of a node from root
	 *
	 * @param string $nodeUuid  The node UUID
	 * @param array  $parentMap Parent mapping array, without an entry for the root.
	 *
	 * @return int Depth from root
	 *
	 * @psalm-return int<0, 20>
	 */
	private function calculateDepthFromRoot(string $nodeUuid, array $parentMap): int {
		$depth = 0;
		$current = $nodeUuid;

		while (($parentMap[$current] ?? null) !== null && ($depth < 20) === true) {
			$depth++;
			$current = $parentMap[$current];
		}

		return $depth;
	}//end calculateDepthFromRoot()

	/**
	 * Get table prefix for raw SQL queries
	 *
	 * Nextcloud uses 'oc_' prefix by default but can be customized.
	 * This method ensures we use the correct prefix for raw SQL.
	 *
	 * @return string Table prefix (e.g., 'oc_')
	 */
	private function getTablePrefix(): string {
		return $this->config->getSystemValue('dbtableprefix', 'oc_');
	}//end getTablePrefix()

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
		// Request-scoped memo: this runs on the hot tenant-filter path (once per mapper
		// query), so an object write would otherwise re-issue this identical preference
		// read hundreds of times. array_key_exists (not isset) so a cached null — the user
		// has no active organisation — is honoured as a hit and does not re-query.
		if (array_key_exists($userId, $this->activeOrgUuidCache) === true) {
			return $this->activeOrgUuidCache[$userId];
		}

		try {
			$this->activeOrgUuidCache[$userId] = $this->storedActiveOrganisation(userId: $userId);
		} catch (Exception $e) {
			$this->warnActiveOrganisationUnread(userId: $userId, error: $e);

			// Do NOT cache a transient DB failure — leave it uncached so a later call retries.
			return null;
		}

		return $this->activeOrgUuidCache[$userId];
	}//end getActiveOrganisationUuidForUser()

	/**
	 * Log that a user's active organisation could not be read.
	 *
	 * @param string    $userId The user ID
	 * @param Exception $error  The failure
	 *
	 * @return void
	 */
	private function warnActiveOrganisationUnread(string $userId, Exception $error): void {
		$this->logger->warning(
			message: '[OrganisationMapper] Failed to get active organisation for user: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
		);
	}//end warnActiveOrganisationUnread()

	/**
	 * A user's stored active organisation, read through Nextcloud's user configuration.
	 *
	 * IConfig loads all of a user's preferences in one query and keeps them for the
	 * request; core has usually loaded this user's already (language, timezone), so
	 * this read costs no query of its own, where a raw SELECT on `preferences` cost
	 * one per request. The setter writes through IConfig too.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string|null The organisation UUID, or null when none is stored.
	 *
	 * @throws Exception If the read fails.
	 */
	private function storedActiveOrganisation(string $userId): ?string {
		$value = $this->config->getUserValue($userId, 'openregister', 'active_organisation', '');
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end storedActiveOrganisation()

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
		// First try to get active organisation from preferences.
		$activeOrgUuid = $this->getActiveOrganisationUuidForUser(userId: $userId);
		if ($activeOrgUuid === null) {
			return $this->fallBackToDefaultOrganisation(userId: $userId);
		}

		$this->logger->debug(
			message: '[OrganisationMapper] Found active organisation for user in preferences',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'organisationUuid' => $activeOrgUuid]
		);
		return $activeOrgUuid;
	}//end getActiveOrganisationWithFallback()

	/**
	 * No active organisation: fall back to the configured default and make it
	 * the user's active one for future requests.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string|null The default organisation UUID, or null when none is configured.
	 */
	private function fallBackToDefaultOrganisation(string $userId): ?string {
		$defaultOrgUuid = $this->getDefaultOrganisationFromConfig();
		if ($defaultOrgUuid === null) {
			$this->logger->warning(
				message: '[OrganisationMapper] No active or default organisation found for user',
				context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
			);
			return null;
		}

		$this->adoptDefaultOrganisation(userId: $userId, organisationUuid: $defaultOrgUuid);
		return $defaultOrgUuid;
	}//end fallBackToDefaultOrganisation()

	/**
	 * Set the default organisation as active in preferences; a failure is logged, never thrown.
	 *
	 * @param string $userId           The user ID.
	 * @param string $organisationUuid The default organisation UUID.
	 *
	 * @return void
	 */
	private function adoptDefaultOrganisation(string $userId, string $organisationUuid): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'organisationUuid' => $organisationUuid];
		try {
			$this->setActiveOrganisationForUser(userId: $userId, organisationUuid: $organisationUuid);
			$this->logger->info(message: '[OrganisationMapper] Set default organisation as active for user', context: $context);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[OrganisationMapper] Failed to set active organisation in preferences: ' . $e->getMessage(),
				context: $context
			);
		}
	}//end adoptDefaultOrganisation()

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
		// Through Nextcloud's user configuration, never raw SQL on `preferences`.
		// IConfig keeps a per-request cache of the user's values; a row this
		// mapper inserted behind its back stayed "absent" there, so a later
		// setUserValue() in the same request (OrganisationService activating
		// the default or oldest organisation) inserted the row a second time.
		// On PostgreSQL that duplicate key aborts the surrounding transaction,
		// and every read after it in the request fails (a case save answered
		// 500). IConfig inserts or updates as the row is, and keeps its cache
		// coherent for every other reader in the request.
		$this->config->setUserValue($userId, 'openregister', 'active_organisation', $organisationUuid);

		// Keep the request-scoped memo coherent with this in-request write.
		$this->activeOrgUuidCache[$userId] = $organisationUuid;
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
		return $this->appConfig->getValueString('openregister', 'rbac_entity_enforcement', '') === 'enabled';
	}//end isEntityRbacEnforcementEnabled()

	/**
	 * Get default organisation UUID from configuration
	 *
	 * @return string|null The default organisation UUID or null if not configured
	 */
	#[\Override]
	public function getDefaultOrganisationFromConfig(): ?string {
		// Try direct config key (newer format).
		$defaultOrg = $this->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if (empty($defaultOrg) === false) {
			return $defaultOrg;
		}

		// Try nested organisation config (legacy format).
		$organisationConfig = $this->appConfig->getValueString('openregister', 'organisation', '');
		if (empty($organisationConfig) === false) {
			$storedData = json_decode($organisationConfig, true);
			if (isset($storedData['default_organisation']) === true) {
				return $storedData['default_organisation'];
			}
		}

		return null;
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
		$seen     = [$organisationUuid => true];
		$current  = $organisationUuid;
		$verified = $organisationUuid;

		// A chain longer than this is a data defect, not a deep hierarchy.
		for ($hop = 0; $hop < self::MAX_MERGE_HOPS; $hop++) {
			$next = $this->findMergeSuccessor(current: $current);
			// A link to an organisation that cannot be loaded: stay on the last UUID
			// that was verified, never hand back the dangling one.
			if ($next === null) {
				return $verified;
			}

			$verified = $current;
			// The end of the chain, or a cycle (A merged into B merged into A): stop on the
			// current node rather than looping; the caller gets a real, loadable tenant.
			if ($next === '' || isset($seen[$next]) === true) {
				return $this->mergeWalkEnd(next: $next, context: ['organisation' => $organisationUuid, 'at' => $current]);
			}

			$seen[$next] = true;
			$current = $next;
		}

		return $this->stopMergeResolution(reason: 'exceeded the hop limit', context: ['organisation' => $organisationUuid, 'at' => $current]);
	}//end resolveMergeTarget()

	/**
	 * The node a merge-chain walk ends on: the current one, logged when the chain cycled.
	 *
	 * @param string                                   $next    The successor found ('' at the end of the chain).
	 * @param array{organisation: string, at: string} $context The organisation asked for and the node reached.
	 *
	 * @return string The UUID the walk ends on
	 */
	private function mergeWalkEnd(string $next, array $context): string {
		if ($next === '') {
			return $context['at'];
		}

		return $this->stopMergeResolution(reason: 'contains a cycle', context: $context);
	}//end mergeWalkEnd()

	/**
	 * Log why a merge-chain walk stopped early and return the node it stopped on.
	 *
	 * @param string                                   $reason  Why the walk stopped.
	 * @param array{organisation: string, at: string} $context The organisation asked for and the node reached.
	 *
	 * @return string The UUID the walk stopped on (the last one it could load)
	 */
	private function stopMergeResolution(string $reason, array $context): string {
		$this->logger->warning('Organisation merge chain ' . $reason . '; stopping resolution', $context);

		return $context['at'];
	}//end stopMergeResolution()

	/**
	 * The organisation the given one was merged into, '' when the walk ends here, null when it cannot be loaded
	 *
	 * The walk ends on one with no merge target or a merge into itself. An
	 * organisation that cannot be loaded answers null, so the walk stays on the
	 * last UUID that was verified.
	 *
	 * @param string $current The organisation UUID reached so far
	 *
	 * @return string|null The next UUID in the merge chain, '' to stop, or null when $current cannot be loaded
	 */
	private function findMergeSuccessor(string $current): ?string {
		$next = $this->loadMergedInto(current: $current);
		if ($next === null) {
			return null;
		}

		if ($next === '' || $next === $current) {
			return '';
		}

		return $next;
	}//end findMergeSuccessor()

	/**
	 * The stored merge target of an organisation, '' when it has none, null when it cannot be loaded
	 *
	 * @param string $current The organisation UUID reached so far
	 *
	 * @return string|null The stored merged_into value, '' when there is none, or null
	 */
	private function loadMergedInto(string $current): ?string {
		try {
			$organisation = $this->findByUuid(uuid: $current);
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			// Unresolvable link: the caller stays on the last UUID it did verify.
			return null;
		}

		return $organisation->getMergedInto() ?? '';
	}//end loadMergedInto()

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

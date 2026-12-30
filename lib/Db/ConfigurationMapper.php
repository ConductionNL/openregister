<?php

/**
 * OpenRegister Configuration Mapper
 *
 * This file contains the ConfigurationMapper class for database operations on configurations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mapper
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

use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ConfigurationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserSession;

/**
 * Class ConfigurationMapper
 *
 * Mapper for Configuration entities with multi-tenancy and RBAC support.
 *
 * @package OCA\OpenRegister\Db
 *
 * @template-extends QBMapper<Configuration>
 * @method Configuration insertOrUpdate(Entity $entity)
 * @method Configuration findEntity(IQueryBuilder $query)
 * @method list<Configuration> findEntities(IQueryBuilder $query)
 *
 * @extends QBMapper<Configuration>
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConfigurationMapper extends QBMapper implements ConfigurationMapperInterface {

	use ColumnFiltersTrait;

	/**
	 * The organisation filter, organisation checks and RBAC check, bound to this table (Core's port).
	 *
	 * @var MapperTenancyInterface
	 */
	private readonly MapperTenancyInterface $tenancy;

	/**
	 * User session, read to make the caller the owner of a new configuration
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Announces configuration events
	 *
	 * @var ConfigurationEventsInterface
	 */
	private ConfigurationEventsInterface $entityEvents;

	/**
	 * Constructor
	 *
	 * @param IDBConnection                $db           Database connection
	 * @param MapperTenancyInterface       $tenancy      Multi-tenancy and RBAC checks (Core's port)
	 * @param IUserSession                 $userSession  The session whose user owns a new configuration
	 * @param ConfigurationEventsInterface $entityEvents Announces configuration events
	 */
	public function __construct(
		IDBConnection $db,
		MapperTenancyInterface $tenancy,
		IUserSession $userSession,
		ConfigurationEventsInterface $entityEvents,
	) {
		parent::__construct(db: $db, tableName: 'openregister_configurations', entityClass: Configuration::class);
		// No app config and no logger: this mapper never handed the trait either, so the port gets neither.
		$this->tenancy     = $tenancy->forTable(tableName: 'openregister_configurations');
		$this->userSession = $userSession;
		$this->entityEvents = $entityEvents;
	}//end __construct()

	/**
	 * Find a configuration by its ID
	 *
	 * @param int $id Configuration ID
	 * @param bool $_multitenancy Whether to apply multi-tenancy rules (default: true)
	 *
	 * @return Configuration The configuration entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Multitenancy toggle is intentional
	 */
	#[\Override]
	public function find(int $id, bool $_multitenancy = true): Configuration {
		// Verify RBAC permission to read.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'read', entityType: 'configuration').
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		// Apply organisation filter unless explicitly disabled.
		if ($_multitenancy === true) {
			$this->tenancy->applyOrganisationScope(qb: $qb);
		}

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find configurations by app
	 *
	 * @param string $app App identifier
	 * @param int $limit Maximum number of results
	 * @param int $offset Offset for pagination
	 * @param bool $systemLookup When true, bypass the organisation filter (global platform lookup)
	 *
	 * @return Configuration[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	#[\Override]
	public function findByApp(string $app, int $limit = 50, int $offset = 0, bool $systemLookup = false): array {
		$query = new ListQuery(limit: $limit, offset: $offset);
		if ($systemLookup === true) {
			return $this->findByAppAcrossOrganisations(app: $app, query: $query);
		}

		return $this->findByAppInOrganisation(app: $app, query: $query);
	}//end findByApp()

	/**
	 * A page of an app's configurations within the active organisation.
	 *
	 * @param string    $app   App identifier
	 * @param ListQuery $query The page: limit and offset
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByApp(), no capability of its own
	 */
	#[\Override]
	public function findByAppInOrganisation(string $app, ListQuery $query): array {
		$qb = $this->appQuery(app: $app, query: $query);
		$this->tenancy->applyOrganisationScope(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findByAppInOrganisation()

	/**
	 * A page of an app's configurations in every organisation (global platform lookup).
	 *
	 * The configuration row for an app is a global platform record, not tenant
	 * data. Org-filtering the import find-or-create meant that importing under
	 * a different active organisation than the row's owning org could not see
	 * the existing row and inserted a NEW one on every such import (#2072).
	 *
	 * @param string    $app   App identifier
	 * @param ListQuery $query The page: limit and offset
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByApp(), no capability of its own
	 */
	#[\Override]
	public function findByAppAcrossOrganisations(string $app, ListQuery $query): array {
		return $this->findEntities(query: $this->appQuery(app: $app, query: $query));
	}//end findByAppAcrossOrganisations()

	/**
	 * The paged select of one app's configurations, newest first.
	 *
	 * @param string    $app   App identifier
	 * @param ListQuery $query The page: limit and offset
	 *
	 * @return IQueryBuilder The query
	 */
	private function appQuery(string $app, ListQuery $query): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('app', $qb->createNamedParameter($app, IQueryBuilder::PARAM_STR)));
		$this->applyPage(qb: $qb, query: $query);

		return $qb;
	}//end appQuery()

	/**
	 * Page a configuration select and order it newest first.
	 *
	 * @param IQueryBuilder $qb    The query
	 * @param ListQuery     $query The page: limit (unbounded for all rows) and offset
	 *
	 * @return void
	 */
	private function applyPage(IQueryBuilder $qb, ListQuery $query): void {
		$qb->setMaxResults($query->limitOrNull())
			->setFirstResult($query->offset ?? 0)
			->orderBy('created', 'DESC');
	}//end applyPage()

	/**
	 * Find configuration by source URL
	 *
	 * This method finds a configuration by its source URL, which serves as a unique
	 * identifier for configurations loaded from files or remote sources.
	 *
	 * @param string $sourceUrl Source URL to search for
	 * @param bool $systemLookup When true, bypass the organisation filter (global platform lookup)
	 *
	 * @return Configuration|null The configuration entity or null if not found
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @since 0.2.10
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	#[\Override]
	public function findBySourceUrl(string $sourceUrl, bool $systemLookup = false): ?Configuration {
		// Verify RBAC permission to read.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'read', entityType: 'configuration').
		$qb = $this->latestBySourceUrlQuery(sourceUrl: $sourceUrl);

		// Apply organisation filter unless this is a system lookup — see the
		// note on findByApp(): the app configuration is a global record, and
		// org-scoping the import lookup produced duplicate rows (#2072).
		$this->tenancy->applyOrganisationScope(
			qb: $qb,
			options: new OrganisationFilterOptions(
				multiTenancyEnabled: ($systemLookup === false)
			)
		);

		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException $e) {
			// No configuration found with this source URL.
			return null;
		}
	}//end findBySourceUrl()

	/**
	 * The query for the newest configuration imported from a source URL, before any organisation scope.
	 *
	 * @param string $sourceUrl The source URL.
	 *
	 * @return IQueryBuilder The query, at most one row.
	 */
	private function latestBySourceUrlQuery(string $sourceUrl): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('source_url', $qb->createNamedParameter($sourceUrl, IQueryBuilder::PARAM_STR)))
			->orderBy('created', 'DESC')
			->setMaxResults(1);

		return $qb;
	}//end latestBySourceUrlQuery()

	/**
	 * Find configurations that have sync enabled
	 *
	 * This method finds all configurations that should be synchronized automatically
	 *
	 * @param int $limit Maximum number of results
	 * @param int $offset Offset for pagination
	 *
	 * @return Configuration[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 */
	#[\Override]
	public function findBySyncEnabled(int $limit = 50, int $offset = 0): array {
		// Verify RBAC permission to read.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'read', entityType: 'configuration').
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('sync_enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('last_sync_date', 'ASC')
		// Oldest first for priority sync.
			->setMaxResults($limit)
			->setFirstResult($offset);

		// Apply organisation filter.
		$this->tenancy->applyOrganisationScope(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findBySyncEnabled()

	/**
	 * Update synchronization status for a configuration
	 *
	 * @param int                     $id     Configuration ID
	 * @param ConfigurationSyncResult $result The sync status, its timestamp and the (unstored) message
	 *
	 * @return Configuration The updated configuration
	 * @throws \Exception If configuration not found or user doesn't have permission
	 *
	 * @since 0.2.10
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function updateSyncStatus(int $id, ConfigurationSyncResult $result): Configuration {
		// Verify RBAC permission to update.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'update', entityType: 'configuration').
		$configuration = $this->find(id: $id);
		$configuration->setSyncStatus($result->status);
		$configuration->setLastSyncDate($result->syncDate);
		$configuration->setUpdated(new DateTime());

		return $this->update(entity: $configuration);
	}//end updateSyncStatus()

	/**
	 * Insert a new configuration
	 *
	 * @param Configuration $entity Configuration entity to insert
	 *
	 * @return Configuration The inserted configuration with updated ID
	 * @throws \Exception If user doesn't have create permission
	 */
	#[\Override]
	public function insert(Entity $entity): Configuration {
		// Verify RBAC permission to create.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'create', entityType: 'configuration').
		if ($entity instanceof Configuration) {
			$this->fillCreateDefaults(configuration: $entity);
		}

		// Auto-set organisation from active session.
		$this->tenancy->setOrganisationOnCreate(entity: $entity);

		$result = parent::insert(entity: $entity);

		// Invalidate configuration cache.
		$this->invalidateConfigurationCache();

		// Dispatch creation event.
		$this->entityEvents->configurationCreated(configuration: $result);

		return $result;
	}//end insert()

	/**
	 * Fill what a new configuration needs and does not carry: a uuid, the
	 * `default` type (required by the database), the caller as owner, and the
	 * created and updated stamps.
	 *
	 * @param Configuration $configuration The configuration about to be inserted.
	 *
	 * @return void
	 */
	private function fillCreateDefaults(Configuration $configuration): void {
		// Generate UUID if not set.
		if (empty($configuration->getUuid()) === true) {
			$configuration->setUuid(\Symfony\Component\Uid\Uuid::v4()->toRfc4122());
		}

		// Set default type if not provided (required by database).
		if (empty($configuration->getType()) === true) {
			$configuration->setType('default');
		}

		$this->assignCallerAsOwner(configuration: $configuration);

		$configuration->setCreated(new DateTime());
		$configuration->setUpdated(new DateTime());
	}//end fillCreateDefaults()

	/**
	 * Auto-set the owner to the current user when none is set and a user is signed in.
	 *
	 * @param Configuration $configuration The configuration about to be inserted.
	 *
	 * @return void
	 */
	private function assignCallerAsOwner(Configuration $configuration): void {
		if (empty($configuration->getOwner()) === false) {
			return;
		}

		$user = $this->userSession->getUser();
		if ($user !== null) {
			$configuration->setOwner($user->getUID());
		}
	}//end assignCallerAsOwner()

	/**
	 * Update an existing configuration
	 *
	 * @param Configuration $entity Configuration entity to update
	 *
	 * @return Configuration The updated configuration
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 */
	#[\Override]
	public function update(Entity $entity): Configuration {
		// Verify RBAC permission to update.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// Disabled: $this->tenancy->verifyRbacPermission(action: 'update', entityType: 'configuration').
		// Verify user has access to this organisation.
		$this->tenancy->verifyOrganisationAccess(entity: $entity);

		// Get old state before update (disable multitenancy filtering).
		// When updating, we need to find the configuration regardless of organisation.
		$oldEntity = $this->find(id: $entity->getId(), _multitenancy: false);

		$entity->setUpdated(new DateTime());

		$result = parent::update(entity: $entity);

		// Invalidate configuration cache.
		$this->invalidateConfigurationCache();

		// Dispatch update event.
		$this->entityEvents->configurationUpdated(newConfiguration: $result, oldConfiguration: $oldEntity);

		return $result;
	}//end update()

	/**
	 * Delete a configuration
	 *
	 * @param Configuration $entity Configuration entity to delete
	 *
	 * @return Configuration The deleted configuration
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		// Verify RBAC permission to delete.
		// TEMPORARILY DISABLED FOR TESTING - TODO: Re-enable after fixing CLI/import context.
		// $this->tenancy->verifyRbacPermission(action: 'delete', entityType: 'configuration');
		// Verify user has access to this organisation.
		$this->tenancy->verifyOrganisationAccess(entity: $entity);

		$result = parent::delete(entity: $entity);

		// Invalidate configuration cache.
		$this->invalidateConfigurationCache();

		// Dispatch deletion event.
		$this->entityEvents->configurationDeleted(configuration: $result);

		return $result;
	}//end delete()

	/**
	 * Create a configuration from an array
	 *
	 * @param array $data The configuration data
	 *
	 * @return Configuration The created configuration
	 */
	#[\Override]
	public function createFromArray(array $data): Configuration {
		$config = new Configuration();
		$config->setVersion('0.0.1');
		$config->hydrate(object: $data);

		// Prepare the object before insertion.
		return $this->insert(entity: $config);
	}//end createFromArray()

	/**
	 * Update a configuration from an array
	 *
	 * @param int $id The configuration ID
	 * @param array $data The configuration data
	 *
	 * @throws DoesNotExistException If the configuration is not found
	 * @return Configuration The updated configuration
	 */
	#[\Override]
	public function updateFromArray(int $id, array $data): Configuration {
		// Disable multitenancy filtering for update operations.
		// When updating by ID, we want to find the configuration regardless of organisation.
		$object = $this->find(id: $id, _multitenancy: false);

		// Set or update the version.
		if (isset($data['version']) === false) {
			$version = explode('.', $object->getVersion() ?? '1.0.0');
			$version[2] = ((int)$version[2] + 1);
			$object->setVersion(implode('.', $version));
		}

		$object->hydrate(object: $data);

		return $this->update(entity: $object);
	}//end updateFromArray()

	/**
	 * Find all configurations
	 *
	 * @param int|null $limit The limit of the results
	 * @param int|null $offset The offset of the results
	 * @param array|null $filters The filters to apply
	 * @param array|null $searchConditions Array of search conditions
	 * @param array|null $searchParams Array of search parameters
	 * @param bool $_multitenancy Whether to apply multitenancy filtering
	 *
	 * @return Configuration[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Multitenancy toggle is intentional
	 *
	 * @deprecated Since this release; removed in the next major. Call findListing() with a ListQuery instead;
	 *             the raw SQL search conditions have no replacement.
	 */
	#[\Override]
	public function findAll(
		int|null $limit = null,
		int|null $offset = null,
		array|null $filters = [],
		array|null $searchConditions = [],
		array|null $searchParams = [],
		bool $_multitenancy = true,
	): array {
		$qb = $this->listingQuery(
			query: new ListQuery(limit: $limit ?? ListQuery::UNBOUNDED, offset: $offset, filters: $filters ?? []),
			_multitenancy: $_multitenancy
		);
		self::applySearchConditions(qb: $qb, search: ['conditions' => ($searchConditions ?? []), 'params' => ($searchParams ?? [])]);

		return $this->findEntities(query: $qb);
	}//end findAll()

	/**
	 * OR the search conditions together onto a listing and bind their parameters; no conditions, no change.
	 *
	 * @param IQueryBuilder                                                   $qb     The listing query.
	 * @param array{conditions: array<int, string>, params: array<string, mixed>} $search The SQL conditions, ORed together, and the named
	 *                                                                             parameters they use.
	 *
	 * @return void
	 */
	private static function applySearchConditions(IQueryBuilder $qb, array $search): void {
		if (empty($search['conditions']) === true) {
			return;
		}

		$qb->andWhere('(' . implode(' OR ', $search['conditions']) . ')');
		foreach ($search['params'] as $param => $value) {
			$qb->setParameter($param, $value);
		}
	}//end applySearchConditions()

	/**
	 * The configurations of one listing, newest first.
	 *
	 * @param ListQuery $query         The page and the column filters; unbounded for all rows
	 * @param bool      $_multitenancy Whether to apply multitenancy filtering
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Multitenancy toggle is intentional
	 *
	 * @spec exclude ADR-011 ListQuery variant of findAll(), no capability of its own
	 */
	#[\Override]
	public function findListing(ListQuery $query, bool $_multitenancy = true): array {
		return $this->findEntities(query: $this->listingQuery(query: $query, _multitenancy: $_multitenancy));
	}//end findListing()

	/**
	 * The select of one listing: paged, column-filtered and, unless disabled, organisation-filtered.
	 *
	 * @param ListQuery $query         The page and the column filters
	 * @param bool      $_multitenancy Whether to apply multitenancy filtering
	 *
	 * @return IQueryBuilder The query
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Multitenancy toggle is intentional
	 */
	private function listingQuery(ListQuery $query, bool $_multitenancy): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName);
		$this->applyPage(qb: $qb, query: $query);
		$this->applyColumnFilters(qb: $qb, filters: $query->filters);
		if ($_multitenancy === true) {
			$this->tenancy->applyOrganisationScope(qb: $qb);
		}

		return $qb;
	}//end listingQuery()

	/**
	 * Invalidate the configuration cache for the active organisation
	 *
	 * This method removes cached configurations from the session
	 * to ensure fresh data is loaded on the next request.
	 *
	 * @return void
	 */
	private function invalidateConfigurationCache(): void {
		// Organisation service was removed from mapper (services should not be in mappers).
		// Cache invalidation is handled at service layer instead.
		return;
		// Legacy code - no longer used..
		// $sessionKey = self::SESSION_KEY_PREFIX.$orgUuid;
		// $this->session->remove($sessionKey);.
	}//end invalidateConfigurationCache()
}//end class

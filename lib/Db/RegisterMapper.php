<?php

/**
 * OpenRegister Register Mapper
 *
 * This file contains the class for handling register mapper related operations
 * in the OpenRegister application.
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

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Rbac\GrantDeclaration;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;
use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\RbacChecks;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

/**
 * RegisterMapper handles database operations for Register entities
 *
 * Handles database operations for Register entities with multi-tenancy support.
 * Provides CRUD operations with automatic organisation filtering, RBAC checks,
 * and event dispatching.
 *
 * @category Mapper
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @method Register insertOrUpdate(Entity $entity)
 * @method Register findEntity(IQueryBuilder $query)
 * @method list<Register> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Register>
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RegisterMapper extends QBMapper implements RegisterMapperInterface {

	use ColumnFiltersTrait;
	use MultiTenancyTrait;
	use SlugIdLookupTrait;

	/**
	 * Maximum number of expressions allowed in a single SQL IN() list.
	 *
	 * Nextcloud's QueryBuilder refuses more than 1000 expressions in an IN()
	 * list (Oracle limit); exceeding it logs an error and emits an "Undefined
	 * array key 0" PHP warning. Batched id lookups must chunk below this bound.
	 *
	 * @var integer
	 */
	private const MAX_IN_LIST_SIZE = 1000;

	/**
	 * What the lookup cache keeps for a query that found no register.
	 *
	 * @var string
	 */
	private const NO_REGISTER = 'none';

	/**
	 * Schema mapper instance
	 *
	 * Used for finding schemas associated with registers.
	 *
	 * @var SchemaMapperInterface Schema mapper instance
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * User session for multi-tenancy (from trait)
	 *
	 * Used to get current user context for multi-tenancy filtering.
	 *
	 * @var IUserSession User session instance
	 */
	protected IUserSession $userSession;

	/**
	 * Group manager for RBAC (from trait)
	 *
	 * Used to check user group memberships for permission verification.
	 *
	 * @var IGroupManager Group manager instance
	 */
	protected IGroupManager $groupManager;

	/**
	 * Event dispatcher instance
	 *
	 * Dispatches events when registers are created, updated, or deleted.
	 *
	 * @var IEventDispatcher Event dispatcher instance
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * Container for lazy resolution of MagicMapper (avoids circular DI).
	 *
	 * @var \Psr\Container\ContainerInterface
	 */
	private readonly \Psr\Container\ContainerInterface $container;

	/**
	 * Structured logger for the resolution diagnostics.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Organisation mapper for multi-tenancy (from trait)
	 *
	 * Used to get active organisation and apply organisation filters.
	 *
	 * @var OrganisationMapperInterface Organisation mapper instance
	 */
	protected OrganisationMapperInterface $organisationMapper;

	/**
	 * App configuration for multitenancy settings
	 *
	 * Used by MultiTenancyTrait for checking multitenancy configuration.
	 *
	 * @var IAppConfig App configuration instance
	 */
	protected IAppConfig $appConfig;

	/**
	 * Request-scoped in-memory cache for find() results
	 *
	 * Prevents redundant DB queries when the same register is looked up
	 * multiple times within one request.
	 *
	 * Keyed on identifier and the multi-tenancy flag only; the same map
	 * SchemaMapper uses, see RequestIdentityMap.
	 *
	 * @var RequestIdentityMap
	 */
	private RequestIdentityMap $findCache;

	/**
	 * Request-scoped map of schema id to the ids of the registers that list it.
	 *
	 * Built on first use from one read of every register; dropped when this
	 * mapper writes a register.
	 *
	 * @var array<string, list<int>>|null
	 */
	private ?array $registersBySchema = null;

	/**
	 * Register lookups kept across requests, under the shared catalogue generation.
	 *
	 * @var MagicCatalogueCache|null
	 */
	private ?MagicCatalogueCache $lookups = null;

	/**
	 * Constructor
	 *
	 * Initializes mapper with database connection and required dependencies
	 * for multi-tenancy, RBAC, and event dispatching.
	 *
	 * @param IDBConnection          $db        Database connection for queries
	 * @param TenancyServices        $tenancy   The organisation mapper, user session and group manager the tenancy and RBAC checks read
	 * @param IAppConfig             $appConfig App configuration for multitenancy settings
	 * @param RegisterMapperServices $services  The schema mapper, the container, the event dispatcher and the logger
	 *
	 * This class carried four `if (isset($this->logger))` logging sites, plus the
	 * ones it inherits from {@see MultiTenancyTrait}, and never declared or
	 * received a logger — the trait's own docblock says "classes should define
	 * this property themselves" and this one did not. `isset()` on an
	 * undeclared property is always false, so every one of those branches was
	 * dead code that read as working instrumentation.
	 *
	 * The cost was concrete: find() answers `DoesNotExistException` for a
	 * register whose row exists, the endpoint turns that into
	 * "Register not found: '19'", and the error-level line that would have said
	 * WHY — "Register not found after filters", carrying `existsBeforeFilter`,
	 * i.e. "the row matched, then a filter removed it" — silently did not fire.
	 * A register that does not exist at all is logged as
	 * "Register does not exist" at debug, not as an error. openregister#2820.
	 *
	 * @return void
	 */
	public function __construct(
		IDBConnection $db,
		TenancyServices $tenancy,
		IAppConfig $appConfig,
		RegisterMapperServices $services,
	) {
		// Initialize parent mapper with table name and entity class.
		parent::__construct(db: $db, tableName: 'openregister_registers', entityClass: Register::class);

		// Store dependencies for use in mapper methods.
		$this->schemaMapper = $services->schemaMapper;
		$this->eventDispatcher = $services->eventDispatcher;
		$this->container = $services->container;
		$this->logger = $services->logger;
		$this->organisationMapper = $tenancy->organisationMapper;
		$this->userSession = $tenancy->userSession;
		$this->groupManager = $tenancy->groupManager;
		$this->appConfig = $appConfig;
		$this->findCache = new RequestIdentityMap();
	}//end __construct()

	/**
	 * Find a register by its ID, with optional extension for statistics
	 *
	 * Includes RBAC and organisation filtering for multi-tenancy.
	 *
	 * @param int|string $id The ID of the register to find
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Register The found register, possibly with stats
	 *
	 * @throws \Exception If RBAC permission check fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function find(
		string|int $id,
		bool $_rbac = true,
		bool $_multitenancy = true,
	): Register {
		// Request-scoped cache, keyed by identifier and the multi-tenancy flag.
		// The RBAC flag is not part of the key: it does not change the row loaded.
		$cached = $this->findCache->get(identifier: $id, multitenancy: $_multitenancy);
		if ($cached instanceof Register) {
			return $cached;
		}

		$register = $this->findFiltered(
			lookup: new RegisterLookup(id: $id, rbac: $_rbac, multitenancy: $_multitenancy)
		);

		// BUG-DB-10: a null uuid or slug is skipped by the map.
		$this->findCache->remember(
			entity: $register,
			multitenancy: $_multitenancy,
			identifiers: [$id, $register->getId(), $register->getUuid(), $register->getSlug()]
		);

		return $register;
	}//end find()

	/**
	 * Load the registers with the given ids in one query, for find() without the organisation filter.
	 *
	 * Each one is remembered under its id only, for find($id, _multitenancy:
	 * false): the same entity find() would have loaded by that id.
	 * A uuid or slug lookup still runs its own query.
	 *
	 * @param array<int, int|string> $ids The ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-every-table-loads-its-registers-and-schemas-in-one-query-each
	 */
	public function preloadUnfiltered(array $ids): void {
		$missing = $this->findCache->idsNotHeldUnfiltered(ids: $ids);
		if (count($missing) < 2) {
			return;
		}

		foreach (array_chunk($missing, self::MAX_IN_LIST_SIZE) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from('openregister_registers')
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));

			foreach ($this->findEntities(query: $qb) as $register) {
				$this->findCache->remember(entity: $register, multitenancy: false, identifiers: [$register->getId()]);
			}
		}
	}//end preloadUnfiltered()

	/**
	 * Run one uncached register lookup through the organisation filter.
	 *
	 * Logs the attempt, probes whether the row exists before the filters (for
	 * the miss diagnostics), then reads the oldest matching row. A miss where
	 * the row existed before the filters (a filter removed it) is logged at
	 * error level; a miss where no such register exists is an ordinary miss,
	 * logged at debug level.
	 *
	 * @param RegisterLookup $lookup The identifier and filter flags.
	 *
	 * @return Register The register.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row survives the filters.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException Never in practice; findEntity() declares it.
	 */
	private function findFiltered(RegisterLookup $lookup): Register {
		$this->logSearch(lookup: $lookup);

		// One column per query, so an index can serve each; the next arm is
		// asked only when this one finds nothing (IdentifierArms).
		foreach (IdentifierArms::of(id: $lookup->id) as $arm) {
			$register = $this->lookupRegister(qb: $this->buildFilteredArmQuery(lookup: $lookup, arm: $arm));
			if ($register !== null) {
				return $register;
			}
		}

		$this->reportMiss(lookup: $lookup, e: null);
	}//end findFiltered()

	/**
	 * Log the start of one uncached register lookup.
	 *
	 * @param RegisterLookup $lookup The identifier and filter flags.
	 *
	 * @return void
	 */
	private function logSearch(RegisterLookup $lookup): void {
		$this->logger->info(
			message: '[RegisterMapper] Searching for register',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $lookup->id,
				'rbac' => $lookup->rbac,
				'multi' => $lookup->multitenancy,
			]
		);
	}//end logSearch()

	/**
	 * The query for one arm of a lookup, through the organisation filter.
	 *
	 * Deterministic slug/uuid resolution: env churn can leave several rows
	 * sharing a slug, which would make findEntity() raise
	 * MultipleObjectsReturnedException (a 500 fleet-wide). The oldest
	 * (lowest-id) register wins; `openregister:registers:dedupe` merges
	 * the duplicates.
	 *
	 * @param RegisterLookup $lookup The identifier and filter flags.
	 * @param string         $arm    The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The filtered query, capped to the oldest row.
	 */
	private function buildFilteredArmQuery(RegisterLookup $lookup, string $arm): IQueryBuilder {
		$qb = $this->buildFindByIdentifierQuery(id: $lookup->id, arm: $arm);
		$this->applyOrganisationFilter(
			qb: $qb,
			columnName: 'organisation',
			allowNullOrg: true,
			multiTenancyEnabled: $lookup->multitenancy
		);
		$qb->orderBy('id', 'ASC');
		$qb->setMaxResults(1);

		return $qb;
	}//end buildFilteredArmQuery()

	/**
	 * The register a lookup query answers, kept across requests.
	 *
	 * The key is the query itself: its SQL and parameters, so the organisation
	 * filter the query carries is part of it and a caller only ever gets the
	 * answer their own query gives. A miss is kept too. Every register write
	 * starts a new generation (see bumpLookups()).
	 *
	 * @param IQueryBuilder $qb The lookup query, filters applied.
	 *
	 * @return Register|null The register, or null when there is none.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) queryKey() is a pure function of the query; there is nothing to inject.
	 */
	private function lookupRegister(IQueryBuilder $qb): ?Register {
		$key    = MagicCatalogueCache::queryKey(qb: $qb);
		$cached = $this->lookups()->get(kind: 'register', table: $key);
		if ($cached === self::NO_REGISTER) {
			return null;
		}

		if (is_string($cached) === true) {
			$register = self::unserializedRegister(stored: $cached);
			if ($register !== null) {
				return $register;
			}
		}

		$register = $this->findEntityOrNull(qb: $qb);
		$this->rememberLookup(key: $key, register: $register);

		return $register;
	}//end lookupRegister()

	/**
	 * The one register the query selects, or null when it selects none.
	 *
	 * @param IQueryBuilder $qb The lookup query.
	 *
	 * @return Register|null The register, or null.
	 */
	private function findEntityOrNull(IQueryBuilder $qb): ?Register {
		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findEntityOrNull()

	/**
	 * Remember a lookup's outcome across requests: the serialised register, or the miss marker.
	 *
	 * @param string        $key      The lookup's query key.
	 * @param Register|null $register The register found, or null for a miss.
	 *
	 * @return void
	 */
	private function rememberLookup(string $key, ?Register $register): void {
		$stored = self::NO_REGISTER;
		if ($register !== null) {
			$stored = serialize($register);
		}

		$this->lookups()->set(kind: 'register', table: $key, value: $stored);
	}//end rememberLookup()

	/**
	 * A register entity read back from the cache, or null when it is not one.
	 *
	 * @param string $stored The serialized entity.
	 *
	 * @return Register|null
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private static function unserializedRegister(string $stored): ?Register {
		try {
			$register = unserialize($stored, ['allowed_classes' => [Register::class, \DateTime::class, \DateTimeImmutable::class]]);
		} catch (\Throwable $e) {
			return null;
		}

		if ($register instanceof Register === false) {
			return null;
		}

		return $register;
	}//end unserializedRegister()

	/**
	 * The cross-request lookup cache, built on first use.
	 *
	 * @return MagicCatalogueCache The cache; a disabled one without a cache factory.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromContainer() is the named constructor of the cache.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function lookups(): MagicCatalogueCache {
		if ($this->lookups === null) {
			$this->lookups = MagicCatalogueCache::fromContainer(container: $this->container, appConfig: $this->appConfig);
		}

		return $this->lookups;
	}//end lookups()

	/**
	 * Drop every register answer kept across requests, on every node.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function bumpLookups(): void {
		$this->registersBySchema = null;
		$this->findCache->forgetAll();
		$this->lookups()->bump();
	}//end bumpLookups()

	/**
	 * Log a register lookup that every arm missed, and rethrow the miss.
	 *
	 * The probe runs only here, on a miss: a hit needs no diagnostics, and asking
	 * it on every lookup doubled the queries of each uncached register read.
	 *
	 * The probe asks the same arms the lookup asked: both come from IdentifierArms::of().
	 *
	 * @param RegisterLookup                                  $lookup The identifier and filter flags.
	 * @param \OCP\AppFramework\Db\DoesNotExistException|null $e      The last arm's miss.
	 *
	 * @return never
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException Always.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	private function reportMiss(RegisterLookup $lookup, ?\OCP\AppFramework\Db\DoesNotExistException $e): never {
		$e ??= new DoesNotExistException('Register not found: ' . $lookup->id);
		$existsBeforeFilter = $this->probeRegisterBeforeFilters(id: $lookup->id, arms: IdentifierArms::of(id: $lookup->id));
		$context = self::missContext(lookup: $lookup, existsBeforeFilter: $existsBeforeFilter) + ['error' => $e->getMessage()];

		// `existsBeforeFilter` separates "no such row" from "the row matched
		// and then a filter removed it": a bad identifier versus a scoping bug.
		// Only the scoping bug is an error. A register that does not exist is an
		// ordinary miss: callers such as ExternalIntegrationRouter probe several
		// spellings of a register slug and catch this exception, and the probe
		// above has already logged the absence at warning level, so this line is
		// debug to avoid reporting the same miss twice.
		if ($existsBeforeFilter === false) {
			$this->logger->debug(message: '[RegisterMapper] Register does not exist', context: $context);
			throw $e;
		}

		$this->logger->error(message: '[RegisterMapper] Register not found after filters', context: $context);
		throw $e;
	}//end reportMiss()

	/**
	 * The log context of a register lookup that every arm missed, without the error.
	 *
	 * @param RegisterLookup $lookup             The identifier and filter flags.
	 * @param bool           $existsBeforeFilter Whether a row matched before the filters.
	 *
	 * @return array<string, mixed> The context, in log order.
	 */
	private static function missContext(RegisterLookup $lookup, bool $existsBeforeFilter): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'identifier' => $lookup->id,
			'existsBeforeFilter' => $existsBeforeFilter,
			'multiEnabled' => $lookup->multitenancy,
			'rbacEnabled' => $lookup->rbac,
		];
	}//end missContext()

	/**
	 * A query for the register one arm of an identifier matches.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	private function buildFindByIdentifierQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where(IdentifierArms::condition(qb: $qb, arm: $arm, id: $id));

		return $qb;
	}//end buildFindByIdentifierQuery()

	/**
	 * Whether the register exists before the organisation filter, for the
	 * not-found diagnostics. Each arm's probe is capped to one row in id order,
	 * so duplicate slugs cannot raise MultipleObjectsReturnedException out of it.
	 *
	 * @param int|string         $id   The identifier.
	 * @param array<int, string> $arms The arms the lookup asked, in order.
	 *
	 * @return bool Whether a row matched.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function probeRegisterBeforeFilters(string|int $id, array $arms): bool {
		$cause = \OCP\AppFramework\Db\DoesNotExistException::class;
		foreach ($arms as $arm) {
			try {
				$testResult = $this->findEntity(query: $this->buildProbeQuery(id: $id, arm: $arm));
			} catch (\OCP\AppFramework\Db\DoesNotExistException|\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
				$cause = $e::class;
				continue;
			}

			$this->logProbeHit(id: $id, register: $testResult);
			return true;
		}

		$this->logProbeMiss(id: $id, cause: $cause);
		return false;
	}//end probeRegisterBeforeFilters()

	/**
	 * The unfiltered probe query for one arm, capped to the oldest row so
	 * duplicate slugs cannot raise MultipleObjectsReturnedException.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 */
	private function buildProbeQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->buildFindByIdentifierQuery(id: $id, arm: $arm);
		$qb->orderBy('id', 'ASC');
		$qb->setMaxResults(1);

		return $qb;
	}//end buildProbeQuery()

	/**
	 * Log that the probe found the register before the filters.
	 *
	 * @param int|string $id       The identifier.
	 * @param Register   $register The row the probe found.
	 *
	 * @return void
	 */
	private function logProbeHit(string|int $id, Register $register): void {
		$this->logger->debug(
			message: '[RegisterMapper] Register exists before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'registerId' => $register->getId(),
				'organisation' => $register->getOrganisation(),
			]
		);
	}//end logProbeHit()

	/**
	 * Log that no arm found the register before the filters.
	 *
	 * The exception class is recorded in `cause` rather than hedged in prose:
	 * absence and duplication have different fixes (learniq#620).
	 *
	 * @param int|string $id    The identifier.
	 * @param string     $cause The class of the last arm's exception.
	 *
	 * @return void
	 */
	private function logProbeMiss(string|int $id, string $cause): void {
		$this->logger->warning(
			message: '[RegisterMapper] Register not resolvable before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'cause' => $cause,
			]
		);
	}//end logProbeMiss()

	/**
	 * Clear the request-scoped find cache for a specific register
	 *
	 * Used by the runtime-schema-api CRUD path to drop the in-memory
	 * cache entry after a mutation, so the next find() call re-reads
	 * from the database. Clears every cache key that referenced the
	 * given register (by id, uuid, slug) across both RBAC/multi-tenancy
	 * flag combinations.
	 *
	 * @param int $registerId The register ID to drop from the find cache.
	 *
	 * @return void
	 */
	public function clearFindCache(int $registerId): void {
		// Drop every key that points at this register.
		$this->findCache->forget(entityId: $registerId);
		$this->lookups()->bump();
	}//end clearFindCache()

	/**
	 * Every register an identifier could resolve to, across all organisations.
	 *
	 * A superset of what ImportHandler's register lookup matches (`find()` with
	 * the slug lower-cased: uuid, `LOWER(slug)`, numeric id). The uuid is
	 * compared case-insensitively too, so an upper-cased uuid cannot miss here
	 * and hit in the importer. No RBAC and no organisation filter: the caller
	 * judges each row.
	 *
	 * @param string $identifier A uuid, slug (any case) or numeric id.
	 * @param int    $limit      Maximum number of rows.
	 *
	 * @return list<Register> The matching registers.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function findAllByIdentifier(string $identifier, int $limit = 100): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where($this->identifierConditions(qb: $qb, identifier: $identifier))
			->setMaxResults($limit);

		return array_map(
			static fn (array $row): Register => (new Register())->fromRow($row),
			$this->fetchRows(qb: $qb)
		);
	}//end findAllByIdentifier()

	/**
	 * The identifier match: uuid or slug case-insensitively, and the numeric id for a numeric identifier.
	 *
	 * @param IQueryBuilder $qb         The query the parameters are bound to.
	 * @param string        $identifier The identifier.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression The OR of the matches.
	 */
	private function identifierConditions(IQueryBuilder $qb, string $identifier): \OCP\DB\QueryBuilder\ICompositeExpression {
		$lower = strtolower($identifier);
		$conditions = $qb->expr()->orX(
			$qb->expr()->eq($qb->func()->lower('uuid'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq($qb->func()->lower('slug'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR))
		);
		if (is_numeric($identifier) === true) {
			$conditions->add(
				$qb->expr()->eq('id', $qb->createNamedParameter(value: (int)$identifier, type: IQueryBuilder::PARAM_INT))
			);
		}

		return $conditions;
	}//end identifierConditions()

	/**
	 * Run a query and read every row with fetch(), closing the cursor.
	 *
	 * NC's IResult (OC\DB\ResultAdapter) does not expose Doctrine's fetchAllAssociative()
	 * on every supported server (absent on NC 32), so rows are read one by one.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = $row;
		}

		$result->closeCursor();

		return $rows;
	}//end fetchRows()

	/**
	 * Finds multiple registers by id
	 *
	 * @param array $ids The ids of the registers
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If a register does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple registers are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @todo: refactor this into find all
	 *
	 * @return Register[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function findMultiple(array $ids, bool $_rbac = true, bool $_multitenancy = true): array {
		$result = [];
		foreach ($ids as $id) {
			$register = $this->findOrSkip(lookup: new RegisterLookup(id: $id, rbac: $_rbac, multitenancy: $_multitenancy));
			if ($register !== null) {
				$result[] = $register;
			}
		}

		return $result;
	}//end findMultiple()

	/**
	 * Find one register of a batch, or null when it is to be left out of the batch.
	 *
	 * Ids that do not resolve to exactly one register are left out (logged at
	 * debug level); a database error drops that id rather than failing the whole
	 * batch (logged as a warning).
	 *
	 * @param RegisterLookup $lookup The id and filter flags.
	 *
	 * @return Register|null The register, or null when it is skipped.
	 */
	private function findOrSkip(RegisterLookup $lookup): ?Register {
		try {
			return $this->find(id: $lookup->id, _rbac: $lookup->rbac, _multitenancy: $lookup->multitenancy);
		} catch (\OCP\AppFramework\Db\DoesNotExistException|\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
			// Ids that do not resolve to exactly one register are left out of the result.
			$this->logger->debug(
				message: '[RegisterMapper] findMultiple skips a register id that does not resolve',
				context: self::skipContext(lookup: $lookup, error: $e)
			);
		} catch (\OCP\DB\Exception $e) {
			// A database error drops this id from the result rather than failing the whole batch.
			$this->logger->warning(
				message: '[RegisterMapper] findMultiple skips a register after a database error',
				context: self::skipContext(lookup: $lookup, error: $e)
			);
		}

		return null;
	}//end findOrSkip()

	/**
	 * The log context of a register id findMultiple leaves out.
	 *
	 * @param RegisterLookup $lookup The lookup that was skipped.
	 * @param \Throwable     $error  Why it was skipped.
	 *
	 * @return array{id: mixed, exception: string} The context.
	 */
	private static function skipContext(RegisterLookup $lookup, \Throwable $error): array {
		return [
			'id' => $lookup->id,
			'exception' => $error->getMessage(),
		];
	}//end skipContext()

	/**
	 * Find multiple registers by IDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple registers,
	 * register: * significantly improving performance compared to individual queries.
	 *
	 * @param array $ids Array of register IDs to find.
	 *
	 * @return Entity&Register[]
	 *
	 * @psalm-return array<Entity&Register>
	 */
	public function findMultipleOptimized(array $ids): array {
		if ($ids === []) {
			return [];
		}

		$registers = [];

		// Chunk below the 1000-expression IN() ceiling (Oracle limit enforced by
		// Nextcloud's QueryBuilder). Registers are fewer than schemas today, but
		// this list is caller-supplied and unbounded.
		foreach (array_chunk($ids, self::MAX_IN_LIST_SIZE) as $chunk) {
			$registers = array_replace($registers, $this->registersOfChunk(ids: $chunk));
		}

		return $registers;
	}//end findMultipleOptimized()

	/**
	 * The registers with these ids, by id, each remembered in the find cache.
	 *
	 * The unfiltered row is what find($id, _multitenancy: false) loads, so a later
	 * lookup of this id in the same request needs no query of its own.
	 *
	 * @param array $ids At most MAX_IN_LIST_SIZE register ids.
	 *
	 * @return array<int|string, Register> The registers, keyed by their id.
	 */
	private function registersOfChunk(array $ids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

		$registers = [];
		foreach ($this->fetchRows(qb: $qb) as $row) {
			$register = (new Register())->fromRow($row);
			$registers[$row['id']] = $register;
			$this->findCache->remember(entity: $register, multitenancy: false, identifiers: [$register->getId()]);
		}

		return $registers;
	}//end registersOfChunk()

	/**
	 * Find all registers, files: with optional extension for statistics
	 *
	 * @param int|null $limit The limit of the results
	 * @param int|null $offset The offset of the results
	 * @param array|null $filters The filters to apply
	 * @param array|null $searchConditions Array of search conditions
	 * @param array|null $searchParams Array of search parameters
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Register[]
	 *
	 * @psalm-return                                list<\OCA\OpenRegister\Db\Register>
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $_rbac is kept for the interface; it never narrowed the list.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function findAll(
		int|null $limit = null,
		int|null $offset = null,
		array|null $filters = [],
		array|null $searchConditions = [],
		array|null $searchParams = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		// $_rbac does not narrow a register list: registers are filtered by organisation only.
		return $this->findListed(
			listing: new RegisterListing(
				query: new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: ($offset ?? 0), filters: ($filters ?? [])),
				searchConditions: ($searchConditions ?? []),
				searchParams: ($searchParams ?? []),
				multitenancy: $_multitenancy
			)
		);
	}//end findAll()

	/**
	 * Find one page of registers, as a listing describes it.
	 *
	 * Every row, unfiltered, is read once per request (the save path asks it per
	 * object); any narrower listing runs its own query.
	 *
	 * @param RegisterListing $listing The page, column filters, raw search conditions and organisation filter.
	 *
	 * @return Register[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function findListed(RegisterListing $listing): array {
		$everyRow   = $listing->asksEveryRow();
		$remembered = $this->rememberedList(listing: $listing);
		if ($remembered !== null) {
			return $remembered;
		}

		$qb = $this->listedQuery(query: $listing->query);
		$this->applySearchConditions(qb: $qb, listing: $listing);

		$registers = $this->findInTenancy(qb: $qb, multitenancy: $listing->multitenancy);
		if ($everyRow === true) {
			$this->findCache->rememberAll(multitenancy: $listing->multitenancy, entities: $registers);
		}

		return $registers;
	}//end findListed()

	/**
	 * The list this request already read, when the listing asks for every row.
	 *
	 * @param RegisterListing $listing The listing.
	 *
	 * @return Register[]|null The remembered registers, or null when the listing is narrower or nothing is remembered yet.
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>|null
	 */
	private function rememberedList(RegisterListing $listing): ?array {
		if ($listing->asksEveryRow() === false) {
			return null;
		}

		$remembered = $this->findCache->all(multitenancy: $listing->multitenancy);
		if ($remembered === null) {
			return null;
		}

		return array_values(array_filter($remembered, static fn ($entity): bool => $entity instanceof Register));
	}//end rememberedList()

	/**
	 * The register list query for one page of column-filtered rows.
	 *
	 * @param ListQuery $query The limit (unbounded for every row), the offset and the column filters.
	 *
	 * @return IQueryBuilder The query, before search conditions and the organisation filter.
	 */
	private function listedQuery(ListQuery $query): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->setMaxResults($query->limitOrNull())
			->setFirstResult($query->offset ?? 0);

		$this->applyColumnFilters(qb: $qb, filters: $query->filters);

		return $qb;
	}//end listedQuery()

	/**
	 * The registers a query finds, limited to the caller's organisations when multitenancy applies.
	 *
	 * Registers without an organisation stay visible.
	 *
	 * @param IQueryBuilder $qb           The query.
	 * @param bool          $multitenancy Whether to apply the organisation filter.
	 *
	 * @return Register[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>
	 */
	private function findInTenancy(IQueryBuilder $qb, bool $multitenancy): array {
		$this->applyOrganisationFilter(
			qb: $qb,
			columnName: 'organisation',
			allowNullOrg: true,
			multiTenancyEnabled: $multitenancy
		);

		return $this->findEntities(query: $qb);
	}//end findInTenancy()

	/**
	 * OR a listing's raw search conditions into the query and bind their parameters.
	 *
	 * Nothing is added, and no parameter is bound, when there are no conditions.
	 *
	 * @param IQueryBuilder   $qb      The query to add the conditions to.
	 * @param RegisterListing $listing The SQL fragments, joined with OR, and their parameter values.
	 *
	 * @return void
	 */
	private function applySearchConditions(IQueryBuilder $qb, RegisterListing $listing): void {
		if (empty($listing->searchConditions) === true) {
			return;
		}

		$qb->andWhere('(' . implode(' OR ', $listing->searchConditions) . ')');
		foreach ($listing->searchParams as $param => $value) {
			$qb->setParameter($param, $value);
		}
	}//end applySearchConditions()

	/**
	 * Insert a new entity
	 *
	 * Includes RBAC permission check and auto-sets organisation from active session.
	 *
	 * @param Register $entity The register to insert
	 *
	 * @return Register The inserted register
	 *
	 * @throws \Exception If RBAC permission check fails
	 * @psalm-suppress LessSpecificImplementedReturnType - Register is more specific than Entity
	 */
	public function insert(Entity $entity): Entity {
		// Verify RBAC permission to create registers.
		$this->verifyRbacPermission(action: 'create', entityType: 'register');
		// Auto-set organisation from active session.
		$this->setOrganisationOnCreate(entity: $entity);

		// Auto-set owner from current user session.
		$this->setOwnerOnCreate(entity: $entity);
		$this->assertActionStepAuthors(register: $entity, stored: null);

		$entity = parent::insert(entity: $entity);
		$this->bumpLookups();

		// Dispatch creation event.
		$this->eventDispatcher->dispatchTyped(new RegisterCreatedEvent(register: $entity));

		return $entity;
	}//end insert()

	/**
	 * Ensures that a register object has a UUID and a slug.
	 *
	 * @param Register $register The register object to clean
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	private function cleanObject(Register $register): void {
		// Check if UUID is set, if not, generate a new one.
		if ($register->getUuid() === null) {
			$register->setUuid((string)Uuid::v4());
		}

		// Ensure the object has a slug.
		if (empty($register->getSlug()) === true) {
			$register->setSlug($this->slugFromTitle(title: $register->getTitle()));
		}

		$this->applyVersionAndSourceDefaults(register: $register);

		$this->validateAuthorizationDeny(register: $register);
	}//end cleanObject()

	/**
	 * Refuse new or changed inline action steps the saver may not author.
	 *
	 * A register's declared actions are inherited by its schemas, and their
	 * steps are stored and published as a flow the first time anyone runs the
	 * action, so the author is judged at the save that writes them (the node
	 * rights live in Processes, behind NodeRightsMapInterface). An action whose
	 * steps match the stored row is not judged. Without a node-rights map to
	 * ask, only command-line work (install, `occ`) may change the actions.
	 *
	 * @param Register      $register The register being saved.
	 * @param Register|null $stored   Its stored row, or null on a create.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When a step may not be declared by this saver.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	private function assertActionStepAuthors(Register $register, ?Register $stored): void {
		$configuration = $register->getConfiguration();
		$before        = ($stored?->getConfiguration() ?? []);
		$rights        = $this->nodeRights();
		if ($rights !== null) {
			$rights->assertCallerMayDeclareActionSteps(configuration: $configuration, stored: $before);
			return;
		}

		$key = 'x-openregister-action';
		if (PHP_SAPI !== 'cli' && ($configuration[$key] ?? null) !== ($before[$key] ?? null)) {
			throw new RuntimeException('The declared actions cannot be checked against the node rights; refusing to save them.');
		}
	}//end assertActionStepAuthors()

	/**
	 * The node-rights map, or null when the container cannot provide one.
	 *
	 * @return NodeRightsMapInterface|null The map, or null.
	 */
	private function nodeRights(): ?NodeRightsMapInterface {
		try {
			$rights = $this->container->get(NodeRightsMapInterface::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($rights instanceof NodeRightsMapInterface) {
			return $rights;
		}

		return null;
	}//end nodeRights()

	/**
	 * A slug from a register title: lowercased, anything but a-z, 0-9 and dashes
	 * turned into a dash, runs of dashes collapsed, and no dash at either end.
	 *
	 * @param string|null $title The title, or null for the word "register".
	 *
	 * @return string
	 */
	private function slugFromTitle(string|null $title): string {
		// Convert to lowercase and replace spaces with dashes.
		$slug = strtolower(trim($title ?? 'register'));
		// Assuming title is used for slug.
		// Remove special characters.
		$slug = preg_replace('/[^a-z0-9-]/', '-', $slug);
		// Remove multiple dashes.
		$slug = preg_replace('/-+/', '-', $slug);
		// Remove leading/trailing dashes.
		return trim($slug, '-');
	}//end slugFromTitle()

	/**
	 * Give a register without a version 0.0.1, and one without a source 'internal'.
	 *
	 * @param Register $register The register.
	 *
	 * @return void
	 */
	private function applyVersionAndSourceDefaults(Register $register): void {
		// Ensure the object has a version.
		if ($register->getVersion() === null) {
			$register->setVersion('0.0.1');
		}

		// Ensure the object has a source set to 'internal' by default.
		if ($register->getSource() === null || $register->getSource() === '') {
			$register->setSource('internal');
		}
	}//end applyVersionAndSourceDefaults()

	/**
	 * Refuse an authorization block whose deny contradicts its own grants.
	 *
	 * The register is where `manage` lives, so this is the level the
	 * orphaned-administration refusal actually bites at: a register whose
	 * `manage` verb has been denied to the last principal holding it can no
	 * longer have its own access rules edited, and is recoverable only from the
	 * database.
	 *
	 * @param Register $register Register to validate.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\AuthorizationBlockException When the block contradicts itself.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function validateAuthorizationDeny(Register $register): void {
		$authorization = $register->getAuthorization();
		$roleDefinitions = $this->roleDefinitionsOf(register: $register);

		if ($this->isEmptyAuthorization(authorization: $authorization) === true && $roleDefinitions === null) {
			return;
		}

		$subject = $this->authorizationSubject(register: $register);

		// The catalogue check runs FIRST, and it is the only one that reads the
		// register's ROLE definitions: a role's `actions` array is where an
		// unknown verb used to survive longest. It matched nothing, so it
		// granted nothing, and the role read as correctly configured in every
		// screen that showed it.
		AccessDeclarationValidators::permissionCatalogue(eventDispatcher: $this->eventDispatcher)->assertGrantable(
			declaration: new GrantDeclaration(authorization: $authorization, roleDefinitions: $roleDefinitions, subject: $subject)
		);

		if ($this->isEmptyAuthorization(authorization: $authorization) === true) {
			return;
		}

		$this->assertRulesStorable(register: $register, subject: $subject);
	}//end validateAuthorizationDeny()

	/**
	 * Refuse a non-empty authorization whose conditions, rule keys or deny rules cannot be stored.
	 *
	 * @param Register $register The register being saved.
	 * @param string   $subject  How the register is named in a refusal.
	 *
	 * @return void
	 *
	 * @throws ValidationException When a rule cannot be stored.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacChecks and AccessDeclarationValidators are the validator factories; there is nothing to inject.
	 */
	private function assertRulesStorable(Register $register, string $subject): void {
		RbacChecks::metadataConditions(db: $this->db)->assertRegisterSavable(register: $register, subject: $subject);
		RbacChecks::unknownRuleKeys(db: $this->db)->assertRegisterSavable(register: $register, subject: $subject);

		AccessDeclarationValidators::denyValidator()->assertStorable(
			authorization: $register->getAuthorization(),
			subject: $subject
		);
	}//end assertRulesStorable()

	/**
	 * The role definitions the register's configuration declares, or null when it declares none.
	 *
	 * @param Register $register The register.
	 *
	 * @return mixed The `roles` entry of the configuration, or null.
	 */
	private function roleDefinitionsOf(Register $register): mixed {
		$configuration = $register->getConfiguration();
		return ($configuration['roles'] ?? null);
	}//end roleDefinitionsOf()

	/**
	 * Whether an authorization block is missing: not an array, or an empty one.
	 *
	 * @param mixed $authorization The block as stored.
	 *
	 * @return bool
	 */
	private function isEmptyAuthorization(mixed $authorization): bool {
		return is_array($authorization) === false || $authorization === [];
	}//end isEmptyAuthorization()

	/**
	 * How a refusal names the register: by slug, else title, else empty.
	 *
	 * @param Register $register The register.
	 *
	 * @return string
	 */
	private function authorizationSubject(Register $register): string {
		return sprintf('the register "%s"', (string)($register->getSlug() ?? $register->getTitle() ?? ''));
	}//end authorizationSubject()

	/**
	 * Create a new register from an array of data
	 *
	 * @param array $object The data to create the register from
	 *
	 * @return Register The created register
	 */
	public function createFromArray(array $object): Register {
		$register = new Register();
		$register->hydrate(object: $object);

		// Clean the register object to ensure UUID, slug, and version are set.
		$this->cleanObject(register: $register);

		$register = $this->insert(entity: $register);

		return $register;
	}//end createFromArray()

	/**
	 * Update an entity
	 *
	 * @param Register $entity The register to update
	 *
	 * @return Register The updated register
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Register is more specific than Entity
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-a-register-save-that-changes-nothing-publishes-nothing
	 */
	public function update(Entity $entity): Entity {
		// Verify RBAC permission to update registers.
		$this->verifyRbacPermission(action: 'update', entityType: 'register');
		// Verify entity belongs to active organisation.
		$this->verifyOrganisationAccess(entity: $entity);

		$oldSchema = $this->storedRegister(id: $entity->getId());

		// Clean the register object to ensure UUID, slug, and version are set.
		$this->cleanObject(register: $entity);
		$this->assertActionStepAuthors(register: $entity, stored: $oldSchema);

		$entity = parent::update(entity: $entity);
		$this->bumpLookups();

		// Dispatch the update event only when the register actually changed. An
		// app re-importing its unchanged register (setup wizard, example data)
		// otherwise told every admin "Register was updated" while they edited an object.
		if ((new EntityChangeDetector())->changed(old: $oldSchema, new: $entity) === true) {
			$this->eventDispatcher->dispatchTyped(new RegisterUpdatedEvent(newRegister: $entity, oldRegister: $oldSchema));
		}

		return $entity;
	}//end update()

	/**
	 * The register row as stored, read without the organisation filter, for the update event.
	 *
	 * @param mixed $id The register id.
	 *
	 * @return Register The stored register.
	 *
	 * @throws DoesNotExistException When no row has this id.
	 */
	private function storedRegister(mixed $id): Register {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end storedRegister()

	/**
	 * Update an existing register from an array of data
	 *
	 * @param int $id The ID of the register to update
	 * @param array $object The new data for the register
	 *
	 * @return Register The updated register
	 */
	public function updateFromArray(int $id, array $object): Register {
		// Disable multitenancy filtering for update operations.
		// When updating by ID, we want to find the register regardless of organisation.
		// Access verification happens in update() method via verifyOrganisationAccess().
		$register = $this->find(id: $id, _multitenancy: false);

		// Set or update the version.
		if (isset($object['version']) === false) {
			$currentVersion = $register->getVersion() ?? '0.0.0';
			$register->setVersion((new RegisterMapperHelper())->bumpPatchVersion(version: $currentVersion));
		}

		$register->hydrate(object: $object);

		// Clean the register object to ensure UUID, extend: slug, files: and version are set.
		$this->cleanObject(register: $register);

		$register = $this->update(entity: $register);

		return $register;
	}//end updateFromArray()

	/**
	 * Delete a register only if no objects are attached
	 *
	 * @param Register $entity The register to delete
	 *
	 * @throws \Exception If objects are still attached to the register
	 *
	 * @return Register The deleted register
	 */
	public function delete(Entity $entity): Register {
		// Verify RBAC permission to delete registers.
		$this->verifyRbacPermission(action: 'delete', entityType: 'register');
		// Verify entity belongs to active organisation.
		$this->verifyOrganisationAccess(entity: $entity);

		$this->assertNoObjectsAttached(entity: $entity);

		// Proceed with deletion if no objects are attached.
		$result = parent::delete(entity: $entity);
		$this->bumpLookups();

		// Dispatch deletion event.
		$this->eventDispatcher->dispatchTyped(
			new RegisterDeletedEvent(register: $entity)
		);

		return $result;
	}//end delete()

	/**
	 * Refuse deleting a register that still has objects attached.
	 *
	 * @param Entity $entity The register being deleted.
	 *
	 * @return void
	 *
	 * @throws ValidationException When objects are still attached.
	 */
	private function assertNoObjectsAttached(Entity $entity): void {
		$registerId = $entity->id;
		if (method_exists($entity, 'getId') === true) {
			$registerId = $entity->getId();
		}

		$objectEntityMapper = $this->container->get(MagicMapperInterface::class);
		$stats = $objectEntityMapper->getStatistics(scope: new StatisticsScope(registerId: $registerId));
		if (($stats['total'] ?? 0) > 0) {
			throw new ValidationException(message: 'Cannot delete register: objects are still attached.');
		}
	}//end assertNoObjectsAttached()

	/**
	 * The schemas linked to a register the caller already holds.
	 *
	 * Same answer as getSchemasByRegisterId() without reading the register again:
	 * for callers that loaded it through findAll() or find() with the same access
	 * rules (the dashboard reads every register in its answer this way).
	 *
	 * @param Register $register The register.
	 * @param bool $_rbac Whether to apply RBAC permission checks to the schemas.
	 *
	 * @return Schema[] The linked schemas that could be loaded, in the register's order.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flag controls security filtering behavior
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function getSchemasOfRegister(Register $register, bool $_rbac = true): array {
		return $this->findLinkedSchemas(schemaIds: $register->getSchemas(), _rbac: $_rbac);
	}//end getSchemasOfRegister()

	/**
	 * Get all schemas associated with a register
	 *
	 * @param int $registerId The ID of the register
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function getSchemasByRegisterId(
		int $registerId,
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		$register = $this->find(
			id: $registerId,
			_rbac: $_rbac,
			_multitenancy: $_multitenancy
		);

		return $this->findLinkedSchemas(schemaIds: $register->getSchemas(), _rbac: $_rbac);
	}//end getSchemasByRegisterId()

	/**
	 * Fetch each schema a register links, skipping the ones that no longer exist.
	 *
	 * Uses $_multitenancy=false to bypass the organisation filter: the register
	 * has already passed access checks, so schemas linked to an accessible
	 * register can always be found.
	 *
	 * @param array $schemaIds The register's schema ids.
	 * @param bool  $_rbac     Whether to apply RBAC filtering to each schema.
	 *
	 * @return Schema[] The schemas found, in link order.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private function findLinkedSchemas(array $schemaIds, bool $_rbac): array {
		$this->schemaMapper->preloadUnfiltered(ids: array_map('intval', $schemaIds));
		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				$schemas[] = $this->schemaMapper->find(id: (int)$schemaId, _extend: [], _rbac: $_rbac, _multitenancy: false);
			} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
				// Schema not found, skip it (similar to RegistersController behavior).
				continue;
			}
		}

		return $schemas;
	}//end findLinkedSchemas()

	/**
	 * Retrieves the ID of the first register that includes the given schema ID.
	 *
	 * This method searches the `openregister_registers` table for a register
	 * whose `schemas` field (a string) contains the specified schema ID, register: using
	 * a regular expression for exact word matching. If a match is found, schema: the ID
	 * of the first such register is returned. Otherwise, extend: it returns null.
	 *
	 * @param int $schemaId The ID of the schema to search for.
	 *
	 * @return int|null The ID of the first matching register, files: or null if none found.
	 */
	public function getFirstRegisterWithSchema(int $schemaId): ?int {
		$matches = $this->getAllRegisterIdsWithSchema(schemaId: $schemaId);
		return ($matches[0] ?? null);
	}//end getFirstRegisterWithSchema()

	/**
	 * Retrieves the IDs of all registers that include the given schema ID.
	 *
	 * A schema may be referenced by more than one register. Callers that make a
	 * security decision off register-level configuration (e.g. the
	 * inheritFromPublic cascade) must consider every register rather than an
	 * arbitrary first match, so the verdict is deterministic across nodes and
	 * restores. IDs are returned in ascending order for stability.
	 *
	 * @param int $schemaId The ID of the schema to search for.
	 *
	 * @return int[] The IDs of all matching registers (empty when none found).
	 */
	public function getAllRegisterIdsWithSchema(int $schemaId): array {
		if ($this->registersBySchema === null) {
			$this->registersBySchema = $this->registersBySchemaAcrossRequests();
		}

		return ($this->registersBySchema[(string)$schemaId] ?? []);
	}//end getAllRegisterIdsWithSchema()

	/**
	 * The schema-to-registers map, from the cross-request cache or one read of every register.
	 *
	 * @return array<string, list<int>>
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function registersBySchemaAcrossRequests(): array {
		$cached = $this->lookups()->get(kind: 'registers-by-schema', table: 'all');
		if (is_array($cached) === true) {
			return $cached;
		}

		$bySchema = $this->readRegistersBySchema();
		$this->lookups()->set(kind: 'registers-by-schema', table: 'all', value: $bySchema);

		return $bySchema;
	}//end registersBySchemaAcrossRequests()

	/**
	 * Read every register once and map each schema id it lists to the register ids, ascending.
	 *
	 * @return array<string, list<int>>
	 */
	private function readRegistersBySchema(): array {
		// Three platforms in production: SQLite (no REGEXP function),
		// MariaDB / MySQL (has REGEXP), and Postgres (has SIMILAR TO
		// but stores the `schemas` column as `json`, which doesn't
		// even cast cleanly to text for a LIKE prefilter without an
		// explicit `::text` cast). The intersection of "portable" and
		// "works regardless of `schemas` column type" is "fetch every
		// register row and decode in PHP".
		//
		// Registers are O(10s) per install, so the cost is trivial.
		// The previous MySQL-only REGEXP query (with `[[:<:]]N[[:>:]]`
		// word-boundary syntax) is replaced wholesale — see #50.
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'schemas')
			->from('openregister_registers');

		// NC's IResult (OC\DB\ResultAdapter) does not expose Doctrine's
		// fetchAllAssociative() on every supported server (absent on NC 32) —
		// calling it throws "undefined method". This method runs inside the
		// PermissionHandlerInterface authorization resolver (getRegisterForSchema), whose
		// catch re-throws as AuthorizationUnresolvableException and FAIL-CLOSES
		// the action — so on NC 32 EVERY RBAC-checked read (find(): dashboard
		// widgets, status-transition engine, single-object reads) is denied,
		// even for admin. Iterate fetch() instead, matching MarkerLookupTrait.
		return self::registerIdsBySchema(rows: $this->fetchRows(qb: $qb));
	}//end readRegistersBySchema()

	/**
	 * Index register rows by the schema ids they list: schema id => sorted, unique register ids.
	 *
	 * @param array<int, array<string, mixed>> $rows Register rows with `id` and `schemas`.
	 *
	 * @return array<string, int[]> The index.
	 */
	private static function registerIdsBySchema(array $rows): array {
		$bySchema = [];
		foreach ($rows as $row) {
			$schemas = (new RegisterMapperHelper())->decodeSchemasField(raw: ($row['schemas'] ?? null));
			foreach (array_unique(array_map('strval', $schemas)) as $candidate) {
				$bySchema[$candidate][] = (int)$row['id'];
			}
		}

		foreach ($bySchema as $schema => $ids) {
			sort($ids);
			$bySchema[$schema] = $ids;
		}

		return $bySchema;
	}//end registerIdsBySchema()
}//end class

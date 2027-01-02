<?php

/**
 * OpenReg  ister Audit Trail
 *
 * This file contains the class for handling audit trail related operations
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

use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use Closure;
use DateTime;
use Exception;
use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Db\Schema\AnnotationVocabulary;
use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks;
use OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck;
use OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads;
use OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration;
use OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache;
use OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser;
use OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Db\SchemaMapper\SchemaComposition;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults;
use OCA\OpenRegister\Db\SchemaMapper\SchemaLookup;
use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace;
use OCA\OpenRegister\Db\SchemaMapper\SchemaReferenceSearch;
use OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo;
use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSaveCheckState;
use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaRegisterReads;
use OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception as DBException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * SchemaMapper handles database operations for Schema entities
 *
 * Mapper for Schema entities with multi-tenancy and RBAC support.
 * Provides CRUD operations with automatic organisation filtering, RBAC checks,
 * schema extension resolution, and event dispatching.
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
 * @method Schema insertOrUpdate(Entity $entity)
 * @method Schema findEntity(IQueryBuilder $query)
 * @method list<Schema> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Schema>
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)           Many methods required for schema management and analysis
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.StaticAccess)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class SchemaMapper extends QBMapper implements SchemaMapperInterface {

	use ColumnFiltersTrait;
	use MultiTenancyTrait;
	use SlugIdLookupTrait;

	/**
	 * Maximum number of expressions allowed in a single SQL IN() list.
	 *
	 * Nextcloud's QueryBuilder refuses to emit more than 1000 expressions in an
	 * IN() list because Oracle rejects them; exceeding it logs an error and
	 * emits an "Undefined array key 0" PHP warning. Batched id lookups must be
	 * chunked below this bound.
	 *
	 * @var integer
	 */
	private const MAX_IN_LIST_SIZE = 1000;

	/**
	 * The warning recorded per dropped configuration key, by why it was dropped; unknown keys first.
	 *
	 * @var array<string, string>
	 */
	private const DROPPED_KEY_MESSAGES = [
		'unknown' => 'The configuration key "%s" is not a declared x-openregister-* key and was dropped.',
		'refused' => 'The value of configuration key "%s" was invalid, so it was dropped or only partly kept.',
	];

	/**
	 * App configuration for multi-tenancy settings
	 *
	 * Used by MultiTenancyTrait to check multi-tenancy status.
	 *
	 * @var IAppConfig App configuration instance
	 */
	private IAppConfig $appConfig;

	/**
	 * Request-scoped in-memory cache for find() results
	 *
	 * Prevents redundant DB queries when the same schema is looked up
	 * multiple times within one request (e.g. controller → service → render).
	 * Keyed on identifier and the multi-tenancy flag only; see RequestIdentityMap.
	 *
	 * @var RequestIdentityMap
	 */
	private RequestIdentityMap $findCache;

	/**
	 * The `$ref` loads, register-scoped lookups and update event counts of this request.
	 *
	 * @var SchemaRequestMemo
	 */
	private readonly SchemaRequestMemo $memo;

	// Note: $appConfig is provided by MultiTenancyTrait (protected ?IAppConfig $appConfig=null)
	// We assign it in the constructor to make it available to the trait methods.

	/**
	 * What the declaration checks of a save read: the ignored annotations, the stored row and the warn flag.
	 *
	 * @var SchemaSaveCheckState|null
	 */
	private ?SchemaSaveCheckState $saveChecks = null;

	/**
	 * Cross-request cache of stored rows, keyed on id and `updated` stamp.
	 *
	 * @var SchemaRowCache
	 */
	private SchemaRowCache $rowCache;

	/**
	 * Probe answers kept across requests, under the shared catalogue generation.
	 *
	 * @var MagicCatalogueCache|null
	 */
	private ?MagicCatalogueCache $lookups = null;

	/**
	 * The cache factory the cross-request caches are built from.
	 *
	 * @var ICacheFactory|null
	 */
	private ?ICacheFactory $cacheFactory;

	/**
	 * The encoded parameterless list a signed-in reader gets, across requests.
	 *
	 * @var SchemaListAnswerCache
	 */
	private SchemaListAnswerCache $listAnswers;

	/**
	 * Event dispatcher for schema events.
	 *
	 * @var IEventDispatcher
	 */
	private IEventDispatcher $eventDispatcher;

	/**
	 * Validates the configuration a schema write carries, with the calendar date check Processes contributes.
	 *
	 * @var ConfigurationCheck
	 */
	private ConfigurationCheck $configurationCheck;

	/**
	 * Schema property validator for validation.
	 *
	 * @var PropertyValidatorHandlerInterface
	 */
	private PropertyValidatorHandlerInterface $validator;

	/**
	 * Organisation mapper for multi-tenancy.
	 *
	 * @var OrganisationMapperInterface
	 */
	protected readonly OrganisationMapperInterface $organisationMapper;

	/**
	 * User session for current user context.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for RBAC checks.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Structured logger (R07: surfaces unknown annotation keys).
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Constructor
	 *
	 * Initializes mapper with database connection and required dependencies
	 * for multi-tenancy, RBAC, validation, and event dispatching.
	 *
	 * @param IDBConnection        $db        Database connection for queries
	 * @param TenancyServices      $tenancy   The organisation mapper, user session and group manager the tenancy and RBAC checks read
	 * @param IAppConfig           $appConfig App configuration for multitenancy settings
	 * @param SchemaMapperServices $services  The event dispatcher, property validator and logger
	 *
	 * @return void
	 */
	public function __construct(
		IDBConnection $db,
		TenancyServices $tenancy,
		IAppConfig $appConfig,
		SchemaMapperServices $services,
	) {
		// Initialize parent mapper with table name and entity class.
		parent::__construct(db: $db, tableName: 'openregister_schemas', entityClass: Schema::class);

		$this->organisationMapper = $tenancy->organisationMapper;
		$this->userSession        = $tenancy->userSession;
		$this->groupManager       = $tenancy->groupManager;
		$this->assignServices(services: $services);

		// Assign appConfig to trait's protected property.
		$this->appConfig = $appConfig;
		$this->findCache = new RequestIdentityMap();
		$this->memo      = new SchemaRequestMemo();
	}//end __construct()

	/**
	 * Take the event dispatcher, validator and logger, and build the checks and caches they feed.
	 *
	 * @param SchemaMapperServices $services The event dispatcher, property validator and logger.
	 *
	 * @return void
	 */
	private function assignServices(SchemaMapperServices $services): void {
		$this->eventDispatcher    = $services->eventDispatcher;
		$this->validator          = $services->validator;
		$this->logger             = $services->logger;
		$this->configurationCheck = new ConfigurationCheck(
			calendarDates: $services->checks?->calendarDates(),
			shapesBodies: $services->checks?->shapesBodies()
		);
		$this->rowCache           = new SchemaRowCache(cacheFactory: $services->cacheFactory);
		$this->cacheFactory       = $services->cacheFactory;
		$this->listAnswers        = new SchemaListAnswerCache(cacheFactory: $services->cacheFactory);
	}//end assignServices()

	/**
	 * The attribution of schema reads.
	 *
	 * @return SchemaReadTrace
	 */
	private function readTrace(): SchemaReadTrace {
		return new SchemaReadTrace(appConfig: $this->appConfig);
	}//end readTrace()

	/**
	 * What the declaration checks of a save read, made on first use.
	 *
	 * @return SchemaSaveCheckState
	 */
	private function saveChecks(): SchemaSaveCheckState {
		$this->saveChecks ??= new SchemaSaveCheckState();

		return $this->saveChecks;
	}//end saveChecks()

	/**
	 * Finds a schema by id, with optional extension for statistics
	 *
	 * This method automatically resolves schema extensions. If the schema has
	 * an 'extend' property set, it will load the parent schema and merge its
	 * properties with the current schema, providing the complete resolved schema.
	 *
	 * @param int|string $id The id of the schema
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *                            Set to false to bypass organization filter
	 *                            (e.g., when expanding schemas for registers)
	 *
	 * @return Schema The schema, possibly with stats and resolved extensions
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 * @SuppressWarnings(PHPMD.StaticAccess)          Schema::fromRow is a standard entity factory pattern
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	#[\Override]
	public function find(
		string|int $id,
		array|null $_extend = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): Schema {
		// The read check runs before the cache: the cache key leaves the RBAC flag
		// out, so a schema an _rbac: false read cached must not reach a reader
		// without the read role.
		if ($_rbac === true) {
			$this->verifyRbacPermission(action: 'read', entityType: 'schema');
		}

		$lookup = new SchemaLookup(id: $id, rbac: $_rbac, multitenancy: $_multitenancy);
		// The RBAC flag is not part of the key: it does not change the row loaded.
		$cached = $this->findCache->get(identifier: $id, multitenancy: $_multitenancy);
		if ($cached instanceof Schema) {
			return $cached;
		}

		$this->readTrace()->record(method: 'find');
		\OCA\OpenRegister\Service\WritePhase::count(event: 'schema.db.read');

		return $this->loadAndCache(lookup: $lookup);
	}//end find()

	/**
	 * Load the schemas with the given ids in one query, for find() without the organisation filter.
	 *
	 * Each one is remembered under its id only, for find($id, _multitenancy:
	 * false): the same entity find() would have loaded by that id (the stored row, its composition resolved).
	 * A uuid or slug lookup still runs its own query.
	 *
	 * @param array<int, int|string> $ids The ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-every-table-loads-its-registers-and-schemas-in-one-query-each
	 */
	#[\Override]
	public function preloadUnfiltered(array $ids): void {
		$missing = $this->findCache->idsNotHeldUnfiltered(ids: $ids);
		if (count($missing) < 2) {
			return;
		}

		foreach (array_chunk($missing, self::MAX_IN_LIST_SIZE) as $chunk) {
			$this->readTrace()->record(method: 'findMultipleOptimized');
			foreach ($this->schemasWithIds(ids: $chunk) as $schema) {
				$this->rememberUnfilteredPreload(schema: $schema);
			}
		}
	}//end preloadUnfiltered()

	/**
	 * Remember a preloaded schema, its composition resolved, under its id for the unfiltered lookup.
	 *
	 * A schema whose composition cannot be resolved is not remembered, so find() reads it as before.
	 *
	 * @param Schema $schema The stored schema.
	 *
	 * @return void
	 */
	private function rememberUnfilteredPreload(Schema $schema): void {
		$resolved = $this->resolvedForPreload(schema: $schema);
		if ($resolved === null) {
			return;
		}

		$this->findCache->remember(entity: $resolved, multitenancy: false, identifiers: [$resolved->getId()]);
	}//end rememberUnfilteredPreload()

	/**
	 * Load the schemas with the given ids in one query per chunk, for find() WITH the organisation filter.
	 *
	 * The ids the caller's organisation filter lets through are read as find($id) would read
	 * them (the stored row, its composition resolved) and remembered as find() remembers them:
	 * under the id, uuid and slug for the filtered lookup and under the id for the unfiltered
	 * one. An id the filter refuses, or that does not exist, is not remembered, so find() reads
	 * it and refuses it exactly as before.
	 *
	 * @param array<int, int|string> $ids The ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	#[\Override]
	public function preloadFiltered(array $ids): void {
		$missing = $this->findCache->idsNotHeld(ids: $ids, multitenancy: true);
		if (count($missing) < 2) {
			return;
		}

		foreach (array_chunk($missing, self::MAX_IN_LIST_SIZE) as $chunk) {
			$this->preloadVisible(visible: $this->idsVisibleToCaller(ids: $chunk));
		}
	}//end preloadFiltered()

	/**
	 * Read and remember, for the filtered lookup, the schemas with ids the caller's organisation filter lets through.
	 *
	 * @param array<int, int|string> $visible The visible ids of one chunk.
	 *
	 * @return void
	 */
	private function preloadVisible(array $visible): void {
		if ($visible === []) {
			return;
		}

		$this->readTrace()->record(method: 'findMultipleOptimized');
		foreach ($this->schemasWithIds(ids: $visible) as $schema) {
			$this->rememberFilteredPreload(schema: $schema);
		}
	}//end preloadVisible()

	/**
	 * Remember one preloaded schema as find() would: by id, uuid and slug filtered, by id unfiltered.
	 *
	 * A schema whose composition does not resolve is not remembered, so find() reads it itself.
	 *
	 * @param Schema $schema The stored schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private function rememberFilteredPreload(Schema $schema): void {
		$resolved = $this->resolvedForPreload(schema: $schema);
		if ($resolved === null) {
			return;
		}

		$this->findCache->remember(
			entity: $resolved,
			multitenancy: true,
			identifiers: [$resolved->getId(), $resolved->getUuid(), $resolved->getSlug()]
		);
		$this->findCache->remember(entity: $resolved, multitenancy: false, identifiers: [$resolved->getId()]);
	}//end rememberFilteredPreload()

	/**
	 * A preloaded schema with its composition resolved, or null when that fails.
	 *
	 * A schema whose composition cannot be resolved (circular, self-referencing or a
	 * missing parent) is not remembered, so a later find() reads it and fails or is
	 * caught exactly as before: one bad schema never fails the whole preload.
	 *
	 * @param Schema $schema The stored row.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private function resolvedForPreload(Schema $schema): ?Schema {
		try {
			return $this->composition()->resolve(schema: $schema);
		} catch (\Throwable) {
			return null;
		}
	}//end resolvedForPreload()

	/**
	 * The ids among the given ones whose rows the caller's organisation filter lets through.
	 *
	 * @param array<int, int> $ids The ids, at most MAX_IN_LIST_SIZE.
	 *
	 * @return array<int, int> The visible ids.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private function idsVisibleToCaller(array $ids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_schemas')
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
		$this->filterByOrganisation(qb: $qb, multitenancy: true);

		$visible = [];
		$result  = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$visible[] = (int)$row['id'];
		}

		$result->closeCursor();
		return $visible;
	}//end idsVisibleToCaller()

	/**
	 * Read a schema from the database and remember it for this request.
	 *
	 * @param SchemaLookup $lookup The lookup.
	 *
	 * @return Schema The schema with its composition resolved.
	 * @throws DoesNotExistException If no visible row matches.
	 */
	private function loadAndCache(SchemaLookup $lookup): Schema {
		$rows = $this->identifierRows(lookup: $lookup);
		if ($rows === []) {
			throw new DoesNotExistException($lookup->notFoundMessage());
		}

		$this->warnAboutAmbiguousIdentifier(id: $lookup->id, rows: $rows);

		// Resolve schema composition if present (allOf, oneOf, anyOf).
		$schema = $this->composition()->resolve(schema: Schema::fromRow($rows[0]));

		// BUG-DB-10: guard against a null uuid and slug; the map skips nulls.
		$this->findCache->remember(
			entity: $schema,
			multitenancy: $lookup->multitenancy,
			identifiers: [$lookup->id, $schema->getId(), $schema->getUuid(), $schema->getSlug()]
		);

		$this->rememberForUnfilteredId(lookup: $lookup, schema: $schema);

		return $schema;
	}//end loadAndCache()

	/**
	 * Remember a filtered hit by its own primary key for the unfiltered lookup of that id too.
	 *
	 * A row found by its own primary key under the organisation filter is the
	 * row an unfiltered lookup of that id resolves to too (an exact id always
	 * wins), so that lookup needs no read of its own. Not the other way round:
	 * an unfiltered hit says nothing about the caller's organisation.
	 *
	 * @param SchemaLookup $lookup The lookup that found the schema.
	 * @param Schema       $schema The schema found.
	 *
	 * @return void
	 */
	private function rememberForUnfilteredId(SchemaLookup $lookup, Schema $schema): void {
		if ($lookup->multitenancy === true && is_numeric($lookup->id) === true && (int)$lookup->id === $schema->getId()) {
			$this->findCache->remember(entity: $schema, multitenancy: false, identifiers: [$lookup->id]);
		}
	}//end rememberForUnfilteredId()

	/**
	 * The rows a lookup matches, at most two.
	 *
	 * Two rows, not one: enough to KNOW the identifier was ambiguous, which a
	 * capped single-row fetch can never tell you.
	 *
	 * @param SchemaLookup $lookup The lookup.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function identifierRows(SchemaLookup $lookup): array {
		// With a row cache the arms read only the columns that pick and name the
		// row; the stored row itself then comes from the cache or one read by id.
		$columns = $this->scopedReadColumns();

		// One column per query, so an index can serve each; the next arm is
		// asked only when this one finds nothing (IdentifierArms).
		foreach (IdentifierArms::of(id: $lookup->id) as $arm) {
			$qb = $this->buildFindByIdentifierQuery(id: $lookup->id, arm: $arm);
			$this->filterByOrganisation(qb: $qb, multitenancy: $lookup->multitenancy);
			$qb->setMaxResults(2);

			$rows = $this->probeAnswer(qb: $qb, first: false);
			if ($rows !== []) {
				return $this->withStoredFirstRow(rows: $rows, columns: $columns);
			}
		}//end foreach

		return [];
	}//end identifierRows()

	/**
	 * Probe rows with the first one replaced by its full stored row, unless the probe read every column.
	 *
	 * @param array<int, array<string, mixed>> $rows    The probe rows, at least one.
	 * @param array<int, string>               $columns The columns the probe read.
	 *
	 * @return array<int, array<string, mixed>> The rows, or none when the first row is gone.
	 */
	private function withStoredFirstRow(array $rows, array $columns): array {
		if ($columns === ['*']) {
			return $rows;
		}

		$stored = $this->storedRowOf(probe: $rows[0]);
		if ($stored === null) {
			return [];
		}

		$rows[0] = $stored;
		return $rows;
	}//end withStoredFirstRow()

	/**
	 * The full stored row a probe row picked, from the row cache or one read by primary key.
	 *
	 * The probe already applied the organisation filter, so the read by its own
	 * id needs none.
	 *
	 * @param array<string, mixed> $probe The probe row.
	 *
	 * @return array<string, mixed>|null The stored row, or null when it is gone.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function storedRowOf(array $probe): ?array {
		$cached = $this->rowCache->get(probe: $probe);
		if ($cached !== null) {
			return $cached;
		}

		$row = $this->rowById(id: (int)$probe['id']);
		if ($row === null) {
			return null;
		}

		$this->rowCache->put(row: $row);
		return $row;
	}//end storedRowOf()

	/**
	 * The stored row with a primary key, read without the organisation filter.
	 *
	 * @param int $id The primary key.
	 *
	 * @return array<string, mixed>|null The row, or null when there is none.
	 */
	private function rowById(int $id): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where($qb->expr()->eq('id', $qb->createNamedParameter(value: $id, type: IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end rowById()

	/**
	 * Limit a schema query to the active organisation, schemas without one included.
	 *
	 * @param IQueryBuilder $qb           The query.
	 * @param bool          $multitenancy False skips the filter, for example when expanding schemas for registers.
	 *
	 * @return void
	 */
	private function filterByOrganisation(IQueryBuilder $qb, bool $multitenancy): void {
		$this->applyOrganisationScope(
			qb: $qb,
			options: new OrganisationFilterOptions(
				columnName: 'organisation',
				allowNullOrg: true,
				multiTenancyEnabled: $multitenancy
			)
		);
	}//end filterByOrganisation()

	/**
	 * A query for the schemas one arm of an identifier matches, in tie-break order.
	 *
	 * BUG-DB-10: a numeric identifier could be a primary key or a numeric
	 * uuid/slug. The id arm is asked first (IdentifierArms), so a row whose
	 * slug is "5" never shadows the row with id 5.
	 *
	 * @param int|string         $id      The identifier.
	 * @param string             $arm     The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without the organisation filter, reading the scoped columns (scopedReadColumns()).
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	private function buildFindByIdentifierQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...$this->scopedReadColumns())
			->from('openregister_schemas')
			->where(IdentifierArms::condition(qb: $qb, arm: $arm, id: $id));

		$this->orderOwnedRowsFirst(qb: $qb);

		return $qb;
	}//end buildFindByIdentifierQuery()

	/**
	 * Order rows an application owns before unattributed ones, then by lowest id.
	 *
	 * A bare slug can legitimately match SEVERAL rows. Since
	 * Version1Date20260723000000 widened the unique key from
	 * (organisation, slug) to (organisation, application, slug), two apps
	 * may each own a schema with the same generic slug — that widening was
	 * deliberate, and reverting it would put back the collision it fixed.
	 *
	 * What did NOT land with it is the determinism its own docblock promised
	 * ("resolution is scoped by app (import) and by register (runtime) in
	 * the accompanying code change"). The scoped resolvers exist, but every
	 * one of them falls back HERE when it misses, and here there was no
	 * ORDER BY and no row cap at all: which same-slug schema won was decided
	 * by the storage engine.
	 *
	 * Measured 2026-08-02: schemas 5012 "AgentFlow" (application '') and
	 * 5020 "Agent flow" (application 'hermiq') both carry slug `agentflow`
	 * in one organisation. 5012 holds 1 object, 5020 holds 46. Every
	 * slug-based resolution was a coin flip that happened to keep landing on
	 * the populated one.
	 *
	 * The tie-break, in order. First: a row an app OWNS beats an
	 * unattributed one. The widened key exists precisely to express
	 * ownership, so a leftover row that no app claims must never shadow an
	 * app's real schema. Second: the lowest id, matching
	 * RegisterMapper::find() and the `openregister:schemas:dedup` command's
	 * keep-the-lowest rule.
	 *
	 * Ownership has to come first, and not only for tidiness: on the live
	 * duplicate the unordered query returns the UNATTRIBUTED row first, and
	 * so would a bare `ORDER BY id ASC`.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function orderOwnedRowsFirst(IQueryBuilder $qb): void {
		$qb->addOrderBy(
			$qb->createFunction("CASE WHEN application IS NULL OR application = '' THEN 1 ELSE 0 END"),
			'ASC'
		);
		$qb->addOrderBy('id', 'ASC');
	}//end orderOwnedRowsFirst()

	/**
	 * The case-insensitive match of the slug column.
	 *
	 * @param IQueryBuilder $qb   The query.
	 * @param string        $slug The slug.
	 *
	 * @return string The comparison.
	 */
	private function slugEquals(IQueryBuilder $qb, string $slug): string {
		return $qb->expr()->eq(
			$qb->func()->lower('slug'),
			$qb->createNamedParameter(value: strtolower($slug), type: IQueryBuilder::PARAM_STR)
		);
	}//end slugEquals()

	/**
	 * Warn when an identifier matched more than one schema, naming every
	 * candidate and the one it resolved to.
	 *
	 * @param int|string                      $id   The identifier.
	 * @param array<int, array<string, mixed>> $rows The matched rows, in tie-break order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function warnAboutAmbiguousIdentifier(string|int $id, array $rows): void {
		if (count($rows) <= 1) {
			return;
		}

		$this->logger->warning(
			message: self::ambiguityMessage(id: (string)$id, chosen: $rows[0]),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => (string)$id,
				'candidates' => array_map(self::candidateSummary(...), $rows),
			]
		);
	}//end warnAboutAmbiguousIdentifier()

	/**
	 * The ambiguity warning for an identifier and the row it resolved to.
	 *
	 * @param string               $id     The identifier.
	 * @param array<string, mixed> $chosen The first row.
	 *
	 * @return string
	 */
	private static function ambiguityMessage(string $id, array $chosen): string {
		return sprintf(
			'[SchemaMapper] Identifier "%s" matches more than one schema; resolving to #%s ("%s", application "%s"). '
			. 'Fix the duplicate with `occ openregister:schemas:dedup`.',
			$id,
			(string)($chosen['id'] ?? '?'),
			(string)($chosen['title'] ?? '?'),
			(string)($chosen['application'] ?? '')
		);
	}//end ambiguityMessage()

	/**
	 * What the ambiguity warning names of a matched row.
	 *
	 * @param array<string, mixed> $candidate The row.
	 *
	 * @return array<string, mixed>
	 */
	private static function candidateSummary(array $candidate): array {
		return [
			'id' => ($candidate['id'] ?? null),
			'title' => ($candidate['title'] ?? null),
			'slug' => ($candidate['slug'] ?? null),
			'application' => ($candidate['application'] ?? null),
		];
	}//end candidateSummary()

	/**
	 * Resolve a schema by slug, scoped to a single owning application.
	 *
	 * The plain {@see find()} matches a schema by `LOWER(slug)` GLOBALLY across
	 * every application on the instance and returns the FIRST row it fetches.
	 * On a shared instance where ~20 apps live in one OpenRegister, that lets a
	 * generic slug (e.g. `conversation`, `order`, `task`) from app B silently
	 * bind to — or, on import, OVERWRITE — app A's schema that happens to share
	 * the lower(slug). This scoped lookup is the import-side fix: an app only
	 * ever matches (and therefore updates) a schema IT owns, so importing a
	 * colliding slug creates the app's OWN schema instead of clobbering a
	 * foreign one.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 * @param string $application The owning application id (exact match).
	 *
	 * @return Schema|null The application-owned schema, or null when the app
	 *                     does not (yet) own a schema with this slug.
	 */
	#[\Override]
	public function findByApplicationAndSlug(string $slug, string $application): ?Schema {
		$this->readTrace()->record(method: 'findByApplicationAndSlug');

		$qb = $this->applicationSlugQuery(slug: $slug, application: $application);
		$qb->setMaxResults(1);

		return $this->firstResolved(qb: $qb);
	}//end findByApplicationAndSlug()

	/**
	 * A query for the schemas an application owns under a slug.
	 *
	 * @param string $slug        The slug, matched case-insensitively.
	 * @param string $application The owning application id.
	 *
	 * @return IQueryBuilder
	 */
	private function applicationSlugQuery(string $slug, string $application): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where($this->slugEquals(qb: $qb, slug: $slug))
			->andWhere(
				$qb->expr()->eq('application', $qb->createNamedParameter(value: $application, type: IQueryBuilder::PARAM_STR))
			);

		return $qb;
	}//end applicationSlugQuery()

	/**
	 * The first row of a query as a resolved schema.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return Schema|null The schema, null when the query matched nothing.
	 */
	private function firstResolved(IQueryBuilder $qb): ?Schema {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if ($row === false) {
			return null;
		}

		return $this->composition()->resolve(schema: Schema::fromRow($row));
	}//end firstResolved()

	/**
	 * EVERY schema an application owns under a slug, not just the first.
	 *
	 * `findByApplicationAndSlug()` caps at one row, which is correct where the
	 * pair is treated as unique. It is not unique in practice: the import unions
	 * schema ids and never removes one, so a descriptor edit that renames or
	 * retires a schema leaves the old row behind and a later import can add a
	 * second under the same pair.
	 *
	 * That is exactly the situation `openregister:schemas:prune-retired` exists
	 * to clean up, and reading one row per run meant it removed one of two and
	 * reported success. Measured on a live instance: opencatalogi owned two
	 * `document` rows (ids 39 and 40), the command pruned 40, said
	 * `Pruned=1, skipped=0`, and left 39 answering every lookup.
	 *
	 * @param string $slug        The schema slug, matched case-insensitively.
	 * @param string $application The owning application id.
	 *
	 * @return array<int, Schema> Every matching schema, oldest id first.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	#[\Override]
	public function findAllByApplicationAndSlug(string $slug, string $application): array {
		$this->readTrace()->record(method: 'findAllByApplicationAndSlug');

		$qb = $this->applicationSlugQuery(slug: $slug, application: $application);
		$qb->orderBy('id', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return array_map(
			fn (array $row): Schema => $this->composition()->resolve(schema: Schema::fromRow($row)),
			$rows
		);
	}//end findAllByApplicationAndSlug()

	/**
	 * Resolve a schema by slug, scoped to a set of schema ids.
	 *
	 * This is the runtime-resolution half of the cross-app slug-collision fix.
	 * When an object operation carries a register context, a schema slug must
	 * resolve to the schema THAT REGISTER references — not to whichever
	 * same-slug row {@see find()} happens to fetch first. Callers pass the
	 * register's own `schemas` id list; the slug is matched only among those.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 * @param int[] $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The matching schema within the id set, or null when
	 *                     none of the register's schemas carry this slug.
	 */
	#[\Override]
	public function findBySlugInIds(string $slug, array $schemaIds): ?Schema {
		$ids = self::positiveIds(candidates: $schemaIds);
		if ($ids === []) {
			return null;
		}

		$key = self::slugKey(slug: $slug, ids: $ids);
		if (isset($this->memo->scoped[$key]) === true) {
			return $this->memo->scoped[$key];
		}

		$this->readTrace()->record(method: 'findBySlugInIds');

		$schema = $this->firstStoredResolved(qb: $this->slugInIdsQuery(slug: $slug, ids: $ids));
		return $this->rememberScoped(key: $key, schema: $schema);
	}//end findBySlugInIds()

	/**
	 * Remember a scoped lookup's answer for this request when it found a schema.
	 *
	 * @param string      $key    The scoped lookup key.
	 * @param Schema|null $schema The answer.
	 *
	 * @return Schema|null The answer, unchanged.
	 */
	private function rememberScoped(string $key, ?Schema $schema): ?Schema {
		if ($schema !== null) {
			$this->memo->scoped[$key] = $schema;
		}

		return $schema;
	}//end rememberScoped()

	/**
	 * The query for the first schema with a slug among a set of ids.
	 *
	 * @param string           $slug The slug.
	 * @param array<int, int>  $ids  The candidate ids.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function slugInIdsQuery(string $slug, array $ids): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...$this->scopedReadColumns())
			->from('openregister_schemas')
			->where($this->slugEquals(qb: $qb, slug: $slug))
			->andWhere($this->idIn(qb: $qb, ids: $ids))
			->setMaxResults(1);

		return $qb;
	}//end slugInIdsQuery()

	/**
	 * Resolve a schema by a slug it answered to before a rename, scoped to a set of schema ids.
	 *
	 * The register-scoped counterpart of the former-slug fallback in
	 * {@see findBySlug()}. Callers ask it only after {@see findInIds()} or
	 * {@see findBySlugInIds()} found no schema carrying the slug now, so a
	 * current slug always wins over a former one. The LIKE narrows the rows;
	 * the exact match is made on the decoded list.
	 *
	 * @param string $slug      The slug the schema used to have.
	 * @param int[]  $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The renamed schema within the id set, or null.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	#[\Override]
	public function findByFormerSlugInIds(string $slug, array $schemaIds): Schema|null {
		$ids = self::positiveIds(candidates: $schemaIds);
		if ($ids === [] || trim($slug) === '') {
			return null;
		}

		$qb = $this->formerSlugQuery(slug: $slug);
		$qb->andWhere($this->idIn(qb: $qb, ids: $ids))
			->orderBy('id', 'ASC');

		foreach ($this->fetchSchemas(qb: $qb) as $schema) {
			if (in_array($slug, ($schema->getFormerSlugs() ?? []), true) === true) {
				return $schema;
			}
		}

		return null;
	}//end findByFormerSlugInIds()

	/**
	 * The query for the rows whose former slugs may hold a slug; the LIKE only narrows,
	 * the caller makes the exact match on the decoded list.
	 *
	 * @param string $slug The slug, case-sensitive.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function formerSlugQuery(string $slug): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where(
				$qb->expr()->like(
					'former_slugs',
					$qb->createNamedParameter('%' . $this->db->escapeLikeParameter((string)json_encode($slug)) . '%', IQueryBuilder::PARAM_STR)
				)
			);

		return $qb;
	}//end formerSlugQuery()

	/**
	 * The columns an identifier lookup selects.
	 *
	 * With a row cache only the probe columns; the stored row then comes from
	 * the cache or one read by primary key. Without one the whole row.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function scopedReadColumns(): array {
		if ($this->rowCache->isAvailable() === true) {
			return SchemaRowCache::PROBE_COLUMNS;
		}

		return ['*'];
	}//end scopedReadColumns()

	/**
	 * The first row of a query as a resolved schema, completing a probe row from the row cache.
	 *
	 * A query that selected the whole row resolves it directly. A probe row is
	 * completed by {@see storedRowOf()}; when the row is gone between probe and
	 * read the lookup matched nothing.
	 *
	 * @param IQueryBuilder $qb The query, selecting {@see scopedReadColumns()}.
	 *
	 * @return Schema|null The schema, null when the query matched nothing.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function firstStoredResolved(IQueryBuilder $qb): ?Schema {
		if ($this->rowCache->isAvailable() === false) {
			return $this->firstResolved(qb: $qb);
		}

		$probe = ($this->probeAnswer(qb: $qb, first: true)[0] ?? null);
		if (is_array($probe) === false) {
			return null;
		}

		$row = $this->storedRowOf(probe: $probe);
		if ($row === null) {
			return null;
		}

		return $this->composition()->resolve(schema: Schema::fromRow($row));
	}//end firstStoredResolved()

	/**
	 * The rows an identifier query answers, kept across requests.
	 *
	 * The key is the query itself (SQL and parameters), so the organisation
	 * filter it carries is part of the key. Only a probe is worth keeping: the
	 * full row it picks comes from the row cache by its `updated` stamp. Every
	 * schema write starts a new generation (see bumpLookups()).
	 *
	 * @param IQueryBuilder $qb    The query.
	 * @param bool          $first Whether only the first row is read.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function probeAnswer(IQueryBuilder $qb, bool $first): array {
		$key    = MagicCatalogueCache::queryKey(qb: $qb);
		$cached = $this->lookups()->get(kind: 'schema-probe', table: $key);
		if (is_array($cached) === true) {
			return $cached;
		}

		$result = $qb->executeQuery();
		$rows   = self::probeRows(result: $result, first: $first);
		$result->closeCursor();
		$this->lookups()->set(kind: 'schema-probe', table: $key, value: $rows);

		return $rows;
	}//end probeAnswer()

	/**
	 * The rows of a probe's result: the first one only, or all of them.
	 *
	 * @param \OCP\DB\IResult $result The executed probe.
	 * @param bool             $first  Whether only the first row is wanted.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private static function probeRows(\OCP\DB\IResult $result, bool $first): array {
		if ($first === false) {
			return $result->fetchAll();
		}

		$row = $result->fetch();
		if (is_array($row) === true) {
			return [$row];
		}

		return [];
	}//end probeRows()

	/**
	 * The cross-request lookup cache, built on first use.
	 *
	 * @return MagicCatalogueCache The cache; a disabled one without a cache factory.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromFactory() is the named constructor of the cache.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function lookups(): MagicCatalogueCache {
		if ($this->lookups !== null) {
			return $this->lookups;
		}

		$this->lookups = new MagicCatalogueCache(local: null, shared: null);
		if ($this->cacheFactory !== null) {
			$version       = $this->appConfig->getValueString('openregister', 'installed_version', '');
			$this->lookups = MagicCatalogueCache::fromFactory(factory: $this->cacheFactory, version: $version);
		}

		return $this->lookups;
	}//end lookups()

	/**
	 * The match of the id column against a list.
	 *
	 * @param IQueryBuilder   $qb  The query.
	 * @param array<int, int> $ids The ids.
	 *
	 * @return string The comparison.
	 */
	private function idIn(IQueryBuilder $qb, array $ids): string {
		return $qb->expr()->in('id', $qb->createNamedParameter(value: $ids, type: IQueryBuilder::PARAM_INT_ARRAY));
	}//end idIn()

	/**
	 * A candidate id list as positive integers; an empty result can never match.
	 *
	 * @param array<mixed> $candidates The candidates.
	 *
	 * @return array<int, int>
	 */
	private static function positiveIds(array $candidates): array {
		$ids = [];
		foreach ($candidates as $candidate) {
			if (is_numeric($candidate) === true && (int)$candidate > 0) {
				$ids[] = (int)$candidate;
			}
		}

		return $ids;
	}//end positiveIds()


	/**
	 * Resolve a schema identifier (numeric id, uuid, or slug) within a set of schema ids.
	 *
	 * The register-scoped counterpart of {@see find()}: it matches the SAME
	 * identifier forms with the SAME case-insensitive slug semantics and the SAME
	 * tie-break ordering, but only among the given ids — a register's `schemas`
	 * list. {@see findBySlugInIds()} scopes slugs only; this method exists so the
	 * boundary a caller names holds for EVERY identifier form: a numeric id or a
	 * uuid the register does not carry must not resolve merely because a schema
	 * with that id exists elsewhere on the instance.
	 *
	 * @param string|int $id        The identifier — numeric id, uuid, or slug (slug matched case-insensitively).
	 * @param array      $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The matching schema within the id set, or null when none matches.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	#[\Override]
	public function findInIds(string|int $id, array $schemaIds): ?Schema {
		$ids = self::positiveIds(candidates: $schemaIds);
		if ($ids === []) {
			return null;
		}

		$key = self::idKey(identifier: $id, ids: $ids);
		if (isset($this->memo->scoped[$key]) === true) {
			return $this->memo->scoped[$key];
		}

		$held = $this->heldByPrimaryKey(id: $id, ids: $ids);
		if ($held !== null) {
			return $this->rememberScoped(key: $key, schema: $held);
		}

		return $this->readInIds(id: $id, ids: $ids);
	}//end findInIds()

	/**
	 * Read the schema an identifier names within an id set, and remember a hit for the scoped
	 * lookup and, by primary key, for find().
	 *
	 * @param string|int      $id  The identifier.
	 * @param array<int, int> $ids The candidate ids.
	 *
	 * @return Schema|null The schema, or null.
	 */
	private function readInIds(string|int $id, array $ids): ?Schema {
		$this->readTrace()->record(method: 'findInIds');

		$schema = $this->firstInIdsByArms(id: $id, ids: $ids);
		if ($schema !== null) {
			$this->memo->scoped[self::idKey(identifier: $id, ids: $ids)] = $schema;
			$this->rememberPrimaryKeyHit(id: $id, schema: $schema);
		}

		return $schema;
	}//end readInIds()

	/**
	 * The first schema an identifier arm finds within the id set, with find()'s arms and tie-breaks.
	 *
	 * @param string|int $id  The identifier — numeric id, uuid, or slug.
	 * @param array<int> $ids The candidate schema ids, already narrowed to positive ones.
	 *
	 * @return Schema|null The first match, or null when no arm matches.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	private function firstInIdsByArms(string|int $id, array $ids): ?Schema {
		foreach (IdentifierArms::of(id: $id) as $arm) {
			$qb = $this->buildFindByIdentifierQuery(id: $id, arm: $arm);
			$qb->andWhere($this->idIn(qb: $qb, ids: $ids));
			$qb->setMaxResults(1);

			$schema = $this->firstStoredResolved(qb: $qb);
			if ($schema !== null) {
				return $schema;
			}
		}

		return null;
	}//end firstInIdsByArms()

	/**
	 * The schema the unfiltered map holds for a primary-key identifier, when it is in the id set.
	 *
	 * A numeric identifier is asked on the id arm first, in find() and in
	 * findInIds() alike, and a primary key names one row. So when that row is
	 * in the id set, both return it, composed the same way. Only a primary-key
	 * hit is shared: a uuid or slug hit across the whole table says nothing
	 * about which row of a subset wins, and an organisation-filtered entry is
	 * never used for this unfiltered read.
	 *
	 * @param string|int $id  The identifier.
	 * @param array<int>  $ids The id set.
	 *
	 * @return Schema|null The held schema, or null to read.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function heldByPrimaryKey(string|int $id, array $ids): Schema|null {
		$primaryKey = self::primaryKeyOf(id: $id);
		if ($primaryKey === null || in_array($primaryKey, $ids, true) === false) {
			return null;
		}

		$held = $this->findCache->get(identifier: $primaryKey, multitenancy: false);
		if ($held instanceof Schema === false || $held->getId() !== $primaryKey) {
			return null;
		}

		return $held;
	}//end heldByPrimaryKey()

	/**
	 * Remember a findInIds() hit on the id arm for the unfiltered find() of that id.
	 *
	 * @param string|int $id     The identifier asked.
	 * @param Schema     $schema The schema found.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function rememberPrimaryKeyHit(string|int $id, Schema $schema): void {
		$primaryKey = self::primaryKeyOf(id: $id);
		if ($primaryKey !== null && $primaryKey === $schema->getId()) {
			$this->findCache->remember(entity: $schema, multitenancy: false, identifiers: [$primaryKey]);
		}
	}//end rememberPrimaryKeyHit()

	/**
	 * The primary key an identifier spells exactly, or null.
	 *
	 * @param string|int $id The identifier.
	 *
	 * @return int|null The key; null for anything but a plain positive integer.
	 */
	private static function primaryKeyOf(string|int $id): ?int {
		$key = (int)$id;
		if ($key <= 0 || (string)$key !== (string)$id) {
			return null;
		}

		return $key;
	}//end primaryKeyOf()

	/**
	 * Count how many schemas on the instance carry a slug.
	 *
	 * Used only to build the message of {@see SchemaNotInRegisterException}. A
	 * register-scoped miss reads as "your slug is wrong" unless the caller is told
	 * how many same-slug schemas exist — and when that number is nine, as measured
	 * for `anonymizationLink` on 2026-08-16, "your slug is wrong" is the one
	 * conclusion that is certainly false.
	 *
	 * Deliberately unscoped by organisation and application: the point is to report
	 * the size of the ambiguity the caller just escaped, not to resolve anything.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 *
	 * @return int The number of schemas carrying this slug.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	#[\Override]
	public function countBySlug(string $slug): int {
		$this->readTrace()->record(method: 'countBySlug');

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'slug_count'))
			->from('openregister_schemas')
			->where($this->slugEquals(qb: $qb, slug: $slug));

		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		return (int)($row['slug_count'] ?? 0);
	}//end countBySlug()

	/**
	 * Every schema an identifier could resolve to, across all organisations.
	 *
	 * A superset of what the importer's schema lookups match: `find()` (uuid,
	 * `LOWER(slug)` or numeric id), `findBySlugInIds()` and
	 * `findByApplicationAndSlug()` (`LOWER(slug)`), `findBySlug()` (exact slug)
	 * and the former-slug fallbacks. The uuid and the former slugs are compared
	 * case-insensitively too, so no spelling the importer resolves is missed
	 * here. No RBAC and no organisation filter: the caller judges each row.
	 *
	 * @param string $identifier A uuid, slug (any case), former slug or numeric id.
	 * @param int    $limit      Maximum number of rows per arm.
	 *
	 * @return list<Schema> The matching schemas.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function findAllByIdentifier(string $identifier, int $limit = 100): array {
		$this->readTrace()->record(method: 'findAllByIdentifier');

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where(self::anyIdentifierMatches(qb: $qb, identifier: $identifier))
			->setMaxResults($limit);

		$schemas = $this->fetchSchemas(qb: $qb);
		foreach ($this->schemasWithFormerSlug(slug: $identifier, limit: $limit) as $id => $schema) {
			$schemas[$id] = $schema;
		}

		return array_values($schemas);
	}//end findAllByIdentifier()

	/**
	 * The condition that a row's uuid or slug (case-insensitive) or, for a numeric identifier, its id matches.
	 *
	 * @param IQueryBuilder $qb         The query the condition is for.
	 * @param string        $identifier The identifier.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression The condition.
	 */
	private static function anyIdentifierMatches(IQueryBuilder $qb, string $identifier): \OCP\DB\QueryBuilder\ICompositeExpression {
		$lower      = strtolower($identifier);
		$conditions = $qb->expr()->orX(
			$qb->expr()->eq($qb->func()->lower('uuid'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq($qb->func()->lower('slug'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR))
		);
		// Same numeric test and cast as find(), so the id arm matches what it matches.
		if (is_numeric($identifier) === true) {
			$conditions->add(
				$qb->expr()->eq('id', $qb->createNamedParameter(value: (int)$identifier, type: IQueryBuilder::PARAM_INT))
			);
		}

		return $conditions;
	}//end anyIdentifierMatches()

	/**
	 * The schemas that carried a slug before a rename, the slug compared case-insensitively.
	 *
	 * @param string $slug  The slug.
	 * @param int    $limit Maximum number of rows.
	 *
	 * @return array<int|string, Schema> The schemas, keyed by id.
	 */
	private function schemasWithFormerSlug(string $slug, int $limit): array {
		if (trim($slug) === '') {
			return [];
		}

		$lower = strtolower($slug);
		return array_filter(
			$this->fetchSchemas(qb: $this->caselessFormerSlugQuery(lower: $lower, limit: $limit)),
			static fn (Schema $schema): bool => in_array($lower, array_map('strtolower', array_map('strval', ($schema->getFormerSlugs() ?? []))), true)
		);
	}//end schemasWithFormerSlug()

	/**
	 * The query for the rows whose lower-cased former slugs may hold a lower-cased slug.
	 *
	 * @param string $lower The slug, lower-cased.
	 * @param int    $limit Maximum number of rows.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function caselessFormerSlugQuery(string $lower, int $limit): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where(
				$qb->expr()->like(
					$qb->func()->lower('former_slugs'),
					$qb->createNamedParameter('%' . $this->db->escapeLikeParameter((string)json_encode($lower)) . '%', IQueryBuilder::PARAM_STR)
				)
			)
			->setMaxResults($limit);

		return $qb;
	}//end caselessFormerSlugQuery()

	/**
	 * Clear the request-scoped find cache for a specific schema
	 *
	 * Used by the runtime-schema-api CRUD path to drop the in-memory
	 * cache entry after a mutation, so the next find() call re-reads
	 * from the database. Clears every cache key that referenced the
	 * given schema (by id, uuid, slug) across both RBAC/multi-tenancy
	 * flag combinations, and every cross-request cached row of it.
	 *
	 * @param int $schemaId The schema ID to drop from the find cache.
	 *
	 * @return void
	 */
	#[\Override]
	public function clearFindCache(int $schemaId): void {
		// Drop every key that points at this schema, and every raw `$ref`
		// load: a changed parent changes each child composed from it.
		$this->findCache->forget(entityId: $schemaId);
		$this->forgetRequestLoads();
		$this->rowCache->forget(schemaId: $schemaId);
		$this->lookups()->bump();
	}//end clearFindCache()

	/**
	 * The cache key of the parameterless list for one kind of caller, or null when it must not be cached.
	 *
	 * Taken over every listed row's id and `updated` stamp (the rows findAll() lists without a
	 * filter, page or tenancy, read narrowly), the mapper's write generation and the installed
	 * version, so a write, a migration or an upgrade is a new key.
	 *
	 * @param string $caller The kind of caller the answer is built for.
	 *
	 * @return string|null The key, or null without a cache or when a row carries no stamp.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	#[\Override]
	public function listAnswerKey(string $caller): ?string {
		if ($this->listAnswers->isAvailable() === false) {
			return null;
		}

		$qb = $this->listedQuery(query: new ListQuery(limit: ListQuery::UNBOUNDED, offset: null, filters: []));
		$qb->select('id', 'updated')->orderBy('id', 'ASC');
		$this->filterByOrganisation(qb: $qb, multitenancy: false);

		$rows    = self::idAndUpdatedRows(qb: $qb);
		$version = $this->appConfig->getValueString('openregister', 'installed_version');

		return $this->listAnswers->key(variant: $caller . ':' . $version, rows: $rows);
	}//end listAnswerKey()

	/**
	 * The id and updated time of every row a query reads.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array{id: mixed, updated: mixed}> The rows.
	 */
	private static function idAndUpdatedRows(IQueryBuilder $qb): array {
		$rows   = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$rows[] = ['id' => ($row['id'] ?? null), 'updated' => ($row['updated'] ?? null)];
		}

		$result->closeCursor();

		return $rows;
	}//end idAndUpdatedRows()

	/**
	 * The encoded answer kept under a key from listAnswerKey(), or null.
	 *
	 * @param string $key The key (a variant suffix such as `:gzip` may follow it).
	 *
	 * @return string|null The kept answer.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	#[\Override]
	public function cachedListAnswer(string $key): ?string {
		return $this->listAnswers->get(key: $key);
	}//end cachedListAnswer()

	/**
	 * Keep an encoded answer under a key from listAnswerKey().
	 *
	 * @param string $key     The key (a variant suffix such as `:gzip` may follow it).
	 * @param string $encoded The encoded answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	#[\Override]
	public function keepListAnswer(string $key, string $encoded): void {
		$this->listAnswers->put(key: $key, encoded: $encoded);
	}//end keepListAnswer()

	/**
	 * Drop the raw `$ref` loads, the register-scoped lookups and the full list of this request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	private function forgetRequestLoads(): void {
		$this->memo->forgetLoads();
		$this->findCache->forgetAll();
		$this->listAnswers->forget();
	}//end forgetRequestLoads()

	/**
	 * The memo key of a register-scoped lookup by slug (slugs match case-insensitively).
	 *
	 * @param string          $slug The slug asked for.
	 * @param array<int, int> $ids  The candidate schema ids.
	 *
	 * @return string The key.
	 */
	private static function slugKey(string $slug, array $ids): string {
		return 'slug:' . strtolower($slug) . ':' . self::idsKey(ids: $ids);
	}//end slugKey()

	/**
	 * The memo key of a register-scoped lookup by id or uuid (kept as asked).
	 *
	 * @param int|string      $identifier The id or uuid asked for.
	 * @param array<int, int> $ids        The candidate schema ids.
	 *
	 * @return string The key.
	 */
	private static function idKey(string|int $identifier, array $ids): string {
		return 'id:' . (string)$identifier . ':' . self::idsKey(ids: $ids);
	}//end idKey()

	/**
	 * The candidate ids of a scoped memo key, deduplicated and sorted.
	 *
	 * @param array<int, int> $ids The candidate schema ids.
	 *
	 * @return string The ids part of the key.
	 */
	private static function idsKey(array $ids): string {
		$ids = array_values(array_unique($ids));
		sort($ids);
		return implode(',', $ids);
	}//end idsKey()

	/**
	 * Finds multiple schemas by id
	 *
	 * @param array $ids The ids of the schemas
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If a schema does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple schemas are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @todo: refactor this into find all
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	#[\Override]
	public function findMultiple(array $ids, bool $_rbac = true, bool $_multitenancy = true): array {
		// One read for the numeric ids first; each find() below is then answered from the
		// request's find cache, and refused, unknown or non-numeric ids keep their own lookup.
		$this->preloadFor(ids: $ids, multitenancy: $_multitenancy);

		$result = [];
		foreach ($ids as $id) {
			$schema = $this->findOrSkip(lookup: new SchemaLookup(id: $id, rbac: $_rbac, multitenancy: $_multitenancy));
			if ($schema !== null) {
				$result[] = $schema;
			}
		}

		return $result;
	}//end findMultiple()

	/**
	 * Preload the numeric ids, filtered by organisation or not.
	 *
	 * @param array $ids          The ids about to be found.
	 * @param bool  $multitenancy Whether the organisation filter applies.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller's multitenancy flag, passed on unchanged.
	 */
	private function preloadFor(array $ids, bool $multitenancy): void {
		if ($multitenancy === true) {
			$this->preloadFiltered(ids: $ids);
			return;
		}

		$this->preloadUnfiltered(ids: $ids);
	}//end preloadFor()

	/**
	 * One find() for findMultiple(): an id that cannot be loaded is logged and answered with null.
	 *
	 * @param SchemaLookup $lookup The schema id and whether RBAC and multi-tenancy filtering apply.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private function findOrSkip(SchemaLookup $lookup): ?Schema {
		try {
			return $this->find(id: $lookup->id, _extend: [], _rbac: $lookup->rbac, _multitenancy: $lookup->multitenancy);
		} catch (DoesNotExistException|MultipleObjectsReturnedException|DBException $e) {
			// Ids that cannot be loaded are left out of the result.
			$this->logger->debug(
				message: '[SchemaMapper] findMultiple skips a schema id that could not be loaded',
				context: [
					'id' => $lookup->id,
					'exception' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end findOrSkip()

	/**
	 * Find multiple schemas by IDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple schemas,
	 * register: * significantly improving performance compared to individual queries.
	 *
	 * @param array $ids Array of schema IDs to find
	 *
	 * @return Entity&Schema[]
	 *
	 * @psalm-return array<Entity&Schema>
	 */
	#[\Override]
	public function findMultipleOptimized(array $ids): array {
		if (empty($ids) === true) {
			return [];
		}

		$schemas = [];

		// An IN() list is capped at MAX_IN_LIST_SIZE expressions: Nextcloud's
		// QueryBuilder logs "More than 1000 expressions in a list are not allowed
		// on Oracle" (and emits an "Undefined array key 0" PHP warning) once the
		// list exceeds that. This instance already holds 1,233 schemas, so the
		// registers-with-stats endpoint tripped it on every request. Chunk it.
		foreach (array_chunk($ids, self::MAX_IN_LIST_SIZE) as $chunk) {
			$this->readTrace()->record(method: 'findMultipleOptimized');
			$schemas = array_replace($schemas, $this->schemasWithIds(ids: $chunk));
		}

		return $schemas;
	}//end findMultipleOptimized()

	/**
	 * Which of the given schema ids exist, without reading the schemas.
	 *
	 * The register list's per-schema totals need only the ids of the schemas a register
	 * still names; hydrating every schema for that was ~19 ms of a fleet-scale boot read
	 * (397 schemas). Same scope as findMultipleOptimized(): no organisation or RBAC filter.
	 *
	 * @param array<int, mixed> $ids The schema ids.
	 *
	 * @return array<int, int> The existing ids, keyed by themselves.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md#requirement-the-registers-boot-read-carries-schema-ids-with-their-object-totals
	 */
	#[\Override]
	public function existingIds(array $ids): array {
		$wanted = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
		$found  = [];
		foreach (array_chunk($wanted, self::MAX_IN_LIST_SIZE) as $chunk) {
			$found += $this->existingIdsIn(chunk: $chunk);
		}

		return $found;
	}//end existingIds()

	/**
	 * Which ids of one chunk name a stored schema, keyed by themselves.
	 *
	 * @param array<int, int> $chunk At most MAX_IN_LIST_SIZE ids.
	 *
	 * @return array<int, int> The existing ids.
	 */
	private function existingIdsIn(array $chunk): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_schemas')
			->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
		$result = $qb->executeQuery();
		$found  = [];
		while (($row = $result->fetch()) !== false) {
			$found[(int) $row['id']] = (int) $row['id'];
		}

		$result->closeCursor();

		return $found;
	}//end existingIdsIn()

	/**
	 * The schemas with the given ids, keyed by id, unresolved.
	 *
	 * @param array<int, mixed> $ids The ids, at most MAX_IN_LIST_SIZE.
	 *
	 * @return array<int|string, Schema>
	 */
	private function schemasWithIds(array $ids): array {
		if ($this->rowCache->isAvailable() === true) {
			return $this->cachedSchemasWithIds(ids: $ids);
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where(
				$qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY))
			);

		return $this->fetchSchemas(qb: $qb);
	}//end schemasWithIds()

	/**
	 * The schemas with the given ids, keyed by id, unresolved, completed from the row cache.
	 *
	 * One narrow probe of the id set picks the rows and their stamps; the rows
	 * the cache holds under that id and stamp are taken from it, and only the
	 * rest are read whole, in one query, and stored for the next request. The
	 * result keeps the probe's row order; a row gone between probe and read is
	 * left out, as an id that matched nothing always was.
	 *
	 * @param array<int, mixed> $ids The ids, at most MAX_IN_LIST_SIZE.
	 *
	 * @return array<int|string, Schema>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function cachedSchemasWithIds(array $ids): array {
		$probes = $this->probeRowsWithIds(ids: $ids);
		[$entities, $rows] = $this->cachedEntitiesAndRows(probes: $probes);

		$misses = array_keys(array_filter($rows, static fn (?array $row): bool => $row === null));
		foreach ($this->storedRowsWithIds(ids: array_map('intval', $misses)) as $id => $row) {
			$rows[$id] = $row;
		}

		return $this->schemasInProbeOrder(probes: $probes, found: [$entities, $rows]);
	}//end cachedSchemasWithIds()

	/**
	 * The narrow probe rows (id and stamps) of the schemas with the given ids, in the database's order.
	 *
	 * @param array<int, mixed> $ids The ids, at most MAX_IN_LIST_SIZE.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function probeRowsWithIds(array $ids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...SchemaRowCache::PROBE_COLUMNS)
			->from('openregister_schemas')
			->where(
				$qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY))
			);

		$result = $qb->executeQuery();
		$probes = $result->fetchAll();
		$result->closeCursor();

		return $probes;
	}//end probeRowsWithIds()

	/**
	 * What the row cache holds for each probe: a kept entity, else a cached row (null on a miss).
	 *
	 * @param list<array<string, mixed>> $probes The probe rows.
	 *
	 * @return array{0: array<int|string, Schema>, 1: array<int|string, array<string, mixed>|null>}
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function cachedEntitiesAndRows(array $probes): array {
		$entities = [];
		$rows     = [];
		foreach ($probes as $probe) {
			$entity = $this->rowCache->entity(probe: $probe);
			if ($entity !== null) {
				$entities[$probe['id']] = $entity;
				continue;
			}

			$rows[$probe['id']] = $this->rowCache->get(probe: $probe);
		}

		return [$entities, $rows];
	}//end cachedEntitiesAndRows()

	/**
	 * The schemas in the probe's row order: a kept entity as is, a row hydrated and kept; a row gone is left out.
	 *
	 * @param list<array<string, mixed>> $probes The probe rows.
	 * @param array                      $found  The entities the row cache kept, and the rows (null where none was found),
	 *                                           as cachedEntitiesAndRows() pairs them.
	 *
	 * @phpstan-param array{0: array<int|string, Schema>, 1: array<int|string, array<string, mixed>|null>} $found
	 *
	 * @return array<int|string, Schema>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function schemasInProbeOrder(array $probes, array $found): array {
		$schemas = [];
		foreach ($probes as $probe) {
			$schema = $this->probedSchema(found: $found, id: $probe['id']);
			if ($schema !== null) {
				$schemas[$probe['id']] = $schema;
			}
		}

		return $schemas;
	}//end schemasInProbeOrder()

	/**
	 * The schema found for one probed id: the cached entity, else one built from the
	 * fetched row (and kept in the row cache), else null when neither has it.
	 *
	 * @param array{0: array, 1: array} $found The cached entities and the fetched rows, by id.
	 * @param int|string                $id    The probed id.
	 *
	 * @return Schema|null The schema, or null when the id was not found.
	 */
	private function probedSchema(array $found, int|string $id): ?Schema {
		[$entities, $rows] = $found;
		if (isset($entities[$id]) === true) {
			return $entities[$id];
		}

		if (($rows[$id] ?? null) === null) {
			return null;
		}

		$schema = Schema::fromRow($rows[$id]);
		$this->rowCache->keepEntity(row: $rows[$id], entity: $schema);
		return $schema;
	}//end probedSchema()

	/**
	 * The whole stored rows with the given ids, keyed by id, each stored in the row cache.
	 *
	 * @param array<int, int> $ids The ids; none reads nothing.
	 *
	 * @return array<int|string, array<string, mixed>>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function storedRowsWithIds(array $ids): array {
		if ($ids === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where($this->idIn(qb: $qb, ids: $ids));

		return $this->cachedRowsById(qb: $qb);
	}//end storedRowsWithIds()

	/**
	 * The rows a query reads, keyed by id, each put in the row cache.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int|string, array<string, mixed>> The rows.
	 */
	private function cachedRowsById(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = [];
		while (($row = $result->fetch()) !== false) {
			$this->rowCache->put(row: $row);
			$rows[$row['id']] = $row;
		}

		$result->closeCursor();

		return $rows;
	}//end cachedRowsById()

	/**
	 * Finds schemas by slug
	 *
	 * Searches for schemas matching the given slug with optional
	 * multi-tenancy and RBAC filtering. When no schema carries the slug now,
	 * the first page falls back to the schemas renamed away from it, so a
	 * current slug always wins over a former one.
	 *
	 * Takes the page as main's ListQuery, or as the limit and offset of the published contract, by
	 * name or by position (an int in the second slot).
	 *
	 * @param string             $slug              The slug to search for
	 * @param ListQuery|int|null $query             The page: its limit and offset; an int here is the release's positional `$limit`.
	 * @param bool|int           $_rbac             Whether to apply RBAC permission checks (default: true); an int here is the
	 *                                              release's positional `$offset`.
	 * @param bool               $_multitenancy     Whether to apply multi-tenancy filtering (default: true); the release's
	 *                                              positional `$_rbac` when the call is positional.
	 * @param bool               $positionalTenancy The release's positional `$_multitenancy`.
	 * @param int                $limit             The page size.
	 * @param int                $offset            The offset.
	 *
	 * @return Schema[] Array of matching schemas
	 *
	 * @psalm-return list<Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 *
	 * @deprecated Since this release; removed in the next major. Call slugMatches() with a ListQuery and the tenancy flag instead.
	 */
	#[\Override]
	public function findBySlug(
		string $slug,
		ListQuery|int|null $query = null,
		bool|int $_rbac = true,
		bool $_multitenancy = true,
		bool $positionalTenancy = true,
		int $limit = 10,
		int $offset = 0,
	): array {
		if (is_int($query) === true) {
			$page = new ListQuery(limit: $query, offset: self::positionalOffset(rbac: $_rbac, offset: $offset));
			return $this->slugMatches(slug: $slug, query: $page, multitenancy: $positionalTenancy);
		}

		return $this->slugMatches(slug: $slug, query: ($query ?? new ListQuery(limit: $limit, offset: $offset)), multitenancy: $_multitenancy);
	}//end findBySlug()

	/**
	 * The offset of a positional findBySlug call: the release passed it in the third slot.
	 *
	 * @param bool|int $rbac   The third argument: an int is the release's positional `$offset`.
	 * @param int      $offset The offset given by name.
	 *
	 * @return int The offset to read from.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	private static function positionalOffset(bool|int $rbac, int $offset): int {
		if (is_int($rbac) === true) {
			return $rbac;
		}

		return $offset;
	}//end positionalOffset()

	/**
	 * The schemas with this slug on the query's page; on an empty first page, the ones renamed away from it.
	 *
	 * @param string    $slug         The slug to search for.
	 * @param ListQuery $query        The page: its limit and offset.
	 * @param bool      $multitenancy Whether the organisation filter applies.
	 *
	 * @return list<Schema>
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	#[\Override]
	public function slugMatches(string $slug, ListQuery $query, bool $multitenancy): array {
		$this->readTrace()->record(method: 'findBySlug');
		$page = new SchemaPage(query: $query, multitenancy: $multitenancy);

		$qb = $this->exactSlugQuery(slug: $slug);
		$this->filterByOrganisation(qb: $qb, multitenancy: $page->multitenancy);
		$qb->setMaxResults($page->query->limit)
			->setFirstResult($page->offset());

		$schemas = array_values($this->fetchSchemas(qb: $qb));
		if ($schemas !== [] || $page->offset() > 0) {
			return $schemas;
		}

		return $this->findByFormerSlug(slug: $slug, page: $page);
	}//end slugMatches()

	/**
	 * The schemas that answered to a slug before they were renamed.
	 *
	 * Only asked when no schema carries the slug now, so a current slug always
	 * wins over a former one. The LIKE narrows the rows; the exact match is made
	 * on the decoded list.
	 *
	 * @param string     $slug The slug.
	 * @param SchemaPage $page The limit, and whether the organisation filter applies.
	 *
	 * @return array<int, Schema> The renamed schemas.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	private function findByFormerSlug(string $slug, SchemaPage $page): array {
		if ($slug === '') {
			return [];
		}

		$qb = $this->formerSlugQuery(slug: $slug);
		$this->filterByOrganisation(qb: $qb, multitenancy: $page->multitenancy);

		$schemas = array_filter(
			$this->fetchSchemas(qb: $qb),
			static fn (Schema $schema): bool => in_array($slug, ($schema->getFormerSlugs() ?? []), true)
		);

		return array_slice(array_values($schemas), 0, $page->query->limit);
	}//end findByFormerSlug()

	/**
	 * The query for the rows with exactly this slug.
	 *
	 * @param string $slug The slug.
	 *
	 * @return IQueryBuilder
	 */
	private function exactSlugQuery(string $slug): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where(
				$qb->expr()->eq('slug', $qb->createNamedParameter($slug, IQueryBuilder::PARAM_STR))
			);

		return $qb;
	}//end exactSlugQuery()

	/**
	 * Run a schema query and keep its rows as entities, keyed by id.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int|string, Schema>
	 */
	private function fetchSchemas(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$schemas = [];
		while (($row = $result->fetch()) !== false) {
			$schemas[$row['id']] = Schema::fromRow($row);
		}

		$result->closeCursor();

		return $schemas;
	}//end fetchSchemas()

	/**
	 * Finds all schemas, files: with optional extension for statistics
	 *
	 * @param int|null $limit The limit of the results
	 * @param int|null $offset The offset of the results
	 * @param array|null $filters The filters to apply
	 * @param array|null $searchConditions The search conditions to apply
	 * @param array|null $searchParams The search parameters to apply
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Schema[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return                                  list<\OCA\OpenRegister\Db\Schema>
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 *
	 * @deprecated Since this release; removed in the next major. Call SchemaMapper::listSchemas() with SchemaSearchConditions and a SchemaPage instead.
	 */
	#[\Override]
	public function findAll(
		int|null $limit = null,
		int|null $offset = null,
		array|null $filters = [],
		array|null $searchConditions = [],
		array|null $searchParams = [],
		array|null $_extend = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		$query  = new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset, filters: ($filters ?? []));
		$search = new SchemaSearchConditions(conditions: ($searchConditions ?? []), params: ($searchParams ?? []));

		return $this->listSchemas(search: $search, page: new SchemaPage(query: $query, multitenancy: $_multitenancy));
	}//end findAll()

	/**
	 * The schemas of a listing; an unfiltered read of every row is answered once per request.
	 *
	 * @param SchemaSearchConditions $search The search conditions, ORed together, and their parameters.
	 * @param SchemaPage             $page   The limit, offset and column filters, and whether the organisation filter applies.
	 *
	 * @return list<Schema>
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	#[\Override]
	public function listSchemas(SchemaSearchConditions $search, SchemaPage $page): array {
		// Every row, unfiltered, is read once per request: the save path asks it per object.
		$everyRow = self::asksEveryRow(query: $page->query, search: $search);
		$remembered = $this->rememberedSchemas(everyRow: $everyRow, multitenancy: $page->multitenancy);
		if ($remembered !== null) {
			return $remembered;
		}

		$qb = $this->searchedListQuery(query: $page->query, search: $search);
		$this->filterByOrganisation(qb: $qb, multitenancy: $page->multitenancy);

		$schemas = $this->findEntities(query: $qb);
		if ($everyRow === true) {
			$this->findCache->rememberAll(multitenancy: $page->multitenancy, entities: $schemas);
		}

		return $schemas;
	}//end listSchemas()

	/**
	 * The schemas this request already read in full, when the list asks for every row.
	 *
	 * @param bool $everyRow     Whether the list asks for every row, unfiltered.
	 * @param bool $multitenancy Whether the organisation filter applies.
	 *
	 * @return Schema[]|null The remembered schemas, or null when none apply.
	 */
	private function rememberedSchemas(bool $everyRow, bool $multitenancy): ?array {
		if ($everyRow === false) {
			return null;
		}

		$remembered = $this->findCache->all(multitenancy: $multitenancy);
		if ($remembered === null) {
			return null;
		}

		return array_values(array_filter($remembered, static fn ($entity): bool => $entity instanceof Schema));
	}//end rememberedSchemas()

	/**
	 * The list query for a page of schemas, narrowed by the search conditions when there are any.
	 *
	 * @param ListQuery              $query  The page and filters.
	 * @param SchemaSearchConditions $search The search conditions and their parameters.
	 *
	 * @return IQueryBuilder
	 */
	private function searchedListQuery(ListQuery $query, SchemaSearchConditions $search): IQueryBuilder {
		$this->readTrace()->record(method: 'findAll');
		$qb = $this->listedQuery(query: $query);
		if ($search->isEmpty() === false) {
			$qb->andWhere('(' . implode(' OR ', $search->conditions) . ')');
			$this->bindSearchParams(qb: $qb, params: $search->params);
		}

		return $qb;
	}//end searchedListQuery()

	/**
	 * Every schema whose configuration carries a top-level key, without hydrating the rest.
	 *
	 * Reads the same rows as findAll() (same tenancy filter, same mapping), narrowed in
	 * the database to configurations that mention the key's quoted name; the decoded
	 * configuration then decides. A full list this request already read is reused.
	 *
	 * @param string $key           The configuration key, e.g. 'calendarProvider'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose configuration has the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	#[\Override]
	public function findAllWithConfigurationKey(string $key, bool $_multitenancy = true): array {
		$withKey = [];
		foreach ($this->findAllMentioning(mention: ['configuration', $key], multitenancy: $_multitenancy) as $schema) {
			if (array_key_exists($key, ($schema->getConfiguration() ?? [])) === true) {
				$withKey[] = $schema;
			}
		}

		return $withKey;
	}//end findAllWithConfigurationKey()

	/**
	 * Every schema whose archive settings carry a top-level key, without hydrating the rest.
	 *
	 * Same narrowing as findAllWithConfigurationKey(), on the `archive` column: the
	 * database reads only rows whose archive settings mention the key's quoted name,
	 * the decoded settings then decide. A full list this request already read is reused.
	 *
	 * @param string $key           The archive key, e.g. 'sourceRelation'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose archive settings have the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	#[\Override]
	public function findAllWithArchiveKey(string $key, bool $_multitenancy = true): array {
		$withKey = [];
		foreach ($this->findAllMentioning(mention: ['archive', $key], multitenancy: $_multitenancy) as $schema) {
			if (array_key_exists($key, $schema->getArchive()) === true) {
				$withKey[] = $schema;
			}
		}

		return $withKey;
	}//end findAllWithArchiveKey()

	/**
	 * The schemas whose JSON column mentions a key's quoted name: the full list
	 * this request already read, or one narrowed read (not remembered as the list).
	 *
	 * @param array{0: string, 1: string} $mention      The JSON column ('configuration' or 'archive') and the key.
	 * @param bool                        $multitenancy Whether to apply multi-tenancy filtering.
	 *
	 * @return array<int, Schema> Candidates; the caller checks the decoded column.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	private function findAllMentioning(array $mention, bool $multitenancy): array {
		$remembered = $this->findCache->all(multitenancy: $multitenancy);
		if ($remembered === null) {
			$this->readTrace()->record(method: 'findAllWith'.ucfirst($mention[0]).'Key');
			$qb = $this->mentioningQuery(mention: $mention);
			$this->filterByOrganisation(qb: $qb, multitenancy: $multitenancy);
			$remembered = $this->findEntities(query: $qb);
		}

		return array_values(array_filter($remembered, static fn ($schema): bool => $schema instanceof Schema));
	}//end findAllMentioning()

	/**
	 * The listing query for schemas whose JSON column mentions a key.
	 *
	 * @param array{0: string, 1: string} $mention The column and the key it must mention.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function mentioningQuery(array $mention): IQueryBuilder {
		[$column, $key] = $mention;
		$qb = $this->listedQuery(query: new ListQuery(limit: ListQuery::UNBOUNDED));
		$qb->andWhere(
			$qb->expr()->like(
				$qb->expr()->castColumn(column: $column, type: IQueryBuilder::PARAM_STR),
				$qb->createNamedParameter('%' . $this->db->escapeLikeParameter((string)json_encode($key)) . '%', IQueryBuilder::PARAM_STR)
			)
		);

		return $qb;
	}//end mentioningQuery()

	/**
	 * Whether a list read asks for every row: no limit, offset, filter or search condition.
	 *
	 * @param ListQuery              $query  The limit, offset and column filters.
	 * @param SchemaSearchConditions $search The search conditions.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	private static function asksEveryRow(ListQuery $query, SchemaSearchConditions $search): bool {
		return $query->isUnbounded() === true && ($query->offset ?? 0) === 0 && $query->filters === [] && $search->isEmpty() === true;
	}//end asksEveryRow()

	/**
	 * The schema list query for one page of column-filtered rows.
	 *
	 * @param ListQuery $query The limit (unbounded for every row), the offset and the column filters.
	 *
	 * @return IQueryBuilder The query, before search conditions and the organisation filter.
	 */
	private function listedQuery(ListQuery $query): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->setMaxResults($query->limitOrNull())
			->setFirstResult($query->offset);

		$this->applyColumnFilters(qb: $qb, filters: $query->filters);

		return $qb;
	}//end listedQuery()

	/**
	 * Bind the named parameters of the search conditions.
	 *
	 * @param IQueryBuilder $qb     The query.
	 * @param array|null    $params The parameters, by name.
	 *
	 * @return void
	 */
	private function bindSearchParams(IQueryBuilder $qb, array|null $params): void {
		foreach ($params ?? [] as $param => $value) {
			$qb->setParameter($param, $value);
		}
	}//end bindSearchParams()

	/**
	 * Inserts a schema entity into the database
	 *
	 * @param Schema $entity The entity to insert
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \Exception If user doesn't have create permission
	 *
	 * @return Schema The inserted entity
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Schema is more specific than Entity
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		$this->settleConfiguration(entity: $entity);

		// A write can change what a composition `$ref` or a scoped lookup loads; read those again.
		$this->forgetRequestLoads();

		// Verify RBAC permission to create.
		$this->verifyRbacPermission(action: 'create', entityType: 'schema');
		$this->assertScopedPropertiesAreGoverned(entity: $entity);
		// Auto-set organisation from active session.
		$this->setOrganisationOnCreate(entity: $entity);

		// Auto-set owner from current user session.
		$this->setOwnerOnCreate(entity: $entity);

		$entity = parent::insert(entity: $entity);
		$this->listAnswers->forget();
		$this->lookups()->bump();

		// Dispatch creation event.
		$this->eventDispatcher->dispatchTyped(new SchemaCreatedEvent(schema: $entity));

		return $entity;
	}//end insert()

	/**
	 * Every scoped property on this schema is one its author may add, and one
	 * the scope has room for.
	 *
	 * 🔴 WITHOUT THIS THE TWO RULES WOULD HAVE BEEN CHECKS WITH NO CALLER, which
	 * is the same shape as no check at all. `ScopedPropertyGovernance` can
	 * answer both questions perfectly and still protect nothing if the save path
	 * never asks, and the schema would save, and the refusal would exist only in
	 * a test.
	 *
	 * 🔑 IT RUNS ON INSERT AND ON UPDATE. Only on insert, a scope could be added
	 * to an existing schema by anybody, and the ceiling could be walked past one
	 * edit at a time. Schemas that carry no scope at all are untouched, because
	 * the loop finds nothing.
	 *
	 * The governance is assembled here rather than injected because this mapper
	 * already holds all three of its collaborators, and adding a constructor
	 * argument to a mapper this widely constructed buys nothing.
	 *
	 * @param Entity $entity The schema being saved.
	 *
	 * @return void
	 *
	 * @throws ScopedPropertyException When a scope is not the caller's, or is full.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertScopedPropertiesAreGoverned(Entity $entity): void {
		if (($entity instanceof Schema) === false) {
			return;
		}

		$governance = new ScopedPropertyGovernance(
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			appConfig: $this->appConfig
		);

		foreach ($this->scopedProperties(schema: $entity) as $name => $scope) {
			$governance->assertMayAddAtScope(scope: $scope, path: (string)$name);
			$governance->assertBelowCeiling(schema: $entity, field: new ScopedField(property: (string)$name, scope: $scope));
		}
	}//end assertScopedPropertiesAreGoverned()

	/**
	 * The scope each scoped property declares, trimmed, by property name.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int|string, string>
	 */
	private function scopedProperties(Schema $schema): array {
		$scopes = [];
		foreach ($schema->getProperties() as $name => $property) {
			$scope = null;
			if (is_array($property) === true) {
				$scope = ($property[ScopedPropertyDeclaration::ANNOTATION] ?? null);
			}

			if (is_string($scope) === true && trim($scope) !== '') {
				$scopes[$name] = trim($scope);
			}
		}

		return $scopes;
	}//end scopedProperties()

	/**
	 * Ensures that a schema object has a UUID and a slug.
	 *
	 * @param Schema $schema The schema object to clean
	 *
	 * @return void
	 */
	private function cleanObject(Schema $schema): void {
		// Each save starts its own list, so the response names this schema's faults only.
		$this->saveChecks()->startSave();
		$this->prepareForSave(schema: $schema);
		$this->checkBehaviourDeclarations(schema: $schema);
		$this->checkDataDeclarations(schema: $schema);
		$this->checkExchangeDeclarations(schema: $schema);
		$this->checkAccessDeclarations(schema: $schema);
		$this->logDroppedAnnotationKeys(schema: $schema);
	}//end cleanObject()

	/**
	 * Normalise references, fill defaults and settle the name and description fields.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 */
	private function prepareForSave(Schema $schema): void {
		(new ReferenceNormaliser())->normalise(schema: $schema);
		$defaults = new SchemaDefaults();
		$defaults->ensureIdentifiers(schema: $schema);
		$fields = new ConfigurationFields(schema: $schema);
		$fields->validate();
		$defaults->buildRequired(schema: $schema);
		$fields->populate();
	}//end prepareForSave()

	/**
	 * What objects of this schema do: lifecycle, actions, calculations, relations and rules.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 */
	private function checkBehaviourDeclarations(Schema $schema): void {
		$this->runSlots(steps: $this->behaviourSteps(schema: $schema), schema: $schema);
	}//end checkBehaviourDeclarations()

	/**
	 * What the data of this schema means: quality, dedup, merge, party and retention; Compliance adds the archival check, Search the widgets.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 */
	private function checkDataDeclarations(Schema $schema): void {
		$this->runSlots(steps: $this->dataSteps(schema: $schema), schema: $schema);
	}//end checkDataDeclarations()

	/**
	 * How objects leave or enter: registry, links and extending forms; Integrations adds the hand-off and MCP checks.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 */
	private function checkExchangeDeclarations(Schema $schema): void {
		$this->runSlots(steps: $this->exchangeSteps(schema: $schema), schema: $schema);
	}//end checkExchangeDeclarations()

	/**
	 * Who reaches what: authorization, hierarchy, matrix, reveal audit, reversibility and review.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 */
	private function checkAccessDeclarations(Schema $schema): void {
		$this->runSlots(steps: $this->accessSteps(schema: $schema), schema: $schema);
	}//end checkAccessDeclarations()

	/**
	 * Run one section's checks and the contributed checks in its slots, in slot order.
	 *
	 * The first check that throws refuses the save, so the order of
	 * SchemaDeclarationOrder decides which fault a schema with several is refused for.
	 *
	 * @param array<int, Closure> $steps  This mapper's checks of one section, by slot.
	 * @param Schema              $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws LogicException When a contributed check claims a slot already taken.
	 */
	private function runSlots(array $steps, Schema $schema): void {
		$steps = $this->withContributedSteps(steps: $steps, schema: $schema);
		ksort($steps);
		foreach ($steps as $step) {
			$step();
		}
	}//end runSlots()

	/**
	 * The section's own steps plus the contributed checks whose slot falls in that section.
	 *
	 * @param array<int, callable> $steps  The section's own steps, keyed by slot.
	 * @param Schema               $schema The schema being saved.
	 *
	 * @return array<int, callable> The steps, keyed by slot, not yet in slot order.
	 *
	 * @throws LogicException When a contributed check claims a slot that is already taken.
	 */
	private function withContributedSteps(array $steps, Schema $schema): array {
		$section   = SchemaDeclarationOrder::sectionOf(position: (int) array_key_first($steps));
		$discarded = $this->saveChecks()->discarded ?? new DiscardedAnnotations();
		foreach ($this->contributedDeclarationChecks() as $check) {
			$slot = $check->position();
			if ($slot < $section[0] || $slot > $section[1]) {
				continue;
			}

			if (isset($steps[$slot]) === true) {
				throw new LogicException('Two schema declaration checks claim slot '.$slot);
			}

			$steps[$slot] = static fn () => $check->check(schema: $schema, discarded: $discarded);
		}

		return $steps;
	}//end withContributedSteps()

	/**
	 * The checks other areas contribute, collected once per mapper.
	 *
	 * @return array<int, SchemaDeclarationCheckInterface>
	 *
	 * @throws LogicException When a contributed check names a slot outside every section.
	 */
	private function contributedDeclarationChecks(): array {
		$state = $this->saveChecks();
		if ($state->contributed !== null) {
			return $state->contributed;
		}

		$event = new SchemaDeclarationChecksEvent(
			warnsOnUnlinkable: static fn (): bool => $state->warnUnlinkable,
			storedSchema: static fn (): ?Schema => $state->stored
		);
		$this->eventDispatcher->dispatch(SchemaDeclarationChecksInterface::class, $event);
		self::assertKnownSlots(checks: $event->checks());
		$state->contributed = $event->checks();

		return $state->contributed;
	}//end contributedDeclarationChecks()

	/**
	 * Refuse a contributed check whose slot lies outside every section.
	 *
	 * @param array<int, SchemaDeclarationCheckInterface> $checks The contributed checks.
	 *
	 * @return void
	 *
	 * @throws LogicException When a check names an unknown slot.
	 */
	private static function assertKnownSlots(array $checks): void {
		foreach ($checks as $check) {
			if (SchemaDeclarationOrder::isSlot(position: $check->position()) === false) {
				throw new LogicException('Schema declaration check in unknown slot '.$check->position());
			}
		}
	}//end assertKnownSlots()

	/**
	 * What objects of this schema do: actions, relations and their records.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 */
	private function behaviourSteps(Schema $schema): array {
		return [
			SchemaDeclarationOrder::CONSENT => static fn () => (new SubjectDeclarationRefusals())->checkConsent(schema: $schema),
			SchemaDeclarationOrder::RELATIONS => fn () => (new RelationDeclarationCheck(
				findSchema: fn (string $id): Schema => $this->find(id: $id, _rbac: false, _multitenancy: false)
			))->check(schema: $schema),
		];
	}//end behaviourSteps()

	/**
	 * What the data of this schema means: quality, dedup, merge, party and retention; Compliance adds the archival check, Search the widgets.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 */
	private function dataSteps(Schema $schema): array {
		$advisory = new AdvisoryAnnotationChecks(logger: $this->logger, discarded: $this->saveChecks()->discarded);
		$records = new RecordAnnotationRefusals();
		return [
			SchemaDeclarationOrder::QUALITY => static fn () => $advisory->checkQuality(schema: $schema),
			SchemaDeclarationOrder::DEDUP => static fn () => $advisory->checkDedup(schema: $schema),
			SchemaDeclarationOrder::IDENTITY => static fn () => (new IdentityDeclarationCheck())->check(schema: $schema),
			SchemaDeclarationOrder::HINGE => static fn () => $advisory->checkHinge(schema: $schema),
			SchemaDeclarationOrder::SURVIVORSHIP => static fn () => $advisory->checkSurvivorship(schema: $schema),
			SchemaDeclarationOrder::MERGE => static fn () => $advisory->checkMerge(schema: $schema),
			SchemaDeclarationOrder::PROCESSING => static fn () => $records->checkProcessing(schema: $schema),
			SchemaDeclarationOrder::SEARCH_RESULT => static fn () => $records->checkSearchResult(schema: $schema),
		];
	}//end dataSteps()

	/**
	 * How objects leave or enter: registry, links and extending forms; Integrations adds the hand-off and MCP checks.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 */
	private function exchangeSteps(Schema $schema): array {
		return [
			SchemaDeclarationOrder::REGISTRY => static fn () => (new SubjectDeclarationRefusals())->checkRegistry(schema: $schema),
			SchemaDeclarationOrder::EXTERNAL_LINKS => fn () => (new RecordAnnotationRefusals())->checkExternalLinks(schema: $schema),
			SchemaDeclarationOrder::EXTENDING_FORM => static fn () => (new PropertyDeclarationRefusals())->checkExtendingForm(schema: $schema),
		];
	}//end exchangeSteps()

	/**
	 * Who reaches what: authorization, hierarchy, matrix, reveal audit and classification.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 */
	private function accessSteps(Schema $schema): array {
		$access = new AccessDeclarationChecks(logger: $this->logger);
		return [
			SchemaDeclarationOrder::AUTHORIZATION => fn () => $this->validateAuthorizationDeny(schema: $schema),
			SchemaDeclarationOrder::HIERARCHY => static fn () => $access->checkHierarchy(schema: $schema),
			SchemaDeclarationOrder::DEPARTMENT_MATRIX => static fn () => $access->checkDepartmentMatrix(schema: $schema),
			SchemaDeclarationOrder::REVEAL_AUDIT => static fn () => $access->checkRevealAudit(schema: $schema),
			SchemaDeclarationOrder::CLASSIFICATION => static fn () => $access->checkClassification(schema: $schema),
			SchemaDeclarationOrder::BREAK_GLASS => static fn () => $access->checkBreakGlass(schema: $schema),
			SchemaDeclarationOrder::RELATIONSHIP_GRANTS => static fn () => $access->checkRelationshipGrants(schema: $schema),
			SchemaDeclarationOrder::CONFIDENTIALITY => static fn () => $access->checkConfidentiality(schema: $schema),
			SchemaDeclarationOrder::ORGANISATION => static fn () => $access->checkOrganisation(schema: $schema),
		];
	}//end accessSteps()

	/**
	 * Refuse an authorization block that cannot hold; RegisterMapper has its own of this name.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function validateAuthorizationDeny(Schema $schema): void {
		(new AuthorizationBlockCheck(db: $this->db, eventDispatcher: $this->eventDispatcher))->check(schema: $schema);
	}//end validateAuthorizationDeny()

	/**
	 * Validate the configuration the schema carries unchecked, before anything else reads it.
	 *
	 * The entity only stores what `setConfiguration()` and `hydrate()` are given;
	 * the check is Core's, so it runs here, first in every write.
	 *
	 * @param Entity $entity The schema about to be written.
	 *
	 * @throws \Exception When a directly set configuration or an object-source query is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	private function settleConfiguration(Entity $entity): void {
		if ($entity instanceof Schema) {
			$this->configurationCheck->settle(schema: $entity);
		}
	}//end settleConfiguration()

	/**
	 * R07: surface dropped `x-openregister-*` keys via the structured
	 * logger. Schema::validateConfigurationArray accumulates unknown
	 * keys on the entity (no DI surface for a logger inside the
	 * entity); we drain the buffer here at save time so admins see a
	 * single warning per save call rather than nothing at all.
	 *
	 * @param Schema $schema Schema being saved.
	 *
	 * @return void
	 */
	private function logDroppedAnnotationKeys(Schema $schema): void {
		$dropped = $schema->consumeDroppedAnnotationKeys();
		if (count($dropped) === 0) {
			return;
		}

		// A known key whose value was refused (or, for linkedTypes, only partly
		// kept) is not a typo; only an undeclared x-openregister-* key is.
		$vocabulary = new AnnotationVocabulary();
		$unknown    = array_values(
			array_filter($dropped, static fn (string $key): bool => $vocabulary->isUnknownAnnotation(key: $key))
		);
		$refused    = array_values(array_diff($dropped, $unknown));
		$slug       = (string)($schema->getSlug() ?? '');

		$this->warnUnknownAnnotationKeys(slug: $slug, unknown: $unknown);
		$this->warnRefusedConfigurationKeys(slug: $slug, refused: $refused);
		$this->recordDroppedConfigurationKeys(schema: $schema, dropped: ['unknown' => $unknown, 'refused' => $refused]);
	}//end logDroppedAnnotationKeys()

	/**
	 * Warn once about the undeclared x-openregister-* keys a save dropped; none warns nothing.
	 *
	 * @param string       $slug    The schema's slug.
	 * @param list<string> $unknown The undeclared keys that were dropped.
	 *
	 * @return void
	 */
	private function warnUnknownAnnotationKeys(string $slug, array $unknown): void {
		if ($unknown === []) {
			return;
		}

		$message  = sprintf(
			'[OpenRegister.SchemaMapper] Dropped %d unknown x-openregister-* key(s) on schema "%s": %s.',
			count($unknown),
			$slug,
			implode(', ', $unknown)
		);
		$message .= ' Typo? See AnnotationVocabulary::keys() for the declared keys.';
		$this->logger->warning($message);
	}//end warnUnknownAnnotationKeys()

	/**
	 * Warn once about the known configuration keys whose value a save refused; none warns nothing.
	 *
	 * @param string       $slug    The schema's slug.
	 * @param list<string> $refused The known keys whose value was dropped or only partly kept.
	 *
	 * @return void
	 */
	private function warnRefusedConfigurationKeys(string $slug, array $refused): void {
		if ($refused === []) {
			return;
		}

		$this->logger->warning(
			sprintf(
				'[OpenRegister.SchemaMapper] Refused the value of %d configuration key(s) on schema "%s": %s.'
					. ' The key is known; its value was invalid, so it was dropped or only partly kept.',
				count($refused),
				$slug,
				implode(', ', $refused)
			)
		);
	}//end warnRefusedConfigurationKeys()

	/**
	 * Hand the dropped configuration keys to the save's discarded list, so an import names them as warnings.
	 *
	 * An import answered 'Import successful' with no warning while a key it sent
	 * was dropped or only partly kept; only the log said so (openregister#3985).
	 *
	 * @param Schema                                            $schema  Schema being saved.
	 * @param array{unknown: list<string>, refused: list<string>} $dropped The undeclared x-openregister-* keys that were
	 *                                                                     dropped, and the known keys whose value was
	 *                                                                     dropped or only partly kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md#requirement-a-dropped-configuration-key-is-named-in-the-warnings-of-a-save-and-an-import
	 */
	private function recordDroppedConfigurationKeys(Schema $schema, array $dropped): void {
		foreach (self::DROPPED_KEY_MESSAGES as $kind => $template) {
			foreach ($dropped[$kind] as $key) {
				$this->saveChecks()->discarded?->record(
					family: 'configuration',
					schema: $schema,
					errors: [['message' => sprintf($template, $key)]]
				);
			}
		}
	}//end recordDroppedConfigurationKeys()

	/**
	 * Creates a schema from an array
	 *
	 * This method handles schema extension by extracting only the delta
	 * (differences from parent schema) before saving when the schema extends another.
	 *
	 * @param array $object The object to create
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \Exception If property validation fails
	 *
	 * @return Schema The created schema
	 */
	#[\Override]
	public function createFromArray(array $object): Schema {
		$schema = new Schema();

		// Ensure required field is always set to avoid NULL in database.
		// This must be done BEFORE hydrate() so it gets marked as updated.
		if (isset($object['required']) === false) {
			$object['required'] = [];
		}

		$schema->hydrate(object: $object, validator: $this->validator);
		$this->settleConfiguration(entity: $schema);

		// Clean the schema object to ensure UUID, slug, and version are set.
		$this->cleanObject(schema: $schema);

		// **SCHEMA COMPOSITION**: Extract delta if schema uses composition (allOf).
		// This ensures we only store the differences, not the full resolved schema.
		// NOTE: Circular reference validation is done during SchemaComposition::resolve().
		$schema = $this->extractSchemaDelta(schema: $schema);

		// **PERFORMANCE OPTIMIZATION**: Generate facet configuration from schema properties.
		(new FacetConfiguration())->generate(schema: $schema);

		$schema = $this->insert(entity: $schema);

		return $schema;
	}//end createFromArray()

	/**
	 * Updates a schema entity in the database
	 *
	 * This method handles schema extension by extracting only the delta
	 * (differences from parent schema) before saving when the schema extends another.
	 *
	 * @param Schema $entity The entity to update
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the entity does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple entities are found
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 *
	 * @return Schema The updated entity
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Schema is more specific than Entity
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-schema-save-that-changes-nothing-publishes-nothing
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		$this->settleConfiguration(entity: $entity);

		// A write can change what a composition `$ref` or a scoped lookup loads; read those again.
		$this->forgetRequestLoads();

		$this->guardUpdate(entity: $entity);

		// Fetch old entity directly without organisation filter for event comparison.
		$this->readTrace()->record(method: 'update');
		$oldSchema = $this->storedRow(entity: $entity);

		$entity = parent::update(entity: $this->preparedAgainstStored(old: $oldSchema, schema: $entity));
		$this->forgetStored(schemaId: (int)$entity->getId());
		$this->announceUpdate(old: $oldSchema, new: $entity);

		return $entity;
	}//end update()

	/**
	 * Refuse an update the user may not make: RBAC, organisation access and governed scoped properties.
	 *
	 * @param Entity $entity The schema being updated.
	 *
	 * @return void
	 */
	private function guardUpdate(Entity $entity): void {
		// Verify RBAC permission to update.
		$this->verifyRbacPermission(action: 'update', entityType: 'schema');
		// Verify user has access to this organisation.
		$this->verifyOrganisationAccess(entity: $entity);
		$this->assertScopedPropertiesAreGoverned(entity: $entity);
	}//end guardUpdate()

	/**
	 * Prepare an updated schema while the declaration checks can see the stored row.
	 *
	 * The declaration checks may compare with the stored row (declared action
	 * steps are judged only where they changed).
	 *
	 * @param Schema $old    The stored schema.
	 * @param Schema $schema The schema being updated.
	 *
	 * @return Schema
	 */
	private function preparedAgainstStored(Schema $old, Entity $schema): Schema {
		$this->saveChecks()->stored = $old;
		try {
			return $this->preparedOver(old: $old, schema: $schema);
		} finally {
			$this->saveChecks()->stored = null;
		}
	}//end preparedAgainstStored()

	/**
	 * The stored row of an entity, read without the organisation filter.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return Schema The row as it is in the database.
	 */
	private function storedRow(Entity $entity): Schema {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($entity->getId(), IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end storedRow()

	/**
	 * Make a schema ready to be written over its stored row, warning about a url action it keeps as stored.
	 *
	 * A url action that cannot be linked to is refused when a save writes it. A save that
	 * leaves the notification block as stored (an authorization change, a revocation, a
	 * repair) only warns, so a rule stored before the check does not block other edits.
	 *
	 * @param Schema $old    The stored row.
	 * @param Schema $schema The schema to save.
	 *
	 * @return Schema The schema to write.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function preparedOver(Schema $old, Entity $schema): Schema {
		if (self::keepsNotifications(old: $old, new: $schema) === false) {
			return $this->preparedForUpdate(schema: $schema);
		}

		$wasWarning = $this->warnOnUnlinkableNotificationActions();
		try {
			return $this->preparedForUpdate(schema: $schema);
		} finally {
			$this->saveChecks()->warnUnlinkable = $wasWarning;
		}
	}//end preparedOver()

	/**
	 * Whether a save leaves the notification block exactly as stored.
	 *
	 * @param Schema $old The stored row.
	 * @param Entity $new The schema to save.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private static function keepsNotifications(Schema $old, Entity $new): bool {
		$key = 'x-openregister-notifications';

		return $new instanceof Schema
			&& (new SchemaAnnotation(schema: $old, key: $key))->value() === (new SchemaAnnotation(schema: $new, key: $key))->value();
	}//end keepsNotifications()

	/**
	 * Make a schema ready to be written over its stored row.
	 *
	 * This is the single choke point every runtime edit passes through
	 * (updateFromArray, the controllers, the tool providers), so `updated` is
	 * stamped here, after hydrate(): a client-supplied `updated` cannot suppress
	 * it, the modification time is the server's to state. ContextsController's
	 * ETag, JsonLdContextService::cacheKey() and ReferentialIntegrityService's
	 * relation index all key on that stamp moving.
	 *
	 * @param Schema $schema The schema to save.
	 *
	 * @return Schema The schema to write.
	 */
	private function preparedForUpdate(Entity $schema): Schema {
		// Clean the schema object to ensure UUID, slug, and version are set.
		$this->cleanObject(schema: $schema);

		// Store only the differences from a composed parent, not the resolved schema.
		// Circular reference validation is done during SchemaComposition::resolve().
		$schema = $this->extractSchemaDelta(schema: $schema);

		// Generate facet configuration from schema properties.
		(new FacetConfiguration())->generate(schema: $schema);

		$schema->setUpdated(new DateTime());

		return $schema;
	}//end preparedForUpdate()

	/**
	 * Publish a schema update, but only when the save changed something.
	 *
	 * An app re-importing an identical schema must not tell every admin
	 * "Schema was updated".
	 *
	 * @param Schema $old The stored row before the save.
	 * @param Schema $new The saved schema.
	 *
	 * @return void
	 */
	private function announceUpdate(Schema $old, Schema $new): void {
		if ((new EntityChangeDetector())->changed(old: $old, new: $new) === false) {
			return;
		}

		$schemaId = (int)$new->getId();
		$this->memo->updateEvents[$schemaId] = (($this->memo->updateEvents[$schemaId] ?? 0) + 1);
		$this->eventDispatcher->dispatchTyped(new SchemaUpdatedEvent(newSchema: $new, oldSchema: $old));
	}//end announceUpdate()

	/**
	 * How many SchemaUpdatedEvents this request dispatched for one schema.
	 *
	 * A caller that saves a schema and needs to know whether the save reached
	 * the listeners (the configuration import, which must otherwise run the
	 * installers itself) reads this before and after its writes.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return int The number of update events dispatched for it so far.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-schema-save-that-changes-nothing-publishes-nothing
	 */
	#[\Override]
	public function updateEventCount(int $schemaId): int {
		return ($this->memo->updateEvents[$schemaId] ?? 0);
	}//end updateEventCount()

	/**
	 * The advisory annotations the last schema save logged and ignored, one entry per family.
	 *
	 * Empty when the last save found none, or before any save. The save itself is unchanged:
	 * an ignored advisory annotation never refuses it.
	 *
	 * @return list<array{family: string, schema: string, messages: list<string>}> The ignored annotations.
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	#[\Override]
	public function discardedAnnotations(): array {
		return $this->saveChecks()->discarded?->all() ?? [];
	}//end discardedAnnotations()

	/**
	 * From now on a notification url action that cannot be linked to only warns on save.
	 *
	 * A configuration import sets it around its schema writes, so one such action
	 * does not abort the register; a save by hand still refuses it.
	 *
	 * @return bool Whether it already did.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function warnOnUnlinkableNotificationActions(): bool {
		return $this->saveChecks()->warnFromNow();
	}//end warnOnUnlinkableNotificationActions()

	/**
	 * From now on a notification url action that cannot be linked to refuses the save, as it does by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function refuseUnlinkableNotificationActions(): void {
		$this->saveChecks()->warnUnlinkable = false;
	}//end refuseUnlinkableNotificationActions()

	/**
	 * Updates a schema from an array
	 *
	 * @param int $id The id of the schema to update
	 * @param array $object The object to update
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the schema does not exist
	 * @throws \Exception If property validation fails
	 *
	 * @return Schema The updated schema
	 */
	#[\Override]
	public function updateFromArray(int $id, array $object): Schema {
		// Disable multitenancy filtering for update operations.
		// When updating by ID, we want to find the schema regardless of organisation.
		// Access verification happens in update() method via verifyOrganisationAccess().
		$schema = $this->find(id: $id, _multitenancy: false);

		// Set or update the version.
		if (isset($object['version']) === false) {
			$currentVersion = $schema->getVersion() ?? '0.0.0';
			$version = explode('.', $currentVersion);
			$version[2] = ((int)$version[2] + 1);
			$schema->setVersion(implode('.', $version));
		}

		$schema->hydrate(object: $object, validator: $this->validator);
		$this->settleConfiguration(entity: $schema);

		// Update the schema in the database.
		$schema = $this->update(entity: $schema);

		return $schema;
	}//end updateFromArray()

	/**
	 * Delete a schema
	 *
	 * **DELETE SAFETY (runtime-schema-api)**: refuses to delete a schema that still
	 * holds objects, unless the caller explicitly asks to orphan them ($force).
	 *
	 * This guard is enforced HERE, at the mapper, rather than only in
	 * SchemasController::destroy(), because the mapper is the choke point every
	 * deletion caller shares — including the AI/LLM-invokable SchemasToolProvider
	 * and SchemaTool surfaces, which have no controller in front of them.
	 *
	 * @param Schema $entity The schema entity to delete
	 * @param bool $force Bypass the object-count guard and deliberately orphan the
	 *                    objects. Only the `?force=true` disposition of
	 *                    `DELETE /api/schemas/{id}` may pass true. The cascade
	 *                    disposition needs no bypass: it deletes the rows first, so
	 *                    the guard naturally counts 0.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws ValidationException If objects are still attached and $force is false
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @return Schema The deleted schema
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The force flag is the API-level disposition, mirrored from the endpoint.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function delete(Entity $entity, bool $force = false): Schema {
		// A write can change what a composition `$ref` or a scoped lookup loads; read those again.
		$this->forgetRequestLoads();

		// Verify RBAC permission to delete.
		$this->verifyRbacPermission(action: 'delete', entityType: 'schema');
		// Verify user has access to this organisation.
		$this->verifyOrganisationAccess(entity: $entity);

		if ($force === false) {
			$this->refuseWhileObjectsAttached(schemaId: (int)$entity->getId());
		}

		// Proceed with deletion.
		$result = parent::delete(entity: $entity);
		$this->forgetStored(schemaId: (int)$entity->getId());

		// Dispatch deletion event.
		$this->eventDispatcher->dispatchTyped(
			new SchemaDeletedEvent(schema: $entity)
		);

		return $result;
	}//end delete()

	/**
	 * Drop an updated or deleted schema from the row cache, the list answers and the cross-request lookups.
	 *
	 * @param int $schemaId The schema's id.
	 *
	 * @return void
	 */
	private function forgetStored(int $schemaId): void {
		$this->rowCache->forget(schemaId: $schemaId);
		$this->listAnswers->forget();
		$this->lookups()->bump();
	}//end forgetStored()

	/**
	 * Refuse a delete that would leave objects without their schema.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return void
	 * @throws ValidationException If objects are still attached.
	 */
	private function refuseWhileObjectsAttached(int $schemaId): void {
		$count = $this->countAttachedObjects(schemaId: $schemaId);
		if ($count > 0) {
			throw new ValidationException(
				message: 'Cannot delete schema: ' . $count . ' objects are still attached.'
			);
		}
	}//end refuseWhileObjectsAttached()

	/**
	 * Count the objects still attached to a schema.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return int The number of live objects attached to the schema.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function countAttachedObjects(int $schemaId): int {
		return (new SchemaRegisterReads(db: $this->db))->attachedObjects(schemaId: $schemaId);
	}//end countAttachedObjects()

	/**
	 * Get the number of registers associated with each schema
	 *
	 * This method returns an associative array where the key is the schema ID
	 * and the value is the number of registers that reference that schema.
	 *
	 * @phpstan-return array<int,int>  Associative array of schema ID => register count
	 *
	 * @psalm-return array<int, int>
	 * @return int[]
	 */
	#[\Override]
	public function getRegisterCountPerSchema(): array {
		return (new SchemaRegisterReads(db: $this->db))->registerCountPerSchema();
	}//end getRegisterCountPerSchema()

	/**
	 * Get property source metadata for a schema
	 *
	 * Returns metadata about each property indicating whether it's native (defined in this schema)
	 * or inherited (from a parent schema via allOf). For inherited properties, shows the source schema.
	 *
	 * @param Schema $schema The schema to analyze
	 *
	 * @return array<string, array<string, string|null>> Property metadata keyed by property name
	 *
	 * @psalm-return array<string,
	 *     array{source: 'native'|'inherited', inheritedFrom: string|null}>
	 */
	#[\Override]
	public function getPropertySourceMetadata(Schema $schema): array {
		$nativeProperties = $this->storedProperties(schema: $schema);
		$metadata = [];
		foreach (array_keys($schema->getProperties()) as $propName) {
			$metadata[$propName] = ['source' => 'native', 'inheritedFrom' => null];
			if (isset($nativeProperties[$propName]) === false) {
				$metadata[$propName] = ['source' => 'inherited', 'inheritedFrom' => $this->inheritedFrom(schema: $schema, propertyName: (string)$propName)];
			}
		}

		return $metadata;
	}//end getPropertySourceMetadata()

	/**
	 * The parent schema a property of a composed schema comes from.
	 *
	 * @param Schema $schema       The schema.
	 * @param string $propertyName The property.
	 *
	 * @return string|null
	 */
	private function inheritedFrom(Schema $schema, string $propertyName): ?string {
		return $this->composition()->propertySource(propertyName: $propertyName, parentRefs: ($schema->getAllOf() ?? []));
	}//end inheritedFrom()

	/**
	 * The properties a schema stores itself, as the resolved schema has them merged.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<mixed> The stored properties, empty when they cannot be read.
	 */
	private function storedProperties(Schema $schema): array {
		try {
			$this->readTrace()->record(method: 'getPropertySourceMetadata');

			$qb = $this->db->getQueryBuilder();
			$qb->select('properties')
				->from('openregister_schemas')
				->where($qb->expr()->eq('id', $qb->createNamedParameter($schema->getId(), IQueryBuilder::PARAM_INT)));
			$result = $qb->executeQuery();
			$row = $result->fetch();
			$result->closeCursor();

			return (json_decode((($row['properties'] ?? null) ?? 'null'), true) ?? []);
		} catch (Exception $e) {
			return [];
		}
	}//end storedProperties()

	/**
	 * Composition over the schemas this mapper loads.
	 *
	 * @return SchemaComposition
	 */
	private function composition(): SchemaComposition {
		return new SchemaComposition(
			loadSchema: fn (string|int $identifier): Schema => $this->loadSchema(identifier: $identifier)
		);
	}//end composition()

	/**
	 * A composed schema reduced to what it adds to its parents.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return Schema
	 */
	private function extractSchemaDelta(Schema $schema): Schema {
		return $this->composition()->extractDelta(schema: $schema);
	}//end extractSchemaDelta()

	/**
	 * Find schemas that compose with a given schema.
	 *
	 * Returns the uuids of the schemas that reference the given schema in their
	 * allOf, oneOf or anyOf composition patterns.
	 *
	 * @param Schema|int|string $schema The schema, or its ID, UUID or slug to look it up by.
	 *
	 * @return array Array of schema UUIDs that compose with this schema
	 *
	 * @psalm-return list{0?: mixed,...}
	 *
	 * @spec exclude schema composition lookup, no OpenSpec capability of its own yet
	 */
	#[\Override]
	public function findExtendedBy(Schema|int|string $schema): array {
		if ($schema instanceof Schema === false) {
			try {
				$schema = $this->find(id: $schema);
			} catch (Exception $e) {
				return [];
			}
		}

		$identifiers = [(string)$schema->getId(), $schema->getUuid(), $schema->getSlug()];
		return (new ExtendedByReads(db: $this->db, tableName: $this->getTableName()))->referencing(identifiers: $identifiers);
	}//end findExtendedBy()

	/**
	 * Find schemas that have properties referencing the given schema.
	 *
	 * @param Schema|int|string $schema The target schema to find references to.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the target schema does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple target schemas are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function getRelated(Schema|int|string $schema): array {
		// Metadata reads: these bypass multitenancy, like the controller's own
		// outgoing half and every other schema catalog lookup.
		$target = $schema;
		if ($schema instanceof Schema === false) {
			$target = $this->find(id: $schema, _multitenancy: false);
		}

		$search = $this->referencesTo(target: $target);
		$related = [];
		foreach ($this->findAll(_multitenancy: false) as $candidate) {
			if ($candidate->getId() !== (int)$target->getId() && $search->foundIn(properties: $candidate->getProperties()) === true) {
				$related[] = $candidate;
			}
		}

		return $related;
	}//end getRelated()

	/**
	 * The search for references to a schema, by id, uuid or slug.
	 *
	 * @param Schema $target The schema.
	 *
	 * @return SchemaReferenceSearch
	 */
	private function referencesTo(Schema $target): SchemaReferenceSearch {
		return new SchemaReferenceSearch(
			target: ['id' => (string)$target->getId(), 'uuid' => (string)$target->getUuid(), 'slug' => (string)$target->getSlug()]
		);
	}//end referencesTo()

	/**
	 * Recursively check if properties contain a reference to the target schema.
	 *
	 * @param array  $properties The properties array to search through.
	 * @param Schema $target     The schema whose id, uuid or slug a reference names.
	 *
	 * @return bool True if a reference to the target schema is found
	 */
	#[\Override]
	public function hasReferenceToSchema(array $properties, Schema $target): bool {
		$search = new SchemaReferenceSearch(
			target: ['id' => (string)$target->getId(), 'uuid' => $target->getUuid() ?? '', 'slug' => $target->getSlug() ?? '']
		);

		return $search->foundIn(properties: $properties);
	}//end hasReferenceToSchema()

	/**
	 * Find all schema extension relationships in a single scan.
	 *
	 * @return array<int, string[]> Map of targetSchemaId => [extendingSchemaUuid, ...]
	 */
	#[\Override]
	public function findAllExtendedBy(): array {
		return (new ExtendedByReads(db: $this->db, tableName: $this->getTableName()))->reverseMap();
	}//end findAllExtendedBy()

	/**
	 * Load a schema by ID, UUID, or slug
	 *
	 * Helper method to load a schema from the database by any identifier type.
	 *
	 * @param string|int $identifier Schema ID, UUID, or slug
	 *
	 * @throws \Exception If schema not found
	 *
	 * @return Schema The loaded schema
	 *
	 * @spec openspec/specs/mariadb-ci-matrix/spec.md#requirement-a-text-identifier-is-never-bound-as-an-integer
	 */
	private function loadSchema(string|int $identifier): Schema {
		// Exact key, no lower-casing: the slug and uuid comparison below is case-sensitive.
		$refKey = get_debug_type($identifier) . ':' . (string)$identifier;
		if (isset($this->memo->refs[$refKey]) === true) {
			return clone $this->memo->refs[$refKey];
		}

		try {
			$this->readTrace()->record(method: 'loadSchema');

			$schema = $this->findEntity(query: $this->anyIdentifierQuery(identifier: $identifier));
			$this->memo->refs[$refKey] = clone $schema;

			return $schema;
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw new Exception("Schema '{$identifier}' not found");
		}//end try
	}//end loadSchema()

	/**
	 * The query for the schema an identifier names by id, uuid or slug, without the organisation filter.
	 *
	 * @param string|int $identifier The identifier.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function anyIdentifierQuery(string|int $identifier): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_schemas')
			->where($qb->expr()->orX(...$this->identifierMatches(qb: $qb, identifier: $identifier)));

		return $qb;
	}//end anyIdentifierQuery()

	/**
	 * The conditions that match a schema by uuid, slug or, for an integer, id.
	 *
	 * Compares `id` only for an integer: PostgreSQL refuses a uuid or slug bound
	 * as an integer for the whole query (live pass O4, 5 Oct).
	 *
	 * @param IQueryBuilder $qb         The query.
	 * @param string|int    $identifier Schema ID, UUID, or slug.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/specs/mariadb-ci-matrix/spec.md#requirement-a-text-identifier-is-never-bound-as-an-integer
	 */
	private function identifierMatches(IQueryBuilder $qb, string|int $identifier): array {
		$matches = [
			$qb->expr()->eq('uuid', $qb->createNamedParameter(value: (string) $identifier, type: IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq('slug', $qb->createNamedParameter(value: (string) $identifier, type: IQueryBuilder::PARAM_STR)),
		];
		if (is_int($identifier) === true || ctype_digit($identifier) === true) {
			$matches[] = $qb->expr()->eq('id', $qb->createNamedParameter(value: (int) $identifier, type: IQueryBuilder::PARAM_INT));
		}

		return $matches;
	}//end identifierMatches()

	/**
	 * Return the IDs of all schemas whose `searchable` flag is false.
	 *
	 * Used by the unified search provider to exclude opted-out schemas from
	 * Nextcloud unified search inside the query (rather than post-filtering a
	 * result page, which would leak counts and break pagination). The lookup
	 * is intentionally RBAC/tenant-agnostic: it only answers "which schemas
	 * declared themselves non-searchable", the access filtering happens in the
	 * object search itself.
	 *
	 * @return int[] List of schema IDs with `searchable = false`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	#[\Override]
	public function findNonSearchableIds(): array {
		$this->readTrace()->record(method: 'findNonSearchableIds');

		return $this->idsWithFlag(column: 'searchable', value: false);
	}//end findNonSearchableIds()

	/**
	 * Return the IDs of all schemas whose `searchable` flag is true (default).
	 *
	 * The unified search provider passes this allow-list as the `@self.schema`
	 * IN-filter so that only searchable schemas contribute results, applied
	 * inside the query.
	 *
	 * @return int[] List of schema IDs with `searchable = true`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	#[\Override]
	public function findSearchableIds(): array {
		$this->readTrace()->record(method: 'findSearchableIds');

		return $this->idsWithFlag(column: 'searchable', value: true);
	}//end findSearchableIds()

	/**
	 * Return the IDs of all schemas whose `smartPickerEnabled` flag is true.
	 *
	 * Consulted by a schema-scoped `AbstractSchemaReferenceProvider`/
	 * `AbstractSchemaSearchProvider` instance to gate its own functionality
	 * per-instance (a schema-scoped provider only ever concerns one schema),
	 * mirroring `findSearchableIds()`'s pattern for the unified search
	 * provider's opt-out. Unlike `searchable`, no consumer currently needs
	 * the inverse "disabled ids" list.
	 *
	 * @return int[] List of schema IDs with `smartPickerEnabled = true`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function findSmartPickerEnabledIds(): array {
		$this->readTrace()->record(method: 'findSmartPickerEnabledIds');

		return $this->idsWithFlag(column: 'smart_picker_enabled', value: true);
	}//end findSmartPickerEnabledIds()

	/**
	 * The ids of the schemas whose boolean column holds the given value.
	 *
	 * @param string $column The column.
	 * @param bool   $value  The value.
	 *
	 * @return array<int, int>
	 */
	private function idsWithFlag(string $column, bool $value): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_schemas')
			->where($qb->expr()->eq($column, $qb->createNamedParameter(value: $value, type: IQueryBuilder::PARAM_BOOL)));

		$ids = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			if (isset($row['id']) === true) {
				$ids[] = (int)$row['id'];
			}
		}

		$result->closeCursor();

		return $ids;
	}//end idsWithFlag()
}//end class

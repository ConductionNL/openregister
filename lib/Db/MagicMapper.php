<?php

/**
 * MagicMapper - Dynamic Schema-Based Table Management
 *
 * This mapper provides dynamic table creation and management based on JSON schema objects.
 * It creates dedicated tables for each schema, providing better performance and organization
 * compared to storing all objects in a single generic table.
 *
 * Key Features:
 * - Dynamic table creation based on JSON schema properties
 * - Automatic table updates when schemas change
 * - Schema-specific search and retrieval operations
 * - Integration with existing ObjectEntity metadata system
 * - Support for all major database systems (MySQL, MariaDB, PostgreSQL)
 *
 * Table Structure:
 * - Table naming: oc_openregister_table_[schema_slug]
 * - Metadata columns from ObjectEntity prefixed with underscore (_)
 * - Schema property columns mapped from JSON schema to SQL types
 * - Automatic indexing for performance optimization
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12.
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Exception\ConditionGroupException;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Kernel\Contracts\Core\UntranslatableCalculationException;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDriftRetry;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper\EmptyTables;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings;
use OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue;
use OCA\OpenRegister\Db\MagicMapper\DeletedMarkerTally;
use OCA\OpenRegister\Db\MagicMapper\DeletedScanTable;
use OCA\OpenRegister\Db\MagicMapper\RegistryLens;
use OCA\OpenRegister\Db\MagicMapper\DeferredChangeEvents;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral;
use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\LinkedObjectRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\MagicMapper\UnionCounts;
use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Db\MagicMapper\PurposeBoundTables;
use DateTime;
use DateTimeInterface;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Exception;
use OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait;
use OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties;
use OCA\OpenRegister\Db\MagicMapper\MagicFlaggedEncryption;
use OCA\OpenRegister\Db\MagicMapper\MagicSharePrincipals;
use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicRowMetadata;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnSql;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCreator;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexCatalogue;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\SchemaConfigurationEntry;
use InvalidArgumentException;
use RuntimeException;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableHit;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableScan;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\MagicMapper\MissingColumnHealing;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLookup;
use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicNotSuppliedColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\QueryTooComplex;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\PlanScanResolver;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccessResolver;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSource;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\MagicMapper\ScanUnpivot;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeMembership;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules;
use OCA\OpenRegister\Db\MagicMapper\MagicSequentialOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCache;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\MagicMapper\MagicTombstoneReuse;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionArm;
use OCA\OpenRegister\Db\MagicMapper\UnionPageLayout;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionBatch;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicPaginatedSearch;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\MagicMapper\LinkedEntityRef;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
use OCA\OpenRegister\Db\MagicMapper\FolderRecord;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\MagicRelationSql;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Db\MagicMapper\MagicLockClaim;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugBackfill;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugTable;
use OCA\OpenRegister\Db\MagicMapper\MagicRelationsTable;
use OCA\OpenRegister\Db\MagicMapper\SlugBackfillCursor;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionPage;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionScore;
use OCA\OpenRegister\Db\MagicMapper\MultiSchemaSearch;
use OCA\OpenRegister\Db\MagicMapper\RecentLensOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnAdder;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicTableAlterer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableColumnReader;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Exception\DraftAlreadyLeftException;
use OCA\OpenRegister\Exception\PropertyAlreadySetException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Db\MagicMapper\MagicWriteState;
use OCA\OpenRegister\Db\MagicMapper\MagicHandlerSlots;
use OCA\OpenRegister\Db\MagicMapper\MagicRequestMemo;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Service\Object\FacetCacheVersionInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Db\MagicMapper\OrderParameter;
use OCA\OpenRegister\Db\MagicMapper\QueryLimit;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DbException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IMemcache;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugTargetInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Service\SystemOperationContext;

/**
 * Dynamic Schema-Based Table Management Service
 *
 * ARCHITECTURAL OVERVIEW:
 * This service implements dynamic table creation and management based on JSON schema definitions.
 * Instead of storing all objects in a single generic table, it creates dedicated tables for each
 * schema, providing better performance, cleaner data organization, and schema-specific optimizations.
 *
 * KEY RESPONSIBILITIES:
 * - Dynamic table creation from JSON schema definitions
 * - Automatic table schema updates when JSON schemas change
 * - Schema-to-SQL type mapping with validation
 * - High-performance search within schema-specific tables
 * - Integration with existing ObjectEntity metadata system
 * - Support for complex relationships and references
 *
 * TABLE DESIGN:
 * - Naming Convention: oc_openregister_table_{schema_slug}
 * - Metadata Columns: All ObjectEntity properties prefixed with underscore (_)
 * - Schema Columns: JSON schema properties mapped to appropriate SQL types
 * - Indexes: Automatic creation for performance optimization
 *
 * PERFORMANCE BENEFITS:
 * - Reduced table size (schema-specific vs. generic)
 * - Better indexing strategies (schema-aware indexes)
 * - Faster queries (no schema filtering needed)
 * - Optimized storage (appropriate column types vs. JSON)
 * - Better database statistics and query planning
 *
 * DATABASE COMPATIBILITY:
 * - MySQL/MariaDB: Full support with optimized column types
 * - PostgreSQL: Full support with JSONB for complex objects
 * - SQLite: Basic support for development environments
 *
 * @psalm-type SchemaPropertyConfig = array{
 *     type: string,
 *     format?: string,
 *     items?: array,
 *     properties?: array,
 *     required?: array<string>,
 *     maxLength?: int,
 *     minLength?: int,
 *     maximum?: int,
 *     minimum?: int
 * }
 *
 * @psalm-type TableColumnConfig = array{
 *     name: string,
 *     type: string,
 *     length?: int,
 *     nullable: bool,
 *     default?: mixed,
 *     index?: bool,
 *     unique?: bool,
 *     precision?: int,
 *     scale?: int,
 *     autoincrement?: bool,
 *     primary?: bool
 * }
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class MagicMapper extends AbstractObjectMapper implements
	MagicMapperInterface,
	ObjectReaderInterface,
	ObjectRowStoreInterface,
	LinkedObjectRowsInterface
{
	use MagicColumnNameTrait;

	/**
	 * Hard ceiling on a NUMERIC page size, per the objects-crud requirement
	 * "List page size is bounded by a hard maximum".
	 *
	 * A client asking for `_limit=1000000` is not making a considered request,
	 * so it is reduced to this. A client asking for `_limit=false` IS making
	 * one, and that path skips the clause entirely — see the LIMIT/OFFSET block
	 * in the UNION query and {@see \OCA\OpenRegister\Db\MagicMapper\QueryLimit}.
	 *
	 * Previously spelled as the literal `1000` inside `min()`, which made it
	 * invisible to anything that wanted to state or test the bound.
	 *
	 * @var int
	 */
	private const MAX_PAGE_SIZE = 1000;

	/**
	 * Metadata column prefix to avoid conflicts with schema properties
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * What the last write did, the row it replaced, the held-back insert announcements and the
	 * writes that may only land on a live row. Read it through writeState(): a mapper built
	 * without its constructor still gets one.
	 *
	 * @var MagicWriteState|null
	 */
	private ?MagicWriteState $writeState = null;

	/**
	 * The handlers this mapper builds on first use. Read it through slots(): a mapper built
	 * without its constructor still gets one.
	 *
	 * @var MagicHandlerSlots|null
	 */
	private ?MagicHandlerSlots $handlerSlots = null;

	/**
	 * Which magic tables exist, the live table list, the column-to-property map per schema and
	 * the last UNION search's row total, for the rest of the request. Read it through
	 * requestMemo(): a mapper built without its constructor still gets one.
	 *
	 * @var MagicRequestMemo|null
	 */
	private ?MagicRequestMemo $requestMemo = null;

	/**
	 * Number of magic tables probed per UNION ALL query in the locate phase.
	 *
	 * `findAcrossAllMagicTables` used to issue one `SELECT *` per magic table,
	 * which on a live instance with ~1,000 live tables meant ~1,000 queries for
	 * a SINGLE bare-identifier lookup. The locate phase now probes tables in
	 * chunks of this size with one narrow UNION ALL query per chunk.
	 *
	 * Why 100:
	 * - Bounds the SQL text (~100 branches, ~20KB) and the bind-parameter count
	 *   (4 per branch = 400), far below the PostgreSQL 65535-parameter limit and
	 *   any practical MySQL packet limit.
	 * - Bounds the blast radius of a structurally broken table: a chunk whose
	 *   UNION fails degrades to a per-table probe for THAT chunk only (100
	 *   queries worst case) instead of poisoning the whole scan.
	 * - Larger chunks buy little: 1,000 tables need 10 queries at 100/chunk vs
	 *   2 at 500/chunk, while quadrupling the fallback cost and the SQL size.
	 */
	private const MAGIC_TABLE_SCAN_CHUNK_SIZE = 100;

	/**
	 * Cache key prefix of the table a uuid was last found in.
	 */
	private const LOCATION_KEY_PREFIX = 'loc:';

	/**
	 * Seconds a uuid's table is remembered.
	 */
	private const LOCATION_TTL = 3600;

	/**
	 * The uuid location cache: false until first asked, then the cache or null.
	 *
	 * @var \OCP\ICache|null|false
	 */
	private \OCP\ICache|null|false $locationCache = false;

	/**
	 * The object index, resolved on first use; false until then, null when it cannot be had.
	 *
	 * @var ObjectIndexMapper|null|false
	 */
	private ObjectIndexMapper|null|false $objectIndex = false;

	/**
	 * Rows the identifier lookup reads at most (key matches first, then id order).
	 */
	private const IDENTIFIER_MATCH_LIMIT = 50;





	/**
	 * Cache timeout for table existence checks (5 minutes)
	 *
	 * @internal Used by MagicTableHandler
	 */
	public const TABLE_CACHE_TIMEOUT = 300;

	/**
	 * Maximum table name length (MySQL limit)
	 *
	 * @internal Used by MagicTableHandler
	 */
	public const MAX_TABLE_NAME_LENGTH = 64;

	/**
	 * Property-column budget for a cross-schema UNION projection.
	 *
	 * Postgres caps a SELECT target list at 1664 entries. Each UNION arm also
	 * projects ~30 metadata columns plus a couple of synthetic columns, so the
	 * property superset must stay well under 1664. When it exceeds this budget
	 * the cross-schema search falls back to a metadata-only projection so the
	 * query never trips SQLSTATE 54011 ("target lists can have at most 1664
	 * entries"), regardless of how many schemas are searched.
	 */
	private const UNION_PROPERTY_COLUMN_BUDGET = 1500;

	/**
	 * Maximum number of UNION arms in a single cross-schema statement.
	 *
	 * The column budget above bounds the WIDTH of one arm; this bounds their
	 * COUNT. A cross-schema search over every searchable schema on a large
	 * instance (measured: 1,272 schemas) is one statement with 1,272 arms,
	 * each carrying its own WHERE, its own score expression and its own bound
	 * parameters. That fails long before the database refuses it: MariaDB's
	 * default `max_allowed_packet` is 1 MiB and an arm is a few kilobytes of
	 * SQL, the planner cost grows with the arm count, and every arm's
	 * parameters land in the same statement.
	 *
	 * 50 matches the schema chunk the unified-search provider already applies
	 * (`ObjectsProvider::SCHEMA_CHUNK_SIZE`), so the two bounds agree instead
	 * of interacting. Pairs beyond one batch are searched in further batches
	 * and merged in PHP; see searchAcrossMultipleTablesWithUnion().
	 */
	private const UNION_ARM_BATCH_SIZE = 50;

	/**
	 * Tables per batched catalogue read (bounds the IN list).
	 */
	private const CATALOGUE_PRIME_CHUNK = 500;

	/**
	 * The query keys of a plain text search, the only search whose union may leave out tables without rows.
	 *
	 * Any other key (a property filter, `_where`, a lens) can make an arm
	 * builder refuse the query for one schema; that refusal must not depend on
	 * whether the schema's table happens to hold rows. The keys that only order
	 * or shape the answer are safe: `_order` is refused for an encrypted
	 * property over every schema before the union is built
	 * (searchAcrossMultipleTables()) and orders the union, not an arm; `_fields`,
	 * `_unset` and `_extend` shape the rendering; `_content_search` widens the
	 * page afterwards, outside the union. None of them is in an arm's WHERE.
	 *
	 * @spec openspec/changes/archive/2026-12-10-an-ordered-search-leaves-out-empty-tables/tasks.md#task-1.1
	 *
	 * @var array<int, string>
	 */
	private const ROW_PROBE_SAFE_KEYS = [
		'@self',
		'_search',
		'_limit',
		'_offset',
		'_page',
		'_rbac',
		'_multitenancy',
		'_multitenancy_explicit',
		'_snippet',
		'_order',
		'_fields',
		'_unset',
		'_extend',
		'_content_search',
	];

	/**
	 * The column a single-statement UNION search carries its row total in.
	 */
	private const UNION_TOTAL_COLUMN = '_union_row_total';



	/**
	 * Cache for table structure versions to detect schema changes
	 * Key format: 'registerId_schemaId' => 'version_hash'
	 *
	 * @var array<string, string>
	 */
	private static array $tableStructureCache = [];

	/**
	 * Cache for calculated schema versions (avoids recalculating MD5 hash)
	 * Key format: 'registerId_schemaId' => 'calculated_version_hash'
	 *
	 * @var array<string, string>
	 */
	private static array $calcVersionCache = [];



	/**
	 * Cache for column existence checks to avoid repeated information_schema queries.
	 * Key format: 'tableName' => ['column1' => true, 'column2' => true, ...]
	 *
	 * @var array<string, array<string, bool>>
	 */
	private static array $columnExistsCache = [];

	/**
	 * Lower-cased data_type per column, filled by the same information_schema
	 * query as $columnExistsCache (so it costs no extra query).
	 * Key format: 'tableName' => ['column1' => 'timestamp without time zone', ...]
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $columnTypeCache = [];

	/**
	 * Registers and schemas loaded by a cross-table scan, per scan kind and id, for the process.
	 *
	 * @var array{registers: array<string, array<int, Register>>, schemas: array<string, array<int, Schema>>}
	 */
	private static array $crossTableCache = ['registers' => [], 'schemas' => []];

	/**
	 * Handler instances for specialized functionality
	 */













	/**
	 * Database connection for table operations.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * Mapper for schema operations.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Mapper for register operations.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Container for lazy loading services.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * User session for authentication context.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for RBAC operations.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * User manager for user operations.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Nextcloud config for settings.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * App configuration for feature flags.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * The text search configuration `_search` stems with; null on a mapper
	 * assembled without its constructor, which then builds no stemmed-match index.
	 *
	 * @var TextSearchConfiguration|null
	 */
	private ?TextSearchConfiguration $textSearch = null;

	/**
	 * Event dispatcher for audit trail events.
	 *
	 * @var IEventDispatcher
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * Logger for debugging and monitoring.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor for MagicMapper service.
	 *
	 * Initializes the service with required dependencies for database operations,
	 * schema and register management, configuration handling, logging, and specialized handlers.
	 *
	 * @param IDBConnection       $db       Database connection for table operations
	 * @param MagicMapperLookups  $lookups  Schema and register mappers and the container for lazy loading
	 * @param MagicMapperIdentity $identity User session, group manager and user manager for RBAC
	 * @param MagicMapperRuntime  $runtime  System and app config, event dispatcher and logger
	 */
	public function __construct(
		IDBConnection $db,
		MagicMapperLookups $lookups,
		MagicMapperIdentity $identity,
		MagicMapperRuntime $runtime,
	) {
		$this->db              = $db;
		$this->schemaMapper    = $lookups->schemaMapper;
		$this->registerMapper  = $lookups->registerMapper;
		$this->container       = $lookups->container;
		$this->userSession     = $identity->userSession;
		$this->groupManager    = $identity->groupManager;
		$this->userManager     = $identity->userManager;
		$this->config          = $runtime->config;
		$this->appConfig       = $runtime->appConfig;
		$this->textSearch      = new TextSearchConfiguration(db: $db, appConfig: $runtime->appConfig);
		$this->eventDispatcher = $runtime->eventDispatcher;
		$this->logger          = $runtime->logger;

		// Initialize specialized handlers for modular functionality.
		//
		// The circular-construction guard that lived here previously (#1564)
		// was a holdover from a March 2026 refactor; the cycles it guarded
		// (CacheHandler→RegisterMapper→MagicMapper, SettingsService→MagicMapper)
		// were since broken via lazy container resolution + the
		// `objectMapper`-removed-from-SettingsService fix.
		// Verification trail for future readers (PR #1431 review minor):
		// - CacheHandler→RegisterMapper cycle: `CacheHandler` no longer
		// eagerly constructs a `RegisterMapper`; it resolves via its
		// injected `ContainerInterface $container` at first use.
		// - SettingsService→MagicMapper cycle: `SettingsService` no
		// longer carries the `$objectMapper` field that previously
		// transitively pulled in `MagicMapper` at construction.
		// Both paths can be re-verified by inspection:
		// git grep -nE 'new RegisterMapper|RegisterMapper \$' lib/Service/Object/CacheHandler.php
		// git grep -nE '\$objectMapper|MagicMapper \$' lib/Service/SettingsService.php
		// If a future change re-introduces either pattern, restoring a
		// static `$constructCount` is the documented escape hatch — see
		// issue #1564 for the original trigger conditions.
		$this->initializeHandlers();
	}//end __construct()

	/**
	 * Get the configured database table prefix.
	 *
	 * Reads `dbtableprefix` from the Nextcloud system config once per call,
	 * defaulting to `oc_`. An empty value stays empty: the connection applies
	 * the same value to every query builder table, so raw SQL must too.
	 *
	 * @return string The configured table prefix (e.g. `oc_`).
	 */
	private function getTablePrefix(): string {
		return (string)$this->config->getSystemValue('dbtableprefix', 'oc_');
	}//end getTablePrefix()

	/**
	 * Build the full, prefixed table name for a bare magic table name.
	 *
	 * Uses the configured `dbtableprefix` rather than a hardcoded `oc_` so
	 * raw-SQL paths work on installs with a custom prefix (BUG-DB-3).
	 *
	 * @param string $tableName The bare table name (without prefix).
	 *
	 * @return string The full table name including the configured prefix.
	 */
	private function getFullTableName(string $tableName): string {
		return $this->getTablePrefix() . $tableName;
	}//end getFullTableName()

	/**
	 * Initialize specialized handler instances
	 *
	 * Creates instances of all MagicMapper handlers for modular functionality.
	 * Handlers are initialized lazily to improve performance and reduce memory usage.
	 *
	 * @return void
	 */
	private function initializeHandlers(): void {
		$this->initializeAccessHandlers();
		$this->initializeSearchHandler();
		$this->initializeAnalysisHandlers();
	}//end initializeHandlers()

	/**
	 * Build the metadata column healer, the RBAC handler and the organisation handler.
	 *
	 * @return void
	 */
	private function initializeAccessHandlers(): void {
		// Built first: the RBAC handler asks it which metadata columns a
		// degraded table still lacks, so the read predicate does not name a
		// `_status` column the table could not be given.
		$this->slots()->metadataColumnHealer = new MagicMetadataColumnHealer(
			sql: $this->tableSql(),
			magicMapper: $this,
			cache: $this->createMetadataColumnCache(),
			catalogue: $this->catalogue()
		);

		$this->slots()->rbacHandler         = $this->createRbacHandler();
		$this->slots()->organizationHandler = $this->buildOrganizationHandler();
	}//end initializeAccessHandlers()

	/**
	 * The identity lookup shared by the RBAC and organisation handlers.
	 *
	 * @return MagicMapperIdentity
	 */
	private function accessIdentity(): MagicMapperIdentity {
		return new MagicMapperIdentity(
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			userManager: $this->userManager
		);
	}//end accessIdentity()

	/**
	 * Build the organisation handler.
	 *
	 * @return MagicOrganizationHandler
	 */
	private function buildOrganizationHandler(): MagicOrganizationHandler {
		return new MagicOrganizationHandler(
			identity: $this->accessIdentity(),
			appConfig: $this->appConfig,
			container: $this->container,
			logger: $this->logger
		);
	}//end buildOrganizationHandler()

	/**
	 * The RBAC handler, reading metadata columns from the healer and a table's
	 * columns from the column cache, so a match rule on a column a diverged
	 * table lacks compiles to nothing (openregister#11364).
	 *
	 * @return MagicRbacHandler The handler.
	 */
	private function createRbacHandler(): MagicRbacHandler {
		return new MagicRbacHandler(
			identity: $this->accessIdentity(),
			settings: $this->rbacSettings(),
			support: $this->rbacSupport(),
			resolvers: new RbacResolvers(tokenGrantSource: $this->tokenGrantSource())
		);
	}//end createRbacHandler()

	/**
	 * The collaborators the RBAC handler evaluates rules with.
	 *
	 * @return MagicRbacSupport The collaborators.
	 */
	private function rbacSupport(): MagicRbacSupport {
		return new MagicRbacSupport(
			conditionMatcher: $this->container->get(\OCA\OpenRegister\Service\ConditionMatcher::class),
			container: $this->container,
			logger: $this->logger
		);
	}//end rbacSupport()

	/**
	 * The settings the RBAC handler reads, with the column readers it judges match rules by.
	 *
	 * @return MagicRbacSettings The settings.
	 */
	private function rbacSettings(): MagicRbacSettings {
		return new MagicRbacSettings(
			appConfig: $this->appConfig,
			metadataColumns: $this->slots()->metadataColumnHealer,
			tableColumns: fn (string $tableName): array => $this->tableColumnSet(tableName: $tableName)
		);
	}//end rbacSettings()

	/**
	 * The request's token grant source, for the RBAC handler's token ceiling.
	 *
	 * The one shared instance the authorization layer binds the grant on; a
	 * container that cannot supply it leaves the handler without a token.
	 *
	 * @return TokenGrantSource|null The source.
	 *
	 * @spec openspec/changes/archive/2026-12-05-scoped-api-tokens/tasks.md#2-1c
	 */
	private function tokenGrantSource(): ?TokenGrantSource {
		try {
			$source = $this->container->get(TokenGrantSource::class);
		} catch (\Throwable) {
			return null;
		}

		if ($source instanceof TokenGrantSource) {
			return $source;
		}

		return null;
	}//end tokenGrantSource()

	/**
	 * Build the table handler and the search handler with its related-row applier.
	 *
	 * The table handler is built BEFORE the search handler because the
	 * related-row applier needs it, and the search handler needs the applier.
	 * The applier is assembled by hand rather than resolved from the container,
	 * for the same reason the cache handler above is not: the container would
	 * walk MagicMapper → applier → MagicTableHandler → MagicMapper and recurse.
	 * The applier also answers the property read question for the search
	 * handler's nested-path filters: a filter that reaches through a reference
	 * and one on a path inside an object property are the same oracle on a
	 * field the caller may not read.
	 *
	 * The search handler gets the request's language state, so a translatable
	 * property sorts by the value the response shows
	 * (order-filters-and-notification-links), the request's reveal state:
	 * filtering or sorting on an explicit-reveal property is refused unless the
	 * code is trusted (property-explicit-reveal), and the text search
	 * configuration `_search` also stems with on PostgreSQL
	 * (search-dutch-language-quality).
	 *
	 * @return OrganisationBoundaryRules The organisation boundary rules the handler created.
	 */
	private function initializeSearchHandler(): OrganisationBoundaryRules {
		$this->initializeTableHandler();
		$this->slots()->searchHandler        = new MagicSearchHandler(
			core: $this->searchCore(),
			access: $this->searchAccess(),
			columns: $this->searchColumns(),
			settings: $this->searchSettings()
		);
		$this->slots()->organisationBoundary = $this->slots()->searchHandler->getOrganisationBoundary();

		return $this->slots()->organisationBoundary;
	}//end initializeSearchHandler()

	/**
	 * The organisation boundary decisions the search handler's reads take.
	 *
	 * The mapper holds the same rules object it gave the search handler, so
	 * it answers boundary questions without depending on the handler.
	 *
	 * @return OrganisationBoundaryRules The rules.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function organisationBoundary(): OrganisationBoundaryRules {
		return ($this->slots()->organisationBoundary ?? $this->initializeSearchHandler());
	}//end organisationBoundary()

	/**
	 * The connection, logger and value converters the search handler runs on.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore The bundle.
	 */
	private function searchCore(): \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore {
		return new MagicSearchCore(
			db: $this->db,
			logger: $this->logger,
			schemaTypeConverter: $this->container->get(SchemaTypeConverterInterface::class),
			dateTimeNormalizer: $this->container->get(DateTimeNormalizerInterface::class)
		);
	}//end searchCore()

	/**
	 * What limits the search handler to the rows the caller may see.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess The bundle.
	 */
	private function searchAccess(): \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess {
		return new MagicSearchAccess(
			rbacHandler: $this->slots()->rbacHandler,
			organizationHandler: $this->slots()->organizationHandler,
			relatedRows: $this->createRelatedRowApplier(),
			explicitReveal: $this->container->get(\OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface::class)
		);
	}//end searchAccess()

	/**
	 * The request languages, metadata columns and property search profile of the search handler.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns The bundle.
	 */
	private function searchColumns(): \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns {
		return new MagicSearchColumns(
			languageService: $this->container->get(RequestLanguagesInterface::class),
			metadataColumns: $this->slots()->metadataColumnHealer,
			searchProfile: $this->container->get(PropertySearchProfileInterface::class)
		);
	}//end searchColumns()

	/**
	 * The accent folding setting, stemmed text search and probe cache of the search handler.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings The bundle.
	 */
	private function searchSettings(): \OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings {
		return new MagicSearchSettings(
			appConfig: $this->appConfig,
			textSearch: $this->textSearch,
			probeCache: $this->createProbeCache()
		);
	}//end searchSettings()

	/**
	 * The local cache the search's catalogue probes (accent folding, pg_trgm) keep a present answer in.
	 *
	 * Resolved from the container rather than injected, like the metadata
	 * column cache, so the constructor signature every caller and test uses
	 * stays the same.
	 *
	 * @return \OCP\ICache|null The cache, or null when none can be made.
	 */
	private function createProbeCache(): ?\OCP\ICache {
		try {
			$factory = $this->container->get(ICacheFactory::class);
			if ($factory instanceof ICacheFactory === false) {
				return null;
			}

			// Without a configured local cache Nextcloud hands back a null cache,
			// which keeps nothing: every request then asks, as before.
			return $factory->createLocal('openregister_search_probes');
		} catch (\Throwable $e) {
			return null;
		}
	}//end createProbeCache()

	/**
	 * Build the table handler.
	 *
	 * It depends on nothing built later, so it can come before the search
	 * handler; the facet handler still comes after the search handler it
	 * consumes. The metadata-column healer is built before it, because the
	 * table handler asks it on every first use of a table.
	 *
	 * @return void
	 */
	private function initializeTableHandler(): void {
		$this->slots()->tableHandler = new MagicTableHandler(
			sql: $this->tableSql(),
			appConfig: $this->appConfig,
			magicMapper: $this,
			metadataColumns: $this->slots()->metadataColumnHealer,
			catalogue: $this->catalogue(),
			buildLocks: fn (): ?IMemcache => $this->buildLocks()
		);
	}//end initializeTableHandler()

	/**
	 * The shared memory cache the table build lock lives in, or null when none is configured.
	 *
	 * Asked only when a table is built or synced. The lock must not depend on
	 * the database connection: under a transaction-mode pooler a session lock
	 * is taken on one server connection and released on another.
	 *
	 * @return IMemcache|null The cache, or null to lock in the database.
	 */
	private function buildLocks(): ?IMemcache {
		try {
			return $this->distributedBuildLock();
		} catch (\Throwable $e) {
			return null;
		}
	}//end buildLocks()

	/**
	 * The distributed build-lock cache, or null when none is available.
	 *
	 * @return IMemcache|null The cache, or null.
	 */
	private function distributedBuildLock(): ?IMemcache {
		$factory = $this->container->get(ICacheFactory::class);
		if ($factory instanceof ICacheFactory === false || $factory->isAvailable() === false) {
			return null;
		}

		$cache = $factory->createDistributed('openregister_build_lock');
		if ($cache instanceof IMemcache === false) {
			return null;
		}

		return $cache;
	}//end distributedBuildLock()

	/**
	 * Assemble the related-row applier from the RBAC and table handlers.
	 *
	 * @return RelatedRowQueryApplier
	 */
	private function createRelatedRowApplier(): RelatedRowQueryApplier {
		return new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(
				schemaMapper: $this->schemaMapper,
				tableHandler: $this->slots()->tableHandler,
				registerMapper: $this->registerMapper
			),
			db: $this->db,
			logger: $this->logger,
			access: $this->createRelatedRowAccess()
		);
	}//end createRelatedRowApplier()

	/**
	 * Assemble the access check for related rows from the RBAC handler and the property read guard.
	 *
	 * @return RelatedRowAccess
	 */
	private function createRelatedRowAccess(): RelatedRowAccess {
		return new RelatedRowAccess(
			rbac: $this->slots()->rbacHandler,
			logger: $this->logger,
			guard: new PropertyReadGuard(container: $this->container, logger: $this->logger)
		);
	}//end createRelatedRowAccess()

	/**
	 * Build the bulk, facet and statistics handlers.
	 *
	 * @return void
	 */
	private function initializeAnalysisHandlers(): void {
		$this->slots()->bulkHandler = new MagicBulkHandler(
			sql: $this->tableSql(),
			dateTimeNormalizer: $this->container->get(DateTimeNormalizerInterface::class),
			objectIndex: $this->objectIndex()
		);

		$this->initializeFacetHandler();
		$this->initializeStatisticsHandler();
	}//end initializeAnalysisHandlers()

	/**
	 * Build the facet handler on the search handler it consumes.
	 *
	 * CacheHandler and ICacheFactory are resolved lazily via container to
	 * avoid circular DI: MagicMapper → CacheHandler → RegisterMapper → MagicMapper.
	 * The handler checks columns through this mapper's column set, which is
	 * shared across requests and reads SQLite's own catalogue on SQLite.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	private function initializeFacetHandler(): void {
		$this->slots()->facetHandler = new MagicFacetHandler(
			db: $this->db,
			logger: $this->logger,
			searchHandler: $this->slots()->searchHandler,
			container: $this->container,
			tableColumns: fn (string $tableName): array => $this->tableColumnSet(tableName: $tableName)
		);
	}//end initializeFacetHandler()

	/**
	 * Build the statistics handler and give it the count callback.
	 *
	 * @return void
	 */
	private function initializeStatisticsHandler(): void {
		$this->slots()->statisticsHandler = new MagicStatisticsHandler(
			sql: $this->tableSql(),
			catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this),
			dateTimeNormalizer: $this->container->get(DateTimeNormalizerInterface::class),
			schemaTypeConverter: $this->container->get(SchemaTypeConverterInterface::class)
		);

		$this->wireStatisticsCountCallback();
	}//end initializeStatisticsHandler()

	/**
	 * Give the statistics handler its count callback.
	 *
	 * Setter injection, to avoid a circular dependency on this mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function wireStatisticsCountCallback(): void {
		$this->slots()->statisticsHandler->setCountCallback(
			function (array $query, Register $register, Schema $schema): int {
				$this->markListedTablesExist();

				return $this->countObjectsInRegisterSchemaTable(
					query: $query,
					register: $register,
					schema: $schema
				);
			}
		);
		$this->slots()->statisticsHandler->setBatchCountCallback(
			fn (array $tables): array => $this->countManyIn(tables: $tables)
		);
	}//end wireStatisticsCountCallback()

	/**
	 * The statistics walk counts tables it just listed from information_schema:
	 * they exist, so mark them and do not probe each again. Copied once per
	 * change of the list (it was copied again for every counted table).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-2
	 */
	private function markListedTablesExist(): void {
		$listed = ($this->slots()->statisticsHandler?->listedMagicTables() ?? []);
		if (count($listed) === $this->requestMemo()->listedTablesMarked) {
			return;
		}

		foreach ($listed as $tableName) {
			$this->requestMemo()->tableExists[$tableName] = true;
		}

		$this->requestMemo()->listedTablesMarked = count($listed);
	}//end markListedTablesExist()

	/**
	 * Count the objects of many register+schema tables, unfiltered, as
	 * countIn() counts each (RBAC and multi-tenancy apply), with the count
	 * statements sent together (UnionCounts) instead of one round trip each.
	 *
	 * A table without a table and without magic mapping counts 0, as in countIn().
	 * A key missing from the answer could not be batched (its table could not
	 * be resolved, its query not built, or its chunk not run): the caller
	 * counts it on its own, with countIn()'s failure handling.
	 *
	 * @param array<string, RegisterSchema> $tables The tables, keyed by the caller.
	 *
	 * @return array<string, int> The counts made, by key.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-2
	 */
	public function countManyIn(array $tables): array {
		$this->markListedTablesExist();

		$plan = array_map(fn (RegisterSchema $table): int|IQueryBuilder|null => $this->batchableCountQuery(table: $table), $tables);

		$counts = array_filter($plan, 'is_int');
		$queries = array_filter($plan, fn (mixed $step): bool => $step instanceof IQueryBuilder);

		return $counts + (new UnionCounts(db: $this->db))->counts(queries: $queries);
	}//end countManyIn()

	/**
	 * The count of one table when it needs no query, or its count query.
	 *
	 * @param RegisterSchema $table The table to count.
	 *
	 * @return int|IQueryBuilder|null 0 for a table that does not exist, the query otherwise,
	 *                                null when the table is left to the caller's own count.
	 */
	private function batchableCountQuery(RegisterSchema $table): int|IQueryBuilder|null {
		try {
			$target = $this->resolveCountTable(register: $table->register, schema: $table->schema);
			if ($target === null) {
				return 0;
			}

			return $this->slots()->searchHandler->countQueryBuilder(
				query: ['_count' => true],
				tableSearch: new TableSearch(table: $table, tableName: $target->tableName)
			);
		} catch (Exception $e) {
			// Left to the caller's own count of this table.
			return null;
		}
	}//end batchableCountQuery()

	/**
	 * What the magic-table handlers need to run hand-built SQL.
	 *
	 * @return MagicTableSql The connection, the system config and the logger.
	 */
	private function tableSql(): MagicTableSql {
		return new MagicTableSql(db: $this->db, config: $this->config, logger: $this->logger);
	}//end tableSql()

	/**
	 * The distributed cache the metadata-column healer shares across requests.
	 *
	 * Resolved from the container rather than injected, like the facet cache,
	 * so the constructor signature every caller and test uses stays the same.
	 *
	 * @return \OCP\ICache|null The cache, or null when none can be made.
	 */
	private function createMetadataColumnCache(): ?\OCP\ICache {
		try {
			$factory = $this->container->get(ICacheFactory::class);
			if ($factory instanceof ICacheFactory === false) {
				return null;
			}

			return $factory->createDistributed('openregister_magic_metadata');
		} catch (\Throwable $e) {
			return null;
		}
	}//end createMetadataColumnCache()

	/**
	 * The catalogue cache shared across requests, built on first use.
	 *
	 * Resolved from the container like the metadata-column cache, so the
	 * constructor signature stays the same. Without a cache factory it is a
	 * disabled cache: every lookup misses and the catalogue is asked.
	 *
	 * @return MagicCatalogueCache The cache.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromFactory() is the named constructor of a value built from the factory.
	 *
	 * @spec exclude performance cache over information_schema; every answer is the one the catalogue query gives
	 */
	public function catalogue(): MagicCatalogueCache {
		if ($this->slots()->catalogue !== null) {
			return $this->slots()->catalogue;
		}

		$this->slots()->catalogue = new MagicCatalogueCache(local: null, shared: null);
		try {
			$this->slots()->catalogue = $this->cachedCatalogue() ?? $this->slots()->catalogue;
		} catch (\Throwable $e) {
			// No cache: every lookup goes to the catalogue, as it did before.
			return $this->slots()->catalogue;
		}

		return $this->slots()->catalogue;
	}//end catalogue()

	/**
	 * The catalogue cache backed by the cache factory, null without a factory.
	 *
	 * @return MagicCatalogueCache|null The cache.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromFactory() is the named constructor of a value built from the factory.
	 */
	private function cachedCatalogue(): ?MagicCatalogueCache {
		$factory = $this->container->get(ICacheFactory::class);
		if ($factory instanceof ICacheFactory === false) {
			return null;
		}

		$version = $this->appConfig->getValueString('openregister', 'installed_version', '');
		return MagicCatalogueCache::fromFactory(factory: $factory, version: $version);
	}//end cachedCatalogue()

	/**
	 * The metadata column definitions every magic table carries.
	 *
	 * @return array<string, array> Column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	#[\Override]
	public function getMetadataColumnDefinitions(): array {
		return MagicMetadataColumns::all();
	}//end getMetadataColumnDefinitions()

	/**
	 * Render the statement that adds one column to an existing magic table.
	 *
	 * The column is added nullable unless it has a default, because the table
	 * may already hold rows (see addMissingColumns()). On PostgreSQL it carries
	 * IF NOT EXISTS, so two requests adding the same column both succeed.
	 *
	 * @param string $tableName  Bare magic table name.
	 * @param array  $definition Column definition as MagicMetadataColumns::all() declares it.
	 *
	 * @return string The ALTER TABLE statement.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	#[\Override]
	public function buildAddColumnSql(string $tableName, array $definition): string {
		$platform = $this->db->getDatabasePlatform();
		$isPostgres = ($platform instanceof PostgreSQLPlatform);

		$table = $this->quoteIdentifier(name: $this->getFullTableName(tableName: $tableName), isPostgres: $isPostgres);
		$column = $this->quoteIdentifier(name: (string)$definition['name'], isPostgres: $isPostgres);
		$type = $this->mapColumnTypeToSQL(type: (string)$definition['type'], column: $definition);

		$ifNotExists = '';
		if ($isPostgres === true) {
			$ifNotExists = 'IF NOT EXISTS ';
		}

		$sql = 'ALTER TABLE '.$table.' ADD COLUMN '.$ifNotExists.$column.' '.$type;
		$sql .= $this->addColumnDefaultSql(definition: $definition);

		return $sql.$this->columnSql()->check(type: (string)$definition['type'], name: (string)$definition['name']);
	}//end buildAddColumnSql()

	/**
	 * Whether a table exists, answered from SQLite's own catalogue; null elsewhere.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool|null The answer on SQLite, null on other databases.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	#[\Override]
	public function sqliteTableExists(string $fullTableName): ?bool {
		if (SqliteCatalogue::appliesTo(db: $this->db) === false) {
			return null;
		}

		return (new SqliteCatalogue(db: $this->db))->tableExists(fullTableName: $fullTableName);
	}//end sqliteTableExists()

	/**
	 * The DEFAULT (and NOT NULL) tail of an ADD COLUMN statement, empty without a default.
	 *
	 * @param array $definition Column definition as MagicMetadataColumns::all() declares it.
	 *
	 * @return string The tail.
	 */
	private function addColumnDefaultSql(array $definition): string {
		if (isset($definition['default']) === false) {
			return '';
		}

		$tail = ' DEFAULT '.$this->formatDefaultValueForSQL(default: $definition['default']);
		if (($definition['nullable'] ?? true) === false) {
			$tail .= ' NOT NULL';
		}

		return $tail;
	}//end addColumnDefaultSql()

	/**
	 * Every physical magic table, as bare names, whether or not a register still lists its schema.
	 *
	 * The reconcile command and the repair step walk this rather than the
	 * register to schema links, because a table whose schema a register no
	 * longer lists can still be queried and still lack a column.
	 *
	 * @return list<string> Bare table names (`openregister_table_<register>_<schema>`).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	#[\Override]
	public function listMagicTableNames(): array {
		$prefix = $this->getTablePrefix();
		$names = [];
		foreach (array_keys($this->discoverMagicTables()) as $fullTableName) {
			$names[] = substr((string)$fullTableName, strlen($prefix));
		}

		sort($names);

		return array_values(array_unique($names));
	}//end listMagicTableNames()

	/**
	 * The metadata columns a magic table lacks, read fresh.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return array<string, array> Missing column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	#[\Override]
	public function inspectMetadataColumns(string $tableName): array {
		return $this->getMetadataColumnHealer()->inspect(tableName: $tableName);
	}//end inspectMetadataColumns()

	/**
	 * Add the metadata columns a magic table lacks.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return array{added: list<string>, failed: array<string, string>} What was added, and what failed with why.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	#[\Override]
	public function healMetadataColumns(string $tableName): array {
		return $this->getMetadataColumnHealer()->heal(tableName: $tableName);
	}//end healMetadataColumns()

	/**
	 * The shared metadata-column healer.
	 *
	 * @return MagicMetadataColumnHealer The healer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	#[\Override]
	public function getMetadataColumnHealer(): MagicMetadataColumnHealer {
		if ($this->slots()->metadataColumnHealer === null) {
			$this->slots()->metadataColumnHealer = new MagicMetadataColumnHealer(
				sql: $this->tableSql(),
				magicMapper: $this,
				cache: $this->createMetadataColumnCache(),
				catalogue: $this->catalogue()
			);
		}

		return $this->slots()->metadataColumnHealer;
	}//end getMetadataColumnHealer()

	/**
	 * Get a value from the table exists cache.
	 *
	 * @param string $key Cache key.
	 *
	 * @return int|null Cached timestamp or null if not cached.
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function getTableExistsCache(string $key): ?int {
		return (new MagicTableCache())->existsAt(key: $key);
	}//end getTableExistsCache()

	/**
	 * Set a value in the table exists cache.
	 *
	 * @param string $key Cache key.
	 * @param int $value Timestamp value.
	 *
	 * @return void
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function setTableExistsCache(string $key, int $value): void {
		(new MagicTableCache())->markExists(key: $key, value: $value);
	}//end setTableExistsCache()

	/**
	 * Unset a value from the table exists cache.
	 *
	 * @param string $key Cache key to remove.
	 *
	 * @return void
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function unsetTableExistsCache(string $key): void {
		(new MagicTableCache())->forgetExists(key: $key);
	}//end unsetTableExistsCache()

	/**
	 * Set a value in the register+schema table name cache.
	 *
	 * @param string $key Cache key.
	 * @param string $value Table name to cache.
	 *
	 * @return void
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function setRegSchemaTableCache(string $key, string $value): void {
		(new MagicTableCache())->rememberTableName(key: $key, value: $value);
	}//end setRegSchemaTableCache()

	/**
	 * Mark a register+schema table's columns as verified for this process.
	 *
	 * @param string $cacheKey The cache key (registerId_schemaId)
	 *
	 * @return void
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function setTableColumnsVerified(string $cacheKey): void {
		(new MagicTableCache())->markColumnsVerified(key: $cacheKey);
	}//end setTableColumnsVerified()

	/**
	 * Check whether a register+schema table's columns have been verified.
	 *
	 * @param string $cacheKey The cache key (registerId_schemaId)
	 *
	 * @return bool True if columns have been verified in this process
	 *
	 * @internal Used by MagicTableHandler.
	 */
	public static function isTableColumnsVerified(string $cacheKey): bool {
		return (new MagicTableCache())->columnsVerified(key: $cacheKey);
	}//end isTableColumnsVerified()

	/**
	 * Clear all static caches used by MagicMapper.
	 *
	 * @return void
	 *
	 * @internal Used by MagicTableHandler.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicMetadataColumnHealer memoises verified tables per process, shared by every MagicMapper by
	 * design.
	 */
	public static function clearAllStaticCaches(): void {
		(new MagicTableCache())->clear();
		self::$tableStructureCache = [];
		self::$calcVersionCache = [];
		self::$crossTableCache = ['registers' => [], 'schemas' => []];
		MagicMetadataColumnHealer::reset();
	}//end clearAllStaticCaches()

	/**
	 * Check if PostgreSQL pg_trgm extension is available
	 *
	 * This extension provides the similarity() function and % operator
	 * for fuzzy text searching. Result is cached for the request lifetime.
	 *
	 * @return bool True if pg_trgm is available, false otherwise
	 */
	private function hasPgTrgmExtension(): bool {
		return $this->trgmProbe()->available();
	}//end hasPgTrgmExtension()

	/**
	 * The pg_trgm probe of this mapper.
	 *
	 * @return MagicPgTrgmProbe
	 */
	private function trgmProbe(): MagicPgTrgmProbe {
		$this->slots()->pgTrgmProbe ??= new MagicPgTrgmProbe(db: $this->db, logger: $this->logger);

		return $this->slots()->pgTrgmProbe;
	}//end trgmProbe()

	/**
	 * Forget the remembered column check of a register+schema pair.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	#[\Override]
	public function forgetVerifiedColumns(Register $register, Schema $schema): void {
		$this->invalidateTableCache(cacheKey: $this->getCacheKey(registerId: (int) $register->getId(), schemaId: (int) $schema->getId()));
	}//end forgetVerifiedColumns()

	/**
	 * The healing of a table that lacks a column its schema declares.
	 *
	 * @return MissingColumnHealing
	 */
	private function columnHealing(): MissingColumnHealing {
		return new MissingColumnHealing(
			mend: function (Register $register, Schema $schema): void {
				$this->forgetVerifiedColumns(register: $register, schema: $schema);
				$this->ensureTableForRegisterSchema(register: $register, schema: $schema);
			}
		);
	}//end columnHealing()

	/**
	 * Create or update table for a specific register+schema combination
	 *
	 * This method analyzes the JSON schema and creates/updates the corresponding
	 * database table with appropriate columns, indexes, and constraints.
	 *
	 * @param Register $register The register context for the table
	 * @param Schema $schema The schema to create/update table for
	 *
	 * @throws Exception If table creation/update fails
	 *
	 * @return bool True if table was created/updated successfully
	 */
	#[\Override]
	public function ensureTableForRegisterSchema(Register $register, Schema $schema): bool {
		return $this->slots()->tableHandler->ensureTargetTable(target: new MagicTableTarget(register: $register, schema: $schema), force: false);
	}//end ensureTableForRegisterSchema()

	/**
	 * Create or update the table for a register+schema combination, also when the table already exists.
	 *
	 * @param Register $register The register context for the table
	 * @param Schema $schema The schema to create/update table for
	 *
	 * @throws Exception If table creation/update fails
	 *
	 * @return bool True if table was created/updated successfully
	 */
	#[\Override]
	public function rebuildTableForRegisterSchema(Register $register, Schema $schema): bool {
		return $this->slots()->tableHandler->ensureTargetTable(target: new MagicTableTarget(register: $register, schema: $schema), force: true);
	}//end rebuildTableForRegisterSchema()

	/**
	 * Get table name for a specific register+schema combination
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return string The table name for the register+schema combination
	 */
	#[\Override]
	public function getTableNameForRegisterSchema(Register $register, Schema $schema): string {
		return $this->slots()->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $schema);
	}//end getTableNameForRegisterSchema()

	/**
	 * Run a query plan as one SQL statement with the caller's access rules inside every scan.
	 *
	 * Every scan is resolved to its magic table, compiled with the list path's rules (lifecycle
	 * defaults, lenses, organisation boundary and the row-level read rule) and the plan is
	 * composed over the compiled scans. Null means the plan cannot run as one statement (a
	 * scan the caller cannot resolve, or an organisation scope SQL cannot express), so the
	 * caller falls back to the PHP path.
	 *
	 * @param MagicQueryPlan $plan The plan.
	 *
	 * @return list<array<string, mixed>>|null The rows, or null when the plan cannot run as one statement.
	 *
	 * @throws InvalidPlan     When the plan names something the composer refuses.
	 * @throws QueryTooComplex When an unpivot scan passes the plan's column cap.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function executePlan(MagicQueryPlan $plan): ?array {
		$platform = (string) $this->db->getDatabaseProvider();
		$resolver = $this->planResolver(platform: $platform);
		$lenses   = new ScanListLenses(healer: $this->getMetadataColumnHealer(), owner: $this->userSession->getUser()?->getUID());
		$columns  = $this->planColumns();
		$dialect  = new ScanTable(name: '', platform: $platform);
		$unpivot  = new ScanUnpivot(columns: $columns, dialect: $dialect);
		$executor = new PlanExecutor(
			resolve: static fn (Scan $scan): ?ResolvedScan => $resolver->resolve(scan: $scan),
			compiler: new ScanCompiler(rules: new ScanRules(lenses: $lenses), columns: $columns, unpivot: $unpivot),
			dialect: $dialect,
			run: fn (string $sql, array $bindings): array => $this->db->executeQuery($sql, $bindings)->fetchAll()
		);

		return $executor->execute(plan: $plan);
	}//end executePlan()

	/**
	 * Resolves a plan scan to its schema, table and the caller's access.
	 *
	 * @param string $platform The database platform.
	 *
	 * @return PlanScanResolver
	 */
	private function planResolver(string $platform): PlanScanResolver {
		return new PlanScanResolver(
			lookup: fn (ScanTarget $target): ?ScanSource => $this->planSource(target: $target),
			tableName: fn (Register $register, Schema $schema): string => $this->getTableNameForRegisterSchema(register: $register, schema: $schema),
			access: new ScanAccessResolver(tables: $this, scopes: $this->slots()->organizationHandler),
			platform: $platform
		);
	}//end planResolver()

	/**
	 * The columns a plan scan selects for the caller: a property column only when its read rule admits the caller at all.
	 *
	 * @return ScanColumns
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacRuleChecks is the named builder of the RBAC rule checks.
	 */
	private function planColumns(): ScanColumns {
		$visibility = RbacRuleChecks::aggregateVisibility(rbac: $this->planPropertyRbac(), logger: $this->logger);

		return new ScanColumns(
			tableColumns: fn (string $table): array => array_map('strval', array_keys($this->getExistingTableColumns(tableName: $table))),
			mayRead: static fn (Schema $schema, string $property): bool => $visibility->maySummarise(schema: $schema, property: $property)
		);
	}//end planColumns()

	/**
	 * The property read check for a plan, or null when it cannot be had.
	 *
	 * Without it AggregateVisibility withholds every governed property, which is the safe direction.
	 *
	 * @return PropertyRbacHandlerInterface|null
	 */
	private function planPropertyRbac(): ?PropertyRbacHandlerInterface {
		try {
			return $this->container->get(PropertyRbacHandlerInterface::class);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[MagicMapper] No property read check for a plan; governed properties are withheld',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end planPropertyRbac()

	/**
	 * The register and schema a plan scan names, as the caller may read them, or null.
	 *
	 * @param ScanTarget $target The scan's register and schema.
	 *
	 * @return ScanSource|null The source, or null when either is unknown or not readable.
	 */
	private function planSource(ScanTarget $target): ?ScanSource {
		try {
			return new ScanSource(
				register: $this->registerMapper->find(id: $target->register),
				schema: $this->schemaMapper->find(id: $target->schema)
			);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}
	}//end planSource()

	/**
	 * Check if a specialized table exists for register+schema combination
	 *
	 * This method provides fast existence checking with intelligent caching
	 * to avoid repeated database calls. Cache is automatically invalidated
	 * when tables are created, updated, or dropped.
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return bool True if specialized table exists, false if should use generic storage
	 */
	#[\Override]
	public function existsTableForRegisterSchema(Register $register, Schema $schema): bool {
		return $this->slots()->tableHandler->existsTableForRegisterSchema(register: $register, schema: $schema);
	}//end existsTableForRegisterSchema()

	/**
	 * Save multiple objects to a register+schema table.
	 *
	 * @param RegisterSchema $table   The register and schema whose table to use.
	 * @param array          $objects The objects to save.
	 *
	 * @return string[]
	 * @throws Exception If save operation fails
	 * @psalm-return list<non-empty-string>
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function saveObjectsToRegisterSchemaTable(RegisterSchema $table, array $objects): array {
		// Ensure table exists for this register+schema combination.
		$this->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);
		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);

		$this->logBulkSave(
			tableName: $tableName,
			outcome: [...$this->tableIds(register: $table->register, schema: $table->schema), 'objectCount' => count($objects)]
		);

		try {
			return $this->saveRowsToTable(table: $table, batch: ['tableName' => $tableName, 'objects' => $objects]);
		} catch (Exception $e) {
			$this->logBulkSave(tableName: $tableName, outcome: ['error' => $e->getMessage()]);
			throw $e;
		}
	}//end saveObjectsToRegisterSchemaTable()

	/**
	 * Save a batch of objects into their register+schema table, one row each, and log the count.
	 *
	 * @param RegisterSchema       $table The register and schema whose table to use.
	 * @param array<string, mixed> $batch The table name ('tableName') and the objects to save ('objects').
	 *
	 * @return string[] The uuids of the saved rows.
	 * @throws Exception If a row cannot be saved.
	 * @psalm-return list<non-empty-string>
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function saveRowsToTable(RegisterSchema $table, array $batch): array {
		$savedUuids = [];
		foreach ($batch['objects'] as $object) {
			$uuid = $this->saveObjectToRegisterSchemaTable(
				write: new MagicRowWrite(objectData: $object, register: $table->register, schema: $table->schema, tableName: $batch['tableName'])
			);
			if ($uuid !== '') {
				$savedUuids[] = $uuid;
			}
		}

		$this->logBulkSave(tableName: $batch['tableName'], outcome: ['savedCount' => count($savedUuids)]);
		return $savedUuids;
	}//end saveRowsToTable()

	/**
	 * Log a bulk save: its start ('objectCount') and saved count ('savedCount') at debug level, an error ('error') at error level.
	 *
	 * @param string               $tableName The table saved into.
	 * @param array<string, mixed> $outcome   The 'objectCount' (with the table ids), the 'savedCount' or the 'error'.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logBulkSave(string $tableName, array $outcome): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, ...$outcome];
		if (isset($outcome['error']) === true) {
			$this->logger->error(message: '[MagicMapper] Failed to save objects to register+schema table', context: $context);
			return;
		}

		$message = '[MagicMapper] Saving objects to register+schema table';
		if (isset($outcome['savedCount']) === true) {
			$message = '[MagicMapper] Successfully saved objects to register+schema table';
		}

		$this->logger->debug(message: $message, context: $context);
	}//end logBulkSave()

	/**
	 * Search objects in a register+schema table.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param array          $query Search parameters.
	 *
	 * @return ObjectEntity[]
	 * @throws Exception If search operation fails
	 * @psalm-return list<ObjectEntity>
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function searchObjectsInRegisterSchemaTable(RegisterSchema $table, array $query): array {
		if ($this->magicTableUnavailable(table: $table) === true) {
			return [];
		}

		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		try {
			return $this->searchTableWithDriftRepair(table: $table, search: ['tableName' => $tableName, 'query' => $query]);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[MagicMapper] Failed to search register+schema table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, 'error' => $e->getMessage()]
			);
			throw $e;
		}
	}//end searchObjectsInRegisterSchemaTable()

	/**
	 * Whether a register+schema has no magic table to read (so generic storage applies); logged when so.
	 *
	 * @param RegisterSchema $table The register and schema.
	 *
	 * @return bool True when the table is not there.
	 */
	private function magicTableUnavailable(RegisterSchema $table): bool {
		if ($this->ensureTableWhenMagicEnabled(register: $table->register, schema: $table->schema) === true) {
			return false;
		}

		$this->logger->debug(
			message: '[MagicMapper] Register+schema table does not exist, should use generic storage',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$this->tableIds(register: $table->register, schema: $table->schema)]
		);
		return true;
	}//end magicTableUnavailable()

	/**
	 * Search one magic table through MagicSearchHandler (RBAC and multitenancy applied); a table missing a column
	 * its schema declares is synced once and read again.
	 *
	 * @param RegisterSchema                               $table  The register and schema.
	 * @param array{tableName: string, query: array}       $search The table name and the search parameters.
	 *
	 * @return array The rows; none when the handler answers with a count.
	 */
	private function searchTableWithDriftRepair(RegisterSchema $table, array $search): array {
		$tableName = $search['tableName'];
		$result    = (new MagicColumnDriftRetry())->run(
			read: fn () => $this->slots()->searchHandler->searchTable(
				query: $search['query'],
				tableSearch: new TableSearch(table: $table, tableName: $tableName, dateTimeColumns: $this->getDateTimeColumns(tableName: $tableName))
			),
			repair: fn () => $this->repairColumnDrift(table: $table, tableName: $tableName)
		);

		// If result is an integer (count), return empty array.
		if (is_int($result) === true) {
			return [];
		}

		return $result;
	}//end searchTableWithDriftRepair()

	/**
	 * Sync a table the database just reported a missing column for, and say so in the log.
	 *
	 * @param RegisterSchema $table     The register and schema whose table fell behind.
	 * @param string         $tableName The physical table name, for the log.
	 *
	 * @return void
	 *
	 * @throws Exception When the sync fails.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
	 */
	private function repairColumnDrift(RegisterSchema $table, string $tableName): void {
		$this->logger->warning(
			message: '[MagicMapper] A read found a column of the schema missing from its table; syncing the table and reading again',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $tableName,
				...$this->tableIds(register: $table->register, schema: $table->schema),
			]
		);
		$this->syncTableForRegisterSchema(register: $table->register, schema: $table->schema);
	}//end repairColumnDrift()

	/**
	 * Get the list of filter properties that were ignored during the last search.
	 *
	 * These are properties that were requested as filters but don't exist in the schema.
	 * Useful for providing feedback to API clients about invalid filter parameters.
	 *
	 * @return array<string> List of ignored filter property names
	 */
	#[\Override]
	public function getIgnoredFilters(): array {
		return $this->slots()->searchHandler->getIgnoredFilters();
	}//end getIgnoredFilters()

	/**
	 * Count objects in a register+schema specific table.
	 *
	 * This method counts objects from a dedicated table based on register+schema combination.
	 * It supports basic filtering and returns only the count for better performance.
	 * A count that cannot be made answers 0 (logged); a caller that acts on the
	 * number uses countObjectsOrFail() instead.
	 *
	 * @param array    $query    Search parameters for filtering (excluding pagination).
	 * @param Register $register The register context for table selection.
	 * @param Schema   $schema   The schema for table selection.
	 *
	 * @return int Count of matching objects.
	 */
	#[\Override]
	public function countObjectsInRegisterSchemaTable(array $query, Register $register, Schema $schema): int {
		return $this->countIn(table: new RegisterSchema(register: $register, schema: $schema), query: $query);
	}//end countObjectsInRegisterSchemaTable()

	/**
	 * Count the objects of a register+schema table that match a query, 0 when the count fails (see countObjectsInRegisterSchemaTable()).
	 *
	 * @param RegisterSchema $table The register and schema whose table to count in.
	 * @param array          $query Search parameters for filtering (excluding pagination).
	 *
	 * @return int Count of matching objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function countIn(RegisterSchema $table, array $query): int {
		$target = $this->resolveCountTable(register: $table->register, schema: $table->schema);
		if ($target === null) {
			return 0;
		}

		try {
			return $this->countMatching(query: $query, target: $target);
		} catch (EncryptedFieldFilterException | ConditionGroupException | UntranslatableCalculationException $e) {
			// Fail loud (design intent): never degrade a filter on an encrypted
			// property, or a refused `_where` tree, to a silent count of 0.
			throw $e;
		} catch (Exception $e) {
			// Return 0 on error instead of throwing.
			$this->logCountFailure(tableName: $target->tableName, error: $e);
			return 0;
		}
	}//end countIn()

	/**
	 * Run the count query on a resolved table and log the count; a non-int result counts as 0.
	 *
	 * @param array            $query  Search parameters for filtering (excluding pagination).
	 * @param MagicTableTarget $target The table to count in.
	 *
	 * @return int Count of matching objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function countMatching(array $query, MagicTableTarget $target): int {
		$result = $this->runCountQuery(query: $query, target: $target);
		$count  = 0;
		if (is_int($result) === true) {
			$count = $result;
		}

		$this->logger->debug(
			message: '[MagicMapper] Count query completed',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'tableName' => $target->tableName, 'count' => $count,
				'hasSearch' => empty($query['_search']) === false, 'query' => array_keys($query),
			]
		);
		return $count;
	}//end countMatching()

	/**
	 * Log a count that failed and is answered with 0.
	 *
	 * @param string    $tableName The table counted in.
	 * @param Exception $error     The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logCountFailure(string $tableName, Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Failed to count in register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, 'error' => $error->getMessage()]
		);
	}//end logCountFailure()

	/**
	 * Count objects in a register+schema table, throwing when the count cannot be made.
	 *
	 * The same count as countObjectsInRegisterSchemaTable(), for a caller that
	 * acts on the number (a quota): a failed query or an answer that is not a
	 * number throws instead of reading as 0, so a broken count can never pass
	 * for an empty table (live pass O10).
	 *
	 * @param array    $query    Search parameters for filtering (excluding pagination).
	 * @param Register $register The register context for table selection.
	 * @param Schema   $schema   The schema for table selection.
	 *
	 * @return int Count of matching objects.
	 *
	 * @throws RuntimeException When the count query does not answer with a number.
	 * @throws Exception        When the count query fails.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md
	 */
	#[\Override]
	public function countObjectsOrFail(array $query, Register $register, Schema $schema): int {
		return $this->countOrFailIn(table: new RegisterSchema(register: $register, schema: $schema), query: $query);
	}//end countObjectsOrFail()

	/**
	 * Count the objects of a register+schema table that match a query, refusing when no number comes back (see countObjectsOrFail()).
	 *
	 * @param RegisterSchema $table The register and schema whose table to count in.
	 * @param array          $query Search parameters for filtering (excluding pagination).
	 *
	 * @return int Count of matching objects.
	 * @throws RuntimeException When the count query did not answer with a number.
	 * @spec openspec/specs/tenant-quotas/spec.md
	 */
	public function countOrFailIn(RegisterSchema $table, array $query): int {
		$register = $table->register;
		$schema   = $table->schema;

		$target = $this->resolveCountTable(register: $register, schema: $schema);
		if ($target === null) {
			return 0;
		}

		$result = $this->runCountQuery(query: $query, target: $target);
		if (is_int($result) === false) {
			throw new RuntimeException('The count query did not answer with a number.');
		}

		return $result;
	}//end countOrFailIn()

	/**
	 * The table a register+schema count runs in, creating it when magic mapping is on.
	 *
	 * @param Register $register The register context for table selection.
	 * @param Schema   $schema   The schema for table selection.
	 *
	 * @return MagicTableTarget|null The register, schema and table name, or null when there is no table and magic mapping is off (count 0).
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md
	 */
	private function resolveCountTable(Register $register, Schema $schema): ?MagicTableTarget {
		if ($this->ensureTableWhenMagicEnabled(register: $register, schema: $schema) === false) {
			$this->logger->debug(
				message: '[MagicMapper] Register+schema table does not exist for count, returning 0',
				context: ['file' => __FILE__, 'line' => __LINE__, ...$this->tableIds(register: $register, schema: $schema)]
			);
			return null;
		}

		$target = new MagicTableTarget(register: $register, schema: $schema);
		$target->tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);

		return $target;
	}//end resolveCountTable()

	/**
	 * Run a count query through the search handler (RBAC and multi-tenancy filters apply).
	 *
	 * @param array            $query  Search parameters for filtering (excluding pagination).
	 * @param MagicTableTarget $target The register, schema and the table to count in.
	 *
	 * @return mixed The handler's answer: an integer when the count was made.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md
	 */
	private function runCountQuery(array $query, MagicTableTarget $target): mixed {
		// Add _count flag to use MagicSearchHandler with RBAC and multi-tenancy filters.
		$countQuery = $query;
		$countQuery['_count'] = true;

		$table = new RegisterSchema(register: $target->register, schema: $target->schema);

		// A table missing a column its schema declares is synced once and counted again.
		return (new MagicColumnDriftRetry())->run(
			read: fn () => $this->slots()->searchHandler->searchTable(
				query: $countQuery,
				tableSearch: new TableSearch(table: $table, tableName: $target->tableName)
			),
			repair: fn () => $this->repairColumnDrift(table: $table, tableName: $target->tableName)
		);
	}//end runCountQuery()

	/**
	 * Get simple facets for a register+schema table.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param array          $query The search query with facet configuration.
	 *
	 * @return array Facet results with buckets.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function getSimpleFacetsFromRegisterSchemaTable(RegisterSchema $table, array $query): array {
		if ($this->facetTableIsReady(table: $table) === false) {
			return [];
		}

		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		try {
			// Initialize facet handler if not already done.
			$this->initializeHandlers();
			$target            = new MagicTableTarget(register: $table->register, schema: $table->schema);
			$target->tableName = $tableName;
			return $this->slots()->facetHandler->getSimpleFacets(target: $target, query: $query);
		} catch (\Exception $e) {
			$this->logFacetFailure(tableName: $tableName, error: $e);
			return [];
		}
	}//end getSimpleFacetsFromRegisterSchemaTable()

	/**
	 * Whether a register+schema table can be faceted: it exists, or magic mapping is enabled and it is created now.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 *
	 * @return bool False when the table does not exist and magic mapping is off for the schema.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function facetTableIsReady(RegisterSchema $table): bool {
		// Use fast cached existence check.
		if ($this->existsTableForRegisterSchema(register: $table->register, schema: $table->schema) === true) {
			return true;
		}

		if ($table->register->isMagicMappingEnabledForSchema(schemaId: $table->schema->getId(), schemaSlug: $table->schema->getSlug()) !== true) {
			$this->logFacetTable(message: '[MagicMapper] Register+schema table does not exist for facets, returning empty', table: $table);
			return false;
		}

		$this->logFacetTable(
			message: '[MagicMapper] Register+schema table does not exist but magic mapping enabled, creating table for facets',
			table: $table
		);
		$this->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);
		return true;
	}//end facetTableIsReady()

	/**
	 * Log a facet table decision with the table's register and schema ids.
	 *
	 * @param string         $message The message.
	 * @param RegisterSchema $table   The register and schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logFacetTable(string $message, RegisterSchema $table): void {
		$this->logger->debug(
			message: $message,
			context: ['file' => __FILE__, 'line' => __LINE__, ...$this->tableIds(register: $table->register, schema: $table->schema)]
		);
	}//end logFacetTable()

	/**
	 * Log a facet read that failed and is answered with no facets.
	 *
	 * @param string     $tableName The table faceted.
	 * @param \Exception $error     The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logFacetFailure(string $tableName, \Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Failed to get facets from register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, 'error' => $error->getMessage()]
		);
	}//end logFacetFailure()

	/**
	 * Get facets using UNION ALL across multiple register+schema tables.
	 *
	 * This method is optimized for multi-schema faceting by executing ONE query
	 * per facet field using UNION ALL, instead of separate queries per table.
	 * Benchmarks show 2-2.5x speedup for large datasets.
	 *
	 * @param array $query Search parameters including _facets configuration.
	 * @param Register $register The register context.
	 * @param array $schemas Array of Schema objects to include.
	 * @param array $registerSchemaPairs Register/schema pairs.
	 *
	 * @return array Merged facet results.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	#[\Override]
	public function getSimpleFacetsUnion(
		array $query,
		?Register $register = null,
		array $schemas = [],
		array $registerSchemaPairs = [],
	): array {
		if (empty($registerSchemaPairs) === true && $register !== null) {
			// Legacy single-register format.
			$registerSchemaPairs = $this->pairsOfRegister(register: $register, schemas: $schemas);
		}

		$tableConfigs = $this->facetTableConfigs(registerSchemaPairs: $registerSchemaPairs);

		return $this->facetsOverTables(tableConfigs: $tableConfigs, query: $query);
	}//end getSimpleFacetsUnion()

	/**
	 * The UNION ALL facets over the given tables; no tables, no facets.
	 *
	 * @param array $tableConfigs The table name, register and schema of each table to facet.
	 * @param array $query        Search parameters including _facets configuration.
	 *
	 * @return array Merged facet results, empty when there is no table.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	private function facetsOverTables(array $tableConfigs, array $query): array {
		if (empty($tableConfigs) === true) {
			return [];
		}

		// Initialize handlers if needed.
		$this->initializeHandlers();

		return $this->slots()->facetHandler->getSimpleFacetsUnion(
			tableConfigs: $tableConfigs,
			query: $query
		);
	}//end facetsOverTables()

	/**
	 * The register+schema pairs of one register's schemas.
	 *
	 * @param Register $register The register.
	 * @param array    $schemas  The schemas of that register.
	 *
	 * @return array The pairs, each with its register and schema.
	 */
	private function pairsOfRegister(Register $register, array $schemas): array {
		return array_map(
			static fn ($schema): array => ['register' => $register, 'schema' => $schema],
			$schemas
		);
	}//end pairsOfRegister()

	/**
	 * The table configuration of every pair that has a table.
	 *
	 * @param array $registerSchemaPairs Register/schema pairs.
	 *
	 * @return array The table name, register and schema of each existing table.
	 */
	private function facetTableConfigs(array $registerSchemaPairs): array {
		$tableConfigs = [];
		foreach ($registerSchemaPairs as $pair) {
			if ($this->existsTableForRegisterSchema(register: $pair['register'], schema: $pair['schema']) === false) {
				continue;
			}

			$tableConfigs[] = [
				'tableName' => $this->getTableNameForRegisterSchema(register: $pair['register'], schema: $pair['schema']),
				'register' => $pair['register'],
				'schema' => $pair['schema'],
			];
		}

		return $tableConfigs;
	}//end facetTableConfigs()

	/**
	 * Search across multiple register+schema tables simultaneously.
	 *
	 * This method performs a cross-table search by:
	 * 1. Querying each register+schema table separately with fuzzy search.
	 * 2. Combining results using array merge (since we can't easily UNION with different schemas).
	 * 3. Sorting by relevance score globally.
	 *
	 * @param array $query Search parameters including _search term.
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables, sorted by relevance.
	 *
	 * @throws \OCA\OpenRegister\Exception\EncryptedFieldSortException When the order names an encrypted property of any table.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecentLensOrder is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function searchAcrossMultipleTables(array $query, array $registerSchemaPairs): array {
		(new EncryptedOrderRefusal(order: $query['_order'] ?? []))->check(schemas: array_column($registerSchemaPairs, 'schema'));

		// The `_recent` lens (`recently-opened-means-opened`): the same order,
		// paging and `@self.viewedAt` as the single-schema path. When the
		// history orders the page, the restricted set is fetched whole (it is
		// bounded by `_ids`, at most the history's 100 objects), sorted, and
		// only then paged; paging first would cut the wrong slice.
		$recentViews = RecentLensOrder::views(query: $query);
		if ($recentViews === null) {
			return $this->dispatchCrossTableSearch(query: $query, registerSchemaPairs: $registerSchemaPairs);
		}

		if (RecentLensOrder::ordersPage(query: $query) === false) {
			$results = $this->dispatchCrossTableSearch(query: $query, registerSchemaPairs: $registerSchemaPairs);
			RecentLensOrder::stamp(objects: $results, views: $recentViews);
			return $results;
		}

		return $this->recentOrderedPage(query: $query, registerSchemaPairs: $registerSchemaPairs);
	}//end searchAcrossMultipleTables()

	/**
	 * Fetch the whole restricted set, order it by the viewing history, then page it.
	 *
	 * @param array $query               Search parameters carrying the `_recent` lens.
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return array The requested page, stamped with `@self.viewedAt`.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecentLensOrder is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function recentOrderedPage(array $query, array $registerSchemaPairs): array {
		$recentViews = RecentLensOrder::views(query: $query) ?? [];
		$wholeQuery = $query;
		$wholeQuery['_offset'] = 0;
		$wholeQuery['_limit'] = false;
		$results = RecentLensOrder::sort(
			objects: $this->dispatchCrossTableSearch(query: $wholeQuery, registerSchemaPairs: $registerSchemaPairs),
			views: $recentViews
		);

		$results = $this->recentPageSlice(results: $results, query: $query);
		RecentLensOrder::stamp(objects: $results, views: $recentViews);

		return $results;
	}//end recentOrderedPage()

	/**
	 * Cut the page the caller asked for out of a fully sorted cross-table result.
	 *
	 * @param array $results The whole sorted result set.
	 * @param array $query   Search parameters carrying `_offset` and `_limit`.
	 *
	 * @return array The requested page.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function recentPageSlice(array $results, array $query): array {
		$normalisedLimit = QueryLimit::normalise($query['_limit'] ?? null);
		$length = null;
		if ($normalisedLimit !== null) {
			$length = min($normalisedLimit, self::MAX_PAGE_SIZE);
		}

		return array_slice($results, max(0, (int)($query['_offset'] ?? 0)), $length);
	}//end recentPageSlice()

	/**
	 * Run a cross-table search on the UNION path or the sequential one.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function dispatchCrossTableSearch(array $query, array $registerSchemaPairs): array {
		$this->logCrossTableStart(query: $query, registerSchemaPairs: $registerSchemaPairs);

		$query = (new MagicUnionOrder(isPostgres: false))->orderable(
			query: $query,
			columns: $this->collectAllPropertyColumns(registerSchemaPairs: $registerSchemaPairs)
		);

		return $this->searchOrderedPairs(query: $query, registerSchemaPairs: $registerSchemaPairs);
	}//end dispatchCrossTableSearch()

	/**
	 * Search the pairs of a cross-table search with its query already ordered.
	 *
	 * @param array $query               Search parameters, ordered.
	 * @param array $registerSchemaPairs The register and schema pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables.
	 */
	private function searchOrderedPairs(array $query, array $registerSchemaPairs): array {
		// OPTIMIZATION: Use UNION ALL for multi-table search in a single query.
		// This is MUCH faster than looping through tables individually.
		if (count($registerSchemaPairs) > 1 && $this->shouldUseUnionQuery(query: $query) === true) {
			return $this->searchAcrossMultipleTablesWithUnion(
				query: $query,
				registerSchemaPairs: $registerSchemaPairs
			);
		}

		// Fallback: Individual table queries (for complex queries or single table).
		return $this->searchAcrossMultipleTablesSequential(
			query: $query,
			registerSchemaPairs: $registerSchemaPairs
		);
	}//end searchOrderedPairs()

	/**
	 * Log the start of a cross-table search.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs The register and schema pairs.
	 *
	 * @return void
	 */
	private function logCrossTableStart(array $query, array $registerSchemaPairs): void {
		$this->logger->debug(
			message: '[MagicMapper] Starting cross-table search',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'pairCount' => count($registerSchemaPairs),
				'queryKeys' => array_keys($query),
			]
		);
	}//end logCrossTableStart()

	/**
	 * Count every row a cross-table search matches, before paging.
	 *
	 * Follows the search's own path, so the total and the rows agree on
	 * every filter: the UNION path is counted with one `SUM` over `COUNT(*)`
	 * arms built from the same WHERE as its search arms (one statement per
	 * UNION_ARM_BATCH_SIZE tables), the sequential path by summing the
	 * single-table count it pages with.
	 *
	 * @param array $query               Search parameters (`_limit` and `_offset` are ignored).
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return int The number of matching rows across all tables.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-limit-supports-an-explicit-unlimited-value
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	#[\Override]
	public function countAcrossMultipleTables(array $query, array $registerSchemaPairs): int {
		if (count($registerSchemaPairs) > 1 && $this->shouldUseUnionQuery(query: $query) === true) {
			return $this->countUnionBatches(query: $query, registerSchemaPairs: $registerSchemaPairs);
		}

		return $this->countSequentialTables(query: $query, registerSchemaPairs: $registerSchemaPairs);
	}//end countAcrossMultipleTables()

	/**
	 * Count a cross-table search on the UNION path, one statement per batch of tables with rows.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs The register and schema pairs.
	 *
	 * @return int
	 */
	private function countUnionBatches(array $query, array $registerSchemaPairs): int {
		$total = 0;
		// Only tables this request already knows to exist are probed (the search primed them).
		$withRows = $this->pairsWithRows(query: $query, registerSchemaPairs: $registerSchemaPairs);
		foreach (array_chunk($withRows, self::UNION_ARM_BATCH_SIZE) as $batch) {
			$total += $this->countUnionBatch(query: $query, registerSchemaPairs: $batch);
		}

		return $total;
	}//end countUnionBatches()

	/**
	 * Count a cross-table search on the sequential path, summing each complete pair's single-table count.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs The register and schema pairs.
	 *
	 * @return int
	 */
	private function countSequentialTables(array $query, array $registerSchemaPairs): int {
		$total = 0;
		foreach ($registerSchemaPairs as $pair) {
			$parts = $this->pairParts(pair: $pair);
			if ($parts !== null) {
				$total += $this->countObjectsInRegisterSchemaTable(query: $query, register: $parts[0], schema: $parts[1]);
			}
		}

		return $total;
	}//end countSequentialTables()

	/**
	 * The register and schema of a register and schema pair, or null when either is missing.
	 *
	 * @param array<string,mixed> $pair The pair.
	 *
	 * @return array{0: mixed, 1: mixed}|null The register and the schema, or null.
	 */
	private function pairParts(array $pair): ?array {
		['register' => $register, 'schema' => $schema] = ($pair + ['register' => null, 'schema' => null]);

		if ($register !== null && $schema !== null) {
			return [$register, $schema];
		}

		return null;
	}//end pairParts()

	/**
	 * Count one batch of UNION arms in one statement.
	 *
	 * Each arm is `SELECT COUNT(*) AS cnt FROM <table> WHERE <the search arm's
	 * WHERE>`, so the count matches the rows runUnionBatch() would return
	 * without its LIMIT. A table that does not exist holds no rows.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs The pairs of this batch.
	 *
	 * @return int The rows matched in this batch.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-limit-supports-an-explicit-unlimited-value
	 */
	private function countUnionBatch(array $query, array $registerSchemaPairs): int {
		$arms = $this->unionCountArms(query: $query, registerSchemaPairs: $registerSchemaPairs);
		if ($arms === []) {
			return 0;
		}

		$stmt = $this->db->getQueryBuilder()->getConnection()->prepare(
			'SELECT SUM(cnt) AS total FROM ('.implode(' UNION ALL ', $arms).') counted'
		);
		$stmt->execute();
		$row = $stmt->fetch();

		return (int) ($row['total'] ?? 0);
	}//end countUnionBatch()

	/**
	 * The count SQL of each pair of a batch that has a table to read.
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs The pairs of this batch.
	 *
	 * @return string[]
	 */
	private function unionCountArms(array $query, array $registerSchemaPairs): array {
		$arms = [];
		foreach ($registerSchemaPairs as $pair) {
			$arm = $this->unionCountArm(query: $query, pair: $pair);
			if ($arm !== null) {
				$arms[] = $this->unionCountSql(arm: $arm);
			}
		}

		return $arms;
	}//end unionCountArms()

	/**
	 * The arm a count reads for one pair, or null without a pair or a table.
	 *
	 * A count never creates a table: a missing one holds no rows.
	 *
	 * @param array $query The search query.
	 * @param array $pair  The register+schema pair.
	 *
	 * @return MagicUnionArm|null The arm, with its table's own columns.
	 */
	private function unionCountArm(array $query, array $pair): ?MagicUnionArm {
		$parts = $this->pairParts(pair: $pair);
		if ($parts === null || $this->existsTableForRegisterSchema(register: $parts[0], schema: $parts[1]) === false) {
			return null;
		}

		[$register, $schema] = $parts;
		$tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$arm = new MagicUnionArm(tableName: $tableName, query: $query, schema: $schema, register: $register);
		$arm->existingColumns = $this->unionOwnColumns(arm: $arm);

		return $arm;
	}//end unionCountArm()

	/**
	 * The `COUNT(*)` statement of one arm, on the same WHERE as its search arm.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return string The statement.
	 */
	private function unionCountSql(MagicUnionArm $arm): string {
		$sql = 'SELECT COUNT(*) AS cnt FROM '.$this->getFullTableName(tableName: $arm->tableName);
		$where = $this->unionArmWhereClauses(arm: $arm);
		if (empty($where) === false) {
			$sql .= ' WHERE '.implode(' AND ', $where);
		}

		return $sql;
	}//end unionCountSql()

	/**
	 * Determine if we should use UNION ALL optimization.
	 *
	 * UNION ALL is faster but has limitations:
	 * - All tables must exist
	 * - No complex aggregations
	 * - No related-row filters (`_related`, `_referenced`) or `_relations_contains`
	 * - Simpler query structure
	 *
	 * @param array $query Search query parameters.
	 *
	 * @return bool True if UNION ALL can be used.
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
	 */
	private function shouldUseUnionQuery(array $query): bool {
		// Don't use UNION for aggregations (not supported). `_facets` does not count:
		// this search returns rows only and facets are computed separately. The
		// sequential fallback orders and pages like UNION, but runs one query per table.
		if (isset($query['_aggregations']) === true) {
			return false;
		}

		// 🔴 `_related`, `_referenced`, `_ref` and `_element` are EXISTS subqueries that only the
		// QueryBuilder path (the sequential one) builds. The raw-SQL UNION builder
		// refuses them, which on this route would end in an uncaught exception
		// (HTTP 500), so a query carrying either takes the sequential path.
		// `_relations_contains` and the `_registry` lens have no raw-SQL twin
		// either: a union would answer without the filter.
		$builderOnly = ['_related', '_referenced', '_ref', '_element', '_relations_contains', RegistryLens::KEY];
		if (array_intersect($builderOnly, array_keys($query)) !== []) {
			return false;
		}

		// UNION ALL is safe for simple searches.
		return true;
	}//end shouldUseUnionQuery()

	/**
	 * Search across multiple tables using UNION ALL, in bounded batches.
	 *
	 * Up to UNION_ARM_BATCH_SIZE pairs are one statement and the database does
	 * the ordering, the offset and the limit, exactly as before. Beyond that
	 * the pairs are split into batches; each batch over-fetches `offset +
	 * limit` rows in its own statement, the batches are merged and sorted in
	 * PHP on the same keys the SQL would have used, and the page is taken from
	 * the merged set. Without that merge a page would be the first batch's
	 * page, not the search's.
	 *
	 * @param array $query Search parameters.
	 * @param array $registerSchemaPairs Array of register+schema pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	private function searchAcrossMultipleTablesWithUnion(array $query, array $registerSchemaPairs): array {
		// Which tables exist is all the row probe needs; their columns are read
		// below, for the tables that get an arm only.
		$this->primeTableExistenceForPairs(registerSchemaPairs: $registerSchemaPairs);
		$this->requestMemo()->unionRowTotal = null;
		$search = $this->unionSearchOf(query: $query, registerSchemaPairs: $registerSchemaPairs);
		if ($search === null) {
			return [];
		}

		return $this->convertUnionRowsToEntities(rows: $this->unionPageOfSearch(search: $search));
	}//end searchAcrossMultipleTablesWithUnion()

	/**
	 * The union search over the pairs that have rows, or null when none has (the total is then 0).
	 *
	 * @param array $query               Search parameters.
	 * @param array $registerSchemaPairs Array of register+schema pairs.
	 *
	 * @return MagicUnionBatch|null The search, or null when no table holds rows.
	 */
	private function unionSearchOf(array $query, array $registerSchemaPairs): ?MagicUnionBatch {
		// Which columns order as text is decided over every schema of the
		// search, so each batch and the merge of the batches agree (REQ-CIO-001).
		$textColumns = $this->unionTextColumns(registerSchemaPairs: $registerSchemaPairs);
		// A table without rows adds nothing to the page or the total, only an arm to build and plan.
		$registerSchemaPairs = $this->pairsWithRows(query: $query, registerSchemaPairs: $registerSchemaPairs);
		if ($registerSchemaPairs === []) {
			$this->requestMemo()->unionRowTotal = 0;
			return null;
		}

		return new MagicUnionBatch(
			query: $query,
			registerSchemaPairs: $registerSchemaPairs,
			textColumns: $textColumns,
			withTotal: true,
			pageKeysOnly: true
		);
	}//end unionSearchOf()

	/**
	 * The raw rows of the requested page of a union search.
	 *
	 * One batch is a single statement; several are over-fetched and merged.
	 *
	 * @param MagicUnionBatch $search The query, the pairs with rows and the text columns.
	 *
	 * @return array Raw rows of the page.
	 */
	private function unionPageOfSearch(MagicUnionBatch $search): array {
		$this->primeTableCatalogueForPairs(registerSchemaPairs: $search->registerSchemaPairs);

		$batches = array_chunk($search->registerSchemaPairs, self::UNION_ARM_BATCH_SIZE);
		if (count($batches) > 1) {
			return $this->unionAcrossBatches(search: $search, batches: $batches);
		}

		return $this->unionPageInFull(rows: $this->runUnionBatch(batch: $search), batches: $batches, query: $search->query);
	}//end unionPageOfSearch()

	/**
	 * The merged page of a search that spans several UNION batches.
	 *
	 * Each batch answers the same question over its own arms, so each must
	 * over-fetch far enough that the merged set can serve the requested page.
	 * Each batch's first statement carries the batch's total, so the search's
	 * total is their sum; one batch that cannot tell its total leaves it to the caller.
	 *
	 * @param MagicUnionBatch $search  The query, every pair and the text columns of the search.
	 * @param array           $batches The pairs split into batches.
	 *
	 * @return array Raw rows of the requested page.
	 */
	private function unionAcrossBatches(MagicUnionBatch $search, array $batches): array {
		$rows = $this->unionRowsOfBatches(search: $search, batches: $batches);
		$rows = $this->unionPageInFull(
			rows: $this->mergeUnionBatchRows(rows: $rows, search: $search),
			batches: $batches,
			query: $search->query
		);
		$this->logUnionMerged(batches: $batches, rows: $rows);

		return $rows;
	}//end unionAcrossBatches()

	/**
	 * The over-fetched rows of every batch; leaves the sum of the batch totals in unionRowTotal.
	 *
	 * @param MagicUnionBatch $search  The query and text columns of the search.
	 * @param array           $batches The pairs split into batches.
	 *
	 * @return array Raw rows of all batches, unmerged.
	 */
	private function unionRowsOfBatches(MagicUnionBatch $search, array $batches): array {
		$rows  = [];
		$total = 0;
		foreach ($batches as $batch) {
			$batchSearch = new MagicUnionBatch(query: $search->query, registerSchemaPairs: $batch, textColumns: $search->textColumns);
			foreach ($this->unionBatchRows(batch: $batchSearch) as $row) {
				$rows[] = $row;
			}

			$total = $this->unionBatchTotal(sum: $total, batchTotal: $this->requestMemo()->unionRowTotal);
		}

		$this->requestMemo()->unionRowTotal = $total;

		return $rows;
	}//end unionRowsOfBatches()

	/**
	 * Log that a cross-batch union search was merged.
	 *
	 * @param array $batches The pairs split into batches.
	 * @param array $rows    Rows in the merged page.
	 *
	 * @return void
	 */
	private function logUnionMerged(array $batches, array $rows): void {
		$this->logger->debug(
			message: '[MagicMapper] Cross-batch union search merged',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'batchCount' => count($batches),
				'pairCount' => array_sum(array_map('count', $batches)),
				'pageSize' => count($rows),
			]
		);
	}//end logUnionMerged()

	/**
	 * Run one UNION ALL batch and return its raw rows.
	 *
	 * This is the former body of searchAcrossMultipleTablesWithUnion(): it
	 * builds one statement over the pairs it is given, orders it, applies
	 * LIMIT/OFFSET and returns the rows. It returns rows rather than entities
	 * so the caller can merge several batches before paying for conversion.
	 *
	 * The batch asked for its total also counts every row the statement
	 * matches before paging (see unionRowTotal); asked for its page keys
	 * only, it projects the metadata and the order's property columns and
	 * the caller reads the page in full (unionPageInFull()).
	 *
	 * @param MagicUnionBatch $batch The query, the bounded register+schema pairs, the text columns and what to read.
	 *
	 * @return array Raw result rows.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.2
	 */
	private function runUnionBatch(MagicUnionBatch $batch): array {
		// Collect superset of all property columns across all schemas for UNION compatibility.
		// Each SELECT must include the same columns; schemas that lack a column get NULL AS alias.
		$allPropertyColumns = $this->unionPropertyColumns(registerSchemaPairs: $batch->registerSchemaPairs);

		$parts = $this->unionBatchArms(batch: $batch, columns: $allPropertyColumns);
		if (empty($parts) === true) {
			return [];
		}

		$unionSql = $this->unionBatchSelect(batch: $batch, parts: $parts)
			. $this->unionBatchOrderAndPage(batch: $batch, columns: $allPropertyColumns);
		$rows     = $this->executeUnionBatch(batch: $batch, unionSql: $unionSql);

		$this->logUnionBatchDone(armCount: count($parts), rowCount: count($rows));

		return $rows;
	}//end runUnionBatch()

	/**
	 * Log that one UNION batch ran.
	 *
	 * @param int $armCount Arms in the statement.
	 * @param int $rowCount Rows it returned.
	 *
	 * @return void
	 */
	private function logUnionBatchDone(int $armCount, int $rowCount): void {
		$this->logger->debug(
			message: '[MagicMapper] Union batch completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'armCount' => $armCount,
				'rowCount' => $rowCount,
			]
		);
	}//end logUnionBatchDone()

	/**
	 * The SELECT of every register+schema pair of a batch that has a table, with metadata and property columns.
	 *
	 * @param MagicUnionBatch $batch   The batch.
	 * @param array|null      $columns The superset of property columns, or null to read metadata only.
	 *
	 * @return array<int, string> One SQL arm per readable pair.
	 */
	private function unionBatchArms(MagicUnionBatch $batch, ?array $columns): array {
		$projectedColumns = $this->unionBatchProjectedColumns(batch: $batch, columns: $columns);
		$parts            = [];
		foreach ($batch->registerSchemaPairs as $pair) {
			$tableName = $this->unionTableForPair(pair: $pair);
			if ($tableName !== null) {
				$arm = new MagicUnionArm(tableName: $tableName, query: $batch->query, schema: $pair['schema'], register: $pair['register']);
				$arm->allPropertyColumns = ($columns ?? []);
				$arm->metadataOnly       = ($columns === null);
				$arm->projectedColumns   = $projectedColumns;
				$parts[] = $this->buildUnionSelectPart(arm: $arm);
			}
		}

		return $parts;
	}//end unionBatchArms()

	/**
	 * The batch's query with only the orderings on columns it projects: a column of another batch is null in all of its rows.
	 *
	 * @param MagicUnionBatch $batch   The batch.
	 * @param array|null      $columns The superset of property columns.
	 *
	 * @return array
	 */
	private function unionBatchOrderQuery(MagicUnionBatch $batch, ?array $columns): array {
		return (new MagicUnionOrder(isPostgres: false))->orderable(query: $batch->query, columns: ($columns ?? []));
	}//end unionBatchOrderQuery()

	/**
	 * The columns a page-keys-only batch projects (what it is ordered on), or null to project every column.
	 *
	 * Picking the page needs only what it is ordered on; unionPageInFull() reads the page's rows in full.
	 *
	 * @param MagicUnionBatch $batch   The batch.
	 * @param array|null      $columns The superset of property columns.
	 *
	 * @return array|null
	 */
	private function unionBatchProjectedColumns(MagicUnionBatch $batch, ?array $columns): ?array {
		if ($batch->pageKeysOnly !== true || $columns === null) {
			return null;
		}

		$orderQuery = $this->unionBatchOrderQuery(batch: $batch, columns: $columns);
		$orderKeys  = (new MagicUnionOrder(isPostgres: false, textColumns: $batch->textColumns))->keys(query: $orderQuery);
		return self::unionOrderColumns(orderKeys: $orderKeys, columns: $columns);
	}//end unionBatchProjectedColumns()

	/**
	 * The outer SELECT that reads the arms as one derived table, with the pre-paging total when asked for.
	 *
	 * PostgreSQL accepts only output column names in the ORDER BY of a bare
	 * UNION, and the order keys are expressions (LOWER(CAST(...)) for a
	 * case-insensitive sort), so a bare UNION failed there with SQLSTATE
	 * 0A000. Asked for its total, the statement also counts every row the
	 * arms match before LIMIT/OFFSET, in a window on the very WHERE the page
	 * is read with.
	 *
	 * @param MagicUnionBatch    $batch The batch.
	 * @param array<int, string> $parts The arms.
	 *
	 * @return string
	 */
	private function unionBatchSelect(MagicUnionBatch $batch, array $parts): string {
		$total = '';
		if ($batch->withTotal === true) {
			$total = ', COUNT(*) OVER () AS '.self::UNION_TOTAL_COLUMN;
		}

		return 'SELECT unioned.*'.$total.' FROM ('.implode(' UNION ALL ', $parts).') unioned';
	}//end unionBatchSelect()

	/**
	 * The ORDER BY and LIMIT/OFFSET of a batch.
	 *
	 * @param MagicUnionBatch $batch   The batch.
	 * @param array|null      $columns The superset of property columns.
	 *
	 * @return string
	 */
	private function unionBatchOrderAndPage(MagicUnionBatch $batch, ?array $columns): string {
		$orderQuery = $this->unionBatchOrderQuery(batch: $batch, columns: $columns);
		return $this->unionOrderByClause(query: $orderQuery, textColumns: $batch->textColumns)
			. $this->unionPage(query: $batch->query)->limitClause();
	}//end unionBatchOrderAndPage()

	/**
	 * Run a batch's union statement; with the total asked for, the total column is taken off the rows.
	 *
	 * @param MagicUnionBatch $batch    The batch.
	 * @param string          $unionSql The full statement.
	 *
	 * @return array Raw result rows.
	 */
	private function executeUnionBatch(MagicUnionBatch $batch, string $unionSql): array {
		$stmt = $this->db->getQueryBuilder()->getConnection()->prepare($unionSql);
		$stmt->execute();
		$rows = $stmt->fetchAll();
		if ($batch->withTotal === true) {
			$rows = $this->takeUnionRowTotal(rows: $rows, page: $this->unionPage(query: $batch->query));
		}

		return $rows;
	}//end executeUnionBatch()

	/**
	 * Record the window total a single-statement UNION carried and drop it from its rows.
	 *
	 * An empty page carries no window. When it is the first page of a
	 * non-zero size, nothing matched, so the total is 0 and the caller does
	 * not run a second statement to count every table again; an empty later
	 * page leaves the total unknown and the caller counts.
	 *
	 * @param array          $rows The rows, each with the total column.
	 * @param MagicUnionPage $page The page the statement read.
	 *
	 * @return array The rows without it.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 * @spec openspec/specs/upgrade-performance/spec.md
	 */
	private function takeUnionRowTotal(array $rows, MagicUnionPage $page): array {
		if ($rows === []) {
			$this->requestMemo()->unionRowTotal = $page->totalOfShortFirstPage(rowCount: 0);
			return $rows;
		}

		$this->requestMemo()->unionRowTotal = (int)($rows[0][self::UNION_TOTAL_COLUMN] ?? 0);
		foreach (array_keys($rows) as $index) {
			unset($rows[$index][self::UNION_TOTAL_COLUMN]);
		}

		return $rows;
	}//end takeUnionRowTotal()

	/**
	 * The rows of one batch from its first row up to the end of the caller's page.
	 *
	 * Read in statements of at most MAX_PAGE_SIZE rows, so a page past that
	 * bound still sees every row before it. A short statement ends the batch.
	 * The first statement also counts the batch's rows (unionRowTotal).
	 *
	 * @param MagicUnionBatch $batch The search parameters, the batch's register+schema pairs (already
	 *                               bounded by the caller) and the property columns that order as text.
	 *
	 * @return array Raw result rows.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.4
	 */
	private function unionBatchRows(MagicUnionBatch $batch): array {
		$rows = [];
		$this->requestMemo()->unionRowTotal = null;
		foreach ($this->unionPage(query: $batch->query)->batchSteps() as $index => $step) {
			$stepRows = $this->unionStepRows(step: $step, scope: [$batch->registerSchemaPairs, $batch->textColumns, $index === 0]);
			$rows = array_merge($rows, $stepRows);
			if (count($stepRows) < (int)($step['_limit'] ?? 0)) {
				break;
			}
		}

		return $rows;
	}//end unionBatchRows()

	/**
	 * Runs one batch step of a union search.
	 *
	 * @param array $step Batch step query.
	 * @param array $scope Register+schema pairs, text-ordered property columns, and whether this step also counts the total.
	 *
	 * @return array Raw rows of the step.
	 */
	private function unionStepRows(array $step, array $scope): array {
		return $this->runUnionBatch(
			batch: new MagicUnionBatch(
				query: $step,
				registerSchemaPairs: $scope[0],
				textColumns: $scope[1],
				withTotal: $scope[2],
				pageKeysOnly: true
			)
		);
	}//end unionStepRows()

	/**
	 * The running total of a many-batch search after one more batch.
	 *
	 * @param int|null $sum        The total so far, or null once a batch could not tell its own.
	 * @param int|null $batchTotal The batch's total, or null when its first statement did not tell it.
	 *
	 * @return int|null The total so far.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.4
	 */
	private function unionBatchTotal(int|null $sum, int|null $batchTotal): int|null {
		if ($sum === null || $batchTotal === null) {
			return null;
		}

		return ($sum + $batchTotal);
	}//end unionBatchTotal()

	/**
	 * The property columns a union orders on, keyed by column name.
	 *
	 * @param array<int, array{row: string}> $orderKeys The union's order keys, from the query made orderable for the batch.
	 * @param array<string, mixed>           $columns   The batch's property superset.
	 *
	 * @return array<string, true> Column name => true.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.2
	 */
	private static function unionOrderColumns(array $orderKeys, array $columns): array {
		$ordered = [];
		foreach ($orderKeys as $key) {
			if (array_key_exists($key['row'], $columns) === true) {
				$ordered[$key['row']] = true;
			}
		}

		return $ordered;
	}//end unionOrderColumns()

	/**
	 * The page's rows as the wide union would have returned them.
	 *
	 * The page was picked on its keys (runUnionBatch() with pageKeysOnly).
	 * Here the page's rows are read once more, one UNION ALL per batch with
	 * an arm per table of the page narrowed to the page's ids, projecting the
	 * columns those tables have; every row is then rebuilt with its batch's
	 * whole superset in the union's column order, a column its table lacks
	 * as null, and the score the page was ordered on. A batch over the column
	 * budget projected metadata only, so its rows are already whole. A row
	 * gone since the page was picked is left out.
	 *
	 * @param array                         $rows    The page, in order, as picked.
	 * @param array<int, array<int, array>> $batches The register+schema pairs of each batch.
	 * @param array                         $query   Search parameters (the arms' WHERE).
	 *
	 * @return array The page in full.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	private function unionPageInFull(array $rows, array $batches, array $query): array {
		$layout = $this->unionPageLayout(batches: $batches);
		$full   = [];
		foreach ($layout->wantedIds(rows: $rows) as $index => $idsByPair) {
			$full += $this->unionRowsById(layout: $layout, spec: ['ids' => $idsByPair, 'columns' => $layout->columns[$index], 'query' => $query]);
		}

		return $layout->pageInFull(rows: $rows, full: $full);
	}//end unionPageInFull()

	/**
	 * The pairs and property supersets of a union page's batches; a superset over the column budget is null.
	 *
	 * @param array<int, array<int, array>> $batches The register+schema pairs of each batch.
	 *
	 * @return UnionPageLayout The layout.
	 */
	private function unionPageLayout(array $batches): UnionPageLayout {
		$layout = new UnionPageLayout();
		foreach ($batches as $index => $batch) {
			$columns = $this->collectAllPropertyColumns(registerSchemaPairs: $batch);
			if (count($columns) > self::UNION_PROPERTY_COLUMN_BUDGET) {
				$columns = null;
			}

			$layout->columns[$index] = $columns;
			$layout->addPairs(index: $index, batch: $batch);
		}

		return $layout;
	}//end unionPageLayout()

	/**
	 * One batch's rows of a page, read in one UNION ALL with an arm per table of the page.
	 *
	 * Every arm projects the columns any table of the page has (in the
	 * batch's superset order), narrowed to that table's ids of the page; ids
	 * past CATALOGUE_PRIME_CHUNK per table go in a further statement.
	 *
	 * @param UnionPageLayout $layout The page's pairs; it keys every row read.
	 * @param array           $spec   The batch: `ids` (pair key => the page's row ids in its table),
	 *                                `columns` (its property superset), `query` (the arms' WHERE).
	 *
	 * @return array<string, array<string, array>> Pair key => id => row.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	private function unionRowsById(UnionPageLayout $layout, array $spec): array {
		$plan   = $this->unionRoundPlan(layout: $layout, spec: $spec);
		$byPair = [];
		foreach ($plan['rounds'] as $round) {
			foreach ($this->unionRoundRows(plan: $plan, round: $round) as $read) {
				$byPair[$layout->keyOfRow(row: $read)][(string) ($read['_id'] ?? '')] = $read;
			}
		}

		return $byPair;
	}//end unionRowsById()

	/**
	 * The tables, owned columns and id rounds of one union batch.
	 *
	 * @param UnionPageLayout $layout The page's pairs.
	 * @param array           $spec   The batch, as unionRowsById takes it.
	 *
	 * @return array The plan: pairs, columns, query, tables, owned columns and rounds (round => pair key => ids).
	 */
	private function unionRoundPlan(UnionPageLayout $layout, array $spec): array {
		$plan = ['pairs' => $layout->pairs, 'columns' => $spec['columns'], 'query' => $spec['query'], 'tables' => [], 'owned' => [], 'rounds' => []];
		foreach ($spec['ids'] as $key => $ids) {
			$pair = $layout->pairs[$key][0];
			$plan['tables'][$key] = $this->getTableNameForRegisterSchema(register: $pair['register'], schema: $pair['schema']);
			$plan['owned']       += $this->ownedUnionColumns(tableName: $plan['tables'][$key], columns: $spec['columns']);
			foreach (array_chunk(array_values(array_unique($ids)), self::CATALOGUE_PRIME_CHUNK) as $round => $chunk) {
				$plan['rounds'][$round][$key] = $chunk;
			}
		}

		return $plan;
	}//end unionRoundPlan()

	/**
	 * The batch's superset columns a table has.
	 *
	 * @param string               $tableName The table.
	 * @param array<string, mixed> $columns   The batch's property superset.
	 *
	 * @return array<string, bool> Column name => true.
	 */
	private function ownedUnionColumns(string $tableName, array $columns): array {
		$tableColumns = $this->tableColumnSet(tableName: $tableName);
		$owned        = [];
		foreach (array_keys($columns) as $columnName) {
			if (isset($tableColumns[strtolower((string) $columnName)]) === true) {
				$owned[(string) $columnName] = true;
			}
		}

		return $owned;
	}//end ownedUnionColumns()

	/**
	 * Read one round of a union batch: one UNION ALL with an arm per table.
	 *
	 * @param array $plan  The batch plan.
	 * @param array $round Pair key => the round's ids.
	 *
	 * @return array The rows read.
	 */
	private function unionRoundRows(array $plan, array $round): array {
		$parts = [];
		foreach ($round as $key => $chunk) {
			$parts[] = $this->buildUnionSelectPart(arm: $this->unionArm(plan: $plan, slot: ['key' => $key, 'ids' => $chunk]));
		}

		$stmt = $this->db->getQueryBuilder()->getConnection()->prepare(implode(' UNION ALL ', $parts));
		$stmt->execute();
		return $stmt->fetchAll();
	}//end unionRoundRows()

	/**
	 * The union arm of one table of a round.
	 *
	 * @param array $plan The batch plan.
	 * @param array $slot The pair `key` and its `ids` in this round.
	 *
	 * @return MagicUnionArm The arm.
	 */
	private function unionArm(array $plan, array $slot): MagicUnionArm {
		$pair = $plan['pairs'][$slot['key']][0];
		$arm  = new MagicUnionArm(tableName: $plan['tables'][$slot['key']], query: $plan['query'], schema: $pair['schema'], register: $pair['register']);
		$arm->allPropertyColumns = $plan['columns'];
		$arm->projectedColumns   = $plan['owned'];
		$arm->onlyIds            = $slot['ids'];
		return $arm;
	}//end unionArm()


	/**
	 * The property column superset every union arm projects, or null for a
	 * metadata-only projection.
	 *
	 * Postgres caps a SELECT target list at 1664 entries. Each UNION arm
	 * projects ~30 metadata columns plus this property superset, so with
	 * many schemas the superset alone blows the cap (SQLSTATE 54011) and
	 * the entire cross-schema search fails — e.g. the unified-search
	 * provider returns nothing. When the superset is too large, fall back
	 * to a metadata-only projection: each arm projects only the constant
	 * `_`-prefixed metadata columns (uuid / name / description / summary /
	 * register / schema / …), which is enough to build a result row. The
	 * search term still matches each table's OWN property columns in the
	 * WHERE/score clauses (see buildUnionSelectPart); a caller needing full
	 * property values re-hydrates by id.
	 *
	 * @param array $registerSchemaPairs The register+schema pairs of the batch.
	 *
	 * @return array<string, string>|null Column name => property name, or null when over budget.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function unionPropertyColumns(array $registerSchemaPairs): ?array {
		$allPropertyColumns = $this->collectAllPropertyColumns(registerSchemaPairs: $registerSchemaPairs);
		if (count($allPropertyColumns) <= self::UNION_PROPERTY_COLUMN_BUDGET) {
			return $allPropertyColumns;
		}

		$this->logger->warning(
			message: '[MagicMapper] Cross-schema property superset exceeds the column budget; using metadata-only projection',
			context: ['file' => __FILE__, 'line' => __LINE__, 'budget' => self::UNION_PROPERTY_COLUMN_BUDGET, 'schemaCount' => count($registerSchemaPairs)]
		);

		return null;
	}//end unionPropertyColumns()

	/**
	 * The magic table a union arm reads for one register+schema pair.
	 *
	 * A missing table is created when magic mapping is enabled for the schema;
	 * otherwise the pair is skipped.
	 *
	 * @param array $pair The pair, with 'register' and 'schema'.
	 *
	 * @return string|null The table name, or null to skip the pair.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function unionTableForPair(array $pair): ?string {
		['register' => $register, 'schema' => $schema] = ($pair + ['register' => null, 'schema' => null]);

		if ($register === null || $schema === null) {
			return null;
		}

		if ($this->tableAvailableForCrossSearch(register: $register, schema: $schema) === false) {
			return null;
		}

		return $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
	}//end unionTableForPair()

	/**
	 * Create the missing table of a pair for a cross-table search when magic mapping is enabled for its schema.
	 *
	 * @param Register $register The register
	 * @param Schema   $schema   The schema
	 *
	 * @return bool Whether the table was created; false when magic mapping is not enabled.
	 */
	private function createdForCrossSearch(Register $register, Schema $schema): bool {
		$isMagicEnabled = $register->isMagicMappingEnabledForSchema(schemaId: $schema->getId(), schemaSlug: $schema->getSlug());
		if ($isMagicEnabled !== true) {
			return false;
		}

		$this->logger->debug(
			message: '[MagicMapper] Register+schema table does not exist but magic mapping enabled, creating table for cross-search',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$this->tableIds(register: $register, schema: $schema)]
		);
		$this->ensureTableForRegisterSchema(register: $register, schema: $schema);

		return true;
	}//end createdForCrossSearch()

	/**
	 * Whether the table of a pair exists, or was created because magic mapping is enabled for its schema.
	 *
	 * @param Register $register The register
	 * @param Schema   $schema   The schema
	 *
	 * @return bool
	 */
	private function tableAvailableForCrossSearch(Register $register, Schema $schema): bool {
		return $this->existsTableForRegisterSchema(register: $register, schema: $schema) === true
			|| $this->createdForCrossSearch(register: $register, schema: $schema) === true;
	}//end tableAvailableForCrossSearch()

	/**
	 * The ORDER BY clause of a union: the _order parameter, or search score.
	 *
	 * The keys come from buildUnionOrderKeys() so that the PHP-side merge of
	 * several batches sorts on exactly what the SQL sorts on.
	 *
	 * @param array $query Search parameters.
	 * @param array<string> $textColumns The property columns that order as text.
	 *
	 * @return string The clause, with a leading space.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function unionOrderByClause(array $query, array $textColumns = []): string {
		$isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;

		$orderClauses = [];
		foreach ($this->buildUnionOrderKeys(query: $query, isPostgres: $isPostgres, textColumns: $textColumns) as $orderKey) {
			$orderClauses[] = $orderKey['sql'] . ' ' . $orderKey['dir'];
		}

		return ' ORDER BY ' . implode(', ', $orderClauses);
	}//end unionOrderByClause()

	/**
	 * Resolve the ORDER BY keys for a cross-schema UNION search.
	 *
	 * Returns one entry per key, in order, each carrying the SQL expression to
	 * put in the statement and the plain row key to read when the same order
	 * has to be reproduced in PHP across batches. The list is never empty: the
	 * uuid tiebreaker always closes it, because LIMIT/OFFSET over an unordered
	 * UNION returns a different page each time it runs.
	 *
	 * @param array $query      Search parameters.
	 * @param bool  $isPostgres Whether the platform is PostgreSQL (identifier quoting).
	 * @param array<string> $textColumns The property columns that order as text.
	 *
	 * @return array<int, array{row: string, sql: string, dir: string, fold?: bool}> Ordered sort keys.
	 *
	 */
	private function buildUnionOrderKeys(array $query, bool $isPostgres, array $textColumns = []): array {
		return (new MagicUnionOrder(isPostgres: $isPostgres, textColumns: $textColumns))->keys(query: $query);
	}//end buildUnionOrderKeys()

	/**
	 * The per-batch query: page one, wide enough to cover the caller's page.
	 *
	 * @param array $query Search parameters.
	 *
	 * @return array The query to run per batch.
	 */
	private function buildUnionBatchQuery(array $query): array {
		return $this->unionPage(query: $query)->batchQuery();
	}//end buildUnionBatchQuery()

	/**
	 * Merge the rows of several UNION batches into one page.
	 *
	 * Sorts on the SQL's own order keys and then takes the caller's page from
	 * the merged set, which is the whole point of the batching: the page has
	 * to be the search's page, not the first batch's.
	 *
	 * @param array           $rows   Rows from every batch, in batch order.
	 * @param MagicUnionBatch $search The caller's search parameters (offset and limit) and the property
	 *                                columns that order as text.
	 *
	 * @return array The merged page.
	 */
	private function mergeUnionBatchRows(array $rows, MagicUnionBatch $search): array {
		$order = new MagicUnionOrder(isPostgres: $this->isPostgresPlatform(), textColumns: $search->textColumns);

		return $this->unionPage(query: $search->query)->cut(rows: $order->sorted(rows: $rows, orderKeys: $order->keys(query: $search->query)));
	}//end mergeUnionBatchRows()

	/**
	 * The page of a union search.
	 *
	 * @param array $query Search parameters.
	 *
	 * @return MagicUnionPage The page.
	 */
	private function unionPage(array $query): MagicUnionPage {
		return new MagicUnionPage(query: $query, maxSize: self::MAX_PAGE_SIZE);
	}//end unionPage()

	/**
	 * Convert raw UNION rows to ObjectEntity objects.
	 *
	 * @param array $rows Raw result rows.
	 *
	 * @return array Array of ObjectEntity objects.
	 */
	private function convertUnionRowsToEntities(array $rows): array {
		$results = [];
		foreach ($rows as $row) {
			$entity = $this->entityOfUnionRow(row: $row);
			if ($entity !== null) {
				$results[] = $entity;
			}
		}

		$this->logger->debug(
			message: '[MagicMapper] Union search completed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'resultCount' => count($results)]
		);

		return $results;
	}//end convertUnionRowsToEntities()

	/**
	 * The entity of one raw UNION row, or null when it cannot be converted (a warning is logged).
	 *
	 * @param array $row The raw row
	 *
	 * @return ObjectEntity|null
	 */
	private function entityOfUnionRow(array $row): ?ObjectEntity {
		try {
			return $this->convertUnionRowToObjectEntity(row: $row);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to convert union row to entity',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end entityOfUnionRow()

	/**
	 * Build the SELECT of one UNION ALL arm.
	 *
	 * Every arm must project identical columns in the same order: the metadata
	 * columns, the superset of property columns across all arms (absent ones as
	 * typed NULLs, present ones cast to text so the same column from two
	 * schemas stays type-compatible), the arm's register and schema ids, and a
	 * search score.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return string SQL SELECT statement.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function buildUnionSelectPart(MagicUnionArm $arm): string {
		$arm->isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;

		$fullTableName = $this->getFullTableName(tableName: $arm->tableName);
		$selectSql     = 'SELECT ' . implode(', ', $this->unionSelectColumns(arm: $arm)) . " FROM {$fullTableName}";

		$whereClauses = $this->unionArmWhereClauses(arm: $arm);
		if ($arm->onlyIds !== null) {
			$whereClauses[] = '_id IN (' . implode(', ', array_map('intval', $arm->onlyIds)) . ')';
		}

		if (empty($whereClauses) === false) {
			$selectSql .= ' WHERE ' . implode(' AND ', $whereClauses);
		}

		return $selectSql;
	}//end buildUnionSelectPart()

	/**
	 * The select list of one UNION arm: metadata, properties, the ids of the pair and the search score.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return array<int, string> The select expressions, in column order.
	 */
	private function unionSelectColumns(MagicUnionArm $arm): array {
		return array_merge(
			$this->unionMetadataSelect(arm: $arm),
			$this->unionPropertySelect(arm: $arm),
			[
				"'{$arm->register->getId()}' AS _union_register_id",
				"'{$arm->schema->getId()}' AS _union_schema_id",
				$this->unionSearchScore(arm: $arm),
			]
		);
	}//end unionSelectColumns()

	/**
	 * The metadata columns of a UNION arm, as text, or as typed NULLs for the
	 * newer metadata columns (such as `_tmlo`) an older table lacks.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return array<int, string> The select expressions.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function unionMetadataSelect(MagicUnionArm $arm): array {
		$selectColumns = [];
		foreach (array_keys(MagicMetadataColumns::all()) as $metaCol) {
			if ($this->columnExistsInTable(tableName: $arm->tableName, columnName: $metaCol) === true) {
				$selectColumns[] = $arm->castAsText(column: $metaCol);
				continue;
			}

			$selectColumns[] = $arm->nullAs(column: $metaCol);
		}

		return $selectColumns;
	}//end unionMetadataSelect()

	/**
	 * The property columns of a UNION arm, and the ones its table has.
	 *
	 * A metadata-only arm projects no property columns (that superset is what
	 * trips PostgreSQL's 1664-column cap) but still resolves its own table's
	 * property columns, which the search terms and score are matched against.
	 *
	 * @param MagicUnionArm $arm The arm; its existingColumns are filled.
	 *
	 * @return array<int, string> The select expressions.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function unionPropertySelect(MagicUnionArm $arm): array {
		$arm->existingColumns = [];
		if ($arm->metadataOnly === true) {
			$arm->existingColumns = $this->unionOwnColumns(arm: $arm);
			return [];
		}

		$tableColumns = $this->tableColumnSet(tableName: $arm->tableName);
		foreach (array_keys($arm->allPropertyColumns) as $columnName) {
			if (isset($tableColumns[strtolower((string) $columnName)]) === true) {
				$arm->existingColumns[] = (string) $columnName;
			}
		}

		return $this->unionProjectedSelect(arm: $arm, tableColumns: $tableColumns);
	}//end unionPropertySelect()

	/**
	 * The select expression of every projected property column of a UNION arm.
	 *
	 * A column the table has is cast to text; one it lacks is selected as NULL.
	 *
	 * @param MagicUnionArm       $arm          The arm.
	 * @param array<string, bool> $tableColumns The lower-cased columns the arm's table has.
	 *
	 * @return array<int, string> The select expressions.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function unionProjectedSelect(MagicUnionArm $arm, array $tableColumns): array {
		$selectColumns = [];
		foreach (array_keys($arm->allPropertyColumns) as $columnName) {
			$columnName = (string) $columnName;
			if ($arm->projectedColumns !== null && isset($arm->projectedColumns[$columnName]) === false) {
				continue;
			}

			$quotedCol = $this->quoteIdentifier(name: $columnName, isPostgres: $arm->isPostgres);
			$selectColumns[] = $arm->nullAs(column: $quotedCol);
			if (isset($tableColumns[strtolower($columnName)]) === true) {
				$selectColumns[array_key_last($selectColumns)] = $arm->castAsText(column: $quotedCol);
			}
		}

		return $selectColumns;
	}//end unionProjectedSelect()

	/**
	 * The columns a table has, lower-cased, as a set; empty when the catalogue cannot be read.
	 *
	 * The same answer columnExistsInTable() gives per column, read once per
	 * table: a union arm asks it for every column of a superset that can run
	 * to hundreds of columns.
	 *
	 * @param string $tableName The table name (with or without the prefix).
	 *
	 * @return array<string, bool> Column name => true.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.1
	 */
	private function tableColumnSet(string $tableName): array {
		try {
			return (self::$columnExistsCache[$this->loadTableColumnCache(tableName: $tableName)] ?? []);
		} catch (\Exception $e) {
			$this->logTableFailure(tableName: $tableName, error: $e);
			return [];
		}
	}//end tableColumnSet()

	/**
	 * Log a failed table operation at the level its caller chose to survive it.
	 *
	 * @param string    $tableName The table involved.
	 * @param Exception $error     What went wrong.
	 *
	 * @return void
	 */
	private function logTableFailure(string $tableName, Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to check column existence',
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, 'error' => $error->getMessage()]
		);
	}//end logTableFailure()

	/**
	 * The columns of the arm's own schema that its table has.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return array<int, string> The column names.
	 */
	private function unionOwnColumns(MagicUnionArm $arm): array {
		$columns = [];
		foreach (array_keys($arm->schema->getProperties()) as $ownProperty) {
			$ownColumn = $this->sanitizeColumnName(name: $ownProperty);
			if ($this->columnExistsInTable(tableName: $arm->tableName, columnName: $ownColumn) === true) {
				$columns[] = $ownColumn;
			}
		}

		return $columns;
	}//end unionOwnColumns()

	/**
	 * The `_search_score` column of a UNION arm.
	 *
	 * With a search term, each string or text property column this table has
	 * is scored: pg_trgm similarity() on PostgreSQL with the extension, ILIKE
	 * on PostgreSQL without it, LIKE on MariaDB/MySQL; the arm scores the
	 * greatest of them. Columns from other schemas are NULL in this arm and
	 * cannot be scored. Without a term, or without scorable columns, it is 0.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return string The select expression.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function unionSearchScore(MagicUnionArm $arm): string {
		$searchTerm = $arm->query['_search'] ?? '';
		$schemaProps = $arm->schema->getProperties();
		if (empty($searchTerm) === true || empty($schemaProps) === true) {
			return '0 AS _search_score';
		}

		$score = $this->unionScorer(arm: $arm, searchTerm: $searchTerm);

		$scores = array_map(
			fn (string $columnName): string => $score->ofColumn(column: $this->quoteIdentifier(name: $columnName, isPostgres: $arm->isPostgres)),
			array_values($this->unionScorableColumns(arm: $arm))
		);

		return $score->greatest(scores: $scores);
	}//end unionSearchScore()

	/**
	 * The scorer of one UNION arm for a search term.
	 *
	 * @param MagicUnionArm $arm        The arm.
	 * @param mixed         $searchTerm The raw search term.
	 *
	 * @return MagicUnionScore The scorer.
	 */
	private function unionScorer(MagicUnionArm $arm, mixed $searchTerm): MagicUnionScore {
		// The connection quote() adds the quotes itself.
		return new MagicUnionScore(
			quotedTerm: $this->db->getQueryBuilder()->getConnection()->quote($searchTerm),
			isPostgres: $arm->isPostgres,
			hasTrgm: $this->hasPgTrgmExtension()
		);
	}//end unionScorer()

	/**
	 * The string and text columns of the arm's schema that its table has.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return array<int, string> The column names.
	 */
	private function unionScorableColumns(MagicUnionArm $arm): array {
		$columns = [];
		foreach ($arm->schema->getProperties() as $propName => $propDef) {
			$columnName = $this->sanitizeColumnName(name: $propName);
			if (in_array($propDef['type'] ?? 'string', ['string', 'text'], true) === true
				&& $this->columnExistsInTable(tableName: $arm->tableName, columnName: $columnName) === true
			) {
				$columns[] = $columnName;
			}
		}

		return $columns;
	}//end unionScorableColumns()

	/**
	 * The WHERE conditions of a UNION arm, from the shared filter builder that
	 * search, count and facets all use.
	 *
	 * The `@self.schema` filter is scoped to this arm's schema: the incoming
	 * allow-list (every searchable schema) is redundant on an arm that reads
	 * one schema's table, and trips the 1000-element IN-list cap. The register
	 * goes with the question, so the organisation boundary widens by a shared
	 * master data holder here the same way it does on the single-table path.
	 *
	 * @param MagicUnionArm $arm The arm.
	 *
	 * @return array<int, string> The conditions.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function unionArmWhereClauses(MagicUnionArm $arm): array {
		$armQuery = $arm->query;
		if (isset($armQuery['@self']) === true && is_array($armQuery['@self']) === true
			&& array_key_exists('schema', $armQuery['@self']) === true
		) {
			$armQuery['@self']['schema'] = $arm->schema->getId();
		}

		$table   = new MagicReadTable(schema: $arm->schema, registerId: $arm->register->getId(), tableName: $arm->tableName);
		$request = new WhereClauseRequest(query: $armQuery, table: $table, existingColumns: $arm->existingColumns);
		return $this->slots()->searchHandler->buildWhereClause(request: $request);
	}//end unionArmWhereClauses()

	/**
	 * Collect the superset of all sanitized property column names across schemas.
	 *
	 * For UNION queries, all SELECTs must have the same columns.
	 * This method collects all unique property columns from all schemas
	 * so that each SELECT can include them (real column or NULL AS alias).
	 *
	 * @param array $registerSchemaPairs Array of register+schema pairs.
	 *
	 * @return array Associative array of sanitized_column_name => original_property_name.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaConfigurationEntry is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function collectAllPropertyColumns(array $registerSchemaPairs): array {
		$allColumns = [];
		foreach ($registerSchemaPairs as $pair) {
			// Only the first mapping for each column name is kept.
			$allColumns += $this->pairPropertyColumns(pair: $pair);
		}

		return $allColumns;
	}//end collectAllPropertyColumns()

	/**
	 * The sanitized property column names one register+schema pair declares.
	 *
	 * @param array $pair A register+schema pair.
	 *
	 * @return array Associative array of sanitized_column_name => original_property_name.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaConfigurationEntry is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function pairPropertyColumns(array $pair): array {
		$columns = [];
		foreach ($this->schemaProperties(pair: $pair) as $propertyName => $propertyConfig) {
			if (SchemaConfigurationEntry::matches(name: $propertyName, config: $propertyConfig) === false && is_array($propertyConfig) === true) {
				$columns += [$this->sanitizeColumnName(name: $propertyName) => $propertyName];
			}
		}

		return $columns;
	}//end pairPropertyColumns()

	/**
	 * The property map of a pair's schema; empty when the pair has no schema or its properties are not a map.
	 *
	 * @param array $pair A register+schema pair.
	 *
	 * @return array The schema's properties.
	 */
	private function schemaProperties(array $pair): array {
		$schema = ($pair['schema'] ?? null);
		if ($schema === null) {
			return [];
		}

		$properties = ($schema->getProperties() ?? []);
		if (is_array($properties) === false) {
			return [];
		}

		return $properties;
	}//end schemaProperties()

	/**
	 * The property columns of a cross-schema search that hold text in every schema declaring them.
	 *
	 * Such a column orders case-insensitively in the union, as a text property
	 * does in a single-schema search. A column that is a number, a date or a
	 * translatable map in any schema of the search keeps its native order,
	 * since LOWER() on it would order digits as text.
	 *
	 * @param array $registerSchemaPairs The register+schema pairs of the search.
	 *
	 * @return array<int, string> The text columns.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaConfigurationEntry is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function unionTextColumns(array $registerSchemaPairs): array {
		$isText = [];
		foreach ($registerSchemaPairs as $pair) {
			foreach ($this->pairPropertyConfigs(pair: $pair) as $propertyName => $propertyConfig) {
				$column = $this->sanitizeColumnName(name: (string) $propertyName);
				$isText[$column] = (($isText[$column] ?? true) && self::isUnionTextProperty(propertyConfig: $propertyConfig));
			}
		}

		return array_keys(array_filter($isText));
	}//end unionTextColumns()

	/**
	 * The real property definitions of a pair's schema.
	 *
	 * @param array<string,mixed> $pair The register and schema pair.
	 *
	 * @return array The property definitions keyed by property name.
	 */
	private function pairPropertyConfigs(array $pair): array {
		return $this->unionPropertyConfigs(schema: ($pair['schema'] ?? null));
	}//end pairPropertyConfigs()

	/**
	 * The real property definitions of a schema, without configuration entries.
	 *
	 * @param mixed $schema The schema, or null when the pair has none.
	 *
	 * @return array The property definitions keyed by property name.
	 */
	private function unionPropertyConfigs(mixed $schema): array {
		$properties = $schema?->getProperties();
		if (is_array($properties) === false) {
			return [];
		}

		return array_filter(
			$properties,
			static fn ($config, $name): bool => is_array($config) === true
				&& SchemaConfigurationEntry::matches(name: $name, config: $config) === false,
			ARRAY_FILTER_USE_BOTH
		);
	}//end unionPropertyConfigs()

	/**
	 * Whether a property orders as text: a string that is not a date and not translatable.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 */
	private static function isUnionTextProperty(array $propertyConfig): bool {
		return (($propertyConfig['type'] ?? 'string') === 'string') && self::isLiteralText(propertyConfig: $propertyConfig);
	}//end isUnionTextProperty()

	/**
	 * Whether a property is neither a date format nor translatable, so its text is stored as written.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private static function isLiteralText(array $propertyConfig): bool {
		return in_array($propertyConfig['format'] ?? null, ['date', 'date-time'], true) === false
			&& ($propertyConfig['translatable'] ?? false) !== true;
	}//end isLiteralText()

	/**
	 * Convert UNION query row to ObjectEntity.
	 *
	 * @param array $row Database row from UNION query.
	 *
	 * @return ObjectEntity|null ObjectEntity or null if conversion fails.
	 */
	private function convertUnionRowToObjectEntity(array $row): ?ObjectEntity {
		$searchScore = $row['_search_score'] ?? null;

		try {
			$entity = $this->convertUnionRowEntity(row: $row);
			$this->applyUnionScore(entity: $entity, score: $searchScore);
			return $entity;
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to convert union row',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end convertUnionRowToObjectEntity()

	/**
	 * Resolve a UNION row's register and schema and convert it, or null when the row names none.
	 *
	 * @param array $row The UNION row, still carrying its _union_* metadata columns.
	 *
	 * @return ObjectEntity|null The converted object.
	 */
	private function convertUnionRowEntity(array $row): ?ObjectEntity {
		['_union_register_id' => $registerId, '_union_schema_id' => $schemaId] = ($row + ['_union_register_id' => null, '_union_schema_id' => null]);
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		// Remove metadata columns before converting to ObjectEntity.
		unset($row['_union_register_id'], $row['_union_schema_id'], $row['_search_score']);

		$register = $this->registerMapper->find((int)$registerId, _multitenancy: false, _rbac: false);
		$schema   = $this->schemaMapper->find((int)$schemaId, _multitenancy: false, _rbac: false);

		return $this->convertRowToObjectEntity(row: $row, _register: $register, _schema: $schema);
	}//end convertUnionRowEntity()

	/**
	 * Set the relevance from the UNION search score (a 0-1 similarity, stored as a percentage).
	 *
	 * @param ObjectEntity|null $entity The converted object, if any.
	 * @param mixed             $score  The row's _search_score.
	 *
	 * @return void
	 */
	private function applyUnionScore(?ObjectEntity $entity, mixed $score): void {
		if ($entity !== null && $score !== null) {
			$entity->setRelevance(round((float)$score * 100.0));
		}
	}//end applyUnionScore()

	/**
	 * Search across multiple tables sequentially (FALLBACK).
	 *
	 * This is the original implementation - slower but more flexible.
	 *
	 * Paging is applied ONCE, to the merged result. Each table is asked for
	 * its first `offset + limit` rows, the tables are merged and ordered, and
	 * only then is the page cut. Passing `_offset` to every table made each
	 * one skip that many rows on its own, so later pages lost rows and pages
	 * ran up to limit x tables.
	 *
	 * The merged rows are ordered exactly as the UNION path orders them: the
	 * requested `_order`, else the search score, closed by the uuid. Joining
	 * the tables one after the other gave the same question a different
	 * order, and a different page 2, depending on the path that ran.
	 *
	 * A numeric `_limit` is bounded by MAX_PAGE_SIZE, as on the UNION path;
	 * only `_limit=false` asks for every row.
	 *
	 * @param array $query Search parameters.
	 * @param array $registerSchemaPairs Array of register+schema pairs.
	 *
	 * @return array Array of ObjectEntity objects.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-list-page-size-is-bounded-by-a-hard-maximum
	 * @spec openspec/specs/objects-crud/spec.md#requirement-limit-supports-an-explicit-unlimited-value
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
	 */
	private function searchAcrossMultipleTablesSequential(array $query, array $registerSchemaPairs): array {
		// Each table answers the merged question's first `offset + limit` rows,
		// the same over-fetch buildUnionBatchQuery() uses for UNION batches.
		$pageQuery = $this->boundedPageQuery(query: $query);
		$query = $this->buildUnionBatchQuery(query: $pageQuery);

		// Every table is asked for its rows in the UNION path's order, closed by
		// the uuid; on its own default (`_id`) a table's first `offset + limit`
		// rows are not the ones the merged page needs.
		$order = new MagicSequentialOrder(query: $pageQuery);
		$query['_order'] = $order->tableOrder();

		// Order the merged rows on the same keys, with the same comparator, as
		// the UNION path merges its batches; a search term orders by score.
		$merged = $order->sorted(results: $this->searchEachPair(query: $query, pairs: $registerSchemaPairs));

		// The caller's page, cut once from the merged rows.
		$page = $this->pageOfRows(rows: $merged, pageQuery: $pageQuery);
		$this->logCrossTableSearch(tables: count($registerSchemaPairs), results: count($page));

		return $page;
	}//end searchAcrossMultipleTablesSequential()

	/**
	 * Ask every register+schema table for its rows, one after the other.
	 *
	 * @param array $query The per-table query.
	 * @param array $pairs The register+schema pairs to search.
	 *
	 * @return array The rows of every table, unsorted.
	 */
	private function searchEachPair(array $query, array $pairs): array {
		$allResults = [];
		foreach ($pairs as $pair) {
			$allResults = array_merge($allResults, $this->searchSequentialPair(query: $query, pair: $pair));
		}

		$this->logger->debug(
			message: '[MagicMapper] Sequential search completed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'totalResults' => count($allResults)]
		);

		return $allResults;
	}//end searchEachPair()

	/**
	 * Cut the caller's page out of the merged rows.
	 *
	 * @param array $rows      The merged, ordered rows.
	 * @param array $pageQuery The query carrying _offset and _limit.
	 *
	 * @return array The page.
	 */
	private function pageOfRows(array $rows, array $pageQuery): array {
		return array_slice(
			$rows,
			max(0, (int)($pageQuery['_offset'] ?? 0)),
			QueryLimit::normalise($pageQuery['_limit'] ?? null)
		);
	}//end pageOfRows()

	/**
	 * Log that a cross-table search finished.
	 *
	 * @param int $tables  How many tables were searched.
	 * @param int $results How many rows the page holds.
	 *
	 * @return void
	 */
	private function logCrossTableSearch(int $tables, int $results): void {
		$this->logger->debug(
			message: '[MagicMapper] Cross-table search completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableCount' => $tables,
				'resultCount' => $results,
			]
		);
	}//end logCrossTableSearch()

	/**
	 * The query with a numeric `_limit` reduced to MAX_PAGE_SIZE.
	 *
	 * @param array $query Search parameters.
	 *
	 * @return array The query; an unlimited one is returned as it came.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-list-page-size-is-bounded-by-a-hard-maximum
	 */
	private function boundedPageQuery(array $query): array {
		$limit = QueryLimit::normalise($query['_limit'] ?? null);
		if ($limit !== null) {
			$query['_limit'] = min($limit, self::MAX_PAGE_SIZE);
		}

		return $query;
	}//end boundedPageQuery()

	/**
	 * The rows one register+schema pair contributes to a sequential search.
	 *
	 * An invalid pair, or a table whose search fails, is logged and
	 * contributes no rows, so the other tables still answer.
	 *
	 * @param array $query The per-table query.
	 * @param array $pair  The register+schema pair.
	 *
	 * @return ObjectEntity[] The table's rows, tagged with their register and schema.
	 */
	private function searchSequentialPair(array $query, array $pair): array {
		if ($this->pairParts(pair: $pair) === null) {
			$this->logInvalidPair(pair: $pair);
			return [];
		}

		try {
			return $this->searchSequentialTable(query: $query, pair: $pair);
		} catch (Exception $e) {
			$this->logTableSearchFailure(pair: $pair, error: $e);
			return [];
		}
	}//end searchSequentialPair()

	/**
	 * Log that a register+schema pair of a cross-table search is incomplete.
	 *
	 * @param array $pair The incomplete pair
	 *
	 * @return void
	 */
	private function logInvalidPair(array $pair): void {
		$this->logger->warning(
			message: '[MagicMapper] Invalid register+schema pair in cross-table search',
			context: ['file' => __FILE__, 'line' => __LINE__, 'pair' => $pair]
		);
	}//end logInvalidPair()

	/**
	 * Log that the search of one register+schema table failed.
	 *
	 * @param array      $pair  The register+schema pair, both set
	 * @param \Exception $error The failure
	 *
	 * @return void
	 */
	private function logTableSearchFailure(array $pair, \Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Failed to search in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				...$this->tableIds(register: $pair['register'], schema: $pair['schema']),
				'error' => $error->getMessage(),
			]
		);
	}//end logTableSearchFailure()

	/**
	 * Search one register+schema table and tag its rows with that pair.
	 *
	 * @param array $query The per-table query.
	 * @param array $pair  The register+schema pair, both set.
	 *
	 * @return ObjectEntity[] The table's rows.
	 */
	private function searchSequentialTable(array $query, array $pair): array {
		$register = $pair['register'];
		$schema   = $pair['schema'];

		$this->logger->debug(
			message: '[MagicMapper] Searching table (sequential)',
			context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schema->getId()]
		);

		$results = $this->searchObjectsInRegisterSchemaTable(
			table: new RegisterSchema(register: $register, schema: $schema),
			query: $query
		);
		$this->logTableSearchCompleted(schema: $schema, resultCount: count($results));

		return $this->taggedWithPair(rows: $results, pair: $pair);
	}//end searchSequentialTable()

	/**
	 * Add the schema and register of a pair to each row, for context.
	 *
	 * @param array $rows The rows
	 * @param array $pair The register+schema pair, both set
	 *
	 * @return ObjectEntity[]
	 */
	private function taggedWithPair(array $rows, array $pair): array {
		foreach ($rows as $row) {
			$row->setSchema((string)$pair['schema']->getId());
			$row->setRegister((string)$pair['register']->getId());
		}

		return $rows;
	}//end taggedWithPair()

	/**
	 * Log that the search of one table completed, with its result count.
	 *
	 * @param Schema $schema      The searched schema
	 * @param int    $resultCount The number of rows found
	 *
	 * @return void
	 */
	private function logTableSearchCompleted(Schema $schema, int $resultCount): void {
		$this->logger->debug(
			message: '[MagicMapper] Table search completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $schema->getId(),
				'schemaTitle' => $schema->getTitle(),
				'resultCount' => $resultCount,
			]
		);
	}//end logTableSearchCompleted()

	/**
	 * Get cache key for register+schema combination
	 *
	 * @param int $registerId The register ID
	 * @param int $schemaId The schema ID
	 *
	 * @return string Cache key for the combination
	 */
	#[\Override]
	public function getCacheKey(int $registerId, int $schemaId): string {
		return $registerId . '_' . $schemaId;
	}//end getCacheKey()

	/**
	 * Check if table exists in database (bypassing cache)
	 *
	 * Uses Nextcloud 32+ compatible API for checking table existence.
	 *
	 * @param string $tableName The table name to check
	 *
	 * @return bool True if table exists in database
	 */
	#[\Override]
	public function checkTableExistsInDatabase(string $tableName): bool {
		if (isset($this->requestMemo()->tableExists[$tableName]) === true) {
			return $this->requestMemo()->tableExists[$tableName];
		}

		if ($this->catalogue()->get(kind: 'exists', table: $tableName) === true) {
			$this->requestMemo()->tableExists[$tableName] = true;
			return true;
		}

		$exists = $this->probeTableExistsInDatabase(tableName: $tableName);

		// Only a POSITIVE answer is memoised. A negative one can legitimately
		// become positive within the request — ensureTableExists() creates the
		// table and then writes to it — and caching "no" would make that write
		// fail against a table that now exists.
		if ($exists === true) {
			$this->requestMemo()->tableExists[$tableName] = true;
			$this->catalogue()->set(kind: 'exists', table: $tableName, value: true);
		}

		return $exists;
	}//end checkTableExistsInDatabase()

	/**
	 * Ask the database whether a table exists, without memoisation.
	 *
	 * @param string $tableName The table name to check.
	 *
	 * @return boolean True if the table exists.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function probeTableExistsInDatabase(string $tableName): bool {
		try {
			\OCA\OpenRegister\Service\WritePhase::count(event: 'tableExists.probe');

			// Check if table exists in information_schema.
			// NOTE: We use raw SQL here because information_schema is a system table.
			$fullTableName = $this->getFullTableName(tableName: $tableName);
			if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
				return (new SqliteCatalogue(db: $this->db))->tableExists(fullTableName: $fullTableName);
			}

			return $this->informationSchemaHasTable(fullTableName: $fullTableName);
		} catch (Exception $e) {
			// Table doesn't exist or query failed.
			$this->logTableProbeFailure(tableName: $tableName, error: $e);

			return false;
		}//end try
	}//end probeTableExistsInDatabase()

	/**
	 * Ask information_schema whether the fully qualified table exists.
	 *
	 * @param string $fullTableName The prefixed table name.
	 *
	 * @return boolean True if the table exists.
	 */
	private function informationSchemaHasTable(string $fullTableName): bool {
		// Get database platform to use correct schema check.
		// MySQL/MariaDB: table_schema = DATABASE().
		// PostgreSQL: table_schema = current_schema().
		$platform = $this->db->getDatabasePlatform();
		$isPostgres = stripos($platform::class, 'PostgreSQL') !== false;

		// MySQL/MariaDB/SQLite.
		$sql = 'SELECT 1 FROM information_schema.tables WHERE table_name = ? AND table_schema = DATABASE() LIMIT 1';
		if ($isPostgres === true) {
			$sql = 'SELECT 1 FROM information_schema.tables';
			$sql .= ' WHERE table_name = ? AND table_schema = current_schema() LIMIT 1';
		}

		$stmt = $this->db->prepare($sql);
		$stmt->execute([$fullTableName]);
		$result = $stmt->fetch();

		return $result !== false;
	}//end informationSchemaHasTable()

	/**
	 * Log that the existence probe failed.
	 *
	 * @param string    $tableName The table that was probed.
	 * @param Exception $error     The failure.
	 *
	 * @return void
	 */
	private function logTableProbeFailure(string $tableName, Exception $error): void {
		$this->logger->debug(
			message: '[MagicMapper] Table does not exist in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $tableName,
				'error' => $error->getMessage(),
			]
		);
	}//end logTableProbeFailure()

	/**
	 * Invalidate table cache for specific register+schema
	 *
	 * @param string $cacheKey The cache key to invalidate
	 *
	 * @return void
	 */
	#[\Override]
	public function invalidateTableCache(string $cacheKey): void {
		(new MagicTableCache())->forget(key: $cacheKey);
		unset(self::$tableStructureCache[$cacheKey]);
		unset(self::$calcVersionCache[$cacheKey]);
		$this->catalogue()->bump();

		// PERF-12: this instance-scoped map is keyed by schema id (not the
		// composite cacheKey), so drop it wholesale on any table-structure
		// invalidation to avoid serving a stale column→property map.
		$this->requestMemo()->rowColumnToProperty = [];

		$this->logger->debug(
			message: '[MagicMapper] Invalidated table cache',
			context: ['file' => __FILE__, 'line' => __LINE__, 'cacheKey' => $cacheKey]
		);
	}//end invalidateTableCache()

	/**
	 * Create table for specific register+schema combination
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema to create table for
	 *
	 * @throws Exception If table creation fails
	 *
	 * @return true True if table created successfully
	 */
	#[\Override]
	public function createTableForRegisterSchema(Register $register, Schema $schema): bool {
		$target            = new MagicTableTarget(register: $register, schema: $schema);
		$target->tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$target->cacheKey  = $this->getCacheKey(registerId: $register->getId(), schemaId: $schema->getId());

		// Info, not debug: creating a table is a schema change. It happens once
		// per register+schema, not per operation, and it is the sort of thing
		// you want in the record when explaining what a system did.
		$this->logger->info(message: '[MagicMapper] Creating new register+schema table', context: $target->logContext(file: __FILE__, line: __LINE__));

		$columns = $this->buildTableColumnsFromSchema(schema: $schema);
		$this->createTable(tableName: $target->tableName, columns: $columns);
		$this->catalogue()->bump();

		// A new table invalidates both request-scoped memos: the existence memo
		// may hold a stale "no" for this name, and the live-table enumeration no
		// longer lists everything.
		$this->invalidateTableMemos();
		$this->finishCreatedTable(target: $target, columnCount: count($columns));

		return true;
	}//end createTableForRegisterSchema()

	/**
	 * Index a just-created table, store its schema version, remember it in the table cache and log it.
	 *
	 * @param MagicTableTarget $target      The created table: register, schema, name and cache key.
	 * @param int              $columnCount The number of columns it was created with.
	 *
	 * @return void
	 */
	private function finishCreatedTable(MagicTableTarget $target, int $columnCount): void {
		$this->createNewTableIndexes(tableName: $target->tableName, schema: $target->schema);
		$this->storeRegisterSchemaVersion(register: $target->register, schema: $target->schema);

		$this->rememberCreatedTable(target: $target);

		$this->logger->debug(
			message: '[MagicMapper] Successfully created register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $target->tableName,
				'columnCount' => $columnCount,
				'cacheKey' => $target->cacheKey,
			]
		);
	}//end finishCreatedTable()

	/**
	 * Mark a just-created table as existing now and remember its name in the table cache.
	 *
	 * @param MagicTableTarget $target The created table and its cache key.
	 *
	 * @return void
	 */
	private function rememberCreatedTable(MagicTableTarget $target): void {
		(new MagicTableCache())->markExists(key: $target->cacheKey, value: time());
		(new MagicTableCache())->rememberTableName(key: $target->cacheKey, value: $target->tableName);
	}//end rememberCreatedTable()

	/**
	 * Synchronize table structure with schema definition.
	 *
	 * This is a public method that can be called to update an existing magic table
	 * to match the current schema definition. It will:
	 * - Add missing columns
	 * - De-require columns that are no longer required in schema
	 * - Drop duplicate camelCase columns when snake_case exists
	 * - Make obsolete columns nullable
	 * - Update indexes for relations and facetable fields
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema definition
	 *
	 * @return array<string, mixed> Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 */
	#[\Override]
	public function syncTableForRegisterSchema(Register $register, Schema $schema): array {
		return $this->slots()->tableHandler->syncTableForRegisterSchema(register: $register, schema: $schema);
	}//end syncTableForRegisterSchema()

	/**
	 * Build table columns from JSON schema properties
	 *
	 * This method analyzes the JSON schema and creates appropriate SQL column
	 * definitions for each property, plus all metadata columns from ObjectEntity.
	 *
	 * @param Schema $schema The schema to analyze
	 *
	 * @return array<string, array<string, mixed>> Column definitions.
	 */
	#[\Override]
	public function buildTableColumnsFromSchema(Schema $schema): array {
		return (new MagicSchemaColumns(logger: $this->logger))->forSchema(schema: $schema);
	}//end buildTableColumnsFromSchema()

	/**
	 * Create a new table with specified columns.
	 *
	 * @param string $tableName The table name
	 * @param array $columns The column definitions
	 *
	 * @throws Exception If table creation fails
	 *
	 * @return void
	 */
	private function createTable(string $tableName, array $columns): void {
		(new MagicTableCreator(sql: $this->tableSql()))->create(tableName: $tableName, columns: $columns);
	}//end createTable()

	/**
	 * Map column type to SQL type string.
	 *
	 * @param string $type The Doctrine type
	 * @param array $column The column configuration
	 *
	 * @return string The SQL type string
	 */
	private function mapColumnTypeToSQL(string $type, array $column): string {
		return $this->columnSql()->type(type: $type, column: $column);
	}//end mapColumnTypeToSQL()

	/**
	 * The condition that keeps a catalogue query inside this instance's own database.
	 *
	 * @return string
	 */
	private function catalogueScope(): string {
		return (new CatalogueScope(db: $this->db))->condition();
	}//end catalogueScope()

	/**
	 * The column writer of the connection's platform.
	 *
	 * @return MagicColumnSql
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicColumnSql is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function columnSql(): MagicColumnSql {
		$platform = $this->db->getDatabasePlatform();

		return new MagicColumnSql(
			isPostgres: ($platform instanceof PostgreSQLPlatform),
			jsonAsText: ($platform instanceof MariaDBPlatform),
			orderedJsonAsText: MagicColumnSql::reordersJsonKeys(platform: $platform),
			isSqlite: ($platform instanceof SqlitePlatform)
		);
	}//end columnSql()

	/**
	 * Create indexes for table performance
	 *
	 * @param string $tableName The table name
	 * @param Schema $schema    The schema for index analysis
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	private function createTableIndexes(string $tableName, Schema $schema): void {
		$run = new MagicTableIndexRun(tableName: $tableName, fullTableName: $this->getFullTableName(tableName: $tableName));
		$indexer = new MagicTableIndexer(postgres: new MagicPostgresIndexes(
			db: $this->db,
			logger: $this->logger,
			trgm: $this->trgmProbe(),
			textSearchConfig: $this->textSearch?->active()
		));
		$indexer->create(run: $run, schema: $schema);
	}//end createTableIndexes()

	/**
	 * Create the indexes of a table created just now; on MariaDB the standard ones go in one statement.
	 *
	 * The indexer gets the text search configuration here too, as on a sync: without it a new
	 * table had no stemmed `_tsv_idx` GIN index until its schema was next synced, and every
	 * `_search` on it scanned the whole table for the stemmed arm.
	 *
	 * @param string $tableName The table name
	 * @param Schema $schema    The schema for index analysis
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function createNewTableIndexes(string $tableName, Schema $schema): void {
		$run = new MagicTableIndexRun(tableName: $tableName, fullTableName: $this->getFullTableName(tableName: $tableName));
		$run->indexesAtOnce = ($this->db->getDatabasePlatform() instanceof MariaDBPlatform);
		$indexer = new MagicTableIndexer(postgres: new MagicPostgresIndexes(
			db: $this->db,
			logger: $this->logger,
			trgm: $this->trgmProbe(),
			textSearchConfig: $this->textSearch?->active()
		));
		$indexer->create(run: $run, schema: $schema);
	}//end createNewTableIndexes()

	/**
	 * Save single object to register+schema-specific table
	 *
	 * @param MagicRowWrite $write The object, its table and the claim flag; its insertedId
	 *                             is set to the generated `_id` when this call inserted, so the
	 *                             caller learns the key without selecting the row back.
	 *
	 * @throws Exception If save operation fails
	 *
	 * @return string The UUID of the saved object — the identity callers actually use
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	protected function saveObjectToRegisterSchemaTable(MagicRowWrite $write): string {
		$this->prepareWriteRow(write: $write);
		$write->row[self::METADATA_PREFIX . 'uuid'] = $this->rowUuid(write: $write);
		$write->uuid = $write->row[self::METADATA_PREFIX . 'uuid'];

		try {
			if ($this->updatedHeldRow(write: $write) === true) {
				return $write->uuid;
			}

			return $this->writeAfterLookup(write: $write);
		} catch (Exception $e) {
			$this->logFailedSave(error: $e, where: ['uuid' => $write->uuid, 'tableName' => $write->tableName]);
			throw $e;
		}
	}//end saveObjectToRegisterSchemaTable()

	/**
	 * Look the row up by uuid, then insert it when absent or update it when stored.
	 *
	 * @param MagicRowWrite $write The write; its row and uuid are prepared.
	 *
	 * @return string The uuid written.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function writeAfterLookup(MagicRowWrite $write): string {
		$stored = $this->findObjectInRegisterSchemaTable(uuid: $write->uuid, tableName: $write->tableName);
		if ($stored === null) {
			return $this->insertClaimedRow(write: $write);
		}

		return $this->updateFoundRow(write: $this->overTombstone(write: $write, stored: $stored));
	}//end writeAfterLookup()

	/**
	 * Update the live row the caller already read, without reading it again.
	 *
	 * Only a plain update takes this route: a claim on the identifier, a claim on an empty
	 * property and a write that leaves draft keep the read, since each answers differently
	 * when the row is gone. The UPDATE matches only a live row, so a row deleted or
	 * soft-deleted since the caller read it changes nothing here and the write falls back
	 * to the read, which inserts or writes over the tombstone as before.
	 *
	 * @param MagicRowWrite $write The write; its row and uuid are prepared.
	 *
	 * @return bool True when the row was updated.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function updatedHeldRow(MagicRowWrite $write): bool {
		if ($this->mayUpdateHeldRow(write: $write) === false) {
			return false;
		}

		$qb = $this->rowUpdateQuery(write: $write, onlyFromStatus: null);
		$qb->andWhere($qb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
		if ((int)$qb->executeStatement() === 0) {
			return false;
		}

		$this->objectIndex()?->record(tableName: $write->tableName, row: array_merge($write->row, [self::METADATA_PREFIX . 'uuid' => $write->uuid]));
		$this->writeState()->lastWriteAction = 'update';
		$this->logWrite(message: '[MagicMapper] Updated object in register+schema table', write: $write);
		return true;
	}//end updatedHeldRow()

	/**
	 * Whether a write may update the held row directly: a plain update of the row the caller read.
	 *
	 * @param MagicRowWrite $write The write; its uuid is prepared.
	 *
	 * @return bool True for a plain update of a held live row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The claim and the draft promotion are request-wide state, by design.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function mayUpdateHeldRow(MagicRowWrite $write): bool {
		if ($write->storedLiveUuid === '' || $write->storedLiveUuid !== $write->uuid || $write->failIfExists === true) {
			return false;
		}

		return EmptyPropertyClaim::isHeld(uuid: $write->uuid) === false && DraftStatusPolicy::isLeaving(uuid: $write->uuid) === false;
	}//end mayUpdateHeldRow()

	/**
	 * Set the prepared row of a write: the table columns, the columns the object did not supply,
	 * and a check that no column would round a number.
	 *
	 * @param MagicRowWrite $write The write, its row set
	 *
	 * @return void
	 */
	private function prepareWriteRow(MagicRowWrite $write): void {
		$write->row = $this->prepareObjectDataForTable(
			objectData: $write->objectData,
			table: new RegisterSchema(register: $write->register, schema: $write->schema)
		);
		$write->row = (new MagicNotSuppliedColumn())->withColumn(
			row: $write->row,
			objectData: $write->objectData,
			missingColumns: $this->getMetadataColumnHealer()->missingFor(tableName: $write->tableName)
		);
		$this->refuseNumbersTheColumnsWouldRound(row: $write->row, tableName: $write->tableName);
	}//end prepareWriteRow()

	/**
	 * The write over a stored row: over a soft-deleted one, the new object without the deleted one's leftovers.
	 *
	 * A claim or a live-row-only write keeps its refusal: neither may bring a deleted row back.
	 *
	 * @param MagicRowWrite        $write  The write; its row is prepared.
	 * @param array<string, mixed> $stored The stored row of the same uuid.
	 *
	 * @return MagicRowWrite The write.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	private function overTombstone(MagicRowWrite $write, array $stored): MagicRowWrite {
		if ($write->failIfExists === false && isset($this->writeState()->liveRowOnlyWrites[(string)$write->uuid]) === false) {
			$write->row = (new MagicTombstoneReuse())->rowOver(stored: $stored, row: $write->row);
		}

		return $write;
	}//end overTombstone()

	/**
	 * The uuid a row is written under: the one in the prepared row, in `@self`
	 * or at the top of the object, or a new v4 when none is set.
	 *
	 * @param MagicRowWrite $write The write; its row is prepared.
	 *
	 * @return mixed The uuid.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function rowUuid(MagicRowWrite $write): mixed {
		$existingUuid = ($write->row[self::METADATA_PREFIX . 'uuid'] ?? $this->uuidInObject(objectData: $write->objectData));

		if (empty($existingUuid) === false) {
			return $existingUuid;
		}

		return Uuid::v4()->toRfc4122();
	}//end rowUuid()

	/**
	 * The uuid an object names in its `@self` block, else at its top level, or null.
	 *
	 * @param array<string,mixed> $objectData The object data.
	 *
	 * @return mixed The uuid, or null.
	 */
	private function uuidInObject(array $objectData): mixed {
		$self = (array)($objectData['@self'] ?? []);

		return (self::rowValue(row: $self, lower: 'id', upper: 'uuid') ?? self::rowValue(row: $objectData, lower: 'id', upper: 'uuid'));
	}//end uuidInObject()

	/**
	 * Insert a row whose identifier the lookup found free.
	 *
	 * The lookup and the insert are two operations, so concurrent writers can
	 * all find nothing and all arrive here (openregister#2212). The `_uuid`
	 * unique constraint lets the database arbitrate: exactly one INSERT wins,
	 * and the losers are handled by applyLostInsertRace(). Catching the
	 * violation by reason keeps this portable across MySQL and PostgreSQL.
	 *
	 * @param MagicRowWrite $write The write; its insertedId is set on success.
	 *
	 * @return string The uuid written.
	 *
	 * @throws ObjectExistsException When the race is lost and the caller claims the identifier.
	 * @throws DbException When the insert fails for another reason.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function insertClaimedRow(MagicRowWrite $write): string {
		// Inside the save's transaction the insert runs in a savepoint: on PostgreSQL a
		// failed statement aborts the whole transaction, and the lost race must still update.
		$write->savepoint = $this->openSavepoint();

		try {
			$write->insertedId = $this->insertObjectInRegisterSchemaTable(data: $write->row, tableName: $write->tableName);
		} catch (\Throwable $e) {
			if ($this->settleFailedWrite(write: $write, error: $e) === true) {
				return $this->insertClaimedRow(write: $write);
			}

			return $this->raceOrRethrow(write: $write, error: $e);
		}

		$this->closeSavepoint(open: $write->savepoint, keep: true);
		$this->logInserted(write: $write);
		$this->writeState()->lastWriteAction = 'create';
		return $write->uuid;
	}//end insertClaimedRow()

	/**
	 * Open a nested transaction when the save already runs inside one.
	 *
	 * @return bool True when a savepoint was opened.
	 */
	private function openSavepoint(): bool {
		$savepoint = ($this->db->inTransaction() === true);
		if ($savepoint === true) {
			$this->db->beginTransaction();
		}

		return $savepoint;
	}//end openSavepoint()

	/**
	 * Commit or roll back the savepoint opened by openSavepoint(), when there is one.
	 *
	 * @param bool $open True when a savepoint was opened.
	 * @param bool $keep True to commit it, false to roll it back.
	 *
	 * @return void
	 */
	private function closeSavepoint(bool $open, bool $keep): void {
		if ($open !== true) {
			return;
		}

		if ($keep === true) {
			$this->db->commit();
			return;
		}

		$this->db->rollBack();
	}//end closeSavepoint()

	/**
	 * Settle a failed insert: a unique-constraint violation is a lost race, anything else is rethrown.
	 *
	 * @param MagicRowWrite $write The write that lost.
	 * @param \Throwable    $error The insert failure.
	 *
	 * @return string The uuid written by the winner path.
	 *
	 * @throws \Throwable When the failure is not a unique-constraint violation.
	 */
	private function raceOrRethrow(MagicRowWrite $write, \Throwable $error): string {
		if ($error instanceof DbException === false || $error->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
			throw $error;
		}

		return $this->applyLostInsertRace(write: $write);
	}//end raceOrRethrow()

	/**
	 * Log that a row was inserted.
	 *
	 * @param MagicRowWrite $write The write.
	 *
	 * @return void
	 */
	private function logInserted(MagicRowWrite $write): void {
		$this->logger->debug(
			message: '[MagicMapper] Inserted object in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $write->uuid,
				'tableName' => $write->tableName,
			]
		);
	}//end logInserted()

	/**
	 * Handle an insert that lost the race for its identifier.
	 *
	 * A caller that claims the identifier is told it is taken. Any other
	 * caller's upsert intent is applied as the update the lookup would have
	 * chosen had it run a moment later.
	 *
	 * @param MagicRowWrite $write The write.
	 *
	 * @return string The uuid written.
	 *
	 * @throws ObjectExistsException When the caller claims the identifier.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function applyLostInsertRace(MagicRowWrite $write): string {
		if ($write->failIfExists === true) {
			throw $this->identifierTaken(write: $write);
		}

		$this->logWrite(message: '[MagicMapper] Insert lost a race; applying as update', write: $write);
		$this->updateObjectInRegisterSchemaTable(write: $write);
		$this->writeState()->lastWriteAction = 'update';
		return $write->uuid;
	}//end applyLostInsertRace()

	/**
	 * Update a row the lookup found.
	 *
	 * A caller that claims the identifier is refused here too: a concurrent
	 * writer can land the row between the service-level lookup and this one,
	 * and without the refusal the claim would quietly overwrite it while the
	 * audit trail records a create (openregister#2212).
	 *
	 * @param MagicRowWrite $write The write.
	 *
	 * @return string The uuid written.
	 *
	 * @throws ObjectExistsException When the caller claims the identifier.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function updateFoundRow(MagicRowWrite $write): string {
		if ($write->failIfExists === true) {
			throw $this->identifierTaken(write: $write);
		}

		$this->updateExistingObject(write: $write);
		$this->writeState()->lastWriteAction = 'update';
		$this->logWrite(message: '[MagicMapper] Updated object in register+schema table', write: $write);
		return $write->uuid;
	}//end updateFoundRow()

	/**
	 * Debug-log one row write with the identifiers a reader needs to find it.
	 *
	 * @param string        $message The log message.
	 * @param MagicRowWrite $write   The write the message is about.
	 *
	 * @return void
	 */
	private function logWrite(string $message, MagicRowWrite $write): void {
		$this->logger->debug(
			message: $message,
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $write->uuid, 'tableName' => $write->tableName]
		);
	}//end logWrite()

	/**
	 * The refusal of a claim on a taken identifier, saying when a soft-deleted object holds it.
	 *
	 * The `_uuid` index keeps a tombstone's identifier so the object can be restored;
	 * the refusal names that instead of an object every read reports absent (#2492).
	 *
	 * @param MagicRowWrite $write The write.
	 *
	 * @return ObjectExistsException
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	private function identifierTaken(MagicRowWrite $write): ObjectExistsException {
		try {
			$stored = $this->findObjectInRegisterSchemaTable(uuid: (string)$write->uuid, tableName: $write->tableName);
		} catch (\Throwable) {
			// Only the wording depends on this read; a failed read keeps the plain refusal.
			$stored = null;
		}

		if (empty($stored[self::METADATA_PREFIX . 'deleted'] ?? null) === false) {
			return (new ObjectExistsException(uuid: (string)$write->uuid))->asHeldByDeletedObject();
		}

		return new ObjectExistsException(
			message: sprintf('An object with identifier "%s" already exists.', $write->uuid),
			uuid: $write->uuid
		);
	}//end identifierTaken()

	/**
	 * Log a failed table write. A taken identifier is an answer for the caller, not a failure, so it is not logged.
	 *
	 * @param Exception                              $error The exception the write threw.
	 * @param array{uuid: string, tableName: string} $where The row's uuid and its table.
	 *
	 * @return void
	 */
	private function logFailedSave(Exception $error, array $where): void {
		if ($error instanceof ObjectExistsException) {
			return;
		}

		$this->logger->error(
			message: '[MagicMapper] Failed to save object to register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()] + $where
		);
	}//end logFailedSave()

	/**
	 * The write state of this mapper, made on first use.
	 *
	 * @return MagicWriteState The per-request write state.
	 */
	private function writeState(): MagicWriteState {
		if ($this->writeState === null) {
			$this->writeState = new MagicWriteState();
		}

		return $this->writeState;
	}//end writeState()

	/**
	 * The handler slots of this mapper, made on first use.
	 *
	 * @return MagicHandlerSlots The slots.
	 */
	private function slots(): MagicHandlerSlots {
		if ($this->handlerSlots === null) {
			$this->handlerSlots = new MagicHandlerSlots();
		}

		return $this->handlerSlots;
	}//end slots()

	/**
	 * The request-scoped memos of this mapper, made on first use.
	 *
	 * @return MagicRequestMemo The memos.
	 */
	private function requestMemo(): MagicRequestMemo {
		if ($this->requestMemo === null) {
			$this->requestMemo = new MagicRequestMemo();
		}

		return $this->requestMemo;
	}//end requestMemo()

	/**
	 * What the last single-object write actually did.
	 *
	 * `create` or `update` — as decided by THIS layer's lookup, which is the
	 * one that ran last and therefore the one that matches the row. A caller
	 * that labelled the operation from its own earlier lookup should prefer
	 * this for anything it records, because between the two lookups a
	 * concurrent writer can turn a create into an update.
	 *
	 * Empty before any write in this request.
	 *
	 * @return string `create`, `update`, or ''.
	 */
	#[\Override]
	public function getLastWriteAction(): string {
		return $this->writeState()->lastWriteAction;
	}//end getLastWriteAction()

	/**
	 * Prepare object data for storage in register+schema table
	 *
	 * @param array          $objectData The object data to prepare
	 * @param RegisterSchema $table      The register context and the schema for validation
	 *
	 * @return (false|mixed|null|string)[]
	 *
	 * @psalm-return array<string, false|mixed|null|string>
	 */
	private function prepareObjectDataForTable(array $objectData, RegisterSchema $table): array {
		$schema = $table->schema;
		$data   = $this->storedPropertyData(objectData: $objectData, schema: $schema);

		$propertyColumns = new MagicPropertyColumns(container: $this->container, logger: $this->logger);
		$preparedData    = array_replace(
			$this->rowMetadataColumns(objectData: $objectData, table: $table),
			$propertyColumns->forObject(data: $data, schema: $schema)
		);

		$this->slots()->droppedProperties ??= new MagicDroppedProperties(logger: $this->logger);
		$this->slots()->droppedProperties->report(data: $data, schema: $schema);

		return $preparedData;
	}//end prepareObjectDataForTable()

	/**
	 * The property data of an object as it is stored: an injected uuid dropped, share principals recomputed, flagged properties enveloped.
	 *
	 * An encrypted property is written only as an envelope, whichever path got here
	 * (see MagicFlaggedEncryption). A share list's derived principal lists are
	 * recomputed (see MagicSharePrincipals), before encryption, on plaintext.
	 *
	 * @param array                          $objectData The object data, with its @self block.
	 * @param \OCA\OpenRegister\Db\Schema $schema     The schema of the table.
	 *
	 * @return array The data to turn into property columns.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OwnIdProperty is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function storedPropertyData(array $objectData, \OCA\OpenRegister\Db\Schema $schema): array {
		$data = OwnIdProperty::withoutInjectedUuid(data: $objectData, schema: $schema);
		unset($data['@self']);

		$data = (new MagicSharePrincipals(container: $this->container))->forObject(data: $data, schema: $schema);

		return (new MagicFlaggedEncryption(container: $this->container))->forObject(data: $data, schema: $schema);
	}//end storedPropertyData()

	/**
	 * The metadata columns of a row: the authoritative metadata, with created and updated defaulted to now.
	 *
	 * @param array          $objectData The object data, with its @self block.
	 * @param RegisterSchema $table      The register+schema the row belongs to.
	 *
	 * @return array The metadata columns keyed by column name.
	 */
	private function rowMetadataColumns(array $objectData, RegisterSchema $table): array {
		$now         = new DateTime();
		$rowMetadata = new MagicRowMetadata(container: $this->container);
		$metadata    = $rowMetadata->authoritative(
			objectData: $objectData,
			ids: ['register' => $table->register->getId(), 'schema' => $table->schema->getId()]
		);
		$metadata['created'] ??= $now;
		$metadata['updated'] ??= $now;

		return $rowMetadata->columns(metadata: $metadata, schema: $table->schema);
	}//end rowMetadataColumns()

	/**
	 * Convert database row to ObjectEntity.
	 *
	 * This method is public to allow bulk handlers to convert rows for event dispatching.
	 * Delegates to MagicStatisticsHandler.
	 *
	 * @param array $row Database row
	 * @param Register $_register Register context
	 * @param Schema $_schema Schema context
	 *
	 * @return ObjectEntity|null Converted entity or null on failure
	 */
	#[\Override]
	public function convertRowToObjectEntity(array $row, Register $_register, Schema $_schema): ?ObjectEntity {
		return $this->slots()->statisticsHandler->toObjectEntity(row: $row, table: new RegisterSchema(register: $_register, schema: $_schema));
	}//end convertRowToObjectEntity()

	/**
	 * Check if register+schema table exists (with caching)
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return bool True if table exists
	 */
	#[\Override]
	public function tableExistsForRegisterSchema(Register $register, Schema $schema): bool {
		return $this->slots()->tableHandler->tableExistsForRegisterSchema(register: $register, schema: $schema);
	}//end tableExistsForRegisterSchema()

	/**
	 * Convert snake_case column name back to camelCase property name.
	 *
	 * Used when reading data from magic mapper tables to restore the original
	 * property names that OpenRegister expects.
	 *
	 * Examples:
	 * - in_stock -> inStock
	 * - first_name -> firstName
	 * - is_active -> isActive
	 *
	 * /**
	 * Check if register+schema combination has changed since last table update
	 *
	 * @param Register $register The register to check
	 * @param Schema $schema The schema to check
	 *
	 * @return bool True if register+schema has changed
	 */
	#[\Override]
	public function hasRegisterSchemaChanged(Register $register, Schema $schema): bool {
		$registerId = $register->getId();
		$schemaId = $schema->getId();
		$this->getCacheKey(registerId: $registerId, schemaId: $schemaId);

		$currentVersion = $this->getStoredRegisterSchemaVersion(registerId: $registerId, schemaId: $schemaId);
		$newVersion = $this->calculateRegisterSchemaVersion(register: $register, schema: $schema);

		return $currentVersion !== $newVersion;
	}//end hasRegisterSchemaChanged()

	/**
	 * Store register+schema version for change detection
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema to store version for
	 *
	 * @return void
	 */
	#[\Override]
	public function storeRegisterSchemaVersion(Register $register, Schema $schema): void {
		$registerId = $register->getId();
		$schemaId = $schema->getId();
		$cacheKey = $this->getCacheKey(registerId: $registerId, schemaId: $schemaId);

		$version = $this->calculateRegisterSchemaVersion(register: $register, schema: $schema);
		$configKey = 'table_version_' . $cacheKey;

		$this->appConfig->setValueString('openregister', $configKey, $version);

		// Also update structure cache.
		self::$tableStructureCache[$cacheKey] = $version;
	}//end storeRegisterSchemaVersion()

	/**
	 * Get stored register+schema version
	 *
	 * @param int $registerId The register ID
	 * @param int $schemaId The schema ID
	 *
	 * @return null|string The stored version or null if not found
	 */
	private function getStoredRegisterSchemaVersion(int $registerId, int $schemaId): ?string {
		$cacheKey = $this->getCacheKey(registerId: $registerId, schemaId: $schemaId);

		// Check in-memory cache first to avoid database query.
		if (isset(self::$tableStructureCache[$cacheKey]) === true) {
			return self::$tableStructureCache[$cacheKey];
		}

		// Fall back to appConfig (database).
		$configKey = 'table_version_' . $cacheKey;
		$version = $this->appConfig->getValueString('openregister', $configKey, '');

		if ($version === '') {
			return null;
		}

		// Store in cache for future calls.
		self::$tableStructureCache[$cacheKey] = $version;

		return $version;
	}//end getStoredRegisterSchemaVersion()

	/**
	 * Calculate register+schema version hash for change detection
	 *
	 * @param Register $register The register to calculate version for
	 * @param Schema $schema The schema to calculate version for
	 *
	 * @return string Register+schema version hash
	 */
	private function calculateRegisterSchemaVersion(Register $register, Schema $schema): string {
		$cacheKey = $this->registerSchemaVersionMemoKey(register: $register, schema: $schema);

		// Check cache first to avoid expensive json_encode + md5.
		if (isset(self::$calcVersionCache[$cacheKey]) === false) {
			self::$calcVersionCache[$cacheKey] = $this->registerSchemaFingerprint(register: $register, schema: $schema);
		}

		return self::$calcVersionCache[$cacheKey];
	}//end calculateRegisterSchemaVersion()

	/**
	 * The request-scoped memo key of a register+schema version hash.
	 *
	 * BUG-DB-13: keyed only by register+schema id, a schema edited within the same request returned the stale
	 * hash and hasRegisterSchemaChanged() missed the change. The versions and updated timestamps are folded in
	 * so an intra-request mutation produces a fresh key.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string The memo key.
	 */
	private function registerSchemaVersionMemoKey(Register $register, Schema $schema): string {
		return $this->getCacheKey(registerId: $register->getId(), schemaId: $schema->getId())
			. '_' . (string)$schema->getVersion()
			. '_' . $this->updatedStamp(updated: $schema->getUpdated())
			. '_' . (string)$register->getVersion()
			. '_' . $this->updatedStamp(updated: $register->getUpdated());
	}//end registerSchemaVersionMemoKey()

	/**
	 * The unix timestamp of an updated date as a string, '0' when there is none.
	 *
	 * @param DateTimeInterface|null $updated The updated date.
	 *
	 * @return string The timestamp.
	 */
	private function updatedStamp(?DateTimeInterface $updated): string {
		if ($updated === null) {
			return '0';
		}

		return (string)$updated->getTimestamp();
	}//end updatedStamp()

	/**
	 * The content hash of a register+schema pair, for change detection.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string The md5 fingerprint.
	 */
	private function registerSchemaFingerprint(Register $register, Schema $schema): string {
		$combinedData = [
			'register' => ['id' => $register->getId(), 'title' => $register->getTitle(), 'version' => $register->getVersion()],
			'schema'   => [
				'id'         => $schema->getId(),
				'properties' => $schema->getProperties(),
				'required'   => $schema->getRequired(),
				'title'      => $schema->getTitle(),
				'version'    => $schema->getVersion(),
			],
		];

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
		return md5(json_encode($combinedData));
	}//end registerSchemaFingerprint()

	/**
	 * Find object in register+schema table by UUID
	 *
	 * @param string $uuid The object UUID
	 * @param string $tableName The table name
	 *
	 * @return array|null Object data or null if not found
	 */
	protected function findObjectInRegisterSchemaTable(string $uuid, string $tableName): ?array {
		try {
			$row = $this->selectRowByUuid(uuid: $uuid, tableName: $tableName);
			if (is_array($row) === false) {
				return null;
			}

			return $row;
		} catch (Exception $e) {
			$this->logFindObjectFailure(where: ['uuid' => $uuid, 'tableName' => $tableName], error: $e);
			return null;
		}//end try
	}//end findObjectInRegisterSchemaTable()

	/**
	 * Select the row of a uuid from a register+schema table.
	 *
	 * @param string $uuid      The object UUID
	 * @param string $tableName The table name
	 *
	 * @return mixed The row, or false when there is none
	 */
	private function selectRowByUuid(string $uuid, string $tableName): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($tableName)
			->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($uuid)));

		return $qb->executeQuery()->fetch();
	}//end selectRowByUuid()

	/**
	 * Warn that a single-object lookup in a register+schema table failed.
	 *
	 * @param array      $where The uuid and table name
	 * @param \Exception $error The failure
	 *
	 * @return void
	 */
	private function logFindObjectFailure(array $where, \Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to find object in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $where['uuid'],
				'tableName' => $where['tableName'],
				'error' => $error->getMessage(),
			]
		);
	}//end logFindObjectFailure()

	/**
	 * Insert object into register+schema table
	 *
	 * @param array $data The object data to insert
	 * @param string $tableName The table name
	 *
	 * @throws Exception If insert fails
	 *
	 * @return int The generated `_id` of the inserted row.
	 */
	private function insertObjectInRegisterSchemaTable(array $data, string $tableName): int {
		// A write that may only land on a live row never inserts: the row it was meant for is gone.
		$refusal = ($this->writeState()->liveRowOnlyWrites[(string)($data[self::METADATA_PREFIX . 'uuid'] ?? '')] ?? null);
		if ($refusal !== null) {
			throw $refusal;
		}

		$this->insertQuery(tableName: $tableName, data: $data)->executeStatement();

		// Read the generated key from the INSERT itself rather than by selecting
		// the row back: `_id` is the sole database-generated column on these
		// tables, and a re-read hits Nextcloud's "dirty table reads" condition.
		//
		// On PostgreSQL this resolves to lastval() and on MySQL to
		// LAST_INSERT_ID(), both session-scoped rather than table-scoped. So it
		// MUST be the very next statement after the INSERT: the object index
		// below inserts into its own table, and reading after it returned the
		// index row's id instead of `_id` (the save then reported, and queued
		// its text extraction under, an id that belongs to another object).
		$insertedId = (int)$this->db->lastInsertId($tableName);
		$this->objectIndex()?->record(tableName: $tableName, row: $data);

		return $insertedId;
	}//end insertObjectInRegisterSchemaTable()

	/**
	 * Build the INSERT for one row, turning empty strings into NULL.
	 *
	 * @param string $tableName The table name
	 * @param array  $data      The column values to insert
	 *
	 * @return IQueryBuilder The prepared insert.
	 */
	private function insertQuery(string $tableName, array $data): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->insert($tableName);

		foreach ($data as $column => $value) {
			// Empty strings become NULL: PostgreSQL rejects them for JSON/JSONB columns ("invalid input syntax for type json").
			if ($value === '') {
				$value = null;
			}

			$qb->setValue($column, $qb->createNamedParameter($value));
		}

		return $qb;
	}//end insertQuery()

	/**
	 * Update a stored object, as a compare-and-swap when the save moves it out of draft.
	 *
	 * A save that leaves draft writes its status conditionally: of two
	 * requests that both read the object as a draft, the database lets one
	 * change the row and the other changes nothing and is refused, so the
	 * creation is announced once (DraftStatusPolicy::consumeLeaving()). Only that
	 * first write is conditional: a later write of the same object in the same
	 * request finds it active and is an ordinary update.
	 *
	 * @param MagicRowWrite $write The write: its uuid, prepared column values (row) and table name.
	 *
	 * @return void
	 *
	 * @throws DraftAlreadyLeftException When the save leaves draft and the stored object already left it.
	 * @throws Exception If the update fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is a request-wide claim table the writer and the mapper share by design.
	 */
	private function updateExistingObject(MagicRowWrite $write): void {
		$uuid    = $write->uuid;
		$claimed = EmptyPropertyClaim::consume(uuid: $uuid);
		if ($claimed !== null) {
			$this->updateClaimedObject(uuid: $uuid, write: ['data' => $write->row, 'table' => $write->tableName, 'property' => $claimed]);
			return;
		}

		$this->updateDraftAware(write: $write);
	}//end updateExistingObject()

	/**
	 * Update a row, restricting the write to draft rows when the object is leaving draft.
	 *
	 * @param MagicRowWrite $write The row write.
	 *
	 * @return void
	 * @throws DraftAlreadyLeftException When the draft was already left.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DraftStatusPolicy hands a one-time promotion
	 * from the save to the mapper through request-wide state, by design.
	 */
	private function updateDraftAware(MagicRowWrite $write): void {
		$leavingDraft   = DraftStatusPolicy::consumeLeaving(uuid: $write->uuid);
		$onlyFromStatus = null;
		if ($leavingDraft === true) {
			$onlyFromStatus = ObjectEntity::STATUS_DRAFT;
		}

		$changed = $this->updateObjectInRegisterSchemaTable(write: $write, onlyFromStatus: $onlyFromStatus);
		if ($leavingDraft === true && $changed === 0) {
			throw new DraftAlreadyLeftException(message: 'This draft has already left draft.');
		}
	}//end updateDraftAware()

	/**
	 * Update a stored object only while the claimed property's column is still empty.
	 *
	 * @param string                                                     $uuid  The object UUID.
	 * @param array{data: array<string, mixed>, table: string, property: string} $write The column values, the table and the claimed property.
	 *
	 * @return void
	 *
	 * @throws PropertyAlreadySetException When the property was filled after it was read as empty.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	private function updateClaimedObject(string $uuid, array $write): void {
		$qb = $this->claimedUpdateQuery(uuid: $uuid, write: $write);
		if ((int)$qb->executeStatement() === 0) {
			throw new PropertyAlreadySetException(message: 'This object is already assigned.');
		}

		$this->objectIndex()?->record(tableName: $write['table'], row: array_merge($write['data'], [self::METADATA_PREFIX . 'uuid' => $uuid]));
	}//end updateClaimedObject()

	/**
	 * The UPDATE that claims a row: it matches only while the claimed property is still empty.
	 *
	 * @param string $uuid  UUID of the row.
	 * @param array  $write The planned write: table, property and data.
	 *
	 * @return IQueryBuilder The query, not yet executed.
	 */
	private function claimedUpdateQuery(string $uuid, array $write): IQueryBuilder {
		$column = $this->sanitizeColumnName(name: $write['property']);
		$qb     = $this->db->getQueryBuilder();
		$qb->update($write['table']);
		$this->setClaimedValues(qb: $qb, data: $write['data']);

		$qb->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($uuid)));
		$qb->andWhere($qb->expr()->orX($qb->expr()->isNull($column), $qb->expr()->eq($column, $qb->createNamedParameter(''))));

		return $qb;
	}//end claimedUpdateQuery()

	/**
	 * Set every column of a claimed row except its UUID; an empty string becomes NULL.
	 *
	 * @param IQueryBuilder $qb   The UPDATE query.
	 * @param array         $data Column values keyed by column name.
	 *
	 * @return void
	 */
	private function setClaimedValues(IQueryBuilder $qb, array $data): void {
		foreach ($data as $name => $value) {
			if ($name === self::METADATA_PREFIX . 'uuid') {
				continue;
			}

			if ($value === '') {
				$value = null;
			}

			$qb->set($name, $qb->createNamedParameter($value));
		}
	}//end setClaimedValues()

	/**
	 * Update object in register+schema table
	 *
	 * @param MagicRowWrite $write          The write: its uuid, the column values to update (row) and the table name
	 * @param string|null   $onlyFromStatus When set, the row is only changed while its stored `_status` is this (compare-and-swap).
	 *
	 * @throws HookStoppedException When the write may only land on a live row and the row is deleted.
	 * @throws Exception If update fails
	 *
	 * @return int The number of rows changed.
	 */
	private function updateObjectInRegisterSchemaTable(MagicRowWrite $write, ?string $onlyFromStatus = null): int {
		$write->savepoint = $this->openSavepoint();
		try {
			$changed = $this->runRowUpdate(write: $write, onlyFromStatus: $onlyFromStatus);
		} catch (\Throwable $e) {
			if ($this->settleFailedWrite(write: $write, error: $e) === true) {
				return $this->updateObjectInRegisterSchemaTable(write: $write, onlyFromStatus: $onlyFromStatus);
			}

			throw $e;
		}

		$this->closeSavepoint(open: $write->savepoint, keep: true);
		return $changed;
	}//end updateObjectInRegisterSchemaTable()

	/**
	 * Run the row update and record the row in the object index when it changed.
	 *
	 * @param MagicRowWrite $write          The write.
	 * @param string|null   $onlyFromStatus When set, the row is only changed while its stored `_status` is this.
	 *
	 * @return int The number of rows changed.
	 */
	private function runRowUpdate(MagicRowWrite $write, ?string $onlyFromStatus): int {
		$qb      = $this->rowUpdateQuery(write: $write, onlyFromStatus: $onlyFromStatus);
		$changed = $this->executeLiveGuardedUpdate(qb: $qb, uuid: $write->uuid);
		if ($changed > 0) {
			$this->objectIndex()?->record(tableName: $write->tableName, row: array_merge($write->row, [self::METADATA_PREFIX . 'uuid' => $write->uuid]));
		}

		return $changed;
	}//end runRowUpdate()

	/**
	 * Roll back the savepoint of a failed write and mend the table when a missing column caused the failure.
	 *
	 * @param MagicRowWrite $write The failed write, holding whether it opened a savepoint.
	 * @param \Throwable    $error The failure.
	 *
	 * @return bool True when the table was mended and the write should run again.
	 */
	private function settleFailedWrite(MagicRowWrite $write, \Throwable $error): bool {
		$this->closeSavepoint(open: $write->savepoint, keep: false);
		return $this->columnHealing()->mends(error: $error, write: $write);
	}//end settleFailedWrite()

	/**
	 * Execute a row update, limited to live rows when the write asked for that.
	 *
	 * @param IQueryBuilder $qb   The prepared update.
	 * @param string        $uuid The row's uuid.
	 *
	 * @return int The number of changed rows.
	 * @throws \Throwable The recorded refusal when a live-only write matched no row.
	 */
	private function executeLiveGuardedUpdate(IQueryBuilder $qb, string $uuid): int {
		$liveOnly = ($this->writeState()->liveRowOnlyWrites[$uuid] ?? null);
		if ($liveOnly !== null) {
			$qb->andWhere($qb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
		}

		$changed = (int)$qb->executeStatement();
		if ($liveOnly !== null && $changed === 0) {
			throw $liveOnly;
		}

		return $changed;
	}//end executeLiveGuardedUpdate()

	/**
	 * The UPDATE of one row by uuid, optionally only while its stored status matches.
	 *
	 * @param MagicRowWrite $write          The write: uuid, column values and table name.
	 * @param string|null   $onlyFromStatus The status the row must still have, or null.
	 *
	 * @return IQueryBuilder The query, not yet executed.
	 */
	private function rowUpdateQuery(MagicRowWrite $write, ?string $onlyFromStatus): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($write->tableName);
		$this->setUpdatedColumns(qb: $qb, row: $write->row);
		$qb->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($write->uuid)));
		if ($onlyFromStatus !== null) {
			$qb->andWhere($qb->expr()->eq(self::METADATA_PREFIX . 'status', $qb->createNamedParameter($onlyFromStatus)));
		}

		return $qb;
	}//end rowUpdateQuery()

	/**
	 * Set every column of a row on an UPDATE except the uuid; an empty string becomes NULL.
	 *
	 * PostgreSQL rejects empty strings for JSON columns ("invalid input syntax for type json").
	 *
	 * @param IQueryBuilder $qb  The UPDATE query.
	 * @param array        $row The column values.
	 *
	 * @return void
	 */
	private function setUpdatedColumns(IQueryBuilder $qb, array $row): void {
		foreach ($row as $column => $value) {
			if ($column !== self::METADATA_PREFIX . 'uuid') {
				$qb->set($column, $qb->createNamedParameter($this->nullIfEmpty(value: $value)));
			}
		}
	}//end setUpdatedColumns()

	/**
	 * An empty string as NULL, anything else unchanged.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return mixed The value, or null for an empty string.
	 */
	private function nullIfEmpty(mixed $value): mixed {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullIfEmpty()

	/**
	 * Get existing table columns
	 *
	 * @param string $tableName The table name
	 *
	 * @throws Exception If unable to get table columns
	 *
	 * @return (bool|mixed)[][] Array of existing column definitions
	 */
	#[\Override]
	public function getExistingTableColumns(string $tableName): array {
		return (new MagicTableColumnReader(db: $this->db, logger: $this->logger))->read(
			tableName: $tableName,
			fullTableName: $this->getFullTableName(tableName: $tableName)
		);
	}//end getExistingTableColumns()

	/**
	 * Update table structure with new columns
	 *
	 * @param string $tableName The table name
	 * @param array $currentColumns Current column definitions
	 * @param array $requiredColumns Required column definitions
	 *
	 * @throws Exception If table update fails
	 *
	 * @return array Column operation statistics with keys columnsAdded, columnsDeRequired, columnsReRequired, columnsDropped
	 */
	#[\Override]
	public function updateTableStructure(string $tableName, array $currentColumns, array $requiredColumns): array {
		$columns = new MagicColumnDrift(current: $currentColumns, required: $requiredColumns);

		return $this->tableAlterer()->update(sync: $this->tableSync(tableName: $tableName, columns: $columns));
	}//end updateTableStructure()

	/**
	 * The table alterer of this mapper.
	 *
	 * @return MagicTableAlterer
	 */
	private function tableAlterer(): MagicTableAlterer {
		$sizes = new MagicNumberColumnSizes(db: $this->db, tablePrefix: $this->getTablePrefix());

		return new MagicTableAlterer(sql: $this->tableSql(), sizes: $sizes);
	}//end tableAlterer()

	/**
	 * Whether the connection is PostgreSQL.
	 *
	 * @return bool
	 */
	private function onPostgres(): bool {
		return $this->db->getDatabasePlatform() instanceof PostgreSQLPlatform;
	}//end onPostgres()

	/**
	 * The sync of one table against the given columns.
	 *
	 * @param string           $tableName The table name, without prefix.
	 * @param MagicColumnDrift $columns   The live and required columns.
	 *
	 * @return TableStructureSync
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicColumnSql is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function tableSync(string $tableName, MagicColumnDrift $columns): TableStructureSync {
		$platform = $this->db->getDatabasePlatform();

		return new TableStructureSync(
			tableName: $tableName,
			fullTableName: $this->getFullTableName(tableName: $tableName),
			columns: $columns,
			isPostgres: $this->onPostgres(),
			jsonAsText: ($platform instanceof MariaDBPlatform),
			orderedJsonAsText: MagicColumnSql::reordersJsonKeys(platform: $platform)
		);
	}//end tableSync()

	/**
	 * Identify required columns whose physical column is absent from the live table.
	 *
	 * Required columns are keyed by schema PROPERTY name (camelCase) while
	 * getExistingTableColumns() keys by PHYSICAL column name (snake_case). A raw
	 * array_diff_key() between the two therefore reports every multi-word
	 * camelCase property (e.g. `allowedApps` → `allowed_apps`) as missing on
	 * every request, forcing a table sync that can never converge. Resolve the
	 * physical name first — the same resolution addMissingColumns() applies.
	 *
	 * @param array $currentColumns Live column definitions keyed by physical name (see
	 *                              getExistingTableColumns()).
	 * @param array $requiredColumns Required column definitions keyed by property name (see
	 *                               buildTableColumnsFromSchema()).
	 *
	 * @return array<string, mixed> Missing column definitions keyed by property name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function findMissingColumns(array $currentColumns, array $requiredColumns): array {
		return (new MagicColumnDrift(current: $currentColumns, required: $requiredColumns))->missing();
	}//end findMissingColumns()

	/**
	 * Identify object-typed columns still backed by PostgreSQL JSONB that need retyping
	 * to JSON for key-order preservation (issue #1720).
	 *
	 * Returns the list of column names where:
	 *   - the schema column definition is type `json_ordered` (object-typed schema property), and
	 *   - the live database column is `jsonb` (the legacy storage type).
	 *
	 * MySQL/MariaDB JSON already preserves document order; this helper short-circuits to
	 * an empty list on any non-PostgreSQL platform, so the fast-path check stays cheap.
	 *
	 * @param array $currentColumns Live column definitions from information_schema (see
	 *                              getExistingTableColumns()).
	 * @param array $requiredColumns Required column definitions from the schema (see
	 *                               buildTableColumnsFromSchema()).
	 *
	 * @return string[] Column names whose storage type needs to change from JSONB to JSON.
	 */
	#[\Override]
	public function findJsonbColumnsNeedingRetype(array $currentColumns, array $requiredColumns): array {
		if ($this->onPostgres() === false) {
			return [];
		}

		return (new MagicColumnDrift(current: $currentColumns, required: $requiredColumns))->storedAs(declaredType: 'json_ordered', liveTypes: ['jsonb']);
	}//end findJsonbColumnsNeedingRetype()

	/**
	 * Find columns that must become a UUID reference but are still stored as JSON.
	 *
	 * When a property is turned INTO a relation (its handling becomes related-schema /
	 * related-object), it stops holding a document and starts holding a bare UUID
	 * string. A pre-existing `json` / `jsonb` column then rejects every write:
	 *
	 *     SQLSTATE[22P02]: invalid input syntax for type json
	 *     DETAIL: Token "b25f5f9c" is invalid.
	 *
	 * Without this the table is broken FOREVER after such an edit: the sync only ever
	 * added missing columns and migrated jsonb→json, so it never noticed that an
	 * existing column's type no longer matches what the property now stores.
	 *
	 * @param array $currentColumns Live columns, keyed by physical column name.
	 * @param array $requiredColumns Desired columns, keyed by property name.
	 *
	 * @return array<string> Physical column names needing a JSON → VARCHAR retype.
	 *
	 * @spec exclude schema-drift detection for the magic-table sync
	 */
	#[\Override]
	public function findRelationColumnsNeedingRetype(array $currentColumns, array $requiredColumns): array {
		return (new MagicColumnDrift(current: $currentColumns, required: $requiredColumns))->storedAs(declaredType: 'string', liveTypes: ['json', 'jsonb']);
	}//end findRelationColumnsNeedingRetype()

	/**
	 * Convert JSON columns that now hold a UUID reference to VARCHAR.
	 *
	 * Deliberately NON-destructive. The ALTER is attempted inside a try/catch, and a
	 * failure is logged rather than swallowed or forced: a column that still holds real
	 * documents (because the property used to be `nested-*`) cannot become a 255-char
	 * UUID without losing data, and quietly truncating a user's objects to make a schema
	 * edit "work" would be far worse than the edit failing loudly.
	 *
	 * `#>> '{}'` extracts a JSON scalar as text, so a column that already holds only
	 * UUID strings (or nulls) converts cleanly.
	 *
	 * @param string           $tableName The magic table.
	 * @param MagicColumnDrift $columns   The live columns (keyed by physical column name) and the desired ones (keyed by property name).
	 *
	 * @return array<string> The column names actually retyped.
	 *
	 * @spec exclude magic-table DDL sync
	 */
	#[\Override]
	public function migrateRelationColumnsToVarchar(string $tableName, MagicColumnDrift $columns): array {
		$retyped = $this->tableAlterer()->retypeRelations(sync: $this->tableSync(tableName: $tableName, columns: $columns));
		if ($retyped !== []) {
			$this->catalogue()->bump();
		}

		return $retyped;
	}//end migrateRelationColumnsToVarchar()

	/**
	 * Find number columns narrower than their property now maps to.
	 *
	 * A table made before a number column took its scale from the schema has
	 * DECIMAL(10,2) columns, which round every value with more decimals.
	 *
	 * @param array $currentColumns  Live columns, keyed by physical column name.
	 * @param array $requiredColumns Desired columns, keyed by property name.
	 *
	 * @return array<string> Physical column names to widen.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	#[\Override]
	public function findDecimalColumnsNeedingWiden(array $currentColumns, array $requiredColumns): array {
		$columns = new MagicColumnDrift(current: $currentColumns, required: $requiredColumns);

		return array_keys($this->tableAlterer()->widener()->widenings(columns: $columns));
	}//end findDecimalColumnsNeedingWiden()

	/**
	 * Widen number columns in place; never narrows, so no stored value changes.
	 *
	 * A failure is logged and the column left as it is: the write path refuses
	 * a value the property's column size cannot hold, so nothing is rounded.
	 *
	 * @param string           $tableName The magic table (without prefix).
	 * @param MagicColumnDrift $columns   The live columns (keyed by physical column name) and the desired ones (keyed by property name).
	 *
	 * @return array<string> The column names widened.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	#[\Override]
	public function widenDecimalColumns(string $tableName, MagicColumnDrift $columns): array {
		$widened = $this->tableAlterer()->widener()->widen(sync: $this->tableSync(tableName: $tableName, columns: $columns));
		if ($widened !== []) {
			$this->catalogue()->bump();
		}

		return $widened;
	}//end widenDecimalColumns()

	/**
	 * Widen every number column of a table to at least the default DECIMAL(20,6).
	 *
	 * The upgrade step runs this over the physical tables, so a table whose
	 * schema no register lists any more is widened too. A property whose
	 * multipleOf needs a larger scale gets it from the reconcile command or its
	 * next schema change.
	 *
	 * @param string $tableName The magic table (without prefix).
	 *
	 * @return array<int, string> The column names widened.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	#[\Override]
	public function widenNumberColumnsToDefault(string $tableName): array {
		$currentColumns = $this->getExistingTableColumns(tableName: $tableName);
		$requiredColumns = $this->tableAlterer()->widener()->defaultSizes(currentColumns: $currentColumns);

		return $this->widenDecimalColumns(tableName: $tableName, columns: new MagicColumnDrift(current: $currentColumns, required: $requiredColumns));
	}//end widenNumberColumnsToDefault()

	/**
	 * Refuse a row holding a number its table's column would round.
	 *
	 * Reads the column's actual size, so a table not yet widened refuses what
	 * its old DECIMAL(10,2) would round instead of rounding it.
	 *
	 * @param array  $row       The prepared row, keyed by column name.
	 * @param string $tableName The magic table (without prefix).
	 *
	 * @throws \OCA\OpenRegister\Exception\ValidationException When a column cannot hold its value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-the-column-cannot-hold-is-refused-not-rounded-req-mtc-002
	 */
	private function refuseNumbersTheColumnsWouldRound(array $row, string $tableName): void {
		$columns = new MagicNumberColumnSizes(db: $this->db, tablePrefix: $this->getTablePrefix(), catalogue: $this->catalogue());
		$sizes = $columns->sizes(tableName: $tableName);
		(new MagicNumberColumn())->assertRowFits(row: $row, columnSizes: $sizes);
	}//end refuseNumbersTheColumnsWouldRound()

	/**
	 * Quote a column or identifier name for the current database platform.
	 *
	 * @param string $name The unquoted identifier name.
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string The quoted identifier.
	 */
	private function quoteIdentifier(string $name, bool $isPostgres): string {
		return (new MagicColumnSql(isPostgres: $isPostgres))->quote(name: $name);
	}//end quoteIdentifier()

	/**
	 * Format a default value for SQL statement.
	 *
	 * @param mixed $default The default value
	 *
	 * @return string SQL-formatted default value
	 */
	private function formatDefaultValueForSQL(mixed $default): string {
		return (new MagicColumnAdder(db: $this->db, logger: $this->logger))->defaultLiteral(default: $default);
	}//end formatDefaultValueForSQL()

	/**
	 * Update table indexes
	 *
	 * @param string $tableName The table name
	 * @param Schema $schema The schema for index analysis
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 */
	#[\Override]
	public function updateTableIndexes(string $tableName, Schema $schema): void {
		// Create what the properties ask for, then drop the convention-named
		// property indexes they no longer ask for (modelling-property-index-switch D-2).
		$this->createTableIndexes(tableName: $tableName, schema: $schema);
		$this->dropUnaskedIndexes(tableName: $tableName, schema: $schema);
	}//end updateTableIndexes()

	/**
	 * Every index on a register+schema table, with the property flag that asked
	 * for each (modelling-property-index-switch D-4). Empty when the table does
	 * not exist yet.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<int, array{name: string, property: string|null, column: string|null, kind: string, flag: string|null}> The indexes.
	 *
	 * @throws Exception When the catalogue cannot be read.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-property-can-ask-for-an-index-without-being-a-facet
	 */
	#[\Override]
	public function tableIndexes(Register $register, Schema $schema): array {
		if ($this->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
			return [];
		}

		$tableName  = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$run        = new MagicTableIndexRun(tableName: $tableName, fullTableName: $this->getFullTableName(tableName: $tableName));
		$isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		$existing   = (new MagicTableIndexCatalogue(db: $this->db))->names(fullTableName: $run->fullTableName, isPostgres: $isPostgres);

		$indexer    = new MagicTableIndexer(postgres: new MagicPostgresIndexes(db: $this->db, logger: $this->logger, trgm: $this->trgmProbe()));

		return $indexer->describe(run: $run, schema: $schema, existing: $existing);
	}//end tableIndexes()

	/**
	 * Create the indexes a register/schema table is missing; an index that exists is left alone.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool Whether the table exists (and so was indexed).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function createMissingIndexes(Register $register, Schema $schema): bool {
		if ($this->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
			return false;
		}

		$this->createTableIndexes(tableName: $this->getTableNameForRegisterSchema(register: $register, schema: $schema), schema: $schema);

		return true;
	}//end createMissingIndexes()

	/**
	 * Whether this instance can build a text-search (trigram) index on a property.
	 *
	 * @return bool True on PostgreSQL with pg_trgm installed.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-property-editor-offers-both-index-kinds
	 */
	#[\Override]
	public function canBuildTextSearchIndex(): bool {
		return $this->hasPgTrgmExtension();
	}//end canBuildTextSearchIndex()

	/**
	 * Drop the property indexes no property flag asks for any more. A catalogue
	 * that cannot be read leaves every index in place and never fails the sync.
	 *
	 * @param string $tableName The table name.
	 * @param Schema $schema    The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 */
	private function dropUnaskedIndexes(string $tableName, Schema $schema): void {
		$run     = new MagicTableIndexRun(tableName: $tableName, fullTableName: $this->getFullTableName(tableName: $tableName));
		$indexer = new MagicTableIndexer(postgres: new MagicPostgresIndexes(db: $this->db, logger: $this->logger, trgm: $this->trgmProbe()));
		$isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		try {
			$existing = (new MagicTableIndexCatalogue(db: $this->db))->names(fullTableName: $run->fullTableName, isPostgres: $isPostgres);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Could not read the table indexes; none dropped',
				context: ['tableName' => $tableName, 'error' => $e->getMessage()]
			);
			return;
		}

		$indexer->dropUnasked(run: $run, schema: $schema, existing: $existing);
	}//end dropUnaskedIndexes()

	/**
	 * Drop table
	 *
	 * @param string $tableName The table name to drop
	 *
	 * @throws Exception If table drop fails
	 *
	 * @return void
	 *
	 * @psalm-suppress UndefinedInterfaceMethod quoteIdentifier exists via DBAL Connection
	 */
	#[\Override]
	public function dropTable(string $tableName): void {
		try {
			$this->executeDropTable(tableName: $tableName);
			$this->forgetDroppedTable(tableName: $tableName);
			$this->logger->debug(
				message: '[MagicMapper] Dropped register+schema table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName]
			);
		} catch (Exception $e) {
			$this->logDropFailure(tableName: $tableName, error: $e);
			throw $e;
		}
	}//end dropTable()

	/**
	 * Log a failed table drop.
	 *
	 * @param string    $tableName The table that could not be dropped.
	 * @param Exception $error     The failure.
	 *
	 * @return void
	 */
	private function logDropFailure(string $tableName, Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Failed to drop table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName, 'error' => $error->getMessage()]
		);
	}//end logDropFailure()

	/**
	 * Run DROP TABLE IF EXISTS for one magic table.
	 *
	 * Quoted via the PLATFORM, not the connection: Nextcloud's ConnectionAdapter has no quoteIdentifier(), so
	 * $connection->quoteIdentifier() threw on every call and dropTable() never dropped anything, which is why
	 * deleted schemas kept leaving their magic table behind (Nextcloud 32 compatible direct SQL).
	 *
	 * @param string $tableName The table name without prefix.
	 *
	 * @return void
	 *
	 * @psalm-suppress UndefinedInterfaceMethod quoteIdentifier exists via DBAL Connection
	 */
	private function executeDropTable(string $tableName): void {
		$connection  = $this->db->getQueryBuilder()->getConnection();
		$quotedTable = $connection->getDatabasePlatform()->quoteIdentifier($this->getFullTableName(tableName: $tableName));
		$connection->executeStatement('DROP TABLE IF EXISTS ' . $quotedTable);
	}//end executeDropTable()

	/**
	 * Take a dropped table out of every request-scoped memo and cache.
	 *
	 * The memos remember only that a table EXISTS, so a later probe in the same request must ask the database
	 * again (object-write-at-instance-floor task 5), and a table recreated under this name is inspected afresh.
	 *
	 * @param string $tableName The table name without prefix.
	 *
	 * @return void
	 */
	private function forgetDroppedTable(string $tableName): void {
		unset($this->requestMemo()->tableExists[$tableName]);
		$this->requestMemo()->liveMagicTables = null;
		$this->catalogue()->bump();
		$this->getMetadataColumnHealer()->forget(tableName: $tableName);

		$cachedKey = (new MagicTableCache())->existingKeyOf(tableName: $tableName);
		if ($cachedKey !== null) {
			$this->invalidateTableCache(cacheKey: $cachedKey);
		}
	}//end forgetDroppedTable()

	/**
	 * Clear all caches for MagicMapper.
	 *
	 * @param int|null $registerId Optional register ID to clear cache for specific register
	 * @param int|null $schemaId Optional schema ID to clear cache for specific schema
	 *
	 * @return void
	 */
	#[\Override]
	public function clearCache(?int $registerId = null, ?int $schemaId = null): void {
		$this->slots()->tableHandler->clearCache(registerId: $registerId, schemaId: $schemaId);
	}//end clearCache()

	/**
	 * Get all existing register+schema tables
	 *
	 * This method scans the database for all tables matching our naming pattern
	 * and returns them as an array of register+schema combinations.
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 */
	#[\Override]
	public function getExistingRegisterSchemaTables(): array {
		return $this->slots()->tableHandler->getExistingRegisterSchemaTables();
	}//end getExistingRegisterSchemaTables()

	/**
	 * Check if MagicMapper is enabled for a register+schema combination
	 *
	 * @param Register $register The register to check
	 * @param Schema $schema The schema to check
	 *
	 * @return bool True if MagicMapper should be used for this register+schema
	 */
	#[\Override]
	public function isMagicMappingEnabled(Register $register, Schema $schema): bool {
		return $this->slots()->tableHandler->isMagicMappingEnabled(register: $register, schema: $schema);
	}//end isMagicMappingEnabled()

	/**
	 * BACKWARD COMPATIBILITY: Check if MagicMapper is enabled for a schema only
	 *
	 * @param Schema $schema The schema to check
	 *
	 * @deprecated Use isMagicMappingEnabled(Register, Schema) instead
	 * @return bool True if MagicMapper should be used for this schema
	 */
	#[\Override]
	public function isMagicMappingEnabledForSchema(Schema $schema): bool {
		return $this->slots()->tableHandler->isMagicMappingEnabledForSchema(schema: $schema);
	}//end isMagicMappingEnabledForSchema()

	// ==================================================================================.
	// OBJECTENTITY-COMPATIBLE METHODS (Internal Magic Table Operations).
	// ==================================================================================.

	/**
	 * Find an object in a register+schema table by identifier, under the same access filters as the list path.
	 *
	 * @param RegisterSchema      $table         The register and schema whose table to search.
	 * @param MagicIdentifierFind $find          The identifier and whether deleted objects count.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return ObjectEntity The found object.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple objects found.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	#[\Override]
	public function findInTable(RegisterSchema $table, MagicIdentifierFind $find, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
		// A schema without a table yet (no object written) holds nothing. Asking PostgreSQL anyway
		// fails with 42P01, and inside a caller's transaction that aborts every later statement (25P02).
		if ($this->ensureTableWhenMagicEnabled(register: $table->register, schema: $table->schema) === false) {
			throw new DoesNotExistException('Object not found: the register+schema table does not exist yet');
		}

		$lookup  = $this->identifierLookup(table: $table, identifier: $find->identifier);
		$posture = new ReadPosture(rbac: $_rbac, multitenancy: $_multitenancy, multitenancyExplicit: false);
		$this->logFindInTable(lookup: $lookup, posture: $posture);

		$qb = $this->findInTableQuery(lookup: $lookup, find: $find);
		$read = new MagicReadTable(schema: $table->schema, registerId: $table->register->getId(), tableName: $lookup->tableName);
		$this->applyFindAccessControl(run: new TableFilterRun(qb: $qb, query: [], table: $read), posture: $posture);
		return $this->fetchSingleObject(qb: $qb, lookup: $lookup);
	}//end findInTable()

	/**
	 * The lookup of one identifier in a register+schema table.
	 *
	 * @param RegisterSchema $table      The register and schema whose table to search.
	 * @param string|int     $identifier The object identifier.
	 *
	 * @return MagicObjectLookup The lookup.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function identifierLookup(RegisterSchema $table, string|int $identifier): MagicObjectLookup {
		return (new MagicObjectLookup(register: $table->register, schema: $table->schema))->lookingFor(
			identifier: $identifier,
			tableName: $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema)
		);
	}//end identifierLookup()

	/**
	 * Log a find by identifier with its table and read posture.
	 *
	 * @param MagicObjectLookup $lookup  The lookup.
	 * @param ReadPosture       $posture The requested RBAC and multitenancy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logFindInTable(MagicObjectLookup $lookup, ReadPosture $posture): void {
		$this->logger->debug(
			message: '[MagicMapper] Finding object in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $lookup->identifier,
				'tableName' => $lookup->tableName,
				'rbac' => $posture->rbac,
				'multitenancy' => $posture->multitenancy,
			]
		);
	}//end logFindInTable()

	/**
	 * The identifier query, without deleted objects unless the find includes them.
	 *
	 * @param MagicObjectLookup   $lookup The lookup.
	 * @param MagicIdentifierFind $find   Whether deleted objects count.
	 *
	 * @return IQueryBuilder The query.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function findInTableQuery(MagicObjectLookup $lookup, MagicIdentifierFind $find): IQueryBuilder {
		$qb = $this->identifierLookupQuery(lookup: $lookup);
		if ($find->includeDeleted === false) {
			$qb->andWhere($qb->expr()->isNull('t.' . self::METADATA_PREFIX . 'deleted'));
		}

		return $qb;
	}//end findInTableQuery()

	/**
	 * Apply the list path's access-control filters to a find by identifier.
	 *
	 * SECURITY (cross-org IDOR fix): the SAME multitenancy + RBAC access-control
	 * filters the list/search path uses, through the search handler's shared
	 * logic, which:
	 * - drops the org filter for `public`-read schemas (published reads,
	 * including anonymous, keep working),
	 * - lets admins (rbac/multitenancy disabled by the controller) and
	 * in-org / owner reads through,
	 * - filters out other-org rows → no row → DoesNotExistException → 404
	 * (existence is not leaked).
	 * An administrator's read skips both filters, yet a scale that binds
	 * administrators still narrows it.
	 *
	 * @param TableFilterRun $run     The query and the table it reads.
	 * @param ReadPosture    $posture The requested RBAC and multitenancy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function applyFindAccessControl(TableFilterRun $run, ReadPosture $posture): void {
		if ($posture->rbac === true || (new OrganisationContext())->multitenancy(requested: $posture->multitenancy) === true) {
			$this->slots()->searchHandler->applyAccessControlToQuery(run: $run, posture: $posture);
			return;
		}

		if ($this->slots()->rbacHandler !== null) {
			$this->slots()->rbacHandler->applyAdministratorClassification(
				call: (new RbacFilterCall(qb: $run->qb, schema: $run->table->schema))->onTable(tableName: (string) $run->table->tableName)
			);
		}
	}//end applyFindAccessControl()

	/**
	 * Create the register+schema table when it is missing and magic mapping is enabled for the schema.
	 *
	 * @param Register $register The register context.
	 * @param Schema   $schema   The schema context.
	 *
	 * @return bool False when the table is missing and magic mapping is off.
	 */
	private function ensureTableWhenMagicEnabled(Register $register, Schema $schema): bool {
		if ($this->existsTableForRegisterSchema(register: $register, schema: $schema) === true) {
			return true;
		}

		$isMagicEnabled = $register->isMagicMappingEnabledForSchema(
			schemaId: $schema->getId(),
			schemaSlug: $schema->getSlug()
		);
		if ($isMagicEnabled === false) {
			return false;
		}

		$this->createLoggedTable(register: $register, schema: $schema);
		return true;
	}//end ensureTableWhenMagicEnabled()

	/**
	 * Log that a magic-enabled pair has no table yet, then create it.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return void
	 */
	private function createLoggedTable(Register $register, Schema $schema): void {
		$this->logger->debug(
			message: '[MagicMapper] Register+schema table does not exist but magic mapping enabled, creating table',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$this->tableIds(register: $register, schema: $schema)]
		);
		$this->ensureTableForRegisterSchema(register: $register, schema: $schema);
	}//end createLoggedTable()

	/**
	 * The register and schema ids of a magic table, as log context.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array{registerId: int|null, schemaId: int|null} The ids.
	 *
	 * @spec exclude logging plumbing, not a capability of its own
	 */
	private function tableIds(Register $register, Schema $schema): array {
		return ['registerId' => $register->getId(), 'schemaId' => $schema->getId()];
	}//end tableIds()

	/**
	 * The query selecting the rows whose ID, UUID, slug or URI is the identifier, key matches first.
	 *
	 * The table alias `t` lets the shared access-control filters (which reference
	 * t._organisation / t._owner) apply, so the single-object read enforces the
	 * same isolation as the list path.
	 *
	 * @param MagicObjectLookup $lookup The lookup.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function identifierLookupQuery(MagicObjectLookup $lookup): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($lookup->tableName, 't');

		$keys = $this->identifierKeyParams(qb: $qb, identifier: $lookup->identifier);
		$qb->where(
			$qb->expr()->orX(
				...array_map(static fn (string $column, IParameter $named): string => $qb->expr()->eq($column, $named), array_keys($keys), $keys),
				...$this->identifierTextMatches(qb: $qb, identifier: $lookup->identifier)
			)
		);

		$this->orderKeyMatchesFirst(qb: $qb, keys: $keys);

		return $qb;
	}//end identifierLookupQuery()

	/**
	 * The id and uuid columns of a lookup with their bound parameters, id first.
	 *
	 * @param IQueryBuilder $qb         The query the parameters bind to.
	 * @param string|int    $identifier The identifier to look up.
	 *
	 * @return array<string, IParameter> Named parameter per qualified column name, kept as a
	 *                                   parameter so the builder does not quote it as a column.
	 */
	private function identifierKeyParams(IQueryBuilder $qb, string|int $identifier): array {
		$prefix = 't.' . self::METADATA_PREFIX;

		return [
			$prefix . 'id' => $qb->createNamedParameter(($this->identifierAsId(identifier: $identifier) ?? -1), IQueryBuilder::PARAM_INT),
			$prefix . 'uuid' => $qb->createNamedParameter($identifier, IQueryBuilder::PARAM_STR),
		];
	}//end identifierKeyParams()

	/**
	 * The slug and uri matches of a lookup, each binding its own parameter, in matching order.
	 *
	 * @param IQueryBuilder $qb         The query the parameters bind to.
	 * @param string|int    $identifier The identifier to look up.
	 *
	 * @return array<int, string> One equality expression per text column.
	 */
	private function identifierTextMatches(IQueryBuilder $qb, string|int $identifier): array {
		$prefix = 't.' . self::METADATA_PREFIX;

		return [
			$qb->expr()->eq($prefix . 'slug', $qb->createNamedParameter($identifier, IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq($prefix . 'uri', $qb->createNamedParameter($identifier, IQueryBuilder::PARAM_STR)),
		];
	}//end identifierTextMatches()

	/**
	 * Run the lookup query and convert its single row to an object.
	 *
	 * @param IQueryBuilder     $qb     The lookup query.
	 * @param MagicObjectLookup $lookup The lookup.
	 *
	 * @throws DoesNotExistException If no row matches, the row does not convert, or the table is absent.
	 * @throws MultipleObjectsReturnedException If the identifier is ambiguous.
	 * @throws ObjectLookupFailedException If the query fails for another reason.
	 *
	 * @return ObjectEntity The found object.
	 */
	private function fetchSingleObject(IQueryBuilder $qb, MagicObjectLookup $lookup): ObjectEntity {
		try {
			return $this->objectOfRows(rows: $this->fetchRows(result: $qb->executeQuery()), lookup: $lookup);
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			throw $e;
		} catch (Exception $e) {
			throw $this->lookupFailure(error: $e, lookup: $lookup);
		}
	}//end fetchSingleObject()

	/**
	 * The one object the fetched rows name.
	 *
	 * @param array<int, array<string, mixed>> $rows   The fetched rows.
	 * @param MagicObjectLookup                $lookup The identifier and its register and schema.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws DoesNotExistException When no row matched or the row cannot be converted.
	 * @throws MultipleObjectsReturnedException When the identifier is ambiguous.
	 */
	private function objectOfRows(array $rows, MagicObjectLookup $lookup): ObjectEntity {
		if ($rows === []) {
			throw new DoesNotExistException('Object not found in magic table');
		}

		// Several rows: a key match wins, otherwise the identifier is ambiguous (#4037).
		$row          = $this->singleRow(rows: $rows, lookup: $lookup);
		$objectEntity = $this->convertRowToObjectEntity(row: $row, _register: $lookup->register, _schema: $lookup->schema);
		if ($objectEntity === null) {
			throw new DoesNotExistException('Failed to convert row to ObjectEntity');
		}

		return $objectEntity;
	}//end objectOfRows()

	/**
	 * Log a failed lookup and return what to throw: absent for a missing table, otherwise unknown.
	 *
	 * @param Exception         $error  The failure.
	 * @param MagicObjectLookup $lookup The identifier and its table.
	 *
	 * @return DoesNotExistException|ObjectLookupFailedException The exception to throw.
	 */
	private function lookupFailure(Exception $error, MagicObjectLookup $lookup): DoesNotExistException|ObjectLookupFailedException {
		$this->logger->error(
			message: '[MagicMapper] Failed to find object in register+schema table',
			context: [
				'file' => __FILE__, 'line' => __LINE__,
				'identifier' => $lookup->identifier, 'tableName' => $lookup->tableName, 'error' => $error->getMessage(),
			]
		);

		// Only an absent table means the object is absent; any other failure leaves it unknown.
		if ($error instanceof \OCP\DB\Exception && $error->getReason() === \OCP\DB\Exception::REASON_DATABASE_OBJECT_NOT_FOUND) {
			return new DoesNotExistException($error->getMessage());
		}

		return new ObjectLookupFailedException(message: $error->getMessage(), code: 0, previous: $error);
	}//end lookupFailure()

	/**
	 * The object id an identifier names, when it is a canonical non-negative integer.
	 *
	 * `2024` is an id; `007`, `7.0`, `1e3` and `7 ` are not, they can only be a slug
	 * (or uuid or uri). The query's id condition and the precedence pick both use this,
	 * so a non-canonical number never reaches an id and never beats an exact slug match.
	 *
	 * @param string|int $identifier The identifier the caller sent.
	 *
	 * @return int|null The id, or null when the identifier is not a canonical integer.
	 */
	private function identifierAsId(string|int $identifier): ?int {
		$text = (string)$identifier;
		if (ctype_digit($text) === false || (string)(int)$text !== $text) {
			return null;
		}

		return (int)$text;
	}//end identifierAsId()

	/**
	 * Pick the row an identifier means among the rows it matched.
	 *
	 * One row is the answer. Several rows: the one whose `_id` or `_uuid` is the
	 * identifier, when exactly one is; when one row has it as `_id` and another as
	 * `_uuid`, the `_uuid` row; otherwise none (the identifier is ambiguous).
	 *
	 * @param list<array<string, mixed>> $rows       The matched rows, at least one.
	 * @param string|int                 $identifier The identifier the caller sent.
	 *
	 * @return array<string, mixed>|null The row, or null when the identifier is ambiguous.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function rowForIdentifier(array $rows, string|int $identifier): ?array {
		if (count($rows) === 1) {
			return $rows[0];
		}

		$byUuid = array_values(array_filter($rows, fn (array $row): bool => $this->rowHasUuid(row: $row, identifier: $identifier)));
		$byKey  = array_values(array_filter($rows, fn (array $row): bool => $this->rowHasKey(row: $row, identifier: $identifier)));

		// "1" can be one object's id and another object's uuid; the uuid is the public identity.
		foreach ([$byKey, $byUuid] as $candidates) {
			if (count($candidates) === 1) {
				return $candidates[0];
			}
		}

		return null;
	}//end rowForIdentifier()

	/**
	 * Whether a row's `_uuid` is the identifier (case-insensitive).
	 *
	 * @param array<string, mixed> $row        The matched row.
	 * @param string|int           $identifier The identifier the caller sent.
	 *
	 * @return bool True when the uuid matches.
	 */
	private function rowHasUuid(array $row, string|int $identifier): bool {
		return strcasecmp((string)($row[self::METADATA_PREFIX . 'uuid'] ?? ''), (string)$identifier) === 0;
	}//end rowHasUuid()

	/**
	 * Whether a row's `_uuid` or `_id` is the identifier.
	 *
	 * @param array<string, mixed> $row        The matched row.
	 * @param string|int           $identifier The identifier the caller sent.
	 *
	 * @return bool True when either key matches.
	 */
	private function rowHasKey(array $row, string|int $identifier): bool {
		return $this->rowHasUuid(row: $row, identifier: $identifier) === true
			|| $this->rowHasId(row: $row, identifier: $identifier) === true;
	}//end rowHasKey()

	/**
	 * Whether a row's `_id` is the identifier, read as the query's id condition reads it.
	 *
	 * @param array<string, mixed> $row        A matched row.
	 * @param string|int           $identifier The identifier the caller sent.
	 *
	 * @return bool True when the identifier is a canonical integer equal to the row's id.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function rowHasId(array $row, string|int $identifier): bool {
		$idParam = $this->identifierAsId(identifier: $identifier);

		return $idParam !== null
			&& isset($row[self::METADATA_PREFIX . 'id']) === true
			&& (int)$row[self::METADATA_PREFIX . 'id'] === $idParam;
	}//end rowHasId()

	/**
	 * The one row an identifier means, or an ambiguity refusal.
	 *
	 * At most IDENTIFIER_MATCH_LIMIT rows come back, key matches first. More than
	 * one row, whatever is cut off, is still ambiguous unless a key match singles
	 * one out: a cut never turns several rows into a single pick.
	 *
	 * Several rows can match one identifier only through a slug, because the
	 * id and uuid are unique. A row matched by its id or uuid wins over rows
	 * matched by a slug that happens to look the same (a numeric slug "2024"
	 * next to the object with id 2024); only when that does not single out
	 * one row is the identifier ambiguous. Both holders are logged for the
	 * administrator and kept out of the message, which can reach an API caller.
	 *
	 * @param list<array<string, mixed>> $rows   The matched rows, at least one.
	 * @param MagicObjectLookup          $lookup The lookup: the identifier the caller sent, its register and schema (log context).
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @throws MultipleObjectsReturnedException When the identifier is ambiguous.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function singleRow(array $rows, MagicObjectLookup $lookup): array {
		$identifier = $lookup->identifier;
		$row        = $this->rowForIdentifier(rows: $rows, identifier: $identifier);
		if ($row !== null) {
			return $row;
		}

		$this->logAmbiguousIdentifier(rows: $rows, lookup: $lookup);
		throw new MultipleObjectsReturnedException(
			sprintf('Identifier "%s" matches more than one object in this register and schema', (string)$identifier)
		);
	}//end singleRow()

	/**
	 * Log that an identifier matched more than one object, naming the register, schema and the first two uuids.
	 *
	 * @param array<int, array<string, mixed>> $rows   The matching rows.
	 * @param MagicObjectLookup                $lookup The identifier and its register and schema.
	 *
	 * @return void
	 */
	private function logAmbiguousIdentifier(array $rows, MagicObjectLookup $lookup): void {
		$this->logger->warning(
			message: self::ambiguousIdentifierMessage(rows: $rows, lookup: $lookup),
			context: [
				'app' => 'openregister',
				'path' => 'lookup',
				'registerId' => $lookup->register->getId(),
				'schemaId' => $lookup->schema->getId(),
				'slug' => (string)$lookup->identifier,
				'uuids' => array_map(static fn (array $match) => ($match[self::METADATA_PREFIX . 'uuid'] ?? null), $rows),
			]
		);
	}//end logAmbiguousIdentifier()

	/**
	 * The warning text for an ambiguous identifier: register and schema by slug and id, and the first two uuids.
	 *
	 * @param array<int, array<string, mixed>> $rows   The matching rows.
	 * @param MagicObjectLookup                $lookup The identifier and its register and schema.
	 *
	 * @return string The message.
	 */
	private static function ambiguousIdentifierMessage(array $rows, MagicObjectLookup $lookup): string {
		return sprintf(
			'[ObjectSlug] Identifier "%s" is ambiguous in register %s (%s) / schema %s (%s): matches objects %s, %s',
			(string)$lookup->identifier,
			(string)$lookup->register->getSlug(),
			(string)$lookup->register->getId(),
			(string)$lookup->schema->getSlug(),
			(string)$lookup->schema->getId(),
			(string)($rows[0][self::METADATA_PREFIX . 'uuid'] ?? '?'),
			(string)($rows[1][self::METADATA_PREFIX . 'uuid'] ?? '?')
		);
	}//end ambiguousIdentifierMessage()

	/**
	 * Sort the rows an identifier matched by its id or uuid first, then by id, and cap them.
	 *
	 * So the precedence pick in singleRow() sees a key match whatever the cap cuts off,
	 * and the same data always gives the same answer.
	 *
	 * @param IQueryBuilder                                          $qb   The identifier query.
	 * @param array<string, \OCP\DB\QueryBuilder\IParameter|string> $keys Key column => its named parameter (id first, then uuid).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function orderKeyMatchesFirst(IQueryBuilder $qb, array $keys): void {
		$matches = [];
		foreach ($keys as $column => $named) {
			$matches[] = $column . ' = ' . (string) $named;
		}

		$qb->addOrderBy($qb->createFunction('CASE WHEN ' . implode(' OR ', $matches) . ' THEN 0 ELSE 1 END'), 'ASC');
		$qb->addOrderBy((string)array_key_first($keys), 'ASC');
		$qb->setMaxResults(self::IDENTIFIER_MATCH_LIMIT);
	}//end orderKeyMatchesFirst()

	/**
	 * Every row of a result, with the cursor closed.
	 *
	 * @param IResult $result The executed query.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	private function fetchRows(IResult $result): array {
		$rows = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = $row;
		}

		$result->closeCursor();
		return $rows;
	}//end fetchRows()

	/**
	 * The slug column of a register+schema table, or null without a table.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return MagicSlugTable|null
	 */
	private function slugTable(Register $register, Schema $schema): ?MagicSlugTable {
		if ($this->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
			return null;
		}

		return new MagicSlugTable(db: $this->db, tableName: $this->getTableNameForRegisterSchema(register: $register, schema: $schema));
	}//end slugTable()

	/**
	 * The live objects whose slug starts with a prefix, as slug => uuid pairs.
	 *
	 * For the seed import to find an object stored under a suffixed slug (`<slug>-<14 digits>`);
	 * the caller keeps the rows that really are a suffixed variant. No RBAC or multitenancy
	 * filter, as for every slug uniqueness query.
	 *
	 * @param RegisterSchema $table  The register and schema whose table to use.
	 * @param string         $prefix The slug prefix, taken literally.
	 * @param int            $limit  Most rows to return.
	 *
	 * @return list<array{slug: string, uuid: string}> The matches.
	 */
	#[\Override]
	public function findSlugsByPrefix(RegisterSchema $table, string $prefix, int $limit=50): array {
		return ($this->slugTable(register: $table->register, schema: $table->schema)?->byPrefix(prefix: $prefix, limit: $limit) ?? []);
	}//end findSlugsByPrefix()

	/**
	 * The slug an object keeps when a move or migration takes it to another register or schema (#4037).
	 *
	 * Resolved lazily, as on restore: the slug handler needs this mapper.
	 *
	 * @param ObjectEntity   $entity The object being moved (still carrying its uuid).
	 * @param RegisterSchema $table  The target register and schema.
	 *
	 * @return string|null The slug to store at the target.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-object-slugs-must-be-unique-within-a-register-and-schema-and-a-colliding-slug-must-not-be-written
	 */
	#[\Override]
	public function slugForMove(ObjectEntity $entity, RegisterSchema $table): ?string {
		return $this->container->get(ObjectSlugTargetInterface::class)->slugForMove(entity: $entity, table: $table);
	}//end slugForMove()

	/**
	 * Return the uuids of live objects that hold a slug in one register+schema table.
	 *
	 * No RBAC or multitenancy filter: uniqueness is a property of the data, so a
	 * caller who cannot see the holder must still not take its slug. Soft-deleted
	 * rows hold no slug, as on the read path.
	 *
	 * @param RegisterSchema $table       The register and schema whose table to use.
	 * @param string         $slug        The slug to look for.
	 * @param string|null $excludeUuid The object being saved, which never collides with itself.
	 *
	 * @return list<string> The holders' uuids (at most one: enough to know the slug is taken).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-object-slugs-must-be-unique-within-a-register-and-schema-and-a-colliding-slug-must-not-be-written
	 */
	#[\Override]
	public function findSlugHolders(RegisterSchema $table, string $slug, ?string $excludeUuid=null): array {
		return ($this->slugTable(register: $table->register, schema: $table->schema)?->holders(slug: $slug, excludeUuid: $excludeUuid) ?? []);
	}//end findSlugHolders()

	/**
	 * Load the slug state a bulk save or a backfill decides against, in two queries.
	 *
	 * `holders` maps each requested slug to the live uuids holding it; `stored`
	 * maps each requested uuid to the slug its live row holds now (null when the
	 * row has none, absent when the row does not exist yet). The IN lists are
	 * split into chunks of 1,000 values. No access filter, as findSlugHolders().
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param list<string>   $slugs Candidate slugs.
	 * @param list<string>   $uuids Uuids of the rows being decided.
	 *
	 * @return array{holders: array<string, list<string>>, stored: array<string, string|null>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	#[\Override]
	public function findSlugState(RegisterSchema $table, array $slugs, array $uuids): array {
		$column = $this->slugTable(register: $table->register, schema: $table->schema);
		return ($column?->state(slugs: $slugs, uuids: $uuids) ?? ['holders' => [], 'stored' => []]);
	}//end findSlugState()

	/**
	 * List every slug held by more than one live object in a register+schema table.
	 *
	 * Slugs are compared case-folded; the report is keyed by the lower-cased slug.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, list<string>> Slug => holder uuids, oldest first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	public function findDuplicateSlugs(Register $register, Schema $schema): array {
		return ($this->slugTable(register: $register, schema: $schema)?->duplicates() ?? []);
	}//end findDuplicateSlugs()

	/**
	 * Every slug held by a live object in a register+schema table, with its holders.
	 *
	 * Only `_uuid` and `_slug` are read, so this stays cheap on large tables.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, list<string>> Slug => holder uuids.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	public function findAllSlugs(Register $register, Schema $schema): array {
		return ($this->slugTable(register: $register, schema: $schema)?->all() ?? []);
	}//end findAllSlugs()

	/**
	 * Page over the live rows of a register+schema table for the slug backfill.
	 *
	 * Keyset-paginated on `_id` (stable while the run writes). Returns the uuid,
	 * the stored slug, `_created` for the oldest-first ordering the caller applies,
	 * and the business data the slug is built from.
	 *
	 * A row that cannot be converted into an object is left out of `rows` and
	 * logged with its uuid, but still counts in `fetched` and moves `lastId`: the
	 * caller pages on what the database returned, so one unreadable row neither
	 * ends the scan early nor is read again.
	 *
	 * @param Register $register   The register.
	 * @param Schema   $schema     The schema.
	 * @param int      $afterId    Last `_id` of the previous page (0 for the first).
	 * @param int      $pageSize   Rows per page.
	 *
	 * @return array{
	 *     rows: list<array{id: int, uuid: string, slug: string|null, created: string|null, object: array}>,
	 *     fetched: int,
	 *     lastId: int
	 * } The convertible rows, how many rows the query returned, and the `_id` of the last one (`$afterId` when none).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	public function findSlugBackfillPage(
		Register $register,
		Schema $schema,
		int $afterId,
		int $pageSize,
	): array {
		$cursor = new SlugBackfillCursor(afterId: $afterId, pageSize: $pageSize);
		return $this->findSlugBackfillPageIn(registerSchema: new RegisterSchema(register: $register, schema: $schema), cursor: $cursor);
	}//end findSlugBackfillPage()

	/**
	 * One page of the rows a slug backfill reads from a register+schema table (see findSlugBackfillPage()).
	 *
	 * @param RegisterSchema     $registerSchema The register and schema.
	 * @param SlugBackfillCursor $cursor         Where the page starts and how many rows it reads.
	 *
	 * @return array{
	 *     rows: list<array{id: int, uuid: string, slug: string|null, created: string|null, object: array}>,
	 *     fetched: int,
	 *     lastId: int
	 * } The page.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function findSlugBackfillPageIn(RegisterSchema $registerSchema, SlugBackfillCursor $cursor): array {
		$register = $registerSchema->register;
		$schema   = $registerSchema->schema;
		$afterId  = $cursor->afterId;
		$pageSize = $cursor->pageSize;

		$table = $this->slugTable(register: $register, schema: $schema);
		if ($table === null) {
			return ['rows' => [], 'fetched' => 0, 'lastId' => $afterId];
		}

		$convert = fn (array $row): ?ObjectEntity => $this->convertRowToObjectEntity(row: $row, _register: $register, _schema: $schema);

		return (new MagicSlugBackfill(table: $table, convert: $convert, logger: $this->logger))->page(afterId: $afterId, pageSize: $pageSize);
	}//end findSlugBackfillPageIn()

	/**
	 * Write one object's slug column directly, for the slug backfill.
	 *
	 * No version bump, audit-trail entry or object event: the slug is derived
	 * metadata, the same as openregister:backfill-system-owner (design D11).
	 *
	 * Only when the row still has no slug (null or empty), so a save that set
	 * the slug while the backfill was planning is not undone.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param string         $uuid  The object.
	 * @param string         $slug  The new slug.
	 *
	 * @return int Rows updated: 0 when the row changed in the meantime.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	public function updateSlugColumn(RegisterSchema $table, string $uuid, string $slug): int {
		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);

		$filled = (new MagicSlugTable(db: $this->db, tableName: $tableName))->fillEmpty(uuid: $uuid, slug: $slug);
		if ($filled > 0) {
			$this->objectIndex()?->setSlug(tableName: $tableName, uuid: $uuid, slug: $slug);
		}

		return $filled;
	}//end updateSlugColumn()

	/**
	 * Add a UUID to one object's `_relations`, touching only that column and `_updated`.
	 *
	 * The inverse side of a relation. The object is not re-saved, so it gets no
	 * version bump; but when the column changed, the same ObjectUpdatedEvent the
	 * full update dispatched still goes out (old object without the UUID, new
	 * object with it), so the audit trail, webhooks, flow triggers, activity
	 * and cache listeners keep seeing the change. Withheld inside a system
	 * operation, as every lifecycle event is.
	 *
	 * @param RegisterSchema $table       The register and schema whose table to use.
	 * @param string         $uuid        The object pointed at.
	 * @param string         $relatedUuid The object that points at it.
	 *
	 * A register and schema without a table hold no object to append to, so
	 * nothing is sent: on PostgreSQL a failed statement aborts the transaction
	 * the save runs in, and the caller's catch would hide that the save itself
	 * is then rolled back.
	 *
	 * @return int Rows updated: 0 when the object is missing, deleted, already holds the UUID or has no table.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function appendRelation(RegisterSchema $table, string $uuid, string $relatedUuid): int {
		if ($this->existsTableForRegisterSchema(register: $table->register, schema: $table->schema) === false) {
			return 0;
		}

		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		$updated   = $this->appendToRelationsColumn(tableName: $tableName, uuid: $uuid, relatedUuid: $relatedUuid);
		if ($updated > 0 && $this->suppressLifecycleEvents() === false) {
			$this->announceAppendedRelation(new: $this->readBackForRelation(table: $table, uuid: $uuid), relatedUuid: $relatedUuid);
		}

		return $updated;
	}//end appendRelation()

	/**
	 * Write the UUID into the table's relations column.
	 *
	 * @param string $tableName   The magic table.
	 * @param string $uuid        The object pointed at.
	 * @param string $relatedUuid The object that points at it.
	 *
	 * @return int Rows updated.
	 */
	protected function appendToRelationsColumn(string $tableName, string $uuid, string $relatedUuid): int {
		return (new MagicRelationsTable(db: $this->db, tableName: $tableName))->append(uuid: $uuid, relatedUuid: $relatedUuid);
	}//end appendToRelationsColumn()

	/**
	 * Dispatch the update event for a relation that was just appended.
	 *
	 * The column is already written; a failure to read the object back is
	 * logged and leaves the write in place, so nothing is dispatched.
	 *
	 * @param ObjectEntity|null $new         The object pointed at, read back; null when that read failed.
	 * @param string            $relatedUuid The UUID that was appended.
	 *
	 * @return void
	 */
	private function announceAppendedRelation(?ObjectEntity $new, string $relatedUuid): void {
		if ($new === null) {
			return;
		}

		(new ObjectEventGate(events: $this->eventDispatcher))->updated(
			new: $new,
			old: $this->withoutRelation(entity: $new, relatedUuid: $relatedUuid)
		);
	}//end announceAppendedRelation()

	/**
	 * Read the object an inverse relation was appended to; a failed read is logged.
	 *
	 * @param RegisterSchema $table The register and schema.
	 * @param string         $uuid  The object pointed at.
	 *
	 * @return ObjectEntity|null The object, or null when it could not be read back.
	 */
	private function readBackForRelation(RegisterSchema $table, string $uuid): ?ObjectEntity {
		try {
			return $this->find(
				identifier: $uuid,
				register: $table->register,
				schema: $table->schema,
				includeDeleted: false,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Exception $e) {
			$this->logRelationReadBackFailed(uuid: $uuid, error: $e);
			return null;
		}
	}//end readBackForRelation()

	/**
	 * Log that an inverse relation was written but the object could not be read back.
	 *
	 * @param string     $uuid  The object pointed at.
	 * @param \Exception $error The read failure.
	 *
	 * @return void
	 */
	private function logRelationReadBackFailed(string $uuid, \Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Inverse relation written, but the object could not be read back for its update event',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'exception' => get_class($error)]
		);
	}//end logRelationReadBackFailed()

	/**
	 * A copy of the object as it was before the given relation was appended.
	 *
	 * @param ObjectEntity $entity      The object with the relation.
	 * @param string       $relatedUuid The UUID that was appended.
	 *
	 * @return ObjectEntity The copy without that relation.
	 */
	private function withoutRelation(ObjectEntity $entity, string $relatedUuid): ObjectEntity {
		$old       = clone $entity;
		$relations = ($entity->getRelations() ?? []);
		$key       = array_search($relatedUuid, $relations, true);
		if ($key !== false) {
			unset($relations[$key]);
		}

		$old->setRelations($relations);
		return $old;
	}//end withoutRelation()

	/**
	 * Find objects by a list of uuids within ONE register+schema table.
	 *
	 * The batched counterpart of {@see findInTable()}: one indexed
	 * `IN` query answers "which of these uuids already exist here" for a whole
	 * batch, where the single-object method answers it one round trip at a time.
	 *
	 * Bulk save needs exactly this question — it has to classify every row of a
	 * batch as create or update before it writes any of them — and asking it per
	 * row made the create/update probe the dominant cost of a bulk write, and
	 * O(N) queries in the one code path whose entire purpose is to avoid them.
	 *
	 * Deliberately bounded to the given register+schema. The unbounded
	 * equivalent ({@see findMultipleAcrossAllMagicTables()}) unions every magic
	 * table on the instance, which answers a DIFFERENT question — "does this
	 * uuid exist anywhere" — and is the wrong one when the caller is deciding
	 * how to write into one specific table.
	 *
	 * No access-control filters are applied: this is an existence probe for
	 * callers that then run their own per-row RBAC check against the returned
	 * entity's owner, exactly as the per-row lookup it replaces did with
	 * `_rbac: false, _multitenancy: false`.
	 *
	 * @param Register $register The register whose table to search.
	 * @param Schema $schema The schema whose table to search.
	 * @param array<int, string> $uuids The uuids to look for.
	 * @param bool $includeDeleted Whether to include soft-deleted rows.
	 *
	 * @return array<string, ObjectEntity> Found entities keyed by uuid; missing uuids are simply absent.
	 */
	#[\Override]
	public function findObjectsByUuidsInRegisterSchema(
		Register $register,
		Schema $schema,
		array $uuids,
		bool $includeDeleted = false,
	): array {
		$lookup = new UuidBatchLookup(uuids: $uuids, includeDeleted: $includeDeleted);
		return $this->findByUuidsIn(table: new RegisterSchema(register: $register, schema: $schema), lookup: $lookup);
	}//end findObjectsByUuidsInRegisterSchema()

	/**
	 * Find objects by a list of uuids within ONE register+schema table, without access-control filters (see findObjectsByUuidsInRegisterSchema()).
	 *
	 * @param RegisterSchema  $table  The register and schema whose table to use.
	 * @param UuidBatchLookup $lookup The uuids to look for and whether soft-deleted rows count.
	 *
	 * @return array<string, ObjectEntity> Found entities keyed by uuid; missing uuids are simply absent.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findByUuidsIn(RegisterSchema $table, UuidBatchLookup $lookup): array {
		if (empty($lookup->uuids) === true
			|| $this->tableExistsForRegisterSchema(register: $table->register, schema: $table->schema) === false
		) {
			return [];
		}

		// Chunked so the parameter list cannot outgrow what the driver accepts;
		// a bulk save chunk can carry tens of thousands of rows.
		$found = [];
		foreach (array_chunk(array_values(array_unique($lookup->uuids)), 1000) as $chunk) {
			$chunkLookup = new UuidBatchLookup(uuids: $chunk, includeDeleted: $lookup->includeDeleted);
			$found       = array_replace($found, $this->findUuidChunkIn(table: $table, lookup: $chunkLookup));
		}

		return $found;
	}//end findByUuidsIn()

	/**
	 * The entities of one uuid chunk in a register+schema table, keyed by uuid.
	 *
	 * An unreadable probe must not be reported as "none of these exist": that
	 * would classify every row as a create and, on a re-run, write duplicates.
	 * The failure is logged and rethrown so the caller falls back to its
	 * per-row lookup instead.
	 *
	 * @param RegisterSchema  $table  The register and schema whose table to use.
	 * @param UuidBatchLookup $lookup At most 1000 distinct uuids and whether soft-deleted rows count.
	 *
	 * @return array<string, ObjectEntity>
	 *
	 * @throws Exception When the probe query fails.
	 */
	private function findUuidChunkIn(RegisterSchema $table, UuidBatchLookup $lookup): array {
		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		try {
			return $this->entitiesByUuid(table: $table, result: $this->uuidChunkQuery(tableName: $tableName, lookup: $lookup)->executeQuery());
		} catch (Exception $e) {
			$this->logger->error(
				message: '[MagicMapper] Bulk uuid existence probe failed',
				context: $this->tableFailureContext(
					tableName: $tableName,
					detail: ['uuids' => count($lookup->uuids), 'error' => $e->getMessage()]
				)
			);
			throw $e;
		}
	}//end findUuidChunkIn()

	/**
	 * The log context of a failed statement on one magic table.
	 *
	 * @param string               $tableName The magic table.
	 * @param array<string, mixed> $detail    What failed, appended after the table name.
	 *
	 * @return array<string, mixed>
	 */
	private function tableFailureContext(string $tableName, array $detail): array {
		return array_merge(['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName], $detail);
	}//end tableFailureContext()

	/**
	 * The select-all query for one uuid chunk, without soft-deleted rows unless the lookup includes them.
	 *
	 * @param string          $tableName The magic table.
	 * @param UuidBatchLookup $lookup    The chunk.
	 *
	 * @return IQueryBuilder
	 */
	private function uuidChunkQuery(string $tableName, UuidBatchLookup $lookup): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($tableName)
			->where(
				$qb->expr()->in(
					self::METADATA_PREFIX . 'uuid',
					$qb->createNamedParameter($lookup->uuids, IQueryBuilder::PARAM_STR_ARRAY)
				)
			);

		if ($lookup->includeDeleted === false) {
			$qb->andWhere($qb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
		}

		return $qb;
	}//end uuidChunkQuery()

	/**
	 * The rows of a result as ORM-sourced entities keyed by uuid, closing its cursor; unconvertible rows are skipped.
	 *
	 * @param RegisterSchema $table  The register and schema the rows belong to.
	 * @param IResult        $result The executed query.
	 *
	 * @return array<string, ObjectEntity>
	 */
	private function entitiesByUuid(RegisterSchema $table, IResult $result): array {
		$found = [];
		while (($row = $result->fetch()) !== false) {
			$entity = $this->convertRowToObjectEntity(row: $row, _register: $table->register, _schema: $table->schema);
			if ($entity !== null) {
				$entity->setSource('orm');
				$found[(string)$entity->getUuid()] = $entity;
			}
		}

		$result->closeCursor();
		return $found;
	}//end entitiesByUuid()

	/**
	 * Fetch the set of existing integer primary keys from a metadata table.
	 *
	 * Used to filter out orphaned magic tables in findAcrossAllMagicTables: a
	 * magic table whose register or schema row was deleted can never hold a
	 * resolvable object, so we skip it instead of querying it.
	 *
	 * @param string $table Unprefixed table name (e.g. `openregister_registers`).
	 *
	 * @return int[] The `id` values present in the table.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	private function getExistingIds(string $table): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($table);
		$ids = $qb->executeQuery()->fetchAll(\PDO::FETCH_COLUMN);

		return array_map('intval', $ids);
	}//end getExistingIds()

	/**
	 * Find an object across all magic tables without knowing register/schema upfront.
	 *
	 * This method searches all existing magic tables for an object by its identifier.
	 * It's useful for operations like lock/unlock where the caller doesn't know
	 * which storage backend contains the object.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count, and the register
	 *                                           to narrow to: a caller that named a register has already said
	 *                                           where the object lives, and null keeps the scan over every table.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}
	 * @throws DoesNotExistException If the object is in no magic table.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Symfony Uid only offers Uuid generation as a static factory.
	 */
	#[\Override]
	public function findAcross(MagicIdentifierFind $find, bool $_rbac=true, bool $_multitenancy=true): array {
		$this->logAcrossStart(identifier: $find->identifier);

		$scope = [
			'candidates' => $this->liveMagicTablesInScope(registerIdScope: $find->registerIdScope),
			'template'   => $this->crossTableTemplate(find: $find, access: ['rbac' => $_rbac, 'multitenancy' => $_multitenancy]),
		];

		// A uuid-shaped identifier is first looked for in the _uuid column of every
		// table, so a row whose slug or uri merely equals another row's uuid can
		// never answer for it, whichever chunk it sits in.
		$hinted = $this->hintedHit(find: $find, scope: $scope);
		if ($hinted !== null) {
			return $hinted;
		}

		return $this->indexedOrScanned(find: $find, scope: $scope);
	}//end findAcross()

	/**
	 * Log the start of a cross-table find.
	 *
	 * @param string|int $identifier The identifier being looked for.
	 *
	 * @return void
	 */
	private function logAcrossStart(string|int $identifier): void {
		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: Starting search',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $identifier,
			]
		);
	}//end logAcrossStart()

	/**
	 * The hit at the table remembered for a uuid-shaped identifier, if any.
	 *
	 * @param MagicIdentifierFind                                          $find  The lookup.
	 * @param array{candidates: array, template: MagicCrossTableHit}       $scope The tables in scope and the hit template.
	 *
	 * @return array|null The hit, or null when the identifier is no uuid or no remembered table holds it.
	 */
	private function hintedHit(MagicIdentifierFind $find, array $scope): ?array {
		if (Uuid::isValid((string)$find->identifier) === false) {
			return null;
		}

		return $this->findAtRememberedTable(candidates: $scope['candidates'], template: $scope['template']);
	}//end hintedHit()

	/**
	 * Answer from the object index while it is complete, else scan the magic tables.
	 *
	 * The index answers in one probe; the scan runs only while it is still being
	 * filled (or is switched off). Two phases instead of one `SELECT *` per table.
	 *
	 * @param MagicIdentifierFind                                          $find  The lookup.
	 * @param array{candidates: array, template: MagicCrossTableHit}       $scope The tables in scope and the hit template.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}
	 * @throws DoesNotExistException If the object is in no magic table.
	 */
	private function indexedOrScanned(MagicIdentifierFind $find, array $scope): array {
		$indexed = $this->findThroughObjectIndex(scope: $scope, registerIdScope: $find->registerIdScope);
		$found   = ($indexed['found'] ?? null);
		$where   = 'the object index';
		if ($indexed['answered'] === false) {
			$found = $this->scanMagicTables(candidates: $scope['candidates'], template: $scope['template']);
			$where = 'any magic table';
		}

		if ($found === null) {
			throw new DoesNotExistException("Object with identifier '{$find->identifier}' not found in $where");
		}

		return $this->rememberUuidHit(identifier: (string)$find->identifier, found: $found);
	}//end indexedOrScanned()

	/**
	 * The lookup template of a cross-table find: its identifier and flags, no hit yet.
	 *
	 * @param MagicIdentifierFind                       $find   The lookup.
	 * @param array{rbac: bool, multitenancy: bool}     $access Whether RBAC and multitenancy filtering apply.
	 *
	 * @return MagicCrossTableHit The template every hit is cloned from.
	 */
	private function crossTableTemplate(MagicIdentifierFind $find, array $access): MagicCrossTableHit {
		$template = new MagicCrossTableHit(identifier: $find->identifier);
		$template->includeDeleted = $find->includeDeleted;
		$template->rbac           = $access['rbac'];
		$template->multitenancy   = $access['multitenancy'];
		return $template;
	}//end crossTableTemplate()

	/**
	 * Scan every candidate table, MAGIC_TABLE_SCAN_CHUNK_SIZE at a time; a uuid held in a _uuid
	 * column wins over any other column's match ({@see self::scanForUuid()}).
	 *
	 * @param array<string, array{registerId: int|string, schemaId: int|string}> $candidates The live tables in scope.
	 * @param MagicCrossTableHit                                                 $template   The identifier and flags of the lookup.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The first readable hit, or null.
	 */
	private function scanMagicTables(array $candidates, MagicCrossTableHit $template): ?array {
		$chunks = array_chunk($candidates, self::MAGIC_TABLE_SCAN_CHUNK_SIZE, true);
		if (Uuid::isValid((string)$template->identifier) === true) {
			return $this->scanForUuid(chunks: $chunks, template: $template);
		}

		return $this->anyColumnPass(chunks: $chunks, template: $template);
	}//end scanMagicTables()

	/**
	 * Scan for a uuid in one ranked pass: a row holding it in `_uuid` wins over a row
	 * whose id, slug or uri merely equals it, whichever chunk either sits in.
	 *
	 * A miss reads every chunk once instead of twice. Only when a located row could
	 * not be read does the any-column pass run again, so an unreadable uuid holder
	 * cannot hide a readable slug holder in the same chunk.
	 *
	 * @param array<int, array<string, array{registerId: int|string, schemaId: int|string}>> $chunks   The live tables in scope, chunked.
	 * @param MagicCrossTableHit                                                             $template The identifier and flags of the lookup.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The first readable hit, or null.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function scanForUuid(array $chunks, MagicCrossTableHit $template): ?array {
		$pass = $this->rankedPass(chunks: $chunks, template: $template);
		if ($pass['found'] !== null || $pass['unreadable'] === false) {
			return $pass['found'];
		}

		return $this->anyColumnPass(chunks: $chunks, template: $template);
	}//end scanForUuid()

	/**
	 * One ranked read of every chunk: the uuid holder at once, else the first other match.
	 *
	 * @param array<int, array<string, array{registerId: int|string, schemaId: int|string}>> $chunks   The live tables in scope, chunked.
	 * @param MagicCrossTableHit                                                             $template The identifier and flags of the lookup.
	 *
	 * @return array{found: array|null, unreadable: bool} The answer, and whether a located row could not be read.
	 */
	private function rankedPass(array $chunks, MagicCrossTableHit $template): array {
		$pass = ['found' => null, 'unreadable' => false];
		foreach ($chunks as $chunk) {
			$hit = $this->rankedChunkHit(chunk: $chunk, template: $template);
			if ($hit['rank'] === 0 && $hit['found'] !== null) {
				return ['found' => $hit['found'], 'unreadable' => false];
			}

			$pass['unreadable'] = ($pass['unreadable'] || $hit['unreadable']);
			$pass['found']    ??= $hit['found'];
		}

		return $pass;
	}//end rankedPass()

	/**
	 * The best-ranked row of one chunk, resolved, or null when the chunk holds no match.
	 *
	 * @param array<string, array{registerId: int|string, schemaId: int|string}> $chunk    The chunk's tables.
	 * @param MagicCrossTableHit                                                 $template The identifier and flags of the lookup.
	 *
	 * @return array{found: array|null, rank: int, unreadable: bool} The resolved row or null, its rank, and whether a located row could not be read.
	 */
	private function rankedChunkHit(array $chunk, MagicCrossTableHit $template): array {
		$probe   = new MagicIdentifierProbe(identifier: (string)$template->identifier, includeDeleted: $template->includeDeleted, rankUuid: true);
		$located = $this->locateIdentifierInMagicTables(tables: array_keys($chunk), probe: $probe);
		if ($located === null) {
			return ['found' => null, 'rank' => 1, 'unreadable' => false];
		}

		$found = $this->resolveLocated(template: $template, located: $located + $chunk[$located['table']]);
		return ['found' => $found, 'rank' => ($located['rank'] ?? 1), 'unreadable' => ($found === null)];
	}//end rankedChunkHit()

	/**
	 * Read every chunk matching any column, and return the first readable hit.
	 *
	 * @param array<int, array<string, array{registerId: int|string, schemaId: int|string}>> $chunks   The live tables in scope, chunked.
	 * @param MagicCrossTableHit                                                             $template The identifier and flags of the lookup.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The hit, or null.
	 */
	private function anyColumnPass(array $chunks, MagicCrossTableHit $template): ?array {
		foreach ($chunks as $chunk) {
			$found = $this->findInMagicTableChunk(chunk: $chunk, template: $template);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end anyColumnPass()

	/**
	 * The passes of a cross-table lookup: a uuid first by the _uuid column only, then by every column.
	 *
	 * @param string $identifier The identifier looked up.
	 *
	 * @return bool[] Per pass, whether it matches the _uuid column only.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Symfony Uid only offers Uuid validation as a static method.
	 */
	private function identifierPasses(string $identifier): array {
		if (Uuid::isValid($identifier) === true) {
			return [true, false];
		}

		return [false];
	}//end identifierPasses()

	/**
	 * Remember the table a uuid was found in, so the next lookup of it probes that table first.
	 *
	 * @param string                                                                   $identifier The identifier looked up.
	 * @param array{object: ObjectEntity, register: Register|null, schema: Schema|null} $found      The answer.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null} The same answer.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Symfony Uid only offers Uuid validation as a static method.
	 */
	private function rememberUuidHit(string $identifier, array $found): array {
		if (Uuid::isValid($identifier) === true) {
			$this->rememberTableOf(identifier: $identifier, found: $found);
		}

		return $found;
	}//end rememberUuidHit()

	/**
	 * Look a uuid up in the one table it was last found in, or null to scan every table.
	 *
	 * A lookup by bare uuid is a UNION over every magic table in scope, which
	 * costs about a second to plan on an instance with a few hundred tables.
	 * The table a uuid was found in is remembered for an hour. The hint is
	 * only a shortcut: its answer counts only when the row it returns carries
	 * exactly that uuid, and a miss (moved, deleted, not readable) falls back
	 * to the full scan.
	 *
	 * @param array<string, array{registerId: int|string, schemaId: int|string}> $candidates The tables in scope.
	 * @param MagicCrossTableHit                                                 $template   The identifier (the uuid) and flags of the lookup.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The answer, or null.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function findAtRememberedTable(array $candidates, MagicCrossTableHit $template): ?array {
		$identifier = (string)$template->identifier;
		$table      = $this->rememberedCandidateTable(identifier: $identifier, candidates: $candidates);
		if ($table === null) {
			return null;
		}

		$found = $this->findInMagicTableChunk(chunk: [$table => $candidates[$table]], template: $template);
		if ($this->foundObjectHasUuid(found: $found, identifier: $identifier) === false) {
			return null;
		}

		return $found;
	}//end findAtRememberedTable()

	/**
	 * The table the location cache remembers for an identifier, when it is one of the candidates.
	 *
	 * @param string $identifier The UUID looked up.
	 * @param array  $candidates The candidate tables, keyed by table name.
	 *
	 * @return string|null The remembered table, or null.
	 */
	private function rememberedCandidateTable(string $identifier, array $candidates): ?string {
		$table = $this->locationCache()?->get(self::LOCATION_KEY_PREFIX . $identifier);
		if (is_string($table) === false || isset($candidates[$table]) === false) {
			return null;
		}

		return $table;
	}//end rememberedCandidateTable()

	/**
	 * Whether a table lookup found the object with this UUID.
	 *
	 * @param array|null $found      The lookup result, with its `object`.
	 * @param string     $identifier The UUID looked up.
	 *
	 * @return bool True when the found object carries the UUID.
	 */
	private function foundObjectHasUuid(?array $found, string $identifier): bool {
		$object = $found['object'] ?? null;

		return $object instanceof ObjectEntity && $object->getUuid() === $identifier;
	}//end foundObjectHasUuid()

	/**
	 * Remember the table a uuid was found in.
	 *
	 * @param string $identifier The uuid.
	 * @param array  $found      The scan's answer.
	 *
	 * @return void
	 */
	private function rememberTableOf(string $identifier, array $found): void {
		$models = $this->modelsOf(found: $found);
		if ($models === null || $this->foundObjectHasUuid(found: $found, identifier: $identifier) === false) {
			return;
		}

		$table = self::TABLE_PREFIX . (int)$models[0]->getId() . '_' . (int)$models[1]->getId();
		$this->locationCache()?->set(self::LOCATION_KEY_PREFIX . $identifier, $table, self::LOCATION_TTL);
	}//end rememberTableOf()

	/**
	 * The register and schema a scan's answer carries, or null when either is missing.
	 *
	 * @param array<string,mixed> $found The scan's answer, or a register and schema pair.
	 *
	 * @return array{0: Register, 1: Schema}|null The register and the schema, or null.
	 */
	private function modelsOf(array $found): ?array {
		['register' => $register, 'schema' => $schema] = ($found + ['register' => null, 'schema' => null]);

		if (($register instanceof Register) && ($schema instanceof Schema)) {
			return [$register, $schema];
		}

		return null;
	}//end modelsOf()

	/**
	 * The distributed cache of uuid locations, or null when none can be made.
	 *
	 * @return \OCP\ICache|null The cache.
	 */
	private function locationCache(): ?\OCP\ICache {
		if ($this->locationCache === false) {
			$this->locationCache = $this->createLocationCache();
		}

		return $this->locationCache;
	}//end locationCache()

	/**
	 * The distributed cache for remembered object locations, or null when none is available.
	 *
	 * @return \OCP\ICache|null The cache.
	 */
	private function createLocationCache(): ?\OCP\ICache {
		try {
			$factory = $this->container->get(ICacheFactory::class);
			if ($this->isAvailableCacheFactory(factory: $factory) === false) {
				return null;
			}

			return $factory->createDistributed('openregister_magic_location');
		} catch (\Throwable $e) {
			return null;
		}
	}//end createLocationCache()

	/**
	 * Whether the container gave a cache factory that has a cache available.
	 *
	 * @param mixed $factory What the container returned for ICacheFactory.
	 *
	 * @return bool True for an available factory.
	 *
	 * @psalm-assert-if-true ICacheFactory $factory
	 */
	private function isAvailableCacheFactory(mixed $factory): bool {
		return $factory instanceof ICacheFactory && $factory->isAvailable() === true;
	}//end isAvailableCacheFactory()

	/**
	 * The object index, or null when it cannot be resolved (a unit test without it).
	 *
	 * @return ObjectIndexMapper|null The index.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function objectIndex(): ?ObjectIndexMapper {
		if ($this->objectIndex === false) {
			$this->objectIndex = null;
			try {
				$index = $this->container->get(ObjectIndexMapper::class);
				if ($index instanceof ObjectIndexMapper === true) {
					$this->objectIndex = $index;
				}
			} catch (\Throwable $e) {
				$this->objectIndex = null;
			}
		}

		return $this->objectIndex;
	}//end objectIndex()

	/**
	 * Find a bare identifier through the object index, when the index is complete.
	 *
	 * Returns ['answered' => false] when the index may not be trusted (not yet
	 * filled, switched off, or a numeric identifier, which the scan also
	 * matches against each table's own `_id` and the index does not hold).
	 * Otherwise the index's answer is final: each table it names is probed for
	 * the identifier, and a miss everywhere means the object does not exist.
	 *
	 * @param array{candidates: array, template: MagicCrossTableHit} $scope           The live tables in scope, and the lookup's identifier and flags.
	 * @param int|null                                               $registerIdScope The register to stay inside.
	 *
	 * @return array{answered: bool, found?: array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null}
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Symfony Uid only offers Uuid generation as a static factory.
	 */
	private function findThroughObjectIndex(array $scope, ?int $registerIdScope): array {
		$template   = $scope['template'];
		$identifier = (string)$template->identifier;
		$index      = $this->readableObjectIndex(identifier: $identifier);
		if ($index === null) {
			return ['answered' => false];
		}

		try {
			$found = $this->probeIndexPasses(template: $template, scope: [$index, $scope['candidates'], $registerIdScope]);
			return ['answered' => true, 'found' => $found];
		} catch (\Throwable $e) {
			$this->logger->warning('[MagicMapper] Object index probe failed, scanning instead: ' . $e->getMessage());
			return ['answered' => false];
		}
	}//end findThroughObjectIndex()

	/**
	 * Run each identifier pass through the object index and return the first hit.
	 *
	 * @param MagicCrossTableHit $template The identifier and flags of the lookup.
	 * @param array $scope The readable object index, the live tables in scope, and the register id to stay inside.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The hit, or null.
	 */
	private function probeIndexPasses(MagicCrossTableHit $template, array $scope): ?array {
		[$index, $candidates, $registerIdScope] = $scope;
		foreach ($this->identifierPasses(identifier: (string)$template->identifier) as $uuidOnly) {
			$tables = $index->locate((string)$template->identifier, $template->includeDeleted, $registerIdScope, $uuidOnly);
			$found  = $this->firstHitIn(tables: $tables, lookup: [$template, $uuidOnly, $candidates]);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end probeIndexPasses()

	/**
	 * Probe the tables the object index named, in order, and return the first hit.
	 *
	 * @param array<int|string, mixed> $tables The tables the index named.
	 * @param array $lookup The lookup template, whether this pass matches the UUID column only, and the live tables in scope.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The hit, or null.
	 */
	private function firstHitIn(array $tables, array $lookup): ?array {
		[$template, $uuidOnly, $candidates] = $lookup;
		foreach ($this->candidatesIn(tables: $tables, candidates: $candidates) as $table => $candidate) {
			$found = $this->findInMagicTableChunk(chunk: [$table => $candidate], template: $template, uuidOnly: $uuidOnly);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end firstHitIn()

	/**
	 * The object index when it can answer a lookup of this identifier: it is enabled, complete and
	 * the identifier is not a bare numeric id (which matches each table's own `_id`, not indexed).
	 *
	 * @param string $identifier The identifier looked up.
	 *
	 * @return ObjectIndexMapper|null The index, or null to scan instead.
	 */
	private function readableObjectIndex(string $identifier): ?ObjectIndexMapper {
		$index = $this->objectIndex();
		if ($index === null || is_numeric($identifier) === true || $index->isReadable() === false) {
			return null;
		}

		return $index;
	}//end readableObjectIndex()

	/**
	 * The candidate tables among the tables the index named, in the index's order.
	 *
	 * @param string[]                                                           $tables     The tables the index named.
	 * @param array<string, array{registerId: int|string, schemaId: int|string}> $candidates The live tables in scope.
	 *
	 * @return array<string, array{registerId: int|string, schemaId: int|string}> The named tables that are in scope.
	 */
	private function candidatesIn(array $tables, array $candidates): array {
		$inScope = [];
		foreach ($tables as $table) {
			if (isset($candidates[$table]) === true) {
				$inScope[$table] = $candidates[$table];
			}
		}

		return $inScope;
	}//end candidatesIn()

	/**
	 * The live (non-orphaned) magic tables, keyed by unprefixed table name, narrowed to one register when named.
	 *
	 * A caller that named a register gets its tables ONLY. Scanning every
	 * register is both wrong (another register's object does not answer
	 * "is this one of mine?") and ruinous: one union branch per magic table
	 * cost ~3.4s to plan on an instance with 2,728 of them (measured
	 * 2026-07-29, ~1.9s of a ~3.0s object create).
	 *
	 * @param int|null $registerIdScope The register to stay inside, or null for every register.
	 *
	 * @return array<string, array{registerId: int|string, schemaId: int|string}>
	 */
	private function liveMagicTablesInScope(?int $registerIdScope): array {
		$candidates = $this->getLiveMagicTables();
		if ($registerIdScope !== null) {
			$candidates = array_filter(
				$candidates,
				static fn (array $meta): bool => (int)$meta['registerId'] === $registerIdScope
			);
		}

		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: Found magic tables',
			context: ['file' => __FILE__, 'line' => __LINE__, 'count' => count($candidates)]
		);

		return $candidates;
	}//end liveMagicTablesInScope()

	/**
	 * Locate, fetch and resolve the identifier in one chunk of magic tables.
	 *
	 * @param array<string, array{registerId: int|string, schemaId: int|string}> $chunk    The tables, keyed by name
	 * @param MagicCrossTableHit                                                 $template The identifier and flags of the lookup
	 * @param bool                                                               $uuidOnly Whether only the _uuid column may match
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The answer, or null to keep scanning.
	 */
	private function findInMagicTableChunk(array $chunk, MagicCrossTableHit $template, bool $uuidOnly=false): ?array {
		$probe   = new MagicIdentifierProbe(identifier: (string)$template->identifier, includeDeleted: $template->includeDeleted, uuidOnly: $uuidOnly);
		$located = $this->locateIdentifierInMagicTables(tables: array_keys($chunk), probe: $probe);
		if ($located === null) {
			return null;
		}

		return $this->resolveLocated(template: $template, located: $located + $chunk[$located['table']]);
	}//end findInMagicTableChunk()

	/**
	 * Fetch and resolve the row a locate query named, or null when it cannot be read.
	 *
	 * @param MagicCrossTableHit $template The identifier and flags of the lookup.
	 * @param array              $located  The located table and row id, with the registerId and schemaId owning the table.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The answer, or null.
	 */
	private function resolveLocated(MagicCrossTableHit $template, array $located): ?array {
		$hit = $this->hitForLocated(template: $template, located: $located);
		$row = $this->fetchMagicRowById(hit: $hit);
		if ($row === null) {
			// Gone between locate and fetch (concurrent hard delete), or the
			// table is unreadable. Keep scanning the other chunks.
			return null;
		}

		$owner = ['registerId' => $located['registerId'], 'schemaId' => $located['schemaId'], 'row' => $row];
		return $this->resolveCrossTableHit(hit: $this->hitWithRow(hit: $hit, found: $owner));
	}//end resolveLocated()

	/**
	 * Copy the lookup template and point it at the located table row.
	 *
	 * @param MagicCrossTableHit $template The identifier and flags of the lookup
	 * @param array              $located  The located table name and row id
	 *
	 * @return MagicCrossTableHit The copy, aimed at the located row.
	 */
	private function hitForLocated(MagicCrossTableHit $template, array $located): MagicCrossTableHit {
		$hit = clone $template;
		$hit->tableName = $located['table'];
		$hit->id        = (int)$located['id'];
		return $hit;
	}//end hitForLocated()

	/**
	 * Attach the fetched row and its owning register and schema ids to a hit.
	 *
	 * @param MagicCrossTableHit $hit   The hit to complete
	 * @param array              $found The row plus the registerId and schemaId owning the table
	 *
	 * @return MagicCrossTableHit The completed hit.
	 */
	private function hitWithRow(MagicCrossTableHit $hit, array $found): MagicCrossTableHit {
		$hit->row        = $found['row'];
		$hit->registerId = $found['registerId'];
		$hit->schemaId   = $found['schemaId'];
		return $hit;
	}//end hitWithRow()

	/**
	 * Turn a located row into the lookup's answer: load its register and
	 * schema, check the caller may read it, and convert it.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}|null The answer, or null to keep scanning.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function resolveCrossTableHit(MagicCrossTableHit $hit): ?array {
		$this->loadCrossTableHitContext(hit: $hit);

		if ($this->crossTableHitIsReadable(hit: $hit) === false) {
			return null;
		}

		$object = $this->hydratedCrossTableHit(hit: $hit);
		if ($object === null) {
			return null;
		}

		return [
			'object' => $object,
			'register' => $hit->register,
			'schema' => $hit->schema,
		];
	}//end resolveCrossTableHit()

	/**
	 * The object a cross-table hit's row hydrates to, or null when it cannot be hydrated; logs which.
	 *
	 * The converter returns null for a row it cannot hydrate. That row is skipped
	 * and the search goes on: one unreadable row must not fail the lookup.
	 *
	 * @param MagicCrossTableHit $hit The hit.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function hydratedCrossTableHit(MagicCrossTableHit $hit): ?ObjectEntity {
		$object = $this->convertRowToObjectEntity(row: $hit->row, _register: $hit->register, _schema: $hit->schema);
		if ($object === null) {
			$this->logUnhydratedCrossTableHit(hit: $hit);
			return null;
		}

		$this->logFoundCrossTableHit(hit: $hit, uuid: $object->getUuid());

		return $object;
	}//end hydratedCrossTableHit()

	/**
	 * Load the register and schema of a located row onto the hit, logging a
	 * warning (and leaving them null) when either cannot be loaded.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function loadCrossTableHitContext(MagicCrossTableHit $hit): void {
		try {
			$hit->register = $this->registerMapper->find(id: $hit->registerId, _multitenancy: false);
			$hit->schema = $this->schemaMapper->find(id: $hit->schemaId, _multitenancy: false);
		} catch (\Exception $e) {
			$this->logCrossTableHitContextFailure(hit: $hit, error: $e->getMessage());
		}
	}//end loadCrossTableHitContext()

	/**
	 * Log that the register or schema of a located row could not be loaded.
	 *
	 * @param MagicCrossTableHit $hit   The located row.
	 * @param string             $error The load failure message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logCrossTableHitContextFailure(MagicCrossTableHit $hit, string $error): void {
		$this->logger->warning(
			message: '[MagicMapper] findAcrossAllMagicTables: Could not load register/schema',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $hit->registerId,
				'schemaId' => $hit->schemaId,
				'error' => $error,
			]
		);
	}//end logCrossTableHitContextFailure()

	/**
	 * Log a located row that matched but could not be hydrated and is skipped.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logUnhydratedCrossTableHit(MagicCrossTableHit $hit): void {
		$this->logger->warning(
			message: '[MagicMapper] findAcrossAllMagicTables: row matched but could not be hydrated; skipping it',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $hit->identifier,
				'registerId' => $hit->registerId,
				'schemaId' => $hit->schemaId,
			]
		);
	}//end logUnhydratedCrossTableHit()

	/**
	 * Log a located row that was hydrated into the lookup's answer.
	 *
	 * @param MagicCrossTableHit $hit  The located row.
	 * @param string|null        $uuid The found object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logFoundCrossTableHit(MagicCrossTableHit $hit, ?string $uuid): void {
		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: Found object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'registerId' => $hit->registerId,
				'schemaId' => $hit->schemaId,
			]
		);
	}//end logFoundCrossTableHit()

	/**
	 * Whether the caller may read a located row.
	 *
	 * SECURITY (cross-org IDOR, openregister#2137): the row is re-read under
	 * the same access control filters the list/search path uses, scoped to
	 * this table. A row those filters remove is treated exactly like "not
	 * found in this table": no distinct error, no existence leak. A row whose
	 * schema could not be resolved fails closed. With RBAC off and
	 * multitenancy not in force the row is readable as is.
	 *
	 * @param MagicCrossTableHit $hit The located row, with its register and schema loaded.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function crossTableHitIsReadable(MagicCrossTableHit $hit): bool {
		if ($this->crossTableHitIsUnscoped(hit: $hit) === true) {
			return true;
		}

		if ($hit->schema === null) {
			$this->logger->warning(
				message: '[MagicMapper] findAcrossAllMagicTables: Denying unverifiable cross-table hit (schema unresolved)',
				context: $this->crossTableHitLogContext(hit: $hit)
			);
			return false;
		}

		return $this->crossTableHitIsPermitted(hit: $hit);
	}//end crossTableHitIsReadable()

	/**
	 * Whether the caller's access control lets a resolved cross-table hit through; a denial is logged.
	 *
	 * @param MagicCrossTableHit $hit The hit.
	 *
	 * @return bool True when permitted.
	 */
	private function crossTableHitIsPermitted(MagicCrossTableHit $hit): bool {
		if ($this->crossTableHitPassesAccessControl(hit: $hit) === true) {
			return true;
		}

		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: Denying cross-org/unauthorized hit',
			context: $this->crossTableHitLogContext(hit: $hit)
		);
		return false;
	}//end crossTableHitIsPermitted()

	/**
	 * Whether a hit is readable as is: RBAC off, multitenancy not in force and no administrator clearance narrowing.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return bool
	 */
	private function crossTableHitIsUnscoped(MagicCrossTableHit $hit): bool {
		return $hit->rbac === false
			&& (new OrganisationContext())->multitenancy(requested: $hit->multitenancy) === false
			&& $this->administratorClassificationNarrows(hit: $hit) === false;
	}//end crossTableHitIsUnscoped()

	/**
	 * The log context of a denied cross-table hit.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return array<string, mixed>
	 */
	private function crossTableHitLogContext(MagicCrossTableHit $hit): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'tableName' => $hit->tableName,
			'registerId' => $hit->registerId,
			'schemaId' => $hit->schemaId,
		];
	}//end crossTableHitLogContext()

	/**
	 * Whether the located row survives a re-read under the list/search access-control filters, scoped to its table.
	 *
	 * @param MagicCrossTableHit $hit The located row, with its schema resolved.
	 *
	 * @return bool
	 */
	private function crossTableHitPassesAccessControl(MagicCrossTableHit $hit): bool {
		$accessQb = $this->crossTableHitQuery(hit: $hit);
		$this->slots()->searchHandler->applyAccessControlToQuery(
			run: new TableFilterRun(
				qb: $accessQb,
				query: [],
				table: new MagicReadTable(schema: $hit->schema, registerId: $hit->register?->getId(), tableName: $hit->tableName)
			),
			posture: new ReadPosture(rbac: $hit->rbac, multitenancy: $hit->multitenancy, multitenancyExplicit: false)
		);

		$accessResult = $accessQb->executeQuery();
		$accessRow    = $accessResult->fetch();
		$accessResult->closeCursor();

		return $accessRow !== false;
	}//end crossTableHitPassesAccessControl()

	/**
	 * The query that re-reads a located row by its id, without soft-deleted rows unless the hit includes them.
	 *
	 * @param MagicCrossTableHit $hit The located row.
	 *
	 * @return IQueryBuilder
	 */
	private function crossTableHitQuery(MagicCrossTableHit $hit): IQueryBuilder {
		$idCol    = 't.' . self::METADATA_PREFIX . 'id';
		$accessQb = $this->db->getQueryBuilder();
		$accessQb->select($idCol)->from($hit->tableName, 't');
		$accessQb->where($accessQb->expr()->eq($idCol, $accessQb->createNamedParameter($hit->id, IQueryBuilder::PARAM_INT)));
		if ($hit->includeDeleted === false) {
			$accessQb->andWhere($accessQb->expr()->isNull('t.' . self::METADATA_PREFIX . 'deleted'));
		}

		return $accessQb;
	}//end crossTableHitQuery()

	/**
	 * Whether a scale that binds administrators narrows this unscoped hit, so it is checked like a scoped one.
	 *
	 * @param MagicCrossTableHit $hit The hit.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function administratorClassificationNarrows(MagicCrossTableHit $hit): bool {
		if ($hit->schema === null || $this->slots()->rbacHandler === null) {
			return false;
		}

		return $this->slots()->rbacHandler->administratorClassificationSql(
			call: (new RbacAccessCall(schema: $hit->schema))->onTable(tableName: $hit->tableName)
		) !== null;
	}//end administratorClassificationNarrows()

	/**
	 * List the live (non-orphaned) magic tables on this instance.
	 *
	 * A table `{prefix}openregister_table_{registerId}_{schemaId}` is only a live
	 * source when BOTH its register row and its schema row still exist; deleting a
	 * register or schema leaves its magic table behind, and dev/CI instances
	 * accumulate thousands of these. A stored object always lives in a table whose
	 * register AND schema rows exist, so filtering to live ids is coverage-safe.
	 *
	 * @return array<string, array{registerId: int, schemaId: int}> Unprefixed table
	 *                                                              name => parent ids.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	private function getLiveMagicTables(): array {
		$memo = $this->requestMemo();
		if ($memo->liveMagicTables === null) {
			$memo->liveMagicTables = $this->loadLiveMagicTables();
		}

		return $memo->liveMagicTables;
	}//end getLiveMagicTables()

	/**
	 * Drop the request-scoped table memos.
	 *
	 * Called whenever a magic table is created, so a write that follows a table
	 * creation in the same request sees the new table rather than a cached
	 * "does not exist" / stale enumeration. A background job calls it before it
	 * looks objects up: a long-running `background-job:worker` outlives the
	 * request the memos were made for, and would not see tables created since.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	#[\Override]
	public function invalidateTableMemos(): void {
		$this->requestMemo()->forgetTables();

		// The statistics handler keeps a THIRD memo of the same fact, and it was
		// not cleared here. A register whose magic table was created after the
		// first statistics call of the request therefore counted zero objects
		// while its table already held them, which is what the dashboard and
		// `exploreSchemaProperties()` were reporting.
		$this->slots()->statisticsHandler?->forgetMagicTableList();

	}//end invalidateTableMemos()

	/**
	 * Enumerate the live magic tables from the database, without memoisation.
	 *
	 * @return array<string, array<string, mixed>> Live tables keyed by unprefixed name.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function loadLiveMagicTables(): array {
		\OCA\OpenRegister\Service\WritePhase::count(event: 'magicTables.enumerate');

		// Get all magic tables from information_schema.
		// NOTE: We use raw SQL here because the query builder adds the table prefix.
		// to information_schema, which is a system schema and shouldn't be prefixed.
		$prefix = $this->getTablePrefix();
		$tablePattern = $prefix . 'openregister_table_%';

		return $this->liveTableMap(tables: $this->magicTableRows(pattern: $tablePattern));
	}//end loadLiveMagicTables()

	/**
	 * Keep the magic tables whose register and schema rows still exist.
	 *
	 * @param array $tables The information_schema rows of the magic tables.
	 *
	 * @return array The live tables by name, each with its registerId and schemaId.
	 */
	private function liveTableMap(array $tables): array {
		// PERF: skip orphaned magic tables instead of querying them.
		$valid = [
			'registers' => array_flip($this->getExistingIds(table: 'openregister_registers')),
			'schemas'   => array_flip($this->getExistingIds(table: 'openregister_schemas')),
		];

		$liveTables = [];
		foreach ($tables as $tableRow) {
			$entry = $this->liveTableEntry(row: $tableRow, valid: $valid);
			if ($entry !== null) {
				$liveTables[$entry['name']] = $entry['ids'];
			}
		}

		return $liveTables;
	}//end liveTableMap()

	/**
	 * Resolve one information_schema row to a live magic table, or null when it is not one.
	 *
	 * @param array $row   The information_schema row.
	 * @param array $valid The existing register and schema ids, flipped, under 'registers' and 'schemas'.
	 *
	 * @return array|null The table name and its ids, or null for a foreign or orphaned table.
	 */
	private function liveTableEntry(array $row, array $valid): ?array {
		$fullTableName = self::rowValue(row: $row, lower: 'table_name', upper: 'TABLE_NAME');
		if ($fullTableName === null) {
			return null;
		}

		// Extract register and schema IDs from table name: oc_openregister_table_{registerId}_{schemaId}.
		$tableName = str_replace($this->getTablePrefix(), '', $fullTableName);
		if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName, $matches) !== 1) {
			return null;
		}

		$ids = ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2]];

		// Orphaned table (register or schema row deleted) cannot hold a
		// resolvable object; skip without querying it.
		if ($this->hasLiveOwners(ids: $ids, valid: $valid) === false) {
			return null;
		}

		return ['name' => $tableName, 'ids' => $ids];
	}//end liveTableEntry()

	/**
	 * Whether both the register and the schema of a magic table still exist.
	 *
	 * @param array $ids   The table's registerId and schemaId.
	 * @param array $valid The existing register and schema ids, flipped, under 'registers' and 'schemas'.
	 *
	 * @return bool True when neither owner was deleted.
	 */
	private function hasLiveOwners(array $ids, array $valid): bool {
		return isset($valid['registers'][$ids['registerId']]) === true && isset($valid['schemas'][$ids['schemaId']]) === true;
	}//end hasLiveOwners()

	/**
	 * Locate which magic table in a chunk holds an identifier (phase 1 of the scan).
	 *
	 * Probes every table in the chunk with a SINGLE `UNION ALL` query instead of one
	 * query per table.
	 *
	 * MEMORY SAFETY: each union branch selects only two scalar columns — the table
	 * name and the bigint `_id` — and the whole union is capped with `LIMIT 1`. It
	 * never selects full object rows. A `SELECT *` union across every magic table
	 * materialises every matching object body at once and has previously caused an
	 * out-of-memory event on this codebase; the narrow projection plus the chunking
	 * plus the LIMIT keep the result set at a single tiny row regardless of how many
	 * tables exist.
	 *
	 * @param string[]             $tables Unprefixed magic table names to probe.
	 * @param MagicIdentifierProbe $probe  What to look for.
	 *
	 * @return array{table: string, id: int}|null The matching table and row id, or null.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function locateIdentifierInMagicTables(array $tables, MagicIdentifierProbe $probe): ?array {
		$branches = $this->unionBranchesFor(tables: $tables, probe: $probe);
		if (empty($branches) === true) {
			return null;
		}

		try {
			$row = $this->runIdentifierUnion(branches: $branches, probe: $probe);
		} catch (\Exception $e) {
			// One structurally broken table fails the whole chunk query. Degrade to a
			// per-table probe for THIS chunk only, so a single bad table cannot hide the
			// other live tables in the chunk.
			$this->logLocateUnionFailure(branchCount: count($branches), error: $e);
			return $this->locatePerTable(tables: $tables, probe: $probe);
		}

		return self::identifierHit(row: $row);
	}//end locateIdentifierInMagicTables()

	/**
	 * The locate UNION branches for a chunk of tables; none for an empty chunk.
	 *
	 * @param array<int, string>   $tables The chunk's magic tables.
	 * @param MagicIdentifierProbe $probe  What to look for.
	 *
	 * @return array<int, string> The branches.
	 */
	private function unionBranchesFor(array $tables, MagicIdentifierProbe $probe): array {
		if (empty($tables) === true) {
			return [];
		}

		return $this->identifierUnionBranches(tables: $tables, probe: $probe);
	}//end unionBranchesFor()

	/**
	 * Log that the locate UNION failed and the chunk falls back to a per-table probe.
	 *
	 * @param int        $branchCount The number of tables in the chunk.
	 * @param \Exception $error       The failure.
	 *
	 * @return void
	 */
	private function logLocateUnionFailure(int $branchCount, \Exception $error): void {
		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: UNION locate failed, probing chunk per table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tables' => $branchCount,
				'error' => $error->getMessage(),
			]
		);
	}//end logLocateUnionFailure()

	/**
	 * The table and id a locate row names, or null when the row is empty or incomplete.
	 *
	 * @param mixed $row The locate row (false or null when nothing matched).
	 *
	 * @return array{table: string, id: int}|null
	 */
	private static function identifierHit(mixed $row): ?array {
		if (is_array($row) === false) {
			return null;
		}

		$hitTable = self::rowValue(row: $row, lower: 'src_table', upper: 'SRC_TABLE');
		$hitId    = self::rowValue(row: $row, lower: 'hit_id', upper: 'HIT_ID');
		if ($hitTable === null || $hitId === null) {
			return null;
		}

		$rank = self::rowValue(row: $row, lower: 'hit_rank', upper: 'HIT_RANK');
		if ($rank === null) {
			return ['table' => (string)$hitTable, 'id' => (int)$hitId];
		}

		return ['table' => (string)$hitTable, 'id' => (int)$hitId, 'rank' => (int)$rank];
	}//end identifierHit()

	/**
	 * A catalogue or locate row's value under its lowercase or its uppercase column name.
	 *
	 * @param array<string,mixed> $row     The row.
	 * @param string              $lower   The lowercase column name.
	 * @param string              $upper   The uppercase column name.
	 * @param mixed               $default The value when neither column is set.
	 *
	 * @return mixed The value, or the default.
	 */
	private static function rowValue(array $row, string $lower, string $upper, mixed $default = null): mixed {
		return ($row[$lower] ?? $row[$upper] ?? $default);
	}//end rowValue()

	/**
	 * Build one `UNION ALL` branch per magic table for the locate query.
	 *
	 * SAFETY GATE: only a table name that matches the strict magic table pattern is
	 * ever embedded. Names originate from information_schema and are re-validated
	 * here, so neither the FROM clause nor the src_table literal can be injected.
	 * The identifier itself is never interpolated: it is always bound.
	 *
	 * @param string[]             $tables Unprefixed magic table names to probe.
	 * @param MagicIdentifierProbe $probe  What to look for.
	 *
	 * @return string[] The branches, in table order.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function identifierUnionBranches(array $tables, MagicIdentifierProbe $probe): array {
		$isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		$quote      = fn (string $name): string => $this->quoteIdentifier(name: $name, isPostgres: $isPostgres);

		[$selected, $where] = $this->identifierSelectAndWhere(quote: $quote, probe: $probe);

		return array_map(
			fn (string $tableName): string => sprintf(
				"(SELECT '%s' AS src_table, %s FROM %s WHERE %s)",
				$tableName,
				$selected,
				$quote($this->getTablePrefix() . $tableName),
				$where
			),
			self::strictMagicTableNames(tables: $tables)
		);
	}//end identifierUnionBranches()

	/**
	 * The select list after src_table (the id, and the rank of a ranked probe) and the WHERE clause of a locate branch.
	 *
	 * @param callable             $quote Quotes an identifier for the platform.
	 * @param MagicIdentifierProbe $probe What to look for.
	 *
	 * @return array{0: string, 1: string} The select list and the WHERE clause.
	 */
	private function identifierSelectAndWhere(callable $quote, MagicIdentifierProbe $probe): array {
		[$idCol, $where] = $this->identifierWhere(quote: $quote, probe: $probe);

		return [$idCol . ' AS hit_id' . self::rankSelect(quote: $quote, probe: $probe), $where];
	}//end identifierSelectAndWhere()

	/**
	 * The rank column of a ranked branch, which puts a `_uuid` match first; empty for other probes.
	 *
	 * @param callable             $quote Quotes an identifier for the platform.
	 * @param MagicIdentifierProbe $probe What to look for.
	 *
	 * @return string The select-list fragment.
	 */
	private static function rankSelect(callable $quote, MagicIdentifierProbe $probe): string {
		if ($probe->rankUuid === false) {
			return '';
		}

		return sprintf(', CASE WHEN %s = ? THEN 0 ELSE 1 END AS hit_rank', $quote(self::METADATA_PREFIX . 'uuid'));
	}//end rankSelect()

	/**
	 * The names that match the strict magic table pattern, in their order; every other name is dropped.
	 *
	 * @param string[] $tables Unprefixed table names.
	 *
	 * @return string[] The magic table names.
	 */
	private static function strictMagicTableNames(array $tables): array {
		return array_values(
			array_filter(
				$tables,
				static fn (string $tableName): bool => preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName) === 1
			)
		);
	}//end strictMagicTableNames()

	/**
	 * The quoted id column and the WHERE clause that matches an id, uuid, slug or uri.
	 *
	 * @param callable             $quote Quotes an identifier for the platform.
	 * @param MagicIdentifierProbe $probe What to look for.
	 *
	 * @return array{0: string, 1: string} The id column and the WHERE clause.
	 */
	private function identifierWhere(callable $quote, MagicIdentifierProbe $probe): array {
		[$idCol, $uuidCol, $slugCol, $uriCol, $deletedCol] = array_map(
			fn (string $column): string => $quote(self::METADATA_PREFIX . $column),
			['id', 'uuid', 'slug', 'uri', 'deleted']
		);

		$deletedCondition = ' AND ' . $deletedCol . ' IS NULL';
		if ($probe->includeDeleted === true) {
			$deletedCondition = '';
		}

		return [$idCol, sprintf('(%s = ? OR %s = ? OR %s = ? OR %s = ?)%s', $idCol, $uuidCol, $slugCol, $uriCol, $deletedCondition)];
	}//end identifierWhere()

	/**
	 * Run the locate union and return its single row.
	 *
	 * Binds four parameters per branch, in branch order: _id as a true integer so
	 * a UUID never reaches the bigint column, then _uuid, _slug and _uri. A
	 * uuid-only probe binds -1 and null for the others, which no row matches.
	 *
	 * @param string[]             $branches The union branches.
	 * @param MagicIdentifierProbe $probe    What to look for.
	 *
	 * @return mixed The fetched row, or false when nothing matched.
	 *
	 * @throws \Exception When the database rejects the query.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function runIdentifierUnion(array $branches, MagicIdentifierProbe $probe): mixed {
		$stmt = $this->db->prepare(self::identifierUnionSql(branches: $branches, probe: $probe));

		$perBranch      = (4 + (int)$probe->rankUuid);
		$parameterCount = ($perBranch * count($branches));
		for ($position = 1; $position <= $parameterCount; $position++) {
			[$value, $type] = $this->probeBinding(probe: $probe, position: $position);
			$stmt->bindValue($position, $value, $type);
		}

		$result = $stmt->execute();
		$row = $result->fetch();
		$result->closeCursor();

		return $row;
	}//end runIdentifierUnion()

	/**
	 * The locate SQL: the union with LIMIT 1, ordered by rank first for a ranked probe.
	 *
	 * @param string[]             $branches The union branches.
	 * @param MagicIdentifierProbe $probe    What to look for.
	 *
	 * @return string The SQL.
	 */
	private static function identifierUnionSql(array $branches, MagicIdentifierProbe $probe): string {
		$union = implode(' UNION ALL ', $branches);
		if ($probe->rankUuid === true) {
			return 'SELECT * FROM (' . $union . ') ranked_hits ORDER BY hit_rank LIMIT 1';
		}

		return $union . ' LIMIT 1';
	}//end identifierUnionSql()

	/**
	 * The value and PDO type bound at one position of the identifier union.
	 *
	 * @param MagicIdentifierProbe $probe    What to look for.
	 * @param int                  $position The 1-based placeholder position.
	 *
	 * @return array{0: mixed, 1: int} The value and its parameter type.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function probeBinding(MagicIdentifierProbe $probe, int $position): array {
		$slot = self::bindingSlot(probe: $probe, position: $position);
		if ($slot < 0) {
			return [$probe->identifier, IQueryBuilder::PARAM_STR];
		}

		if ($slot === 1) {
			return [$probe->idParam, IQueryBuilder::PARAM_INT];
		}

		if ($slot === 2) {
			return [$probe->identifier, IQueryBuilder::PARAM_STR];
		}

		return [$probe->otherParam(), IQueryBuilder::PARAM_STR];
	}//end probeBinding()

	/**
	 * Which value a placeholder takes: 1 the id, 2 the identifier, 3 or 0 slug and uri, -1 the rank's uuid.
	 *
	 * A ranked branch has five placeholders, the rank's uuid in its select list first and then the
	 * four WHERE values, so its slots 2, 3, 4 and 0 map onto the plain slots 1, 2, 3 and 3.
	 *
	 * @param MagicIdentifierProbe $probe    What to look for.
	 * @param int                  $position The 1-based placeholder position.
	 *
	 * @return int The slot.
	 */
	private static function bindingSlot(MagicIdentifierProbe $probe, int $position): int {
		if ($probe->rankUuid === false) {
			return ($position % 4);
		}

		$slot = ($position % 5);
		if ($slot === 1) {
			return -1;
		}

		return (($slot + 3) % 4);
	}//end bindingSlot()

	/**
	 * Locate an identifier by probing each magic table separately (chunk fallback).
	 *
	 * Used only when the chunked UNION query fails, typically because one table in
	 * the chunk lacks the expected metadata columns. A table that errors is logged
	 * and skipped.
	 *
	 * @param string[]             $tables Unprefixed magic table names to probe.
	 * @param MagicIdentifierProbe $probe  What to look for.
	 *
	 * @return array{table: string, id: int}|null The matching table and row id, or null.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function locateIdentifierPerTable(array $tables, MagicIdentifierProbe $probe): ?array {
		foreach ($tables as $tableName) {
			try {
				$hitId = $this->probeTableForIdentifier(tableName: $tableName, probe: $probe);
			} catch (\Exception $e) {
				// Table might not have the expected structure, skip it.
				$this->logTableSearchFailed(tableName: $tableName, error: $e);
				continue;
			}

			if ($hitId !== null) {
				return ['table' => $tableName, 'id' => $hitId];
			}
		}//end foreach

		return null;
	}//end locateIdentifierPerTable()

	/**
	 * The per-table fallback of a chunk whose union failed, ranked when the probe is.
	 *
	 * @param string[]             $tables Unprefixed magic table names to probe.
	 * @param MagicIdentifierProbe $probe  What to look for.
	 *
	 * @return array{table: string, id: int, rank?: int}|null The matching table and row id, or null.
	 */
	private function locatePerTable(array $tables, MagicIdentifierProbe $probe): ?array {
		if ($probe->rankUuid === true) {
			return $this->locateRankedPerTable(tables: $tables, probe: $probe);
		}

		return $this->locateIdentifierPerTable(tables: $tables, probe: $probe);
	}//end locatePerTable()

	/**
	 * The per-table probe of a ranked lookup: there is no shared ORDER BY, so look for the uuid holder first, then any match.
	 *
	 * @param string[]             $tables Unprefixed magic table names to probe.
	 * @param MagicIdentifierProbe $probe  The ranked probe.
	 *
	 * @return array{table: string, id: int, rank: int}|null The matching table, row id and rank, or null.
	 */
	private function locateRankedPerTable(array $tables, MagicIdentifierProbe $probe): ?array {
		foreach ([0 => true, 1 => false] as $rank => $uuidOnly) {
			$pass  = new MagicIdentifierProbe(identifier: $probe->identifier, includeDeleted: $probe->includeDeleted, uuidOnly: $uuidOnly);
			$found = $this->locateIdentifierPerTable(tables: $tables, probe: $pass);
			if ($found !== null) {
				return $found + ['rank' => $rank];
			}
		}

		return null;
	}//end locateRankedPerTable()

	/**
	 * Log that a table could not be searched for an identifier and was skipped.
	 *
	 * @param string     $tableName The table.
	 * @param \Exception $error     The failure.
	 *
	 * @return void
	 */
	private function logTableSearchFailed(string $tableName, \Exception $error): void {
		$this->logger->debug(
			message: '[MagicMapper] findAcrossAllMagicTables: Error searching table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'table' => $tableName,
				'error' => $error->getMessage(),
			]
		);
	}//end logTableSearchFailed()

	/**
	 * Look an identifier up in one magic table, selecting only `_id`.
	 *
	 * @param string               $tableName Unprefixed magic table name; the query builder adds the prefix.
	 * @param MagicIdentifierProbe $probe     What to look for.
	 *
	 * @return int|null The matching row id, or null when the table holds no match.
	 *
	 * @throws \Exception When the database rejects the query.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function probeTableForIdentifier(string $tableName, MagicIdentifierProbe $probe): ?int {
		$idCol = self::METADATA_PREFIX . 'id';
		$searchQb = $this->db->getQueryBuilder();
		$searchQb->select($idCol)->from($tableName);

		$searchQb->where($searchQb->expr()->orX(...self::identifierMatches(qb: $searchQb, probe: $probe)));

		if ($probe->includeDeleted === false) {
			$searchQb->andWhere($searchQb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
		}

		$searchQb->setMaxResults(1);

		return self::probedId(qb: $searchQb, idCol: $idCol);
	}//end probeTableForIdentifier()

	/**
	 * Run a probe query and return the id of its row, or null when nothing matched.
	 *
	 * @param IQueryBuilder $qb    The probe query.
	 * @param string        $idCol The id column.
	 *
	 * @return int|null The id.
	 */
	private static function probedId(IQueryBuilder $qb, string $idCol): ?int {
		$searchResult = $qb->executeQuery();
		$row = $searchResult->fetch();
		$searchResult->closeCursor();

		if (is_array($row) === true && isset($row[$idCol]) === true) {
			return (int)$row[$idCol];
		}

		return null;
	}//end probedId()

	/**
	 * The equality conditions an identifier probe matches on: id, uuid, slug and uri, or only uuid.
	 *
	 * @param IQueryBuilder        $qb    The probe query; it receives the named parameters.
	 * @param MagicIdentifierProbe $probe What to look for.
	 *
	 * @return array The conditions, in column order.
	 */
	private static function identifierMatches(IQueryBuilder $qb, MagicIdentifierProbe $probe): array {
		$matches = [];
		foreach (self::probeColumns(probe: $probe) as $column) {
			$value = $probe->identifier;
			$type  = IQueryBuilder::PARAM_STR;
			if ($column === 'id') {
				$value = $probe->idParam;
				$type  = IQueryBuilder::PARAM_INT;
			}

			$matches[] = $qb->expr()->eq(self::METADATA_PREFIX . $column, $qb->createNamedParameter($value, $type));
		}

		return $matches;
	}//end identifierMatches()

	/**
	 * The metadata columns an identifier probe compares: id, uuid, slug and uri, or only uuid.
	 *
	 * @param MagicIdentifierProbe $probe What to look for.
	 *
	 * @return array<int, string> The column names without prefix.
	 */
	private static function probeColumns(MagicIdentifierProbe $probe): array {
		if ($probe->uuidOnly === true) {
			return ['uuid'];
		}

		return ['id', 'uuid', 'slug', 'uri'];
	}//end probeColumns()

	/**
	 * Fetch one full magic-table row by its primary key (phase 2 of the scan).
	 *
	 * This is the only place the scan selects `*`, and it runs against exactly ONE
	 * table — the one the locate phase matched.
	 *
	 * @param MagicCrossTableHit $hit The located hit: its unprefixed magic table name, the `_id`
	 *                                primary key of the row to fetch and whether to include soft-deleted objects.
	 *
	 * @return array<string, mixed>|null The row, or null when it is gone/unreadable.
	 */
	private function fetchMagicRowById(MagicCrossTableHit $hit): ?array {
		try {
			$row = $this->readMagicRowById(hit: $hit);
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] findAcrossAllMagicTables: Error fetching row',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $hit->tableName, 'error' => $e->getMessage()]
			);
			return null;
		}

		if ($row === false) {
			return null;
		}

		return $row;
	}//end fetchMagicRowById()

	/**
	 * Read the row of a located hit by its `_id` primary key, excluding soft-deleted rows unless the hit asks for them.
	 *
	 * The locate phase already applied the deleted filter; re-applying it keeps the semantics exact under
	 * concurrent soft deletes. The unprefixed table name is used because QueryBuilder adds the prefix.
	 *
	 * @param MagicCrossTableHit $hit The located hit.
	 *
	 * @return array<string, mixed>|false The row, or false when none.
	 */
	private function readMagicRowById(MagicCrossTableHit $hit): array|false {
		$fetchQb = $this->db->getQueryBuilder();
		$fetchQb->select('*')->from($hit->tableName);
		$fetchQb->where($fetchQb->expr()->eq(self::METADATA_PREFIX . 'id', $fetchQb->createNamedParameter($hit->id, IQueryBuilder::PARAM_INT)));
		if ($hit->includeDeleted === false) {
			$fetchQb->andWhere($fetchQb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
		}

		$fetchQb->setMaxResults(1);

		$fetchResult = $fetchQb->executeQuery();
		$row         = $fetchResult->fetch();
		$fetchResult->closeCursor();
		return $row;
	}//end readMagicRowById()

	/**
	 * Find multiple objects by UUIDs across ALL magic tables.
	 *
	 * This method efficiently searches all magic tables for multiple UUIDs in batch.
	 * It's optimized for performance by searching all UUIDs in each table with a single query.
	 *
	 * @param array          $uuids           Array of UUIDs to search for.
	 * @param bool           $includeDeleted  Whether to include soft-deleted objects.
	 * @param int|null       $registerIdScope Only look in this register's tables (null: every table).
	 * @param list<int>|null $schemaIdScope   Only look in these schemas' tables, in any register (null: every schema).
	 *
	 * @return ObjectEntity[] Array of found objects (may be fewer than requested if some not found).
	 */
	#[\Override]
	public function findMultipleAcrossAllMagicTables(
		array $uuids,
		bool $includeDeleted = false,
		?int $registerIdScope = null,
		?array $schemaIdScope = null,
	): array {
		return $this->findMultipleAcross(
			lookup: new UuidBatchLookup(uuids: $uuids, includeDeleted: $includeDeleted),
			registerIdScope: $registerIdScope,
			schemaIdScope: $schemaIdScope
		);
	}//end findMultipleAcrossAllMagicTables()

	/**
	 * Find objects by uuid across the magic tables, narrowed to one register when named (see findMultipleAcrossAllMagicTables()).
	 *
	 * @param UuidBatchLookup $lookup          The uuids and whether soft-deleted rows count.
	 * @param int|null        $registerIdScope Restrict the scan to one register's tables.
	 * @param list<int>|null  $schemaIdScope   Restrict the scan to these schemas' tables.
	 *
	 * @return array The found objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findMultipleAcross(UuidBatchLookup $lookup, ?int $registerIdScope=null, ?array $schemaIdScope=null): array {
		if (empty($lookup->uuids) === true) {
			return [];
		}

		$scan = $this->uuidScan(lookup: $lookup);
		$scan->registerIdScope = $registerIdScope;
		$scan->schemaIdScope = $schemaIdScope;

		$uuidsByTable = $this->locateCrossTableMatches(scan: $scan);
		if ($uuidsByTable === null) {
			return [];
		}

		$foundObjects = $this->fetchCrossTableMatches(scan: $scan, uuidsByTable: $uuidsByTable);
		$this->logBatchComplete(counts: [count($scan->uuids), count($foundObjects), count($uuidsByTable)]);

		return $foundObjects;
	}//end findMultipleAcross()

	/**
	 * Build the cross-table scan that looks up a batch of uuids.
	 *
	 * @param UuidBatchLookup $lookup The uuids and whether soft-deleted rows count.
	 *
	 * @return MagicCrossTableScan The scan, without a register or schema narrowing.
	 */
	private function uuidScan(UuidBatchLookup $lookup): MagicCrossTableScan {
		$uuids = array_unique($lookup->uuids);
		$scan  = new MagicCrossTableScan(label: 'findMultipleAcrossAllMagicTables');
		$scan->includeDeleted = $lookup->includeDeleted;
		$scan->predicate = '_uuid IN (' . implode(',', array_fill(0, count($uuids), '?')) . ')';
		$scan->parameters = $uuids;
		$scan->uuids = array_values($uuids);

		return $scan;
	}//end uuidScan()

	/**
	 * Log that a batch uuid search finished.
	 *
	 * @param array<int,int> $counts Requested, found and tables-with-matches counts, in that order.
	 *
	 * @return void
	 */
	private function logBatchComplete(array $counts): void {
		$this->logger->debug(
			message: '[MagicMapper] findMultipleAcrossAllMagicTables: Batch search complete',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'requestedCount' => $counts[0],
				'foundCount' => $counts[1],
				'tablesWithMatches' => $counts[2],
			]
		);
	}//end logBatchComplete()

	/**
	 * Find objects by uuid across all magic tables, each with every stored column.
	 *
	 * The plain lookup, findMultipleAcrossAllMagicTables(), fills only the name, register,
	 * schema and data. Anything that writes an object back, or decides on its owner, status
	 * or retention, reads it here.
	 *
	 * Soft-deleted objects are left out; findStoredAcrossAllMagicTablesIncludingDeleted() reads them too.
	 *
	 * @param array $uuids The uuids to search for.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The found objects (may be fewer than requested).
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findStoredAcrossAllMagicTables(array $uuids): array {
		return $this->findStoredAcross(uuids: $uuids, includeDeleted: false);
	}//end findStoredAcrossAllMagicTables()

	/**
	 * Find objects by uuid across all magic tables, each with every stored column, soft-deleted ones included.
	 *
	 * @param array $uuids The uuids to search for.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The found objects (may be fewer than requested).
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findStoredAcrossAllMagicTablesIncludingDeleted(array $uuids): array {
		return $this->findStoredAcross(uuids: $uuids, includeDeleted: true);
	}//end findStoredAcrossAllMagicTablesIncludingDeleted()

	/**
	 * Find objects by uuid across all magic tables, each with every stored column.
	 *
	 * @param array $uuids          The uuids to search for.
	 * @param bool  $includeDeleted Whether to include soft-deleted objects.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The found objects (may be fewer than requested).
	 */
	private function findStoredAcross(array $uuids, bool $includeDeleted): array {
		if (empty($uuids) === true) {
			return [];
		}

		$scan         = $this->storedUuidScan(uuids: array_unique($uuids), includeDeleted: $includeDeleted);
		$uuidsByTable = $this->locateCrossTableMatches(scan: $scan);
		if ($uuidsByTable === null) {
			return [];
		}

		return array_values(array_filter($this->fetchCrossTableMatches(scan: $scan, uuidsByTable: $uuidsByTable)));
	}//end findStoredAcross()

	/**
	 * The cross-table scan that matches stored rows by uuid.
	 *
	 * @param array<int,string> $uuids          The uuids to match.
	 * @param bool              $includeDeleted Whether deleted rows match too.
	 *
	 * @return MagicCrossTableScan The scan.
	 */
	private function storedUuidScan(array $uuids, bool $includeDeleted): MagicCrossTableScan {
		$scan = new MagicCrossTableScan(label: 'findStoredAcrossAllMagicTables');
		$scan->includeDeleted = $includeDeleted;
		$scan->storedRows     = true;
		$scan->predicate      = '_uuid IN (' . implode(',', array_fill(0, count($uuids), '?')) . ')';
		$scan->parameters     = $uuids;

		return $scan;
	}//end storedUuidScan()

	/**
	 * Discover every magic table name (oc_openregister_table_<reg>_<schema>).
	 *
	 * @return array<string, array{registerId: int, schemaId: int}> Map of full
	 *                                                              table name to its register/schema ids.
	 */
	private function discoverMagicTables(): array {
		$prefix = $this->getTablePrefix();
		$tables = $this->magicTableRows(pattern: $prefix . 'openregister_table_%');

		$map = [];
		foreach ($tables as $tableRow) {
			$fullTableName = $this->catalogueTableName(row: $tableRow);
			$ids           = $this->magicTableIds(fullTableName: $fullTableName, prefix: $prefix);
			if ($ids !== null) {
				$map[$fullTableName] = $ids;
			}
		}

		return $map;
	}//end discoverMagicTables()

	/**
	 * Find the soft-deleted objects of every magic table the caller may read, newest first.
	 *
	 * Objects live in per-register/schema magic tables, so there is no single
	 * table to query for `/api/deleted`. This scans every magic table for rows
	 * whose `_deleted` marker is set. Each table is narrowed IN THE QUERY to the
	 * rows the caller may read, with the same organisation and RBAC filters the
	 * object list applies ({@see MagicSearchHandler::applyAccessControlToQuery()}),
	 * so a trashed object is never shown to someone who could not read it before
	 * it was deleted, and the total the count answers matches the pages this
	 * returns (openregister#4078). A table whose schema cannot be resolved is
	 * skipped: whether the caller may read it cannot be answered, and the answer is no.
	 *
	 * @param ListQuery $page          The limit (unbounded for all) and offset, applied after the merge.
	 * @param bool      $_rbac         Whether to apply RBAC.
	 * @param bool      $_multitenancy Whether to apply multitenancy.
	 * @param DeletedFilter|null $filter The register, schema and deletion window, or null for the whole bin.
	 *
	 * @return ObjectEntity[] The deleted objects.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	#[\Override]
	public function findDeletedAcross(ListQuery $page, bool $_rbac=true, bool $_multitenancy=true, ?DeletedFilter $filter=null): array {
		return $this->newestFirstPage(
			items: $this->deletedItemsAcross(access: ['rbac' => $_rbac, 'multitenancy' => $_multitenancy], filter: ($filter ?? new DeletedFilter())),
			page: $page
		);
	}//end findDeletedAcross()

	/**
	 * One page of the soft-deleted objects the caller may read, with how many there are in all, from one walk.
	 *
	 * The page is exactly what findDeletedAcross() answers. The
	 * total is the number of objects that walk found before it took the page,
	 * so it never counts a row the listing would not return; the trash list
	 * reads both with one scan of the magic tables instead of two.
	 *
	 * @param ListQuery                               $page   The page: limit and offset (ListQuery::UNBOUNDED for every row).
	 * @param array{rbac?: bool, multitenancy?: bool} $access Apply the schema's read rules (`rbac`) and the organisation
	 *                                                        boundary (`multitenancy`) for the caller; both default to true.
	 * @param DeletedFilter|null                      $filter Only this register, schema and deletion window; null reads the whole bin.
	 *
	 * @return array{objects: ObjectEntity[], total: int} The page and the number of deleted objects in all.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	#[\Override]
	public function findDeletedPageAcrossAllMagicTables(
		ListQuery $page,
		array $access=[],
		?DeletedFilter $filter=null,
	): array {
		$scope = ['rbac' => ($access['rbac'] ?? true), 'multitenancy' => ($access['multitenancy'] ?? true)];
		$items = $this->deletedItemsAcross(access: $scope, filter: ($filter ?? new DeletedFilter()));

		return [
			'objects' => $this->newestFirstPage(items: $items, page: $page),
			'total'   => count($items),
		];
	}//end findDeletedPageAcrossAllMagicTables()

	/**
	 * Every soft-deleted row of the magic tables the caller may read, within the filter, with its raw `_updated` sort key.
	 *
	 * @param array{rbac: bool, multitenancy: bool} $access Whether to apply RBAC and multitenancy.
	 * @param DeletedFilter                         $filter The register, schema and deletion window.
	 *
	 * @return list<array{entity: ObjectEntity, sortKey: string}> The items, in table order.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	private function deletedItemsAcross(array $access, DeletedFilter $filter): array {
		// Collect (entity, sortKey) pairs so the global newest-first ordering is
		// driven by the RAW `_updated` column value rather than the hydrated
		// entity's getUpdated() (which is not always populated and would leave
		// the merged set ordered only by table-discovery order, pushing freshly
		// deleted rows in high-id tables past the pagination window).
		$items = [];

		// Narrowed before the scan: a table outside the filter, or without any row, is never read.
		$tables = array_filter($this->discoverMagicTables(), static fn (array $info): bool => $filter->admitsTable(table: $info));
		$withoutRows = (new EmptyTables(db: $this->db))->tablesWithoutRows(tables: $tables);
		foreach (array_diff_key($tables, $withoutRows) as $info) {
			$items = array_merge($items, $this->deletedItemsOfTable(scan: new DeletedScanTable(table: $info, access: $access), filter: $filter));
		}

		return $items;
	}//end deletedItemsAcross()

	/**
	 * The soft-deleted rows of one magic table the caller may read, within the filter; none when the table cannot be read.
	 *
	 * @param DeletedScanTable $scan   The table and the access rules to apply.
	 * @param DeletedFilter    $filter The register, schema and deletion window.
	 *
	 * @return list<array{entity: ObjectEntity, sortKey: string}> The items.
	 */
	private function deletedItemsOfTable(DeletedScanTable $scan, DeletedFilter $filter): array {
		try {
			return $this->scanDeletedRows(scan: $scan, filter: $filter);
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] findDeletedAcross: skipping table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $scan->bareName(), 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end deletedItemsOfTable()

	/**
	 * Read the soft-deleted rows of one magic table, newest first, scoped to the caller and the filter.
	 *
	 * @param DeletedScanTable $scan   The table and the access rules to apply.
	 * @param DeletedFilter    $filter The register, schema and deletion window.
	 *
	 * @return list<array{entity: ObjectEntity, sortKey: string}> The items.
	 */
	private function scanDeletedRows(DeletedScanTable $scan, DeletedFilter $filter): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($scan->bareName(), 't')
			->where($qb->expr()->isNotNull('t.' . self::METADATA_PREFIX . 'deleted'))
			->orderBy('t.' . self::METADATA_PREFIX . 'updated', 'DESC');
		if ($this->scopeDeletedScanToCaller(qb: $qb, scan: $scan) === false) {
			return [];
		}

		$admitted = static fn (array $row): bool => $filter->admitsMarker(marker: ($row[self::METADATA_PREFIX . 'deleted'] ?? null));
		return $this->deletedItems(rows: array_values(array_filter($qb->executeQuery()->fetchAll(), $admitted)), table: $scan->table);
	}//end scanDeletedRows()

	/**
	 * The register and schema of one magic table, for hydrating its trash rows in full; null when either does not resolve.
	 *
	 * @param array $table The table's registerId and schemaId.
	 *
	 * @return RegisterSchema|null The pair.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function deletedTableContext(array $table): ?RegisterSchema {
		try {
			return new RegisterSchema(
				register: $this->registerMapper->find((int)$table['registerId'], _multitenancy: false, _rbac: false),
				schema: $this->schemaMapper->find((int)$table['schemaId'], _multitenancy: false, _rbac: false)
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end deletedTableContext()

	/**
	 * One trash row as an entity carrying its metadata, the deletion record above all.
	 *
	 * The partial hydration keeps only the uuid, register, schema and name, so a
	 * trash row read that way had no `deleted` record and the listing could not
	 * name its recovery window.
	 *
	 * @param array               $row     The database row.
	 * @param RegisterSchema|null $context The table's register and schema, when they resolve.
	 *
	 * @return ObjectEntity|null The entity.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function deletedRowEntity(array $row, ?RegisterSchema $context): ?ObjectEntity {
		if ($context !== null) {
			$entity = $this->convertRowToObjectEntity(row: $row, _register: $context->register, _schema: $context->schema);
			if ($entity !== null) {
				return $entity;
			}
		}

		return $this->rowToObjectEntity(row: $row);
	}//end deletedRowEntity()

	/**
	 * The deleted rows of one magic table as entities with their raw `_updated` sort key.
	 *
	 * @param array $rows  The rows.
	 * @param array $table The table's registerId and schemaId.
	 *
	 * @return list<array{entity: ObjectEntity, sortKey: string}> The items.
	 */
	private function deletedItems(array $rows, array $table): array {
		$updatedCol = self::METADATA_PREFIX . 'updated';
		$items = [];
		$context = $this->deletedTableContext(table: $table);
		foreach ($rows as $row) {
			$row['_register'] = (string)$table['registerId'];
			$row['_schema'] = (string)$table['schemaId'];
			$entity = $this->deletedRowEntity(row: $row, context: $context);
			if ($entity !== null) {
				$entity->setSource('orm');
				$items[] = ['entity' => $entity, 'sortKey' => (string)($row[$updatedCol] ?? '')];
			}
		}

		return $items;
	}//end deletedItems()

	/**
	 * Order deleted items newest first by raw `_updated` value and take the page.
	 *
	 * @param list<array{entity: ObjectEntity, sortKey: string}> $items The items of every table.
	 * @param ListQuery                                          $page  The limit (unbounded for all) and offset.
	 *
	 * @return ObjectEntity[] The page.
	 */
	private function newestFirstPage(array $items, ListQuery $page): array {
		// Newest-first by raw `_updated` value (ISO-ish strings sort lexically).
		usort(
			$items,
			static function (array $first, array $second): int {
				return strcmp($second['sortKey'], $first['sortKey']);
			}
		);

		$found = array_map(static fn (array $item): ObjectEntity => $item['entity'], $items);

		// Apply pagination after the global merge.
		$limit = $page->limitOrNull();
		if ($page->offset !== null || $limit !== null) {
			$found = array_slice($found, ($page->offset ?? 0), $limit);
		}

		return $found;
	}//end newestFirstPage()

	/**
	 * The file ids of the object folders that belong to one organisation.
	 *
	 * Scans every magic table for live rows whose `_organisation` is the given
	 * uuid and returns their distinct numeric `_folder` values. Not narrowed to
	 * a caller: it measures the organisation, and the caller decides who may
	 * see the measurement.
	 *
	 * @param string $organisationUuid The organisation uuid.
	 *
	 * @return list<int> The folder file ids.
	 *
	 * @throws RuntimeException When a table could not be read: a sum over the tables that could be read would
	 *                           be too low and look measured, so the whole measurement fails (and is logged).
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	#[\Override]
	public function findFolderIdsByOrganisation(string $organisationUuid): array {
		[$folderIds, $failed] = $this->collectOrganisationFolders(organisationUuid: $organisationUuid);
		if ($failed !== []) {
			throw new RuntimeException(
				'The folders of organisation ' . $organisationUuid . ' could not be read from: ' . implode(', ', $failed)
			);
		}

		return array_keys($folderIds);
	}//end findFolderIdsByOrganisation()

	/**
	 * Read the folder ids of an organisation from every magic table.
	 *
	 * @param string $organisationUuid The organisation's uuid.
	 *
	 * @return array{0: array<int|string,true>, 1: array<int,string>} The folder ids as keys, and the tables that could not be read.
	 */
	private function collectOrganisationFolders(string $organisationUuid): array {
		$folderIds = [];
		$failed    = [];
		foreach (array_keys($this->discoverMagicTables()) as $fullTableName) {
			$found = $this->organisationFolderIdsOfTable(fullTableName: $fullTableName, organisationUuid: $organisationUuid);
			if ($found === null) {
				$failed[] = $fullTableName;
				continue;
			}

			$folderIds += array_fill_keys($found, true);
		}

		return [$folderIds, $failed];
	}//end collectOrganisationFolders()

	/**
	 * The numeric folder ids of one organisation's live rows in one magic table.
	 *
	 * NEVER SKIPPED IN SILENCE. A table that fails (a missing _folder/_organisation
	 * column, a lock, a timeout) drops its folders from the sum, and the caller
	 * would show a measured-looking number that is too low. The service contract
	 * is "a figure that cannot be measured is null, never 0", so the caller fails
	 * after the scan, naming every table this returned null for.
	 *
	 * @param string $fullTableName    The magic table, with prefix.
	 * @param string $organisationUuid The organisation uuid.
	 *
	 * @return list<int>|null The folder ids, or null when the table could not be read (logged).
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	private function organisationFolderIdsOfTable(string $fullTableName, string $organisationUuid): ?array {
		try {
			return $this->queryOrganisationFolderIds(
				bareTableName: substr($fullTableName, strlen($this->getTablePrefix())),
				organisationUuid: $organisationUuid
			);
		} catch (\Exception $e) {
			$this->logUnreadableFolderTable(
				context: ['table' => $fullTableName, 'organisation' => $organisationUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end organisationFolderIdsOfTable()

	/**
	 * Read the distinct numeric folder ids of an organisation's live rows in one table.
	 *
	 * @param string $bareTableName    The magic table, without prefix.
	 * @param string $organisationUuid The organisation uuid.
	 *
	 * @return list<int> The folder ids.
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	private function queryOrganisationFolderIds(string $bareTableName, string $organisationUuid): array {
		$organisationCol = 't.' . self::METADATA_PREFIX . 'organisation';
		$folderCol       = 't.' . self::METADATA_PREFIX . 'folder';
		$qb              = $this->db->getQueryBuilder();
		$qb->selectDistinct($folderCol)
			->from($bareTableName, 't')
			->where($qb->expr()->eq($organisationCol, $qb->createNamedParameter($organisationUuid)))
			->andWhere($qb->expr()->isNotNull($folderCol))
			->andWhere($qb->expr()->isNull('t.' . self::METADATA_PREFIX . 'deleted'));
		return $this->numericFirstColumn(result: $qb->executeQuery());
	}//end queryOrganisationFolderIds()

	/**
	 * Read a result's first column, keep its numeric values as ints, and close the result.
	 *
	 * @param IResult $result The query result.
	 *
	 * @return list<int> The numeric values.
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	private function numericFirstColumn(IResult $result): array {
		$ids = [];
		while (($value = $result->fetchOne()) !== false) {
			if (is_numeric($value) === true) {
				$ids[] = (int)$value;
			}
		}

		$result->closeCursor();
		return $ids;
	}//end numericFirstColumn()

	/**
	 * Log a magic table whose organisation folders could not be read.
	 *
	 * @param array $context The table, organisation and error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	private function logUnreadableFolderTable(array $context): void {
		$this->logger->warning(
			message: '[MagicMapper] findFolderIdsByOrganisation: could not read a table',
			context: ['file' => __FILE__, 'line' => __LINE__] + $context
		);
	}//end logUnreadableFolderTable()

	/**
	 * The stored folder file id of each live object, by uuid, across the live magic tables.
	 *
	 * Reads only the uuid and folder columns and applies no RBAC: the object
	 * grant resolver calls it while deciding RBAC. A table that cannot be read
	 * is logged and skipped, which leaves its objects without a folder and so
	 * without a share grant.
	 *
	 * @param string[] $uuids The object uuids.
	 *
	 * @return array<string, int> Uuid => folder file id; objects without a numeric folder are absent.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	#[\Override]
	public function findFolderIdsByUuids(array $uuids): array {
		$uuids = array_values(array_unique(array_filter($uuids, static fn ($uuid) => is_string($uuid) === true && $uuid !== '')));
		if ($uuids === []) {
			return [];
		}

		$folders = [];
		foreach (array_keys($this->getLiveMagicTables()) as $table) {
			$folders = array_replace($folders, $this->folderIdsInTable(table: $table, uuids: $uuids));
		}

		return $folders;
	}//end findFolderIdsByUuids()

	/**
	 * Read the folder id of each given uuid from one magic table; an unreadable table yields what was read so far.
	 *
	 * @param string $table The magic table.
	 * @param array  $uuids The uuids to look up.
	 *
	 * @return array<string,int> The folder ids keyed by uuid.
	 */
	private function folderIdsInTable(string $table, array $uuids): array {
		$found = [];
		try {
			$result = $this->folderQuery(table: $table, uuids: $uuids)->executeQuery();
			while (($row = $result->fetch()) !== false) {
				$found = array_replace($found, $this->folderEntry(row: $row));
			}

			$result->closeCursor();
		} catch (\Exception $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'table' => $table, 'error' => $e->getMessage()];
			$this->logger->warning(message: '[MagicMapper] findFolderIdsByUuids: could not read a table', context: $context);
		}

		return $found;
	}//end folderIdsInTable()

	/**
	 * Build the query that selects the uuid and folder of the live rows with the given uuids.
	 *
	 * @param string $table The magic table.
	 * @param array  $uuids The uuids to look up.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function folderQuery(string $table, array $uuids): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(self::METADATA_PREFIX.'uuid', self::METADATA_PREFIX.'folder')
			->from($table)
			->where($qb->expr()->in(self::METADATA_PREFIX.'uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNull(self::METADATA_PREFIX.'deleted'));

		return $qb;
	}//end folderQuery()

	/**
	 * The uuid-to-folder entry of a row, or nothing when the row has no numeric folder.
	 *
	 * @param array $row The selected row.
	 *
	 * @return array<string,int> Zero or one entry.
	 */
	private function folderEntry(array $row): array {
		if (is_numeric($row[self::METADATA_PREFIX.'folder'] ?? null) === false) {
			return [];
		}

		return [(string)$row[self::METADATA_PREFIX.'uuid'] => (int)$row[self::METADATA_PREFIX.'folder']];
	}//end folderEntry()

	/**
	 * Count an organisation's live objects across the magic tables, of the
	 * given schemas only when ids are given.
	 *
	 * A table that cannot be read fails the count after the scan, naming the
	 * tables, so a caller never shows a figure that is too low.
	 *
	 * @param string          $organisationUuid The organisation.
	 * @param array<int, int> $schemaIds        The schemas to count; empty counts every schema.
	 *
	 * @return int The number of live objects.
	 *
	 * @throws RuntimeException When a table could not be read.
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-an-organisation-quota-limits-its-users-and-its-objects
	 */
	#[\Override]
	public function countObjectsByOrganisation(string $organisationUuid, array $schemaIds=[]): int {
		$tables = array_filter(
			$this->discoverMagicTables(),
			static fn (array $table): bool => $schemaIds === [] || in_array($table['schemaId'], $schemaIds, true) === true
		);
		[$count, $failed] = $this->organisationObjectsAcross(fullTableNames: array_keys($tables), organisationUuid: $organisationUuid);
		if ($failed !== []) {
			throw new RuntimeException('The objects of organisation '.$organisationUuid.' could not be counted in: '.implode(', ', $failed));
		}

		return $count;
	}//end countObjectsByOrganisation()

	/**
	 * The live objects of an organisation summed over tables, and the tables that could not be read.
	 *
	 * @param list<string> $fullTableNames   The prefixed table names.
	 * @param string       $organisationUuid The organisation.
	 *
	 * @return array{0: int, 1: list<string>} The count and the unreadable tables.
	 */
	private function organisationObjectsAcross(array $fullTableNames, string $organisationUuid): array {
		[$count, $failed] = [0, []];
		foreach ($fullTableNames as $fullTableName) {
			try {
				$count += $this->organisationObjectsIn(fullTableName: $fullTableName, organisationUuid: $organisationUuid);
			} catch (\Exception $e) {
				$this->logger->warning(
					message: '[MagicMapper] countObjectsByOrganisation: could not read a table',
					context: ['table' => $fullTableName, 'organisation' => $organisationUuid, 'error' => $e->getMessage()]
				);
				$failed[] = $fullTableName;
			}
		}

		return [$count, $failed];
	}//end organisationObjectsAcross()

	/**
	 * The number of live objects of an organisation in one magic table.
	 *
	 * @param string $fullTableName    The prefixed table name.
	 * @param string $organisationUuid The organisation.
	 *
	 * @return int The count.
	 */
	private function organisationObjectsIn(string $fullTableName, string $organisationUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))
			->from(substr($fullTableName, strlen($this->getTablePrefix())), 't')
			->where($qb->expr()->eq('t.'.self::METADATA_PREFIX.'organisation', $qb->createNamedParameter($organisationUuid)))
			->andWhere($qb->expr()->isNull('t.'.self::METADATA_PREFIX.'deleted'));
		$result = $qb->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();
		return $count;
	}//end organisationObjectsIn()

	/**
	 * Count all soft-deleted objects across ALL magic tables.
	 *
	 * Narrowed per table exactly as {@see findDeletedAcross()}
	 * is, so the total never counts a row the listing would not return.
	 *
	 * @param bool $_rbac Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool $_multitenancy Apply the organisation boundary for the caller.
	 * @param DeletedFilter|null $filter The same filter the listing applies, so the total matches its rows.
	 *
	 * @return int Total soft-deleted object count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	#[\Override]
	public function countDeletedAcrossAllMagicTables(bool $_rbac = true, bool $_multitenancy = true, ?DeletedFilter $filter = null): int {
		$filter ??= new DeletedFilter();
		$total = 0;

		// A table without any row holds no deleted row for anyone: it is not counted.
		$tables = array_filter($this->discoverMagicTables(), static fn (array $info): bool => $filter->admitsTable(table: $info));
		foreach ($this->tablesWithRows(tables: $tables) as $info) {
			$scan   = new DeletedScanTable(table: $info, access: ['rbac' => $_rbac, 'multitenancy' => $_multitenancy]);
			$total += $this->countDeletedOrNone(scan: $scan, filter: $filter);
		}

		return $total;
	}//end countDeletedAcrossAllMagicTables()

	/**
	 * The soft-deleted rows of one table, or 0 when that table cannot be counted.
	 *
	 * @param DeletedScanTable $scan   The table and the caller's access.
	 * @param DeletedFilter    $filter The filter the listing applies.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	private function countDeletedOrNone(DeletedScanTable $scan, DeletedFilter $filter): int {
		try {
			return $this->countDeletedInTable(scan: $scan, filter: $filter);
		} catch (\Exception) {
			return 0;
		}
	}//end countDeletedOrNone()

	/**
	 * How many soft-deleted objects the caller may read, in all and since each given moment, from one walk.
	 *
	 * Each table is narrowed as {@see countDeletedAcrossAllMagicTables()}
	 * narrows it, and its deleted markers are read once: the total counts
	 * them all, and a moment counts the markers its deletion window admits,
	 * exactly as a count with that window would. A table without any row is
	 * passed by, as in every trash scan.
	 *
	 * @param array<string, \DateTimeImmutable> $since         The moments, by the key their count is answered under.
	 * @param bool                               $_rbac         Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool                               $_multitenancy Apply the organisation boundary for the caller.
	 *
	 * @return array{total: int, since: array<string, int>, byDeleter: array<string, int>, oldest: \DateTimeImmutable|null}
	 *     The total, the count since each moment by its key, the count per deleting user and the oldest deletion.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	#[\Override]
	public function countDeletedSinceAcrossAllMagicTables(array $since, bool $_rbac=true, bool $_multitenancy=true): array {
		$tally = new DeletedMarkerTally(
			windows: array_map(static fn (\DateTimeImmutable $moment): DeletedFilter => new DeletedFilter(deletedSince: $moment), $since)
		);

		foreach ($this->tablesWithRows(tables: $this->discoverMagicTables()) as $info) {
			foreach ($this->markersOrNone(scan: new DeletedScanTable(table: $info, access: ['rbac' => $_rbac, 'multitenancy' => $_multitenancy])) as $marker) {
				$tally->add(marker: $marker);
			}
		}

		return $tally->toArray();
	}//end countDeletedSinceAcrossAllMagicTables()

	/**
	 * The deletion markers of one table, or none when the table cannot be read.
	 *
	 * @param DeletedScanTable $scan The table and its access posture.
	 *
	 * @return iterable The markers.
	 */
	private function markersOrNone(DeletedScanTable $scan): iterable {
		try {
			return $this->deletedMarkersInTable(scan: $scan);
		} catch (\Exception $e) {
			return [];
		}
	}//end markersOrNone()

	/**
	 * The given tables minus those that hold no row at all.
	 *
	 * @param array<string, array<string, mixed>> $tables The discovered tables, by full table name.
	 *
	 * @return array<string, array<string, mixed>> The tables with at least one row.
	 */
	private function tablesWithRows(array $tables): array {
		$withoutRows = (new EmptyTables(db: $this->db))->tablesWithoutRows(tables: $tables);
		return array_diff_key($tables, $withoutRows);
	}//end tablesWithRows()

	/**
	 * The deleted markers of one magic table's rows the caller may read; none when the table cannot be narrowed.
	 *
	 * @param DeletedScanTable $scan The table, its register and schema, and the caller's access flags.
	 *
	 * @return list<mixed> The `_deleted` markers, one per deleted row.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	private function deletedMarkersInTable(DeletedScanTable $scan): array {
		$deletedCol = 't.' . self::METADATA_PREFIX . 'deleted';
		$qb = $this->db->getQueryBuilder();
		$qb->select($deletedCol)->from($scan->bareName(), 't')->where($qb->expr()->isNotNull($deletedCol));

		if ($this->scopeDeletedScanToCaller(qb: $qb, scan: $scan) === false) {
			return [];
		}

		$markers = [];
		$res = $qb->executeQuery();
		while (($row = $res->fetch()) !== false) {
			$markers[] = ($row[self::METADATA_PREFIX . 'deleted'] ?? null);
		}

		$res->closeCursor();
		return $markers;
	}//end deletedMarkersInTable()

	/**
	 * The deleted rows of one magic table the caller may read, within the filter.
	 *
	 * Without a deletion window this is a COUNT(*). With one, the markers are
	 * read and compared exactly as the listing compares them.
	 *
	 * @param DeletedScanTable $scan   The table, its register and schema, and the caller's access flags.
	 * @param DeletedFilter    $filter The filter.
	 *
	 * @return int The count; 0 when the table must be skipped.
	 */
	private function countDeletedInTable(DeletedScanTable $scan, DeletedFilter $filter): int {
		$qb = $this->db->getQueryBuilder();
		// Build the COUNT expression only when counting: a marker read selects the column itself.
		$selection = 't.' . self::METADATA_PREFIX . 'deleted';
		if ($filter->readsMarkers() === false) {
			$selection = $qb->func()->count('*', 'cnt');
		}

		$qb->select($selection);

		$qb->from($scan->bareName(), 't')->where($qb->expr()->isNotNull('t.' . self::METADATA_PREFIX . 'deleted'));

		if ($this->scopeDeletedScanToCaller(qb: $qb, scan: $scan) === false) {
			return 0;
		}

		return $this->countDeletedRows(res: $qb->executeQuery(), filter: $filter);
	}//end countDeletedInTable()

	/**
	 * Count the rows of an executed trash scan: the COUNT(*) value, or the markers the filter admits.
	 *
	 * @param IResult       $res    The executed scan; closed here.
	 * @param DeletedFilter $filter The filter.
	 *
	 * @return int The count.
	 */
	private function countDeletedRows(IResult $res, DeletedFilter $filter): int {
		if ($filter->readsMarkers() === false) {
			$row = $res->fetch();
			$res->closeCursor();
			return (int)($row['cnt'] ?? 0);
		}

		$count = $this->countAdmittedMarkers(res: $res, filter: $filter);
		$res->closeCursor();

		return $count;
	}//end countDeletedRows()

	/**
	 * How many rows of a result carry a deleted marker the filter admits.
	 *
	 * @param IResult       $res    The result.
	 * @param DeletedFilter $filter The deleted filter.
	 *
	 * @return int The count.
	 */
	private function countAdmittedMarkers(IResult $res, DeletedFilter $filter): int {
		$count = 0;
		while (($row = $res->fetch()) !== false) {
			if ($filter->admitsMarker(marker: ($row[self::METADATA_PREFIX . 'deleted'] ?? null)) === true) {
				$count++;
			}
		}

		return $count;
	}//end countAdmittedMarkers()

	/**
	 * Narrow one magic table's trash scan to the rows the caller may read.
	 *
	 * Delegates to the list path's own access control, so the trash and the
	 * object list cannot disagree about who sees a row.
	 *
	 * @param IQueryBuilder    $qb   The scan, already reading the table as alias `t`.
	 * @param DeletedScanTable $scan The table's register and schema, and whether the read rules and the organisation boundary apply.
	 *
	 * @return bool False when the table must be skipped because its schema cannot be resolved.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function scopeDeletedScanToCaller(IQueryBuilder $qb, DeletedScanTable $scan): bool {
		if ($scan->rbac() === false && (new OrganisationContext())->multitenancy(requested: $scan->multitenancy()) === false) {
			return true;
		}

		$schema = $this->scanSchemaOrNull(table: $scan->table);
		if ($schema === null) {
			return false;
		}

		$this->applyDeletedScanAccess(qb: $qb, scan: $scan, schema: $schema);

		return true;
	}//end scopeDeletedScanToCaller()

	/**
	 * Apply the caller's RBAC and tenancy filters to a deleted-objects scan query.
	 *
	 * @param IQueryBuilder    $qb     The scan query.
	 * @param DeletedScanTable $scan   The scanned table.
	 * @param Schema           $schema The table's schema.
	 *
	 * @return void
	 */
	private function applyDeletedScanAccess(IQueryBuilder $qb, DeletedScanTable $scan, Schema $schema): void {
		$run     = new TableFilterRun(qb: $qb, query: [], table: $this->deletedScanReadTable(schema: $schema, table: $scan->table));
		$posture = new ReadPosture(rbac: $scan->rbac(), multitenancy: $scan->multitenancy(), multitenancyExplicit: false);
		$this->slots()->searchHandler->applyAccessControlToQuery(run: $run, posture: $posture);
	}//end applyDeletedScanAccess()

	/**
	 * Resolves a scanned table's schema without access checks.
	 *
	 * @param array $table The scanned table descriptor.
	 *
	 * @return Schema|null Null when the schema cannot be resolved.
	 */
	private function scanSchemaOrNull(array $table): ?Schema {
		try {
			return $this->schemaMapper->find(id: $table['schemaId'], _rbac: false, _multitenancy: false);
		} catch (\Exception $e) {
			return null;
		}
	}//end scanSchemaOrNull()

	/**
	 * The read table a deleted-scan access filter runs against.
	 *
	 * @param Schema               $schema The schema of the scanned table.
	 * @param array<string, mixed> $table  The scanned table (registerId, schemaId).
	 *
	 * @return MagicReadTable The read table.
	 */
	private function deletedScanReadTable(Schema $schema, array $table): MagicReadTable {
		return new MagicReadTable(
			schema: $schema,
			registerId: $table['registerId'],
			tableName: self::TABLE_PREFIX . $table['registerId'] . '_' . $table['schemaId']
		);
	}//end deletedScanReadTable()

	/**
	 * Find all objects across ALL magic tables that have the given UUID in their relations.
	 *
	 * This method searches across all magic tables to find objects that reference the given UUID.
	 * Relations are stored as JSON objects like {"fieldName": "uuid", ...}.
	 *
	 * @param string $uuid The UUID to search for in relations.
	 * @param bool $includeDeleted Whether to include deleted objects.
	 *
	 * @return ObjectEntity[] Array of found ObjectEntity objects.
	 */
	#[\Override]
	public function findByRelationAcrossAllMagicTables(string $uuid, bool $includeDeleted = false): array {
		if (empty($uuid) === true) {
			return [];
		}

		$scan         = $this->relationMentionScan(uuid: $uuid, includeDeleted: $includeDeleted);
		$uuidsByTable = $this->locateCrossTableMatches(scan: $scan);
		if ($uuidsByTable === null) {
			return [];
		}

		$foundObjects = $this->fetchCrossTableMatches(scan: $scan, uuidsByTable: $uuidsByTable);

		$this->logRelationSearchComplete(uuid: $uuid, counts: [count($foundObjects), count($uuidsByTable)]);

		return $foundObjects;
	}//end findByRelationAcrossAllMagicTables()

	/**
	 * Debug-log a finished cross-table relation search.
	 *
	 * @param string $uuid   The uuid searched for.
	 * @param array{0: int, 1: int} $counts The objects found and the tables with matches.
	 *
	 * @return void
	 */
	private function logRelationSearchComplete(string $uuid, array $counts): void {
		[$found, $tables] = $counts;
		$this->logger->debug(
			message: '[MagicMapper] findByRelationAcrossAllMagicTables: Search complete',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'foundCount' => $found, 'tablesWithMatches' => $tables]
		);
	}//end logRelationSearchComplete()

	/**
	 * The cross-table scan for rows whose relations mention a uuid anywhere.
	 *
	 * Relations are stored as JSON like {"fieldName": "uuid"}, so the quoted
	 * uuid anywhere in the text is a reference to it.
	 *
	 * @param string $uuid           The referenced uuid.
	 * @param bool   $includeDeleted Whether soft-deleted rows count.
	 *
	 * @return MagicCrossTableScan The scan.
	 */
	private function relationMentionScan(string $uuid, bool $includeDeleted): MagicCrossTableScan {
		$relations = 'CAST(_relations AS CHAR)';
		if (stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false) {
			$relations = '_relations::text';
		}

		$scan = new MagicCrossTableScan(label: 'findByRelationAcrossAllMagicTables');
		$scan->includeDeleted = $includeDeleted;
		$scan->predicate      = "{$relations} LIKE ?";
		$scan->parameters     = ['%"' . $uuid . '"%'];
		return $scan;
	}//end relationMentionScan()

	/**
	 * The magic tables with a live row whose relations mention the uuid anywhere, in one query.
	 *
	 * One UNION ALL over every magic table with `_relations` (as text) LIKE
	 * `%<uuid>%`: every row a relation filter on the uuid matches, exact or as
	 * the end of a URL, mentions it, so a table not listed holds no such row.
	 *
	 * @param string $uuid The referenced uuid.
	 *
	 * @return array<string, array{registerId: int, schemaId: int}>|null By full table name; null when the probe failed.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-any-object-reads-the-records-that-reference-it-req-ohc-001
	 */
	#[\Override]
	public function tablesRelatingTo(string $uuid): ?array {
		if ($uuid === '') {
			return [];
		}

		$scan    = $this->relationsScanFor(uuid: $uuid);
		$located = $this->locateCrossTableMatches(scan: $scan);
		if ($scan->tables === []) {
			return [];
		}

		if ($located === null) {
			return null;
		}

		return array_intersect_key($scan->tables, $located);
	}//end tablesRelatingTo()

	/**
	 * The cross-table scan that matches a uuid inside the relations column.
	 *
	 * @param string $uuid The uuid searched for.
	 *
	 * @return MagicCrossTableScan The scan.
	 */
	private function relationsScanFor(string $uuid): MagicCrossTableScan {
		$scan             = new MagicCrossTableScan(label: 'tablesRelatingTo');
		$scan->predicate  = $this->relationsTextExpression() . ' LIKE ?';
		$scan->parameters = ['%' . $this->db->escapeLikeParameter($uuid) . '%'];
		return $scan;
	}//end relationsScanFor()

	/**
	 * The SQL expression that reads the relations column as text on this platform.
	 *
	 * @return string The expression.
	 */
	private function relationsTextExpression(): string {
		if (stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false) {
			return '_relations::text';
		}

		return 'CAST(_relations AS CHAR)';
	}//end relationsTextExpression()

	/**
	 * List the magic tables a cross-table scan reads, from information_schema,
	 * limited to the scan's register when it has one.
	 *
	 * @param MagicCrossTableScan $scan The scan; its tables are filled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function listCrossTableScanTables(MagicCrossTableScan $scan): void {
		$prefix = $this->getTablePrefix();
		$tables = $this->magicTableRows(pattern: $prefix . 'openregister_table_%');

		$scan->tables = [];
		foreach ($tables as $tableRow) {
			$fullTableName = $this->catalogueTableName(row: $tableRow);
			$ids           = $this->magicTableIds(fullTableName: $fullTableName, prefix: $prefix);
			if ($ids !== null && $this->scanAdmitsTable(scan: $scan, ids: $ids) === true) {
				$scan->tables[$fullTableName] = $ids;
			}
		}
	}//end listCrossTableScanTables()

	/**
	 * The table name a catalogue row carries under either column case, or null.
	 *
	 * @param array<string,mixed> $row The catalogue row.
	 *
	 * @return string|null The table name with its prefix, or null.
	 */
	private function catalogueTableName(array $row): ?string {
		return ($row['table_name'] ?? $row['TABLE_NAME'] ?? null);
	}//end catalogueTableName()

	/**
	 * The register and schema id a magic table's name carries, or null when it is not a magic table.
	 *
	 * @param string|null $fullTableName The table name with the prefix, if the row had one.
	 * @param string      $prefix        The database table prefix.
	 *
	 * @return array{registerId: int, schemaId: int}|null
	 */
	private function magicTableIds(?string $fullTableName, string $prefix): ?array {
		if ($fullTableName === null
			|| preg_match('/^openregister_table_(\d+)_(\d+)$/', str_replace($prefix, '', $fullTableName), $matches) !== 1
		) {
			return null;
		}

		return ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2]];
	}//end magicTableIds()

	/**
	 * Whether a magic table lies within a cross-table scan's register and schema scope.
	 *
	 * @param MagicCrossTableScan                     $scan The scan.
	 * @param array{registerId: int, schemaId: int} $ids  The table's register and schema id.
	 *
	 * @return bool
	 */
	private function scanAdmitsTable(MagicCrossTableScan $scan, array $ids): bool {
		if ($scan->registerIdScope !== null && $ids['registerId'] !== $scan->registerIdScope) {
			return false;
		}

		return $scan->schemaIdScope === null || in_array($ids['schemaId'], $scan->schemaIdScope, true) === true;
	}//end scanAdmitsTable()

	/**
	 * The catalogue rows (`table_name`) of the tables matching a LIKE pattern in this database.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	private function magicTableRows(string $pattern): array {
		if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
			return (new SqliteCatalogue(db: $this->db))->tablesLike(pattern: $pattern);
		}

		$stmt = $this->db->prepare('SELECT table_name FROM information_schema.tables WHERE table_name LIKE ? AND ' . $this->catalogueScope());

		return $stmt->execute([$pattern])->fetchAll();
	}//end magicTableRows()

	/**
	 * Find which uuids match the scan's predicate, per table, with one
	 * UNION ALL over every scanned table.
	 *
	 * @param MagicCrossTableScan $scan The scan.
	 *
	 * @return array<string, array<int, string>>|null The matching uuids by full table name, or null when no table is scanned or the query failed.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function locateCrossTableMatches(MagicCrossTableScan $scan): ?array {
		$this->listCrossTableScanTables(scan: $scan);
		if (empty($scan->tables) === true) {
			return null;
		}

		$indexed = $this->locateUuidsThroughObjectIndex(scan: $scan);
		if ($indexed !== null) {
			return $indexed;
		}

		$matches = $this->unionMatches(scan: $scan);
		if ($matches === null) {
			return null;
		}

		return $this->uuidsGroupedByTable(matches: $matches);
	}//end locateCrossTableMatches()

	/**
	 * Group the UNION rows into the found uuids per source table.
	 *
	 * @param array $matches The (source table, found uuid) rows.
	 *
	 * @return array The found uuids keyed by source table.
	 */
	private function uuidsGroupedByTable(array $matches): array {
		$uuidsByTable = [];
		foreach ($matches as $match) {
			$uuidsByTable[$match['_source_table']][] = $match['found_uuid'];
		}

		return $uuidsByTable;
	}//end uuidsGroupedByTable()

	/**
	 * Run the cross-table UNION and return its matching rows, or null when the query fails.
	 *
	 * @param MagicCrossTableScan $scan The scan.
	 *
	 * @return array|null The (source table, found uuid) rows.
	 */
	private function unionMatches(MagicCrossTableScan $scan): ?array {
		[$unionSql, $unionParams] = $scan->unionStatement();
		try {
			return $this->db->prepare($unionSql)->execute($unionParams)->fetchAll();
		} catch (\Exception $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()];
			$this->logger->error(message: "[MagicMapper] {$scan->label}: UNION query failed", context: $context);
			return null;
		}
	}//end unionMatches()

	/**
	 * Locate a batch uuid lookup through the object index, when the index is complete.
	 *
	 * Returns null when the scan must run instead: the lookup is not a plain uuid
	 * batch, the index is not filled yet or switched off, or the probe failed.
	 * Otherwise the index's answer is final and only the tables it names, and
	 * that the scan would have read, are returned.
	 *
	 * @param MagicCrossTableScan $scan The scan, with its tables listed.
	 *
	 * @return array<string, array<int, string>>|null The matching uuids by full table name, or null to scan.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
	 */
	private function locateUuidsThroughObjectIndex(MagicCrossTableScan $scan): ?array {
		$index = $this->readableIndexFor(scan: $scan);
		if ($index === null) {
			return null;
		}

		$located = $this->probeObjectIndex(index: $index, scan: $scan);
		if ($located === null) {
			return null;
		}

		return $this->locatedInScan(located: $located, scan: $scan);
	}//end locateUuidsThroughObjectIndex()

	/**
	 * The object index, when the scan is a uuid batch and the index is filled and switched on.
	 *
	 * @param MagicCrossTableScan $scan The scan.
	 *
	 * @return ObjectIndexMapper|null The readable index, or null to scan.
	 */
	private function readableIndexFor(MagicCrossTableScan $scan): ?ObjectIndexMapper {
		$index = $this->objectIndex();
		if ($scan->uuids === null || $index === null || $index->isReadable() === false) {
			return null;
		}

		return $index;
	}//end readableIndexFor()

	/**
	 * Ask the object index which tables hold a uuid batch; null when the probe failed.
	 *
	 * @param ObjectIndexMapper   $index The readable object index.
	 * @param MagicCrossTableScan $scan  The scan, with its uuids.
	 *
	 * @return array|null The index's answer by unprefixed table name, or null.
	 */
	private function probeObjectIndex(ObjectIndexMapper $index, MagicCrossTableScan $scan): ?array {
		try {
			return $index->locateUuids(
				uuids: $scan->uuids,
				includeDeleted: $scan->includeDeleted,
				registerIdScope: $scan->registerIdScope,
				schemaIdScope: $scan->schemaIdScope
			);
		} catch (\Throwable $e) {
			$this->logger->warning("[MagicMapper] {$scan->label}: object index probe failed, scanning instead: " . $e->getMessage());
			return null;
		}
	}//end probeObjectIndex()

	/**
	 * Keep the index's tables that the scan would have read, by full table name.
	 *
	 * @param array               $located The index's answer by unprefixed table name.
	 * @param MagicCrossTableScan $scan    The scan, with its tables listed.
	 *
	 * @return array<string, array<int, string>> The uuids by full table name.
	 */
	private function locatedInScan(array $located, MagicCrossTableScan $scan): array {
		$prefix       = $this->getTablePrefix();
		$uuidsByTable = [];
		foreach ($located as $tableName => $uuids) {
			if (isset($scan->tables[$prefix . $tableName]) === true) {
				$uuidsByTable[$prefix . $tableName] = $uuids;
			}
		}

		return $uuidsByTable;
	}//end locatedInScan()

	/**
	 * Fetch the full rows of the matched uuids, one query per table, as objects.
	 *
	 * A table whose register or schema cannot be loaded is skipped. The
	 * register and schema lookups are cached for the process, per scan kind.
	 *
	 * @param MagicCrossTableScan               $scan         The scan.
	 * @param array<string, array<int, string>> $uuidsByTable The matching uuids by full table name.
	 *
	 * @return ObjectEntity[] The found objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function fetchCrossTableMatches(MagicCrossTableScan $scan, array $uuidsByTable): array {
		return iterator_to_array($this->crossTableMatches(scan: $scan, uuidsByTable: $uuidsByTable), false);
	}//end fetchCrossTableMatches()

	/**
	 * Yield the objects of the matched uuids table by table.
	 *
	 * A table that is not part of the scan is skipped. A table whose register,
	 * schema or rows cannot be loaded is logged and skipped; objects it yielded
	 * before the failure are kept.
	 *
	 * @param MagicCrossTableScan               $scan         The scan.
	 * @param array<string, array<int, string>> $uuidsByTable The matching uuids by full table name.
	 *
	 * @return \Generator<int, ObjectEntity|null> The found objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function crossTableMatches(MagicCrossTableScan $scan, array $uuidsByTable): \Generator {
		foreach ($uuidsByTable as $fullTableName => $tableUuids) {
			if (isset($scan->tables[$fullTableName]) === false) {
				continue;
			}

			try {
				yield from $this->crossTableObjectsIn(scan: $scan, match: [$fullTableName => $tableUuids]);
			} catch (\Exception $e) {
				$this->logCrossTableFetchError(scan: $scan, failure: ['table' => $fullTableName, 'error' => $e->getMessage()]);
			}
		}
	}//end crossTableMatches()

	/**
	 * Yield the objects of one table's matched uuids.
	 *
	 * The register and schema lookups are cached for the process, per scan kind.
	 *
	 * @param MagicCrossTableScan                $scan  The scan.
	 * @param array<string, array<int, string>> $match One full table name with its matching uuids.
	 *
	 * @return \Generator<int, ObjectEntity|null> The objects of that table.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function crossTableObjectsIn(MagicCrossTableScan $scan, array $match): \Generator {
		$tableInfo  = $scan->tables[(string) array_key_first($match)];
		$registerId = $tableInfo['registerId'];
		$schemaId   = $tableInfo['schemaId'];
		self::$crossTableCache['registers'][$scan->label][$registerId] ??= $this->registerMapper->find(id: $registerId, _multitenancy: false);
		self::$crossTableCache['schemas'][$scan->label][$schemaId]     ??= $this->schemaMapper->find(id: $schemaId, _multitenancy: false);

		foreach ($this->selectCrossTableRows(scan: $scan, match: $match) as $row) {
			$row['_register'] = (string) $registerId;
			$row['_schema']   = (string) $schemaId;
			yield $this->crossTableRowToObject(scan: $scan, row: $row);
		}
	}//end crossTableObjectsIn()

	/**
	 * Select the rows of one table's matched uuids, without deleted rows unless the scan includes them.
	 *
	 * @param MagicCrossTableScan                $scan  The scan.
	 * @param array<string, array<int, string>> $match One full table name with its matching uuids.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function selectCrossTableRows(MagicCrossTableScan $scan, array $match): array {
		$fullTableName = (string) array_key_first($match);
		$searchQb      = $this->db->getQueryBuilder();
		$searchQb->select('*')->from(str_replace($this->getTablePrefix(), '', $fullTableName));
		$searchQb->where(
			$searchQb->expr()->in('_uuid', $searchQb->createNamedParameter($match[$fullTableName], IQueryBuilder::PARAM_STR_ARRAY))
		);
		if ($scan->includeDeleted === false) {
			$searchQb->andWhere($searchQb->expr()->isNull('_deleted'));
		}

		$searchResult = $searchQb->executeQuery();
		$rows         = $searchResult->fetchAll();
		$searchResult->closeCursor();
		return $rows;
	}//end selectCrossTableRows()

	/**
	 * Turn one matched row (with _register and _schema set) into an object.
	 *
	 * A stored-rows scan converts through the cached register and schema; any
	 * other scan hydrates the row directly.
	 *
	 * @param MagicCrossTableScan  $scan The scan.
	 * @param array<string, mixed> $row  The row.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function crossTableRowToObject(MagicCrossTableScan $scan, array $row): ?ObjectEntity {
		if ($scan->storedRows === true) {
			return $this->convertRowToObjectEntity(
				row: $row,
				_register: self::$crossTableCache['registers'][$scan->label][$row['_register']],
				_schema: self::$crossTableCache['schemas'][$scan->label][$row['_schema']]
			);
		}

		return $this->rowToObjectEntity(row: $row);
	}//end crossTableRowToObject()

	/**
	 * Log a table the cross-table fetch had to skip.
	 *
	 * @param MagicCrossTableScan   $scan    The scan.
	 * @param array<string, string> $failure The table ('table') and the error message ('error').
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function logCrossTableFetchError(MagicCrossTableScan $scan, array $failure): void {
		$this->logger->debug(
			message: "[MagicMapper] {$scan->label}: Error fetching from table",
			context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $failure['table'], 'error' => $failure['error']]
		);
	}//end logCrossTableFetchError()

	/**
	 * Find all objects in a register+schema table with filtering and pagination.
	 *
	 * @param RegisterSchema $table   The register and schema whose table to use.
	 * @param ListQuery      $listing The limit (unbounded, the default, for all rows), offset, filters and sort.
	 *
	 * @return ObjectEntity[]
	 * @psalm-return list<ObjectEntity>
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findAllInRegisterSchemaTable(RegisterSchema $table, ListQuery $listing=new ListQuery(limit: ListQuery::UNBOUNDED)): array {
		return $this->searchObjectsInRegisterSchemaTable(table: $table, query: $this->queryOfListing(listing: $listing));
	}//end findAllInRegisterSchemaTable()

	/**
	 * The search query a list request stands for: limit, offset and order first, then its filters.
	 *
	 * @param ListQuery $listing The limit, offset, filters and sort.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function queryOfListing(ListQuery $listing): array {
		$query = array_filter(
			['_limit' => $listing->limitOrNull(), '_offset' => $listing->offset],
			static fn ($value): bool => $value !== null
		);
		if (empty($listing->sort) === false) {
			$query['_order'] = $listing->sort;
		}

		return array_merge($query, $listing->filters);
	}//end queryOfListing()

	/**
	 * The row-level access predicate for a raw query over one magic table.
	 *
	 * For a caller that writes its own SQL against the table (the aggregation
	 * fast path) and must count the rows a list read would return, no more.
	 * The predicate is {@see RbacRowPredicate::forCall()}'s, so
	 * the list and the raw query cannot drift apart. Columns are unqualified:
	 * the query must read the magic table without an alias.
	 *
	 * The predicate is the one for reading the rows.
	 *
	 * @param Schema        $schema   The schema of the table being read.
	 * @param Register|null $register The register of the table, so a metadata column the table could not
	 *                                be given is left out of the predicate. Null keeps every predicate.
	 *
	 * @return string|null Null when no row restriction applies (an admin); otherwise
	 *                     a predicate safe to AND into a WHERE, `1 = 0` for deny-all.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function rbacRowPredicateSql(Schema $schema, ?Register $register = null): ?string {
		$tableName = null;
		if ($register !== null) {
			$tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		}

		$call = (new RbacAccessCall(schema: $schema))->onTable(tableName: $tableName);
		return (new RbacRowPredicate(rbac: $this->slots()->rbacHandler))->forCall(call: $call);
	}//end rbacRowPredicateSql()

	/**
	 * Whether the current caller qualifies for at least one rule of an action.
	 *
	 * @param Schema $schema The schema whose rules to consult.
	 * @param string $action The action (default: 'read').
	 *
	 * @return bool True when a rule for the action admits the caller.
	 *
	 * @see MagicRbacHandler::callerQualifiesForAction()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function callerQualifiesForAction(Schema $schema, string $action = 'read'): bool {
		return $this->slots()->rbacHandler->callerQualifiesForAction(schema: $schema, action: $action);
	}//end callerQualifiesForAction()

	/**
	 * Whether a `public` read rule lifts the organisation filter for the current caller.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the `public` rule may lift the organisation filter.
	 *
	 * @see MagicRbacHandler::publicReadLiftsOrganisationFilter()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-when-inheritfrompublic-is-false-authenticated-users-must-not-qualify-for-public-rules
	 */
	#[\Override]
	public function publicReadLiftsOrganisationFilter(Schema $schema): bool {
		return $this->slots()->rbacHandler->publicReadLiftsOrganisationFilter(schema: $schema);
	}//end publicReadLiftsOrganisationFilter()

	/**
	 * Whether a default read's organisation boundary carries a branch for the
	 * caller's conditional `crossOrganisation` rules.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when it does.
	 *
	 * @see OrganisationBoundaryRules::organisationBoundaryHasCrossOrganisationBranch()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	#[\Override]
	public function organisationBoundaryHasCrossOrganisationBranch(Schema $schema): bool {
		return $this->organisationBoundary()->organisationBoundaryHasCrossOrganisationBranch(schema: $schema);
	}//end organisationBoundaryHasCrossOrganisationBranch()

	/**
	 * The rows the caller's conditional `crossOrganisation` rules admit, as SQL.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return string|null The branch predicate, or null when no rule renders.
	 *
	 * @see MagicRbacHandler::getCrossOrganisationBranchSql()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	#[\Override]
	public function organisationBoundaryCrossOrganisationBranchSql(Schema $schema): ?string {
		return $this->slots()->rbacHandler->getCrossOrganisationBranchSql(schema: $schema);
	}//end organisationBoundaryCrossOrganisationBranchSql()

	/**
	 * Whether a default list read waives the organisation boundary for this
	 * caller because RBAC governs the rows instead.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list would not apply the organisation filter.
	 *
	 * @see OrganisationBoundaryRules::organisationBoundaryWaivedByRbac()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function organisationBoundaryWaivedByRbac(Schema $schema): bool {
		return $this->organisationBoundary()->organisationBoundaryWaivedByRbac(schema: $schema);
	}//end organisationBoundaryWaivedByRbac()

	/**
	 * Whether a default list read widens the organisation boundary by the
	 * rows with no organisation, because the caller's grant comes from the
	 * register cascade.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list's organisation filter also admits org-less rows.
	 *
	 * @see OrganisationBoundaryRules::organisationlessRowsAdmittedByRbac()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-register-level-authorization-cascade
	 */
	#[\Override]
	public function organisationlessRowsAdmittedByRbac(Schema $schema): bool {
		return $this->organisationBoundary()->organisationlessRowsAdmittedByRbac(schema: $schema);
	}//end organisationlessRowsAdmittedByRbac()

	/**
	 * Whether a stored row lies inside the caller's organisations.
	 *
	 * Decided on the row's own organisation through the caller's own
	 * organisation scope (resolveWriteScope()), without the read rules: a
	 * `public` read rule that lifts the organisation filter for reading does
	 * not widen this answer, and neither does the Default Organisation's
	 * shipped configuration that the read filter admits.
	 * The row's register and schema name the table, for shared master data.
	 *
	 * @param ObjectEntity $row The stored row.
	 *
	 * @return bool True when the caller's organisation scope holds the row.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OrganisationScopeMembership is a stateless helper over its arguments; there is nothing to
	 * inject.
	 */
	#[\Override]
	public function callerOrganisationsHold(ObjectEntity $row): bool {
		if ($this->slots()->organizationHandler === null) {
			return false;
		}

		$scope = $this->slots()->organizationHandler->resolveWriteScope(
			adminBypassEnabled: $this->slots()->organizationHandler->isAdminOverrideEnabled(),
			registerId: $this->numericIdOrNull(value: $row->getRegister()),
			schemaId: $this->numericIdOrNull(value: $row->getSchema())
		);

		return OrganisationScopeMembership::holds(scope: $scope, organisation: $row->getOrganisation());
	}//end callerOrganisationsHold()

	/**
	 * Whether the caller reads a stored row only because it is the Default Organisation's shipped configuration.
	 *
	 * The read filter admits the Default Organisation's rows from any
	 * organisation; a write must not follow it there. True when the row
	 * belongs to the Default Organisation and the caller's own organisation
	 * scope does not hold it.
	 *
	 * @param ObjectEntity $row The stored row.
	 *
	 * @return bool True for shipped configuration outside the caller's organisations.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	#[\Override]
	public function readsOnlyAsShippedConfiguration(ObjectEntity $row): bool {
		if ($this->slots()->organizationHandler === null) {
			return false;
		}

		$default = $this->slots()->organizationHandler->defaultOrganisation();
		if ($default === null || $row->getOrganisation() !== $default) {
			return false;
		}

		return $this->callerOrganisationsHold(row: $row) === false;
	}//end readsOnlyAsShippedConfiguration()

	/**
	 * A stored numeric id as an integer, or null when it is not one.
	 *
	 * @param string|null $value The stored id.
	 *
	 * @return int|null
	 */
	private function numericIdOrNull(?string $value): ?int {
		if ($value === null || ctype_digit($value) === false) {
			return null;
		}

		return (int) $value;
	}//end numericIdOrNull()

	/**
	 * Insert an object into its register+schema table.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectInsert $insert The object, whether hooks run and whether a taken identifier is refused.
	 *
	 * @return ObjectEntity The inserted object.
	 * @throws Exception If the insert fails or is refused.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function insertObjectIn(RegisterSchema $table, MagicObjectInsert $insert): ObjectEntity {
		$entity = $insert->entity;
		$write  = $this->insertPlan(table: $table, insert: $insert);
		$write['data'] = $this->insertableObject(entity: $entity, write: $write);

		[$uuid, $insertedId] = $this->writeClaimingIdentifier(entity: $entity, write: $write);

		// Event dispatching is handled by the public insert/update/delete methods.
		$entity->setId($insertedId ?? $this->storedIdAfterLostInsert(uuid: $uuid, tableName: $write['table']));

		// The answer is what was stored: the keys the row could not hold go (#3673).
		$this->slots()->droppedProperties ??= new MagicDroppedProperties(logger: $this->logger);
		$this->slots()->droppedProperties->forgetOn(entity: $entity, schema: $table->schema);

		return $entity;
	}//end insertObjectIn()

	/**
	 * Run the creating hooks, make sure the table exists and describe the write.
	 *
	 * A refusal is held until the write knows whether this is a create at all:
	 * over a taken identifier it is an update, judged by the update guards.
	 *
	 * @param RegisterSchema    $table  The register and schema.
	 * @param MagicObjectInsert $insert The object and its dispatch flags.
	 *
	 * @return array The write: register, schema, table, failIfExists, refusal.
	 */
	private function insertPlan(RegisterSchema $table, MagicObjectInsert $insert): array {
		$refusal = $this->creatingRefusal(insert: $insert);
		$this->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);
		$name = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		$this->logInsertPlan(insert: $insert, tableName: $name);
		return [
			'register' => $table->register,
			'schema' => $table->schema,
			'table' => $name,
			'failIfExists' => $insert->failIfExists,
			'refusal' => $refusal,
		];
	}//end insertPlan()

	/**
	 * Log that an object is about to be inserted into its register+schema table.
	 *
	 * @param MagicObjectInsert $insert    The object and its dispatch flags.
	 * @param string            $tableName The target table.
	 *
	 * @return void
	 */
	private function logInsertPlan(MagicObjectInsert $insert, string $tableName): void {
		$this->logger->debug(
			message: '[MagicMapper] Inserting object entity into register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $insert->entity->getUuid(), 'tableName' => $tableName]
		);
	}//end logInsertPlan()

	/**
	 * The creating hooks' refusal, or null when events are not dispatched.
	 *
	 * @param MagicObjectInsert $insert The object and its dispatch flags.
	 *
	 * @return HookStoppedException|null The refusal.
	 */
	private function creatingRefusal(MagicObjectInsert $insert): ?HookStoppedException {
		if ($insert->dispatchEvents !== true) {
			return null;
		}

		return $this->runCreatingHooks(entity: $insert->entity);
	}//end creatingRefusal()

	/**
	 * The object as table data, with its register, schema and uuid filled in.
	 *
	 * @param ObjectEntity $entity The object being created.
	 * @param array        $write  `register` and `schema`.
	 *
	 * @return array The serialised object.
	 */
	private function insertableObject(ObjectEntity $entity, array $write): array {
		if ($entity->getRegister() === null) {
			$entity->setRegister((string)$write['register']->getId());
		}

		if ($entity->getSchema() === null) {
			$entity->setSchema((string)$write['schema']->getId());
		}

		if ($entity->getUuid() === null || $entity->getUuid() === '') {
			$entity->setUuid(Uuid::v4()->toRfc4122());
		}

		return $this->withStoredExpiry(entity: $entity);
	}//end insertableObject()

	/**
	 * The object as a single-object write stores it, with its expiry in `@self`.
	 *
	 * The rendered `@self` leaves out `expires`, but the row's `_expires` column
	 * is written from `@self`: without this every single-object write stored
	 * NULL there, so an expiry set on the entity never reached the table and
	 * any expiry already in the row was cleared by the next save.
	 *
	 * @param ObjectEntity $entity The object being written.
	 *
	 * @return array The serialised object.
	 *
	 * @spec openspec/changes/archive/2026-11-30-expired-object-sweep/tasks.md#task-2.1
	 */
	private function withStoredExpiry(ObjectEntity $entity): array {
		$objectData = $entity->jsonSerialize();
		if (is_array($objectData['@self'] ?? null) === true) {
			$objectData['@self']['expires'] = $entity->getExpires()?->format(DATE_ATOM);
		}

		return $objectData;
	}//end withStoredExpiry()

	/**
	 * The `_id` of a row whose INSERT lost a uuid race and was applied as an update.
	 *
	 * The only write that costs a read: a won INSERT reports its own generated
	 * key. Keeping the lost-write check matters: the alternative is returning an
	 * entity with a null id to a caller with no way to tell a write landed,
	 * which is exactly what #2212 turned out to be.
	 *
	 * @param string $uuid      The uuid written.
	 * @param string $tableName The table.
	 *
	 * @throws Exception When the row is not in the table.
	 *
	 * @return int The stored id.
	 */
	private function storedIdAfterLostInsert(string $uuid, string $tableName): int {
		$row = $this->findObjectInRegisterSchemaTable(uuid: $uuid, tableName: $tableName);
		if ($row !== null) {
			return (int)$row[self::METADATA_PREFIX . 'id'];
		}

		$this->logger->error(
			message: '[MagicMapper] Inserted object is not in the table afterwards — refusing to report success',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'tableName' => $tableName]
		);

		throw new Exception(sprintf('Object "%s" was written to %s but is not there afterwards.', $uuid, $tableName));
	}//end storedIdAfterLostInsert()

	/**
	 * Write a create, claiming its identifier.
	 *
	 * When the identifier is already taken, the caller that asked to fail gets
	 * ObjectExistsException; any other caller's upsert intent is carried out by
	 * updateTakenIdentifier(), so the update guard runs before the row changes.
	 *
	 * @param ObjectEntity $entity The object being created.
	 * @param array        $write  `data` (the serialised object), `register`, `schema`, `table` and `failIfExists`.
	 *
	 * @return array{0: string, 1: int|null} The uuid written, and the generated `_id` when this call inserted.
	 *
	 * @throws ObjectExistsException When the identifier is taken and the caller asked to fail.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	private function writeClaimingIdentifier(ObjectEntity $entity, array $write): array {
		// Reset here, after the creating listeners ran, so an insert nested in one of them cannot leave its flag behind.
		$this->writeState()->replacedByLastInsert = null;
		if (($write['refusal'] ?? null) !== null) {
			return [$this->updateRefusedCreate(entity: $entity, write: $write), null];
		}

		$rowWrite = $this->claimingRowWrite(write: $write);
		$uuid     = $this->saveOrTakeIdentifier(entity: $entity, write: $write, rowWrite: $rowWrite);

		return [$uuid, $rowWrite->insertedId];
	}//end writeClaimingIdentifier()

	/**
	 * Insert the row; when its identifier is taken, update the holder unless the caller forbids it.
	 *
	 * @param ObjectEntity        $entity   The entity being written.
	 * @param array<string,mixed> $write    The write description.
	 * @param MagicRowWrite       $rowWrite The row write.
	 *
	 * @return string The uuid of the stored row.
	 * @throws ObjectExistsException When the identifier is taken and failIfExists is set.
	 */
	private function saveOrTakeIdentifier(ObjectEntity $entity, array $write, MagicRowWrite $rowWrite): string {
		try {
			return $this->saveObjectToRegisterSchemaTable(write: $rowWrite);
		} catch (ObjectExistsException $e) {
			if ($write['failIfExists'] === true) {
				throw $e;
			}

			return $this->updateTakenIdentifier(entity: $entity, target: $write);
		}
	}//end saveOrTakeIdentifier()

	/**
	 * The row write that fails when the identifier is already taken.
	 *
	 * @param array<string, mixed> $write The prepared write.
	 *
	 * @return MagicRowWrite The row write.
	 */
	private function claimingRowWrite(array $write): MagicRowWrite {
		$rowWrite = new MagicRowWrite(
			objectData: $write['data'],
			register: $write['register'],
			schema: $write['schema'],
			tableName: $write['table']
		);
		$rowWrite->failIfExists = true;
		return $rowWrite;
	}//end claimingRowWrite()

	/**
	 * Dispatch ObjectCreatingEvent and merge what the hooks set; the refusal when a hook stopped it.
	 *
	 * @param ObjectEntity $entity The object being created.
	 *
	 * @return HookStoppedException|null The refusal to throw unless the write turns out to be an update.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-create-over-a-taken-identifier-is-judged-as-an-update
	 */
	private function runCreatingHooks(ObjectEntity $entity): ?HookStoppedException {
		$creatingEvent = new ObjectCreatingEvent(object: $entity);
		$this->eventDispatcher->dispatchTyped($creatingEvent);
		if ($creatingEvent->isPropagationStopped() === true) {
			return new HookStoppedException(
				message: (string)($creatingEvent->getErrors()['message'] ?? 'Object creation rejected by hook'),
				errors: $creatingEvent->getErrors()
			);
		}

		$modifiedData = $creatingEvent->getModifiedData();
		if (empty($modifiedData) === false) {
			$entity->setObject(array_merge($entity->getObject(), $modifiedData));
		}

		return null;
	}//end runCreatingHooks()

	/**
	 * A create its creating hooks refused: an update when its identifier names a live row, else the refusal.
	 *
	 * The refusal judged a create. When the caller did not ask to fail on a taken
	 * identifier and a live row exists, the write is an update of that row, so the
	 * update guards judge it instead. A soft-deleted row keeps the refusal: writing
	 * over it would bring the object back without the create rules.
	 *
	 * @param ObjectEntity $entity The object being created.
	 * @param array        $write  `table`, `register`, `schema`, `failIfExists` and the `refusal`.
	 *
	 * @return string The uuid written.
	 *
	 * @throws HookStoppedException The creating refusal, when this is a create after all.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-create-over-a-taken-identifier-is-judged-as-an-update
	 */
	private function updateRefusedCreate(ObjectEntity $entity, array $write): string {
		$stored = null;
		if ($write['failIfExists'] === false) {
			$stored = $this->storedRowOf(entity: $entity, target: $write);
		}

		if ($stored === null || empty($stored->getDeleted()) === false) {
			throw $write['refusal'];
		}

		// The row is read again right before the write in updateTakenIdentifier(), so a row that went away in between is not written.
		return $this->updateTakenIdentifier(entity: $entity, target: $write);
	}//end updateRefusedCreate()

	/**
	 * The stored row a create's identifier names, read raw (a soft-deleted row counts too), or null.
	 *
	 * @param ObjectEntity                                           $entity The object being created.
	 * @param array{register: Register, schema: Schema, table: string} $target Where it is written.
	 *
	 * @return ObjectEntity|null
	 */
	private function storedRowOf(ObjectEntity $entity, array $target): ?ObjectEntity {
		$row = $this->findObjectInRegisterSchemaTable(uuid: (string)$entity->getUuid(), tableName: $target['table']);
		if ($row === null) {
			return null;
		}

		return $this->convertRowToObjectEntity(row: $row, _register: $target['register'], _schema: $target['schema']);
	}//end storedRowOf()

	/**
	 * Write a create whose identifier is already taken as an update of the stored row.
	 *
	 * The stored row is read raw (a soft-deleted row counts too, as it did for the
	 * upsert) and passed as the old object, so ObjectUpdatingEvent and its guards see
	 * the real transition. A stopped event throws HookStoppedException and the row
	 * stays as stored.
	 *
	 * @param ObjectEntity $entity The object being created.
	 * @param array        $target Where it is written (`register`, `schema`, `table`), and the creating
	 *                             `refusal` when the create was refused: then the row must still be live.
	 *
	 * @return string The uuid written.
	 *
	 * @throws HookStoppedException When a listener stops the update, or the refused create's row is no longer live.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	private function updateTakenIdentifier(ObjectEntity $entity, array $target): string {
		$stored = $this->storedRowOf(entity: $entity, target: $target);

		$this->refuseUnlessStoredRowIsLive(refusal: ($target['refusal'] ?? null), stored: $stored);

		$updated = $this->updateUnderLiveRowGuard(entity: $entity, target: ($target + ['stored' => $stored]));

		$this->writeState()->replacedByLastInsert = ($stored ?? clone $entity);
		return (string)$updated->getUuid();
	}//end updateTakenIdentifier()

	/**
	 * A refused create may only update a row that is still live when it is written; otherwise its refusal is thrown.
	 *
	 * @param \Throwable|null  $refusal The create's refusal, if it was refused.
	 * @param ObjectEntity|null $stored  The stored row, if there is one.
	 *
	 * @return void
	 *
	 * @throws \Throwable The refusal, when the stored row is missing or deleted.
	 */
	private function refuseUnlessStoredRowIsLive(?\Throwable $refusal, ?ObjectEntity $stored): void {
		if ($refusal !== null && $this->isMissingOrDeleted(stored: $stored) === true) {
			throw $refusal;
		}
	}//end refuseUnlessStoredRowIsLive()

	/**
	 * Whether a stored row is absent or carries a deletion marker.
	 *
	 * @param ObjectEntity|null $stored The stored row, if there is one.
	 *
	 * @return bool
	 */
	private function isMissingOrDeleted(?ObjectEntity $stored): bool {
		return $stored === null || empty($stored->getDeleted()) === false;
	}//end isMissingOrDeleted()

	/**
	 * Update the row that took the identifier, with the live-row-only guard around the write.
	 *
	 * @param ObjectEntity           $entity The object being created.
	 * @param array<string, mixed>   $target The prepared write, with the row as stored (or null) under 'stored'.
	 *
	 * @return ObjectEntity The updated object.
	 */
	private function updateUnderLiveRowGuard(ObjectEntity $entity, array $target): ObjectEntity {
		$uuid         = (string)$entity->getUuid();
		$outerRefusal = $this->enterLiveRowOnly(uuid: $uuid, refusal: ($target['refusal'] ?? null));

		try {
			return $this->updateObjectEntity(
				entity: $entity,
				register: $target['register'],
				schema: $target['schema'],
				oldEntity: $target['stored']
			);
		} finally {
			$this->enterLiveRowOnly(uuid: $uuid, refusal: $outerRefusal);
		}
	}//end updateUnderLiveRowGuard()

	/**
	 * Make a refusal the only live-row-only write of a uuid, and hand back the one it replaces.
	 *
	 * A write of the same uuid can run nested inside another's events: each write
	 * carries only its own refusal, and hands back the outer one after.
	 *
	 * @param string          $uuid    The uuid being written.
	 * @param \Throwable|null $refusal The refusal this write carries, or null for none.
	 *
	 * @return \Throwable|null The refusal that was in place before.
	 */
	private function enterLiveRowOnly(string $uuid, ?\Throwable $refusal): ?\Throwable {
		$outerRefusal = ($this->writeState()->liveRowOnlyWrites[$uuid] ?? null);
		unset($this->writeState()->liveRowOnlyWrites[$uuid]);
		if ($refusal !== null) {
			$this->writeState()->liveRowOnlyWrites[$uuid] = $refusal;
		}

		return $outerRefusal;
	}//end enterLiveRowOnly()

	/**
	 * Update ObjectEntity in register+schema table.
	 *
	 * @param ObjectEntity $entity The object entity to update.
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param ObjectEntity|null $oldEntity The old entity for comparison.
	 *
	 * @throws Exception If update fails.
	 *
	 * @return ObjectEntity The updated object entity.
	 */
	#[\Override]
	public function updateObjectEntity(
		ObjectEntity $entity,
		Register $register,
		Schema $schema,
		?ObjectEntity $oldEntity = null,
	): ObjectEntity {
		$change = new MagicObjectChange(entity: $entity, oldEntity: $oldEntity);
		return $this->updateObjectIn(table: new RegisterSchema(register: $register, schema: $schema), change: $change);
	}//end updateObjectEntity()

	/**
	 * Update an object entity in its register+schema table (see updateObjectEntity()).
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectChange $change The object to write and, when known, the object as stored.
	 *
	 * @return ObjectEntity The updated entity.
	 * @throws Exception If the update fails.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function updateObjectIn(RegisterSchema $table, MagicObjectChange $change): ObjectEntity {
		$entity = $change->entity;
		$this->refusePartialRead(entity: $entity);

		$this->logger->debug(
			message: '[MagicMapper] updateObjectEntity called - UUID: ' . $entity->getUuid(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		$stored = $this->storedObjectForUpdate(table: $table, change: $change);
		$this->dispatchUpdatingEvent(entity: $entity, oldObject: $stored);
		$this->writeUpdatedRow(table: $table, change: new MagicObjectChange(entity: $entity, oldEntity: $stored));

		// The re-read that used to sit here is gone, and nothing is lost with it.
		//
		// It was justified as fetching "correct updated timestamps, ID, etc.",
		// but the table has exactly ONE database-generated column, `_id`
		// (nextval), and on update that id is already known — we looked the row
		// up by uuid to write it. `_created` and `_updated` carry NO column
		// default (verified against the live schema: 59,292 of 59,292 rows have
		// both set), so PHP writes them and they are already on this entity.
		// The read therefore returned the values we had just sent.
		//
		// That the input entity is an acceptable result was already settled: the
		// catch this replaces returned exactly that whenever the re-fetch failed.
		//
		// It was not free. A SELECT against a table written moments earlier, in
		// no transaction, is precisely Nextcloud's "dirty table reads" condition
		// (lib/private/DB/Connection.php), which logs a synthetic exception —
		// ~5.9 MB of serialised backtrace per occurrence. On every object update.
		// The entity does lose the keys the row could not hold (#3673).
		$this->slots()->droppedProperties ??= new MagicDroppedProperties(logger: $this->logger);
		$this->slots()->droppedProperties->forgetOn(entity: $entity, schema: $table->schema);

		return $entity;
	}//end updateObjectIn()

	/**
	 * The object as stored before an update: the one supplied, or a read of its row.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectChange $change The object to write and, when known, the object as stored.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function storedObjectForUpdate(RegisterSchema $table, MagicObjectChange $change): ObjectEntity {
		if ($change->oldEntity !== null) {
			return $change->oldEntity;
		}

		return $this->findInTable(
			table: $table,
			find: new MagicIdentifierFind(identifier: $change->entity->getUuid()),
			// Internal pre-update read of the existing row: bypass
			// access-control filtering (authorization for the update is
			// enforced upstream by the lock/permission guards).
			_rbac: false,
			_multitenancy: false
		);
	}//end storedObjectForUpdate()

	/**
	 * Dispatch the updating event (pre-save hook), refuse the update when a
	 * hook stopped it, and merge the data hooks modified into the entity.
	 *
	 * @param ObjectEntity      $entity    The object about to be written.
	 * @param ObjectEntity|null $oldObject The object as stored.
	 *
	 * @return void
	 *
	 * @throws HookStoppedException When a hook rejected the update.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function dispatchUpdatingEvent(ObjectEntity $entity, ?ObjectEntity $oldObject): void {
		$updatingEvent = new ObjectUpdatingEvent(newObject: $entity, oldObject: $oldObject);
		$this->eventDispatcher->dispatchTyped($updatingEvent);

		// Check if a hook stopped propagation (reject mode).
		if ($updatingEvent->isPropagationStopped() === true) {
			throw new HookStoppedException(
				message: (string)($updatingEvent->getErrors()['message'] ?? 'Object update rejected by hook'),
				errors: $updatingEvent->getErrors()
			);
		}

		// Merge modified data from hooks if any.
		$modifiedData = $updatingEvent->getModifiedData();
		if (empty($modifiedData) === false) {
			$entity->setObject(array_merge($entity->getObject(), $modifiedData));
		}
	}//end dispatchUpdatingEvent()

	/**
	 * Write the entity's row to its register+schema table.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectChange $change The object to write and the object as the caller read it, so the write need not read it again.
	 *
	 * @return void
	 *
	 * @throws Exception When the entity has no UUID.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function writeUpdatedRow(RegisterSchema $table, MagicObjectChange $change): void {
		$entity = $change->entity;
		// Ensure table has all required columns before updating (e.g. _tmlo added after table was created).
		$this->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);

		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		if ($entity->getUuid() === null) {
			throw new Exception('Cannot update object entity without UUID');
		}

		$this->logUpdatingRow(entity: $entity, tableName: $tableName);

		$write = new MagicRowWrite(
			objectData: $this->withStoredExpiry(entity: $entity), register: $table->register,
			schema: $table->schema, tableName: $tableName
		);
		$write->storedLiveUuid = $this->liveStoredUuid(table: $table, change: $change);
		$this->saveObjectToRegisterSchemaTable(write: $write);
	}//end writeUpdatedRow()

	/**
	 * The uuid of the stored object when it is the live row of the entity in this table, else ''.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectChange $change The object to write and the object as the caller read it.
	 *
	 * @return string The uuid, or '' when the stored object cannot stand for the row.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function liveStoredUuid(RegisterSchema $table, MagicObjectChange $change): string {
		$stored = $change->oldEntity;
		if ($stored === null || $stored->getUuid() === null || $stored->getUuid() !== $change->entity->getUuid()) {
			return '';
		}

		if ($this->isLiveInTable(table: $table, stored: $stored) === false) {
			return '';
		}

		return (string)$stored->getUuid();
	}//end liveStoredUuid()

	/**
	 * Whether a stored object is live and belongs to this register and schema.
	 *
	 * @param RegisterSchema $table  The register and schema whose table holds the object.
	 * @param ObjectEntity   $stored The object as the caller read it.
	 *
	 * @return bool True when it is live and in this table.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isLiveInTable(RegisterSchema $table, ObjectEntity $stored): bool {
		return empty($stored->getDeleted()) === true
			&& (string)$stored->getRegister() === (string)$table->register->getId()
			&& (string)$stored->getSchema() === (string)$table->schema->getId();
	}//end isLiveInTable()

	/**
	 * Log that an object's row is about to be updated.
	 *
	 * @param ObjectEntity $entity    The object being written.
	 * @param string       $tableName The table holding its row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logUpdatingRow(ObjectEntity $entity, string $tableName): void {
		$this->logger->debug(
			message: '[MagicMapper] Updating object entity in register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $entity->getUuid(), 'tableName' => $tableName]
		);
	}//end logUpdatingRow()

	/**
	 * Refuse to write back an entity that holds only part of its row.
	 *
	 * A write replaces the whole row, so the columns such an entity never read would be
	 * emptied: owner, organisation, version, relations, status, retention, created date.
	 *
	 * @param ObjectEntity $entity The entity about to be written.
	 *
	 * @return void
	 *
	 * @throws Exception When the entity holds only part of its row.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function refusePartialRead(ObjectEntity $entity): void {
		if ($entity instanceof PartialObjectEntity) {
			throw new Exception('Cannot write object ' . $entity->getUuid() . ' back: it was read without its metadata.');
		}
	}//end refusePartialRead()

	/**
	 * Ask the delete guards whether an object may be deleted.
	 *
	 * Dispatches the stoppable ObjectDeletingEvent, on which the frozen, the
	 * working-calendar and the concept guards listen. Both the permanent and
	 * the soft delete ask it before they write.
	 *
	 * @param ObjectEntity $entity The object about to be deleted.
	 *
	 * @return void
	 *
	 * @throws HookStoppedException When a listener stops the delete.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
	 */
	#[\Override]
	public function assertDeletable(ObjectEntity $entity): void {
		$deletingEvent = new ObjectDeletingEvent(object: $entity);
		$this->eventDispatcher->dispatchTyped($deletingEvent);

		if ($deletingEvent->isPropagationStopped() === true) {
			throw new HookStoppedException(
				message: (string)($deletingEvent->getErrors()['message'] ?? 'Object deletion rejected by hook'),
				errors: $deletingEvent->getErrors()
			);
		}
	}//end assertDeletable()

	/**
	 * Delete an object from its register+schema table.
	 *
	 * Supports both soft delete (sets _deleted field) and hard delete (removes from table).
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectDelete $delete The object, hard or soft, and whether the delete is announced.
	 *
	 * @return ObjectEntity The deleted object.
	 * @throws Exception If the delete fails or is refused.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function deleteObjectIn(RegisterSchema $table, MagicObjectDelete $delete): ObjectEntity {
		if ($delete->dispatchEvents === true) {
			$this->assertDeletable(entity: $delete->entity);
		}

		$target = new MagicTableTarget(register: $table->register, schema: $table->schema);
		$target->tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		if ($delete->entity->getUuid() === null) {
			throw new Exception('Cannot delete object entity without UUID');
		}

		$this->removeObjectRow(target: $target, delete: $delete);

		// NOTE: Event dispatching is handled by the public insert/update/delete methods to avoid duplicate events.
		// Do NOT dispatch ObjectDeletedEvent here.
		return $delete->entity;
	}//end deleteObjectIn()

	/**
	 * Remove an object's row from its table: delete it outright, or mark it soft-deleted.
	 *
	 * @param MagicTableTarget  $target The table holding the object.
	 * @param MagicObjectDelete $delete The object (with a uuid), and whether the delete is hard.
	 *
	 * @return void
	 */
	private function removeObjectRow(MagicTableTarget $target, MagicObjectDelete $delete): void {
		$uuid = (string) $delete->entity->getUuid();
		$this->logger->debug(
			message: '[MagicMapper] Deleting object entity from register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'tableName' => $target->tableName, 'hardDelete' => $delete->hardDelete]
		);

		if ($delete->hardDelete === true) {
			$this->hardDeleteRow(target: $target, uuid: $uuid);
			return;
		}

		$this->softDeleteRow(target: $target, entity: $delete->entity);
	}//end removeObjectRow()

	/**
	 * Hard delete: remove the row with this uuid from the table.
	 *
	 * @param MagicTableTarget $target The register, schema and table name.
	 * @param string           $uuid   The object uuid.
	 *
	 * @return void
	 */
	private function hardDeleteRow(MagicTableTarget $target, string $uuid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($target->tableName)
			->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($uuid)));
		$qb->executeStatement();
		$this->objectIndex()?->forget(tableName: $target->tableName, uuids: [$uuid]);

		$this->logger->debug(
			message: '[MagicMapper] Hard deleted object from register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'tableName' => $target->tableName]
		);
	}//end hardDeleteRow()

	/**
	 * Soft delete: mark the entity deleted (unless it already is) and write it back to the table.
	 *
	 * @param MagicTableTarget $target The register, schema and table name.
	 * @param ObjectEntity     $entity The object entity.
	 *
	 * @return void
	 */
	private function softDeleteRow(MagicTableTarget $target, ObjectEntity $entity): void {
		if ($entity->getDeleted() === null || empty($entity->getDeleted()) === true) {
			// Mark as deleted using entity method.
			$entity->softDelete(userSession: $this->userSession, deletion: new SoftDeletion(reason: 'Soft deleted via MagicMapper', retentionDays: 30));
		}

		// Update entity in table with deleted field set.
		$this->updateObjectEntity(entity: $entity, register: $target->register, schema: $target->schema);

		$this->logger->debug(
			message: '[MagicMapper] Soft deleted object in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $entity->getUuid(),
				'tableName' => $target->tableName,
			]
		);
	}//end softDeleteRow()

	/**
	 * Soft-delete multiple pre-resolved objects with ONE UPDATE per magic table.
	 *
	 * PERF: the per-object soft-delete path re-serialises and rewrites the whole
	 * row (updateObjectEntity → saveObjectToRegisterSchemaTable) and re-fetches
	 * it afterwards — for a cascade of N children that is ~5 queries per child.
	 * This method batches children of the same (register, schema) pair into a
	 * single `UPDATE ... SET _deleted = CASE _uuid ... END WHERE _uuid IN (...)`
	 * statement while preserving the per-object event contract:
	 *
	 * - `ObjectUpdatingEvent` is dispatched per entity BEFORE the write; a hook
	 *   that stops propagation skips that entity (parity with the per-object
	 *   path, where HookStoppedException aborted the child's delete).
	 * - A hook that modifies the payload routes that entity through the
	 *   full-row save so the modification persists (the batched UPDATE only
	 *   writes the deleted marker).
	 * - `ObjectUpdatedEvent` is dispatched per entity AFTER the write.
	 *
	 * The caller must set the `deleted` metadata on every entity beforehand
	 * (its JSON is what the batched UPDATE writes) — deletion attribution is
	 * the caller's domain, persistence is this mapper's.
	 *
	 * @param array $entities ObjectEntity list to soft-delete
	 *                        (validated at runtime); uuid, numeric
	 *                        register/schema ids and `deleted`
	 *                        metadata must be set on every entity.
	 * @param array<string, ObjectEntity> $oldEntities Optional pre-delete snapshots keyed
	 *                                                 by uuid, used as event old-objects.
	 *                                                 Missing snapshots are derived by
	 *                                                 cloning the (mutated) entity.
	 *
	 * @return ObjectEntity[] The entities that were actually soft-deleted.
	 *
	 * @throws Exception If a batched UPDATE fails for every table.
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	#[\Override]
	public function softDeleteMultipleObjectEntities(array $entities, array $oldEntities = []): array {
		if (empty($entities) === true) {
			return [];
		}

		[$groups, $completed] = $this->partitionSoftDeletes(entities: $entities, oldEntities: $oldEntities);

		$completed = array_merge($completed, $this->executeSoftDeleteGroups(groups: $groups));

		return $this->announceSoftDeleted(completed: $completed);
	}//end softDeleteMultipleObjectEntities()

	/**
	 * Split a batched soft delete into the entities the hook changed and the ones to delete per table.
	 *
	 * @param array                       $entities    The entities to soft-delete.
	 * @param array<string, ObjectEntity> $oldEntities Pre-delete snapshots keyed by uuid.
	 *
	 * @return array{0: array, 1: array} The groups still to be batched, and the deletes already done.
	 */
	private function partitionSoftDeletes(array $entities, array $oldEntities): array {
		$groups    = [];
		$completed = [];
		foreach ($entities as $entity) {
			$outcome = $this->softDeleteOutcome(entity: $entity, oldEntities: $oldEntities);
			if ($outcome === null) {
				continue;
			}

			$completed = array_merge($completed, $outcome['done']);
			if ($outcome['entry'] !== null) {
				$groups = $this->addToSoftDeleteGroups(groups: $groups, entry: $outcome['entry']);
			}
		}

		return [$groups, $completed];
	}//end partitionSoftDeletes()

	/**
	 * Decide what a batched soft delete does with one entity.
	 *
	 * @param mixed                       $entity      The entity to soft-delete.
	 * @param array<string, ObjectEntity> $oldEntities Pre-delete snapshots keyed by uuid.
	 *
	 * @return array{done: array, entry: array|null}|null Null when skipped; `done` holds deletes the full-row
	 *     save already completed; `entry` the entity and snapshot still to batch (null when already saved).
	 */
	private function softDeleteOutcome(mixed $entity, array $oldEntities): ?array {
		$item = $this->softDeleteItem(entity: $entity, oldEntities: $oldEntities);
		if ($item === null) {
			return null;
		}

		$done = $this->softDeleteModified(entity: $entity, item: $item);
		if ($done !== null) {
			return ['done' => $done, 'entry' => null];
		}

		return ['done' => [], 'entry' => ['entity' => $entity, 'old' => $item['old']]];
	}//end softDeleteOutcome()

	/**
	 * Persist a soft delete whose hook modified the payload through the full-row save.
	 *
	 * The marker-only batched UPDATE would lose the modification.
	 *
	 * @param ObjectEntity $entity The entity being soft-deleted.
	 * @param array        $item   The prepared item (`modified`, `old`).
	 *
	 * @return array|null Null when the hook changed nothing, else the completed deletes (none when the save failed).
	 */
	private function softDeleteModified(ObjectEntity $entity, array $item): ?array {
		if (empty($item['modified']) === true) {
			return null;
		}

		$entity->setObject(array_merge($entity->getObject(), $item['modified']));
		if ($this->softDeleteSingleFullRow(entity: $entity) === true) {
			return [['entity' => $entity, 'old' => $item['old']]];
		}

		return [];
	}//end softDeleteModified()

	/**
	 * Add one entity to the per-register+schema groups of a batched soft delete.
	 *
	 * @param array $groups The groups so far, keyed by `<register>_<schema>`.
	 * @param array $entry  The `entity` and its `old` snapshot.
	 *
	 * @return array The groups with the entry added.
	 */
	private function addToSoftDeleteGroups(array $groups, array $entry): array {
		$registerId = (int)$entry['entity']->getRegister();
		$schemaId   = (int)$entry['entity']->getSchema();
		$groupKey   = $registerId . '_' . $schemaId;

		$groups[$groupKey]['registerId'] = $registerId;
		$groups[$groupKey]['schemaId']   = $schemaId;
		$groups[$groupKey]['items'][]    = $entry;
		return $groups;
	}//end addToSoftDeleteGroups()

	/**
	 * Prepare one entity of a batched soft delete and run its pre-save hook.
	 *
	 * @param mixed                       $entity      The entity to soft-delete.
	 * @param array<string, ObjectEntity> $oldEntities Pre-delete snapshots keyed by uuid.
	 *
	 * @return array{old: ObjectEntity, modified: array}|null The snapshot and the hook's
	 *     modified data, or null when the entity is skipped.
	 *
	 * @throws Exception When the entity is not an ObjectEntity.
	 */
	private function softDeleteItem(mixed $entity, array $oldEntities): ?array {
		if ($entity instanceof ObjectEntity === false) {
			throw new Exception('softDeleteMultipleObjectEntities() expects ObjectEntity instances');
		}

		if ($this->hasDeleteIdentity(entity: $entity) === false) {
			$this->logger->warning(
				message: '[MagicMapper] Skipping batched soft delete for entity without uuid/register/schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $entity->getUuid()]
			);
			return null;
		}

		$uuid = $entity->getUuid();
		return $this->softDeleteHook(entity: $entity, oldEntity: ($oldEntities[$uuid] ?? clone $entity));
	}//end softDeleteItem()

	/**
	 * Whether an entity carries the uuid, register and schema a batched soft delete needs.
	 *
	 * @param ObjectEntity $entity The entity to check.
	 *
	 * @return bool True when uuid is non-empty and register and schema are numeric.
	 */
	private function hasDeleteIdentity(ObjectEntity $entity): bool {
		$uuid = $entity->getUuid();
		return $uuid !== null && $uuid !== ''
			&& is_numeric($entity->getRegister()) === true
			&& is_numeric($entity->getSchema()) === true;
	}//end hasDeleteIdentity()

	/**
	 * Run the pre-save hook of a batched soft delete (parity with the single-object update path).
	 *
	 * @param ObjectEntity $entity    The entity to soft-delete.
	 * @param ObjectEntity $oldEntity Its pre-delete snapshot.
	 *
	 * @return array{old: ObjectEntity, modified: array}|null Snapshot and modified data, or null when a hook stopped it.
	 */
	private function softDeleteHook(ObjectEntity $entity, ObjectEntity $oldEntity): ?array {
		$updatingEvent = new ObjectUpdatingEvent(newObject: $entity, oldObject: $oldEntity);
		$this->eventDispatcher->dispatchTyped($updatingEvent);
		if ($updatingEvent->isPropagationStopped() === true) {
			$this->logger->debug(
				message: '[MagicMapper] Batched soft delete skipped by hook',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $entity->getUuid()]
			);
			return null;
		}

		return ['old' => $oldEntity, 'modified' => $updatingEvent->getModifiedData()];
	}//end softDeleteHook()

	/**
	 * Run one batched soft-delete UPDATE per magic table.
	 *
	 * A table whose UPDATE fails is logged; its items are not completed.
	 *
	 * @param array<string, array{registerId: int, schemaId: int, items: array}> $groups Items per table.
	 *
	 * @return array The completed ['entity', 'old'] items, in table order.
	 */
	private function executeSoftDeleteGroups(array $groups): array {
		$completed = [];
		foreach ($groups as $group) {
			try {
				// Same convention as MagicTableHandler::getTableNameForRegisterSchema()
				// (numeric ids never exceed the max table-name length).
				$this->executeBatchSoftDeleteUpdate(
					tableName: self::TABLE_PREFIX . $group['registerId'] . '_' . $group['schemaId'],
					items: $group['items']
				);
				$completed = array_merge($completed, $group['items']);
			} catch (Exception $e) {
				$this->logSoftDeleteGroupFailed(group: $group, error: $e);
			}//end try
		}//end foreach

		return $completed;
	}//end executeSoftDeleteGroups()

	/**
	 * Log that the batched soft delete of one magic table failed.
	 *
	 * @param array     $group The group: registerId, schemaId and items.
	 * @param Exception $error The failure.
	 *
	 * @return void
	 */
	private function logSoftDeleteGroupFailed(array $group, Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Batched soft delete UPDATE failed for magic table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $group['registerId'],
				'schemaId' => $group['schemaId'],
				'count' => count($group['items']),
				'error' => $error->getMessage(),
			]
		);
	}//end logSoftDeleteGroupFailed()

	/**
	 * Dispatch the updated event for every soft-deleted entity, unless lifecycle events are withheld.
	 *
	 * @param array $completed The completed ['entity', 'old'] items.
	 *
	 * @return ObjectEntity[] The soft-deleted entities.
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	private function announceSoftDeleted(array $completed): array {
		$result = [];
		$suppress = $this->suppressLifecycleEvents();
		foreach ($completed as $item) {
			$result[] = $item['entity'];
			if ($suppress === true) {
				$this->freshenFacetsAfterCommit(object: $item['entity']);
				continue;
			}

			(new ObjectEventGate(events: $this->eventDispatcher))->updated(new: $item['entity'], old: $item['old']);
		}

		return $result;
	}//end announceSoftDeleted()

	/**
	 * Persist one hook-modified entity via the full-row save path (soft delete).
	 *
	 * @param ObjectEntity $entity The (already deleted-marked, hook-modified) entity.
	 *
	 * @return bool True when the row was written.
	 */
	private function softDeleteSingleFullRow(ObjectEntity $entity): bool {
		try {
			$this->refusePartialRead(entity: $entity);
			$this->saveFullRow(entity: $entity);
			return true;
		} catch (Exception $e) {
			$this->logFullRowSoftDeleteFailed(entity: $entity, error: $e);
			return false;
		}//end try
	}//end softDeleteSingleFullRow()

	/**
	 * Write the whole row of an entity to the table of its register and schema.
	 *
	 * @param ObjectEntity $entity The entity, with its stored expiry applied.
	 *
	 * @return void
	 */
	private function saveFullRow(ObjectEntity $entity): void {
		$register  = $this->registerMapper->find((int)$entity->getRegister(), _rbac: false, _multitenancy: false);
		$schema    = $this->schemaMapper->find((int)$entity->getSchema(), _rbac: false, _multitenancy: false);
		$tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$this->saveObjectToRegisterSchemaTable(
			write: new MagicRowWrite(objectData: $this->withStoredExpiry(entity: $entity), register: $register, schema: $schema, tableName: $tableName)
		);
	}//end saveFullRow()

	/**
	 * Log that the full-row soft delete of a hook-modified entity failed.
	 *
	 * @param ObjectEntity $entity The entity.
	 * @param Exception    $error  The failure.
	 *
	 * @return void
	 */
	private function logFullRowSoftDeleteFailed(ObjectEntity $entity, Exception $error): void {
		$this->logger->error(
			message: '[MagicMapper] Full-row soft delete failed for hook-modified entity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $entity->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logFullRowSoftDeleteFailed()

	/**
	 * Execute one batched soft-delete UPDATE against a single magic table.
	 *
	 * Writes each row's (per-object) deleted-metadata JSON via a parameterised
	 * `CASE _uuid WHEN ... THEN ... END` expression — one statement per table
	 * regardless of how many rows it soft-deletes.
	 *
	 * @param string $tableName The magic table, named after the register and schema ids.
	 * @param array  $items     List of ['entity' => ObjectEntity, 'old' => ObjectEntity] pairs.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If the UPDATE fails.
	 */
	private function executeBatchSoftDeleteUpdate(string $tableName, array $items): void {
		$uuidCol = self::METADATA_PREFIX . 'uuid';
		$deletedCol = self::METADATA_PREFIX . 'deleted';

		$qb = $this->db->getQueryBuilder();
		[$caseSql, $uuids] = $this->softDeleteCase(qb: $qb, items: $items);

		$qb->update($tableName)->set($deletedCol, $qb->createFunction($caseSql));
		$qb->where($qb->expr()->in($uuidCol, $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));
		$qb->executeStatement();
		$this->objectIndex()?->markDeleted(tableName: $tableName, uuids: $uuids);
	}//end executeBatchSoftDeleteUpdate()

	/**
	 * Build the CASE expression that writes each object's deleted marker, and the uuids it covers.
	 *
	 * @param IQueryBuilder $qb    The update's query builder, which owns the named parameters.
	 * @param array         $items The entities to soft delete, each under 'entity'.
	 *
	 * @return array{0: string, 1: list<string>} The CASE SQL and the uuids.
	 */
	private function softDeleteCase(IQueryBuilder $qb, array $items): array {
		// PostgreSQL's CASE type-resolution infers the expression's overall
		// type from its WHEN/THEN literals (here: text), so assigning the
		// result straight into a jsonb column fails with SQLSTATE 42804
		// ("column is of type jsonb but expression is of type text"). An
		// explicit `::jsonb` cast on the whole CASE result fixes the
		// mismatch; MySQL's JSON column accepts the string form as-is and
		// does not need (nor understand) a Postgres-style cast.
		$caseSql = '(CASE ' . self::METADATA_PREFIX . 'uuid';
		$uuids = [];
		foreach ($items as $item) {
			$entity = $item['entity'];
			$uuids[] = $entity->getUuid();

			$caseSql .= ' WHEN ' . (string) $qb->createNamedParameter($entity->getUuid());
			$caseSql .= ' THEN ' . (string) $qb->createNamedParameter(json_encode($entity->getDeleted()));
		}

		$caseSql .= ' END)';
		if ($this->onPostgres() === true) {
			$caseSql .= '::jsonb';
		}

		return [$caseSql, $uuids];
	}//end softDeleteCase()

	/**
	 * Delete all objects belonging to a specific schema from the magic table.
	 *
	 * This method performs an optimized bulk deletion from the magic table
	 * for all objects belonging to a given register/schema combination.
	 *
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param bool $hardDelete Whether to perform a hard delete (default: false for soft delete).
	 *
	 * @throws Exception If deletion fails.
	 *
	 * @return int The number of objects deleted.
	 */
	#[\Override]
	public function deleteObjectsBySchema(
		Register $register,
		Schema $schema,
		bool $hardDelete,
	): int {
		return $this->emptyTable(table: new RegisterSchema(register: $register, schema: $schema), hardDelete: $hardDelete);
	}//end deleteObjectsBySchema()

	/**
	 * Mark every not yet deleted object of a register+schema table deleted (see deleteObjectsBySchema()).
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @return int The number of objects deleted.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function softDeleteAllIn(RegisterSchema $table): int {
		return $this->emptyTable(table: $table, hardDelete: false);
	}//end softDeleteAllIn()

	/**
	 * Remove every row of a register+schema table (see deleteObjectsBySchema()).
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @return int The number of objects deleted.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function hardDeleteAllIn(RegisterSchema $table): int {
		return $this->emptyTable(table: $table, hardDelete: true);
	}//end hardDeleteAllIn()

	/**
	 * Delete every object of a register+schema table.
	 *
	 * @param RegisterSchema $table      The register and schema whose table to empty.
	 * @param bool           $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return int The number of objects deleted.
	 */
	private function emptyTable(RegisterSchema $table, bool $hardDelete): int {
		$register  = $table->register;
		$schema    = $table->schema;
		$tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$context   = ['registerId' => $register->getId(), 'schemaId' => $schema->getId(), 'tableName' => $tableName];

		$this->logEmptying(context: $context, hardDelete: $hardDelete);
		if ($this->tableExistsForRegisterSchema(register: $register, schema: $schema) === false) {
			$this->logEmptyingMissingTable(context: $context);
			return 0;
		}

		return $this->runEmptying(context: $context, hardDelete: $hardDelete);
	}//end emptyTable()

	/**
	 * Run the bulk destruction of an existing magic table and log its result.
	 *
	 * @param array $context    The register, schema and table to act on.
	 * @param bool  $hardDelete Whether rows are removed instead of marked deleted.
	 *
	 * @return int The number of objects deleted.
	 */
	private function runEmptying(array $context, bool $hardDelete): int {
		$qb           = $this->emptyingStatement(context: $context, hardDelete: $hardDelete);
		$deletedCount = $qb->executeStatement();
		$this->objectIndex()?->resync(tableName: $context['tableName']);
		$this->logEmptied(context: array_merge(['deletedCount' => $deletedCount], $context), hardDelete: $hardDelete);

		return $deletedCount;
	}//end runEmptying()

	/**
	 * Log the start of a bulk destruction of a magic table.
	 *
	 * @param array $context    The register, schema and table to log.
	 * @param bool  $hardDelete Whether rows are removed instead of marked deleted.
	 *
	 * @return void
	 */
	private function logEmptying(array $context, bool $hardDelete): void {
		// Info: bulk destruction. Never routine, always worth explaining later.
		$this->logger->info(
			message: '[MagicMapper] Deleting all objects from magic table for schema',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context, ['hardDelete' => $hardDelete])
		);
	}//end logEmptying()

	/**
	 * Warn that a table to empty does not exist.
	 *
	 * @param array $context The register, schema and table to log.
	 *
	 * @return void
	 */
	private function logEmptyingMissingTable(array $context): void {
		$this->logger->warning(
			message: '[MagicMapper] Cannot delete from magic table - table does not exist',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end logEmptyingMissingTable()

	/**
	 * Log the outcome of a bulk destruction.
	 *
	 * @param array $context    The register, schema, table and deleted count.
	 * @param bool  $hardDelete Whether rows were removed instead of marked deleted.
	 *
	 * @return void
	 */
	private function logEmptied(array $context, bool $hardDelete): void {
		$message = '[MagicMapper] Soft deleted objects in magic table';
		if ($hardDelete === true) {
			$message = '[MagicMapper] Hard deleted objects from magic table';
		}

		$this->logger->debug(
			message: $message,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end logEmptied()

	/**
	 * The statement that empties one register+schema table.
	 *
	 * @param array $context    The registerId, schemaId and tableName.
	 * @param bool  $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return IQueryBuilder The statement, ready to execute.
	 */
	private function emptyingStatement(array $context, bool $hardDelete): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		if ($hardDelete === false) {
			return $this->softDeleteStatement(qb: $qb, context: $context);
		}

		$qb->delete($context['tableName']);
		$this->whereRegisterAndSchema(qb: $qb, scope: [$context['registerId'], $context['schemaId']]);

		return $qb;
	}//end emptyingStatement()

	/**
	 * The statement that marks every not yet deleted row of one register+schema table as deleted.
	 *
	 * @param IQueryBuilder $qb      The builder to fill.
	 * @param array         $context The registerId, schemaId and tableName.
	 *
	 * @return IQueryBuilder The statement, ready to execute.
	 */
	private function softDeleteStatement(IQueryBuilder $qb, array $context): IQueryBuilder {
		$qb->update($context['tableName'])->set(
			self::METADATA_PREFIX . 'deleted',
			$qb->createNamedParameter($this->bulkSoftDeleteMetadata(), \PDO::PARAM_STR)
		);
		$this->whereRegisterAndSchema(qb: $qb, scope: [$context['registerId'], $context['schemaId']]);
		// Only soft-delete objects that aren't already soft-deleted.
		return $qb->andWhere($qb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));
	}//end softDeleteStatement()

	/**
	 * Restrict a query to the rows of one register and schema.
	 *
	 * @param IQueryBuilder $qb    The query to restrict.
	 * @param array         $scope The register id and the schema id.
	 *
	 * @psalm-param array{0: int|null, 1: int|null} $scope
	 *
	 * @return void
	 */
	private function whereRegisterAndSchema(IQueryBuilder $qb, array $scope): void {
		$qb->where(
			$qb->expr()->eq(self::METADATA_PREFIX . 'register', $qb->createNamedParameter($scope[0], \PDO::PARAM_INT))
		)->andWhere(
			$qb->expr()->eq(self::METADATA_PREFIX . 'schema', $qb->createNamedParameter($scope[1], \PDO::PARAM_INT))
		);
	}//end whereRegisterAndSchema()

	/**
	 * The _deleted metadata a bulk soft delete writes, as JSON.
	 *
	 * @return string The encoded deletion metadata.
	 */
	private function bulkSoftDeleteMetadata(): string {
		return (string) json_encode(
			[
				'time' => (new DateTime())->format('Y-m-d H:i:s'),
				'user' => $this->userSession->getUser()?->getUID() ?? 'system',
				'reason' => 'Bulk soft delete via deleteObjectsBySchema',
				'retention' => 30,
			]
		);
	}//end bulkSoftDeleteMetadata()

	/**
	 * Hard-delete the rows of a register+schema table whose `_expires` has passed.
	 *
	 * The sweep for rows written through bulkUpsert() with an expiry, i.e. raw
	 * appends. There is no soft-delete and no audit entry: those rows never had
	 * either, and keeping expired telemetry as tombstones would defeat the
	 * retention the expiry expresses. Rows with a NULL `_expires` are never
	 * touched. A table that does not exist yet has nothing to purge and answers 0.
	 *
	 * @param Register $register The register context.
	 * @param Schema   $schema   The schema context.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	#[\Override]
	public function purgeExpired(Register $register, Schema $schema): int {
		if ($this->tableExistsForRegisterSchema(register: $register, schema: $schema) === false) {
			return 0;
		}

		return $this->slots()->bulkHandler->purgeExpired(
			register: $register,
			schema: $schema,
			tableName: $this->getTableNameForRegisterSchema(register: $register, schema: $schema)
		);
	}//end purgeExpired()

	/**
	 * Batch delete objects by UUID list from a register+schema magic table.
	 *
	 * Performs a single SQL statement for all UUIDs instead of one-by-one.
	 * Supports both soft delete (sets _deleted metadata) and hard delete.
	 *
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param array $uuids Array of object UUIDs to delete.
	 * @param bool $hardDelete Whether to hard delete instead of soft delete.
	 *
	 * @return int Number of objects deleted.
	 */
	#[\Override]
	public function deleteObjectsByUuids(
		Register $register,
		Schema $schema,
		array $uuids,
		bool $hardDelete,
	): int {
		$table = new RegisterSchema(register: $register, schema: $schema);
		if ($hardDelete === true) {
			return $this->hardDeleteByUuidsIn(table: $table, uuids: $uuids);
		}

		return $this->softDeleteByUuidsIn(table: $table, uuids: $uuids);
	}//end deleteObjectsByUuids()

	/**
	 * The table a batch delete of these uuids runs in, or null when there is nothing to delete.
	 *
	 * @param RegisterSchema $table The register and schema.
	 * @param array          $uuids The uuids to delete.
	 *
	 * @return string|null The table name, or null when no uuids are given or the table does not exist.
	 */
	private function batchDeleteTable(RegisterSchema $table, array $uuids): ?string {
		if (empty($uuids) === true) {
			return null;
		}

		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		if ($this->tableExistsForRegisterSchema(register: $table->register, schema: $table->schema) === false) {
			return null;
		}

		return $tableName;
	}//end batchDeleteTable()

	/**
	 * Remove the rows of the given uuids from a register+schema table in one statement.
	 *
	 * @param RegisterSchema $table The register and schema whose table to delete from.
	 * @param array          $uuids The uuids to delete.
	 *
	 * @return int The number of rows removed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function hardDeleteByUuidsIn(RegisterSchema $table, array $uuids): int {
		$tableName = $this->batchDeleteTable(table: $table, uuids: $uuids);
		if ($tableName === null) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->delete($tableName)
			->where($qb->expr()->in(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));

		$deleted = $qb->executeStatement();
		$this->objectIndex()?->forget(tableName: $tableName, uuids: $uuids);

		return $deleted;
	}//end hardDeleteByUuidsIn()

	/**
	 * Mark the live rows of the given uuids deleted in a register+schema table in one statement.
	 *
	 * @param RegisterSchema $table The register and schema whose table to delete from.
	 * @param array          $uuids The uuids to delete.
	 *
	 * @return int The number of rows marked deleted.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function softDeleteByUuidsIn(RegisterSchema $table, array $uuids): int {
		$tableName = $this->batchDeleteTable(table: $table, uuids: $uuids);
		if ($tableName === null) {
			return 0;
		}

		$uuidCol = self::METADATA_PREFIX . 'uuid';
		$qb      = $this->db->getQueryBuilder();

		// Soft delete — set _deleted metadata in a single UPDATE.
		$qb->update($tableName)
			->set(self::METADATA_PREFIX . 'deleted', $qb->createNamedParameter($this->uuidsSoftDeleteMetadata(), \PDO::PARAM_STR))
			->where($qb->expr()->in($uuidCol, $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNull(self::METADATA_PREFIX . 'deleted'));

		$deleted = $qb->executeStatement();
		$this->objectIndex()?->markDeleted(tableName: $tableName, uuids: $uuids);

		return $deleted;
	}//end softDeleteByUuidsIn()

	/**
	 * The _deleted metadata a bulk soft delete stamps on every row, as JSON.
	 *
	 * @return string The JSON document.
	 */
	private function uuidsSoftDeleteMetadata(): string {
		return (string) json_encode(
			[
				'time' => (new DateTime())->format('Y-m-d H:i:s'),
				'user' => ($this->userSession->getUser()?->getUID() ?? 'system'),
				'reason' => 'Bulk soft delete via deleteObjectsByUuids',
				'retention' => 30,
			]
		);
	}//end uuidsSoftDeleteMetadata()

	/**
	 * Lock an object in its register+schema table and announce it.
	 *
	 * @param RegisterSchema  $table The register and schema whose table holds the object.
	 * @param MagicObjectLock $lock  The object and the lock terms.
	 *
	 * @return ObjectEntity The locked object.
	 * @throws Exception When there is no user or the object is locked by someone else.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function lockIn(RegisterSchema $table, MagicObjectLock $lock): ObjectEntity {
		$register = $table->register;
		$schema   = $table->schema;
		$entity       = $lock->entity;
		$lockDuration = $lock->duration;

		// Lock using entity method.
		//
		// `$process` used to be dropped here: this method hardcoded the
		// literal 'MagicMapper lock', so every caller's process tag was
		// discarded before it reached the payload. integriq mints a fresh
		// UUID per lock and passes it in, and no caller has ever been able to
		// read back what a lock was taken FOR.
		// A lock taken without a process stores none: an internal tag here was
		// shown to the reader as 'locked by <user> for process MagicMapper lock'.
		// The refusals (no user, held by someone else) are the entity's own,
		// as before. The lock is then stored atomically (see claimLockIn()), so
		// two callers that both read the object unlocked cannot both hold it.
		$acquire = $this->lockAcquirer(lock: $lock);
		if ($this->claimLockIn(table: $table, entity: $entity, acquire: $acquire) === false) {
			throw new Exception(sprintf('Object is locked by %s', (string)($entity->describeLockHolder() ?? 'another holder')));
		}

		// Update entity in table with locked field set.
		$this->updateObjectEntity(entity: $entity, register: $register, schema: $schema);

		$this->logLocked(entity: $entity, duration: $lockDuration);

		// Dispatch locked event for audit trails.
		$this->eventDispatcher->dispatchTyped(new ObjectLockedEvent(object: $entity));

		return $entity;
	}//end lockIn()

	/**
	 * The callable that stamps the lock onto the object once the claim is attempted.
	 *
	 * @param MagicObjectLock $lock The object and the lock terms.
	 *
	 * @return \Closure
	 */
	private function lockAcquirer(MagicObjectLock $lock): \Closure {
		return function (ObjectEntity $object) use ($lock): void {
			$object->lock(
				userSession: $this->userSession,
				process: $lock->process,
				duration: $lock->duration,
				runUuid: $lock->runUuid
			);
		};
	}//end lockAcquirer()

	/**
	 * Log that an object was locked.
	 *
	 * @param ObjectEntity $entity   The locked object.
	 * @param ?int         $duration The lock duration.
	 *
	 * @return void
	 */
	private function logLocked(ObjectEntity $entity, ?int $duration): void {
		$this->logger->debug(
			message: '[MagicMapper] Locked object in register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $entity->getUuid(),
				'duration' => $duration,
			]
		);
	}//end logLocked()

	/**
	 * Claim a lock on an object for an explicit owner, atomically, without a session.
	 *
	 * For background jobs and workers: the owner is named instead of read from
	 * a signed-in user. The claim succeeds when the object is unlocked, its lock
	 * has expired, or the same owner (and run) already holds it, and only one of
	 * two racing claimers gets true. No RBAC check runs here: callers that act
	 * for a person go through lockIn() and its checks.
	 *
	 * @param ObjectEntity   $entity  The object to lock.
	 * @param RegisterSchema $table   The register and schema the object is stored under.
	 * @param string         $ownerId The owner the lock is taken for.
	 * @param LockTerms      $terms   What the lock is taken for (null: 'MagicMapper claim'), its duration in seconds
	 *                                (null for no expiry) and the flow run taking it, for a run-scoped lock.
	 *
	 * @return bool True when this caller now holds the lock; false when another holder has it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function claimObjectEntity(ObjectEntity $entity, RegisterSchema $table, string $ownerId, LockTerms $terms): bool {
		if (trim($ownerId) === '') {
			return false;
		}

		$terms = new LockTerms(process: ($terms->process ?? 'MagicMapper claim'), duration: $terms->duration, runUuid: $terms->runUuid);
		if ($this->tryClaimLock(table: $table, claim: [$entity, $ownerId, $terms]) === false) {
			return false;
		}

		$this->eventDispatcher->dispatchTyped(new ObjectLockedEvent(object: $entity));

		return true;
	}//end claimObjectEntity()

	/**
	 * Claim the lock row; a lock held by another owner or run counts as not claimed.
	 *
	 * @param RegisterSchema           $table  The register and schema.
	 * @param array{0: ObjectEntity, 1: string, 2: LockTerms} $claim The object to lock, the owner id and the lock terms.
	 *
	 * @return bool True when the lock was claimed.
	 */
	private function tryClaimLock(RegisterSchema $table, array $claim): bool {
		[$entity, $ownerId, $terms] = $claim;
		try {
			return $this->claimLockIn(
				table: $table,
				entity: $entity,
				acquire: static function (ObjectEntity $object) use ($ownerId, $terms): void {
					$object->acquireLockAs(ownerId: $ownerId, terms: $terms);
				}
			);
		} catch (Exception) {
			return false;
		}
	}//end tryClaimLock()

	/**
	 * Take the lock in memory, then store it with one conditional UPDATE.
	 *
	 * The decision (unlocked, expired, or the same holder) is made on the lock
	 * as read; MagicLockClaim stores the new lock only while the row still holds
	 * that lock. When the row changed since the entity was read, the lock it
	 * holds now is read back and judged once more, so a stale entity does not
	 * refuse a lock the table would grant, and a lock another caller just took
	 * is refused the way any held lock is.
	 *
	 * @param RegisterSchema               $table   The register and schema whose table holds the object.
	 * @param ObjectEntity                 $entity  The object; on success it carries the new lock.
	 * @param callable(ObjectEntity): void $acquire Takes the lock in memory; throws when it is held.
	 *
	 * @throws Exception What $acquire throws, with the entity's previous lock restored.
	 *
	 * @return bool True when the lock is stored; false when the row kept changing under the claim.
	 */
	private function claimLockIn(RegisterSchema $table, ObjectEntity $entity, callable $acquire): bool {
		$claim     = new MagicLockClaim(db: $this->db);
		$tableName = $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
		$uuid      = (string)$entity->getUuid();

		for ($attempt = 0; $attempt < 2; $attempt++) {
			if ($this->lockAttempt(entity: $entity, lock: [$claim, $acquire, $tableName, $uuid]) === true) {
				return true;
			}
		}

		return false;
	}//end claimLockIn()

	/**
	 * One try at storing a lock; on a lost race the entity takes the lock the row holds now.
	 *
	 * @param ObjectEntity $entity The entity being locked.
	 * @param array $lock The claim helper, what takes the lock in memory, the table name and the uuid.
	 *
	 * @throws Exception What $acquire throws, with the previous lock restored.
	 *
	 * @return bool True when the lock is stored.
	 */
	private function lockAttempt(ObjectEntity $entity, array $lock): bool {
		[$claim, $acquire, $tableName, $uuid] = $lock;
		$previous                             = $entity->getLocked();
		try {
			$acquire($entity);
		} catch (Exception $e) {
			$entity->setLocked($previous);
			throw $e;
		}

		if ($claim->swap(tableName: $tableName, uuid: $uuid, previous: $previous, next: (array)$entity->getLocked()) === true) {
			return true;
		}

		// The row changed since it was read: judge the lock it holds now.
		$entity->setLocked($claim->current(tableName: $tableName, uuid: $uuid));
		return false;
	}//end lockAttempt()

	/**
	 * Unlock an object in its register+schema table and announce it.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectUnlock $unlock The object, the releasing run and whether the lock is broken.
	 *
	 * @return ObjectEntity The unlocked object.
	 * @throws Exception When the object is locked by someone else and the lock is not broken.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function unlockIn(RegisterSchema $table, MagicObjectUnlock $unlock): ObjectEntity {
		$register = $table->register;
		$schema   = $table->schema;
		$entity  = $unlock->entity;
		$runUuid = $unlock->runUuid;
		$break   = $unlock->break;

		// Unlock using entity method.
		$entity->unlock($this->userSession, $runUuid, $break);

		// Update entity in table with locked field cleared.
		$this->updateObjectEntity(entity: $entity, register: $register, schema: $schema);

		$this->logger->debug(
			message: '[MagicMapper] Unlocked object in register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $entity->getUuid()]
		);

		// Dispatch unlocked event for audit trails.
		$this->eventDispatcher->dispatchTyped(new ObjectUnlockedEvent(object: $entity));

		return $entity;
	}//end unlockIn()

	/**
	 * Perform bulk upsert operation on register+schema table
	 *
	 * This method provides high-performance bulk insert/update operations for dynamic tables.
	 * It delegates to MagicBulkHandler for the actual database operations, and creates the
	 * table when the first statement finds it missing.
	 *
	 * @param BulkUpsertCommand $command The rows, their register and schema, the target table
	 *                                   name, and whether anything downstream reads the
	 *                                   pre-update rows.
	 *
	 * @return array[] Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function bulkUpsert(BulkUpsertCommand $command): array {
		$this->logBulkUpsertDelegation(command: $command);

		$prepared = new BulkUpsertCommand(
			objects: $this->bulkRowsReadyToWrite(command: $command),
			table: $command->table,
			tableName: $command->tableName,
			needsPreUpdateState: $command->needsPreUpdateState
		);

		try {
			return $this->slots()->bulkHandler->upsert(command: $prepared);
		} catch (\Exception $e) {
			return $this->retryBulkUpsertAfterCreatingTable(command: $prepared, error: $e);
		}
	}//end bulkUpsert()

	/**
	 * Log that a bulk upsert is handed to the bulk handler: register, schema, table and row count.
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return void
	 */
	private function logBulkUpsertDelegation(BulkUpsertCommand $command): void {
		$this->logger->debug(
			message: '[MagicMapper] Delegating bulk upsert to MagicBulkHandler',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'register' => $command->table->register->getId(),
				'schema' => $command->table->schema->getId(),
				'table' => $command->tableName,
				'object_count' => count($command->objects),
			]
		);
	}//end logBulkUpsertDelegation()

	/**
	 * The bulk rows with their derived share principals and encrypted flagged properties.
	 *
	 * The bulk path never went through SaveObject's encryption step. An encrypted
	 * property used to have no column, so bulk dropped its value; now that it has
	 * one, encrypt here so it can only ever hold an envelope. Nor through the share
	 * endpoints: recompute the derived principal lists here too.
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return array The rows to write.
	 */
	private function bulkRowsReadyToWrite(BulkUpsertCommand $command): array {
		$schema  = $command->table->schema;
		$objects = (new MagicSharePrincipals(container: $this->container))->forRows(objects: $command->objects, schema: $schema);
		return (new MagicFlaggedEncryption(container: $this->container))->forRows(objects: $objects, schema: $schema);
	}//end bulkRowsReadyToWrite()

	/**
	 * Create the table a failed bulk upsert found missing (or rethrow) and retry the upsert once.
	 *
	 * The retry runs without the pre-update-state flag, as it always has.
	 *
	 * @param BulkUpsertCommand $command The prepared upsert.
	 * @param \Exception        $error   The failure of the first attempt.
	 *
	 * @return array The upsert result.
	 */
	private function retryBulkUpsertAfterCreatingTable(BulkUpsertCommand $command, \Exception $error): array {
		$target = new MagicTableTarget(register: $command->table->register, schema: $command->table->schema);
		$target->tableName = $command->tableName;
		$this->createMissingBulkTable(error: $error, target: $target);

		return $this->slots()->bulkHandler->upsert(
			command: new BulkUpsertCommand(objects: $command->objects, table: $command->table, tableName: $command->tableName)
		);
	}//end retryBulkUpsertAfterCreatingTable()

	/**
	 * Create the table a failed bulk upsert found missing, or rethrow the failure.
	 *
	 * ONLY CREATE A TABLE THAT IS ACTUALLY MISSING. `force: true` makes
	 * ensureTableForRegisterSchema() DROP an existing table before
	 * recreating it, which destroys every row with no audit entry — and
	 * the message test is wider than its name: PostgreSQL says
	 * `column "x" of relation "y" does not exist` for a missing COLUMN
	 * (42703) as well as for a missing table (42P01), so a schema whose
	 * magic table was merely out of sync could reach this recovery and
	 * come back empty. If the table is there, the failure was something
	 * else, so surface it instead of resolving it destructively.
	 *
	 * Asked of the connection rather than of tableExistsForRegisterSchema(),
	 * whose positive answers are cached for TABLE_CACHE_TIMEOUT: a stale
	 * "yes" here would turn a genuine missing-table recovery into an error.
	 *
	 * @param \Exception       $error  The bulk upsert failure.
	 * @param MagicTableTarget $target The register, schema and table name of the upsert.
	 *
	 * @return void
	 *
	 * @throws \Exception The failure itself, unless it is a missing table that is now created.
	 */
	private function createMissingBulkTable(\Exception $error, MagicTableTarget $target): void {
		$message = $error->getMessage();
		if ($this->namesAMissingTable(message: $message) === false) {
			// Re-throw if it's not a table-not-found error.
			throw $error;
		}

		$this->logMissingBulkTable(target: $target, message: $message);

		if ($this->db->tableExists($target->tableName) === true) {
			throw $error;
		}

		$this->rebuildTableForRegisterSchema(register: $target->register, schema: $target->schema);
	}//end createMissingBulkTable()

	/**
	 * Log that a bulk upsert found its table missing and will create it.
	 *
	 * @param MagicTableTarget $target  The table.
	 * @param string           $message The database error.
	 *
	 * @return void
	 */
	private function logMissingBulkTable(MagicTableTarget $target, string $message): void {
		$this->logger->warning(
			message: '[MagicMapper] Table does not exist, creating and retrying bulkUpsert',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'register' => $target->register->getId(),
				'schema' => $target->schema->getId(),
				'table' => $target->tableName,
				'error' => $message,
			]
		);
	}//end logMissingBulkTable()

	/**
	 * Whether a database error message reads as "table does not exist" (PostgreSQL: 42P01, MySQL: 1146).
	 *
	 * @param string $message The error message.
	 *
	 * @return bool
	 */
	private function namesAMissingTable(string $message): bool {
		return str_contains($message, '42P01') === true
			|| str_contains($message, 'does not exist') === true
			|| str_contains($message, "doesn't exist") === true
			|| str_contains($message, '1146') === true;
	}//end namesAMissingTable()

	/**
	 * Find objects that reference a specific UUID in any of their columns.
	 *
	 * This method searches across ALL magic mapper tables for objects that
	 * contain the specified UUID in any column. This is used for inverse
	 * relationship resolution.
	 *
	 * For PostgreSQL, it uses casting to text and LIKE for JSON columns.
	 * For other databases, it uses LIKE on all columns.
	 *
	 * @param string $uuid The UUID to search for
	 *
	 * @return ObjectEntity[] Array of objects that contain the UUID
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	#[\Override]
	public function findByRelation(string $uuid): array {
		return $this->findRelatedTo(uuid: $uuid);
	}//end findByRelation()

	/**
	 * Find the objects of every magic table whose relations hold the given uuid.
	 *
	 * See findByRelation(), whose search and partial-match arguments were never applied.
	 *
	 * @param string $uuid The UUID to search for.
	 *
	 * @return ObjectEntity[] The related objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findRelatedTo(string $uuid): array {
		if (empty($uuid) === true) {
			return [];
		}

		$tables  = $this->getAllMagicMapperTables();
		$results = [];
		foreach ($tables as $tableName) {
			$results = array_merge($results, $this->findByRelationInTable(uuid: $uuid, tableName: $tableName));
		}

		$this->logger->debug(
			message: '[MagicMapper] findByRelation completed',
			context: ['uuid' => $uuid, 'tableCount' => count($tables), 'resultCount' => count($results)]
		);

		return $results;
	}//end findRelatedTo()

	/**
	 * Find objects that reference a UUID using the _relations column.
	 *
	 * This is a PERFORMANT alternative to findByRelation() that uses
	 * PostgreSQL's JSONB @> operator on the indexed _relations column
	 * instead of slow full-text LIKE searches.
	 *
	 * The _relations column stores an array of UUIDs that the object references,
	 * making containment queries very efficient (O(log n) with GIN index).
	 *
	 * @param string $uuid The UUID to search for in _relations
	 *
	 * @return ObjectEntity[] Array of objects that have this UUID in their _relations
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	#[\Override]
	public function findByRelationUsingRelationsColumn(string $uuid): array {
		if (empty($uuid) === true) {
			return [];
		}

		$startTime = microtime(true);
		$tables    = $this->getAllMagicMapperTables();
		$results   = [];
		foreach ($tables as $tableName) {
			$results = array_merge($results, $this->relationColumnMatches(uuid: $uuid, tableName: $tableName));
		}

		$this->logRelationColumnScan(uuid: $uuid, scan: [count($tables), count($results), $startTime]);

		return $results;
	}//end findByRelationUsingRelationsColumn()

	/**
	 * Debug-log a finished relations-column scan.
	 *
	 * @param string $uuid        The uuid searched for.
	 * @param array{0: int, 1: int, 2: float} $scan The tables scanned, the matches found, and when the scan began (microtime).
	 *
	 * @return void
	 */
	private function logRelationColumnScan(string $uuid, array $scan): void {
		[$tableCount, $resultCount, $startTime] = $scan;
		$this->logger->debug(
			message: '[MagicMapper] findByRelationUsingRelationsColumn completed',
			context: [
				'uuid' => $uuid,
				'tableCount' => $tableCount,
				'resultCount' => $resultCount,
				'executionTime' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			]
		);
	}//end logRelationColumnScan()

	/**
	 * The objects of one table that reference a uuid; a failing table holds none.
	 *
	 * @param string $uuid      The uuid to look for.
	 * @param string $tableName The table.
	 *
	 * @return ObjectEntity[] The objects.
	 */
	private function relationColumnMatches(string $uuid, string $tableName): array {
		try {
			return $this->relationObjects(uuid: $uuid, tableName: $tableName);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] findByRelationUsingRelationsColumn table query failed',
				context: ['tableName' => $tableName, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end relationColumnMatches()

	/**
	 * The objects of one table that reference a uuid, within the caller's organisation filter.
	 *
	 * @param string $uuid      The uuid to look for.
	 * @param string $tableName The table.
	 *
	 * @return ObjectEntity[] The objects.
	 */
	private function relationObjects(string $uuid, string $tableName): array {
		$fullTableName  = $this->getFullTableName(tableName: $tableName);
		[$sql, $params] = $this->relationSql()->referencing(fullTableName: $fullTableName, uuid: $uuid);

		return $this->objectsOfStatement(sql: $sql, params: $params);
	}//end relationObjects()

	/**
	 * The relation statements for this platform and the caller's organisation filter.
	 *
	 * @return MagicRelationSql The statements.
	 */
	private function relationSql(): MagicRelationSql {
		return new MagicRelationSql(
			isPostgres: $this->isPostgresPlatform(),
			organisationFilter: $this->buildOrganisationFilterForRelation()
		);
	}//end relationSql()

	/**
	 * Find objects in a specific schema's magic table that have a given entity ID in a linked type column.
	 *
	 * Used for reverse lookups: "find all objects linked to mail 1/6".
	 * The linked type columns (_mail, _contacts, etc.) store JSON arrays of string IDs.
	 *
	 * @param Schema $schema The schema whose magic table to search
	 * @param string $columnName The column name (e.g., '_mail', '_contacts')
	 * @param string $entityId The entity ID to search for
	 *
	 * @return array<int, ObjectEntity> Array of ObjectEntity objects
	 */
	#[\Override]
	public function findByLinkedEntity(Schema $schema, string $columnName, string $entityId): array {
		return $this->findLinkedTo(schema: $schema, link: new LinkedEntityRef(columnName: $columnName, entityId: $entityId));
	}//end findByLinkedEntity()

	/**
	 * Find the objects of a schema's magic table that link to an entity (see findByLinkedEntity()).
	 *
	 * @param Schema          $schema The schema whose magic table to search.
	 * @param LinkedEntityRef $link   The column holding the link and the linked entity id.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The linked objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findLinkedTo(Schema $schema, LinkedEntityRef $link): array {
		$tableName = $this->getTableName(schema: $schema);
		if ($tableName === null) {
			return [];
		}

		return $this->linkedToInTable(fullTableName: $this->getFullTableName(tableName: $tableName), link: $link);
	}//end findLinkedTo()

	/**
	 * Run the linked-entity query on one table; a failing query yields no objects.
	 *
	 * @param string          $fullTableName The prefixed table name.
	 * @param LinkedEntityRef $link          The column holding the link and the linked entity id.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The linked objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function linkedToInTable(string $fullTableName, LinkedEntityRef $link): array {
		try {
			$sql = $this->relationSql()->linkedTo(fullTableName: $fullTableName, columnName: $link->columnName);
			return $this->objectsOfStatement(sql: $sql, params: [$link->entityId]);
		} catch (Exception $e) {
			$this->logger->debug(
				'[MagicMapper] findByLinkedEntity query failed',
				['table' => $fullTableName, 'column' => $link->columnName, 'entityId' => $link->entityId, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end linkedToInTable()

	/**
	 * Get the magic table name for a schema.
	 *
	 * @param Schema $schema The schema
	 *
	 * @return string|null The table name or null
	 */
	private function getTableName(Schema $schema): ?string {
		// The table name follows the pattern: TABLE_PREFIX + registerId + "_" + schemaId.
		// We need to find the register for this schema.
		$tables = $this->getAllMagicMapperTables();

		$schemaId = (string)$schema->getId();
		foreach ($tables as $tableName) {
			if (str_ends_with($tableName, '_' . $schemaId) === true) {
				return $tableName;
			}
		}

		return null;
	}//end getTableName()

	/**
	 * Find the objects of one register+schema table whose relation fields hold any of the given uuids.
	 *
	 * This is a CRITICAL performance optimization for inverse relationship preloading:
	 * one query per target schema finds ALL objects that reference ANY of the entities,
	 * through the _relations GIN index.
	 *
	 * @param RegisterSchemaRef   $ref    The register and schema ids of the table.
	 * @param RelationBatchLookup $lookup The uuids and the relation fields to match in.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The matching objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findByRelationBatchIn(RegisterSchemaRef $ref, RelationBatchLookup $lookup): array {
		if (empty($lookup->uuids) === true) {
			return [];
		}

		$schemaId   = (int)$ref->schema;
		$registerId = (int)$ref->register;

		// Construct the magic table name directly: openregister_table_{registerId}_{schemaId}.
		$tableName  = self::TABLE_PREFIX . $registerId . '_' . $schemaId;
		$logContext = ['tableName' => $this->getFullTableName(tableName: $tableName), 'schemaId' => $schemaId, 'registerId' => $registerId];

		if ($this->checkTableExistsInDatabase(tableName: $tableName) === false) {
			$this->logger->debug(message: '[MagicMapper] findByRelationBatchInSchema: table does not exist', context: $logContext);
			return [];
		}

		return $this->relationBatchRows(lookup: $lookup, logContext: $logContext);
	}//end findByRelationBatchIn()

	/**
	 * The objects of one existing magic table that reference any of a batch of uuids (at most 1000).
	 *
	 * @param RelationBatchLookup  $lookup     The uuids and the field names to look in.
	 * @param array<string, mixed> $logContext The table's log context; `tableName` is its full name.
	 *
	 * @return array The objects, or none when the query fails.
	 */
	private function relationBatchRows(RelationBatchLookup $lookup, array $logContext): array {
		$logContext += ['fieldName' => $lookup->fieldName, 'uuidCount' => count($lookup->uuids)];
		try {
			[$where, $params] = $this->relationSql()->batchWhere(uuids: $lookup->uuids, extraFields: $lookup->additionalFieldNames);
			$results = $this->objectsOfStatement(sql: "SELECT * FROM {$logContext['tableName']} WHERE {$where} LIMIT 1000", params: $params);
		} catch (Exception $e) {
			$this->logger->warning(message: '[MagicMapper] findByRelationBatchInSchema failed', context: $logContext + ['error' => $e->getMessage()]);
			return [];
		}

		$this->logger->debug(message: '[MagicMapper] findByRelationBatchInSchema completed', context: $logContext + ['resultCount' => count($results)]);
		return $results;
	}//end relationBatchRows()

	/**
	 * The objects a statement selects.
	 *
	 * @param string $sql    The statement.
	 * @param array  $params Its parameters.
	 *
	 * @return ObjectEntity[] The objects.
	 */
	private function objectsOfStatement(string $sql, array $params): array {
		$stmt = $this->db->prepare($sql);
		$stmt->execute($params);

		return $this->rowsToObjectEntities(rows: $stmt->fetchAll());
	}//end objectsOfStatement()

	/**
	 * Whether the connection runs on PostgreSQL.
	 *
	 * @return boolean True on PostgreSQL.
	 */
	private function isPostgresPlatform(): bool {
		return stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
	}//end isPostgresPlatform()

	/**
	 * Convert magic table rows to object entities, skipping rows that do not convert.
	 *
	 * @param array $rows The database rows.
	 *
	 * @return ObjectEntity[] The converted entities.
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	private function rowsToObjectEntities(array $rows): array {
		$entities = [];
		foreach ($rows as $row) {
			try {
				$entity = $this->rowToObjectEntity(row: $row);
			} catch (Exception $e) {
				$this->logger->debug(message: '[MagicMapper] Failed to convert row to ObjectEntity', context: ['error' => $e->getMessage()]);
				continue;
			}

			if ($entity !== null) {
				$entities[] = $entity;
			}
		}

		return $entities;
	}//end rowsToObjectEntities()

	/**
	 * Build a multi-tenancy SQL fragment and params for _organisation filtering.
	 *
	 * Returns the SQL condition string and any additional params to bind.
	 * Ensures that inverse relationship lookups (via _extend) respect RBAC:
	 * - Unauthenticated users: only see objects with no organisation (prevents PII exposure)
	 * - Authenticated users: can see all related objects (cross-org access via publications)
	 *
	 * This addresses the GDPR/AVG issue where contactpersonen of gemeente organisations
	 * were publicly accessible via the _extend=contactpersonen mechanism.
	 *
	 * A trusted system caller without a user (occ, CLI cron, a SystemOperationContext
	 * scope) sees every related row, so integrity and retention work in the
	 * background finds the dependants an anonymous request may not see.
	 *
	 * @return array{string, array} Tuple of [sqlFragment, params]
	 */
	private function buildOrganisationFilterForRelation(): array {
		$user = $this->userSession->getUser();

		if ($user === null && $this->slots()->rbacHandler !== null && $this->slots()->rbacHandler->isTrustedSystemCaller(user: null) === true) {
			return ['', []];
		}

		if ($user !== null) {
			// Authenticated user: allow cross-org access for inverse relations.
			// The publications endpoint is designed to show data from all orgs,.
			// and authenticated users should see contact information.
			return ['', []];
		}

		// Unauthenticated: only allow objects with no organisation set.
		// This prevents PII exposure (names, emails, phone numbers) of.
		// gemeente/samenwerking contact persons to the public internet.
		return [
			' AND _organisation IS NULL',
			[],
		];
	}//end buildOrganisationFilterForRelation()

	/**
	 * Search for objects containing a UUID in a specific magic mapper table.
	 *
	 * @param string $uuid The UUID to search for
	 * @param string $tableName The table name to search in
	 *
	 * @return ObjectEntity[] Array of matching objects
	 */
	private function findByRelationInTable(string $uuid, string $tableName): array {
		try {
			return $this->relationObjects(uuid: $uuid, tableName: $tableName);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] findByRelationInTable query failed',
				context: ['tableName' => $this->getFullTableName(tableName: $tableName), 'uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end findByRelationInTable()

	/**
	 * Get all magic mapper table names from the database.
	 *
	 * Magic mapper tables follow the naming convention: openregister_table_{registerId}_{schemaId}
	 *
	 * @return string[] Array of table names (without prefix)
	 */
	private function getAllMagicMapperTables(): array {
		try {
			return $this->magicTableNames(prefix: $this->getTablePrefix());
		} catch (Exception $e) {
			$this->logger->error(
				message: '[MagicMapper] Failed to get magic mapper tables',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end getAllMagicMapperTables()

	/**
	 * The magic table names the database catalogue holds, without the configured prefix.
	 *
	 * @param string $prefix The configured table prefix.
	 *
	 * @return string[] Table names for the query builder
	 */
	private function magicTableNames(string $prefix): array {
		$tablePattern = $prefix.'openregister_table_%';
		if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
			return $this->sqliteTableNames(prefix: $prefix, pattern: $tablePattern);
		}

		$stmt = $this->db->prepare($this->tableCatalogueSql());
		$stmt->execute([$tablePattern]);
		$tables = [];
		while (($row = $stmt->fetch()) !== false) {
			$tables[] = $this->withoutTablePrefix(tableName: $row['table_name'], prefix: $prefix);
		}

		return $tables;
	}//end magicTableNames()

	/**
	 * The table names matching a pattern on SQLite, without the table prefix.
	 *
	 * @param string $prefix  The table prefix to strip.
	 * @param string $pattern The LIKE pattern.
	 *
	 * @return array<int,string> The unprefixed table names.
	 */
	private function sqliteTableNames(string $prefix, string $pattern): array {
		return array_map(
			static fn (array $row): string => substr($row['table_name'], strlen($prefix)),
			(new SqliteCatalogue(db: $this->db))->tablesLike(pattern: $pattern)
		);
	}//end sqliteTableNames()

	/**
	 * The information_schema query that lists tables LIKE a pattern in the current database or schema.
	 *
	 * @return string SQL with one placeholder for the pattern
	 */
	private function tableCatalogueSql(): string {
		$platform = $this->db->getDatabasePlatform();
		if (stripos($platform::class, 'PostgreSQL') !== false) {
			return 'SELECT table_name FROM information_schema.tables
                    WHERE table_schema = current_schema()
                    AND table_name LIKE ?';
		}

		return 'SELECT table_name FROM information_schema.tables
                WHERE table_schema = DATABASE()
                AND table_name LIKE ?';
	}//end tableCatalogueSql()

	/**
	 * A table name without the configured prefix, for the query builder.
	 *
	 * @param string $tableName The table name as the catalogue lists it.
	 * @param string $prefix    The configured table prefix.
	 *
	 * @return string
	 */
	private function withoutTablePrefix(string $tableName, string $prefix): string {
		if (str_starts_with($tableName, $prefix) === true) {
			return substr($tableName, strlen($prefix));
		}

		return $tableName;
	}//end withoutTablePrefix()

	/**
	 * Get all register/schema pairs that have magic tables in the database.
	 *
	 * Discovers magic tables from information_schema and extracts register/schema IDs
	 * from table names (oc_openregister_table_{registerId}_{schemaId}).
	 *
	 * @return array<array{registerId: int, schemaId: int}> Array of register/schema ID pairs
	 */
	#[\Override]
	public function getAllRegisterSchemaPairs(): array {
		return $this->slots()->statisticsHandler->getAllRegisterSchemaPairs();
	}//end getAllRegisterSchemaPairs()

	/**
	 * The register/schema pairs whose magic table holds one schema, filtered in the catalog query.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}> The pairs.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public function getRegisterSchemaPairsForSchema(int $schemaId): array {
		return $this->slots()->statisticsHandler->getRegisterSchemaPairsForSchema(schemaId: $schemaId);
	}//end getRegisterSchemaPairsForSchema()

	/**
	 * Convert a database row from a magic mapper table to an ObjectEntity.
	 *
	 * @param array $row The database row
	 *
	 * @return ObjectEntity|null The ObjectEntity or null if conversion fails
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function rowToObjectEntity(array $row): ?ObjectEntity {
		if (isset($row['_uuid']) === false) {
			return null;
		}

		$entity = new PartialObjectEntity();
		$entity->setUuid($row['_uuid']);

		$this->applyRowMetadata(entity: $entity, row: $row);
		$entity->setObject($this->rowObjectData(row: $row, columnToPropertyMap: $this->rowColumnToPropertyMap(row: $row)));

		return $entity;
	}//end rowToObjectEntity()

	/**
	 * Set the metadata a row holds; register and schema are stored as strings.
	 *
	 * @param ObjectEntity $entity The object.
	 * @param array        $row    The database row.
	 *
	 * @return void
	 */
	private function applyRowMetadata(ObjectEntity $entity, array $row): void {
		if (isset($row['_register']) === true) {
			$entity->setRegister((string)$row['_register']);
		}

		if (isset($row['_schema']) === true) {
			$entity->setSchema((string)$row['_schema']);
		}

		if (isset($row['_name']) === true) {
			$entity->setName($row['_name']);
		}
	}//end applyRowMetadata()

	/**
	 * The property each column of a row holds, memoised per schema (PERF-12).
	 *
	 * This restores original property names ('e-mailadres') from their
	 * sanitized columns ('e_mailadres'). A schema that cannot be loaded leaves
	 * the column names as they are, and is asked for again on the next row.
	 *
	 * @param array $row The database row.
	 *
	 * @return array<string, string> Property name per column.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function rowColumnToPropertyMap(array $row): array {
		if (isset($row['_schema']) === false) {
			return [];
		}

		$schemaId = (int)$row['_schema'];

		return ($this->requestMemo()->rowColumnToProperty[$schemaId] ?? $this->loadColumnToPropertyMap(schemaId: $schemaId));
	}//end rowColumnToPropertyMap()

	/**
	 * Load and memoise the column map of a schema, or none when it cannot be loaded.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return array<string, string> Property name per column.
	 */
	private function loadColumnToPropertyMap(int $schemaId): array {
		try {
			$map = $this->schemaColumnToPropertyMap(schema: $this->schemaMapper->find($schemaId));
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Could not load schema for property mapping',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return [];
		}

		$this->requestMemo()->rowColumnToProperty[$schemaId] = $map;

		return $map;
	}//end loadColumnToPropertyMap()

	/**
	 * The property of each column of a schema's table.
	 *
	 * BUG-DB-8: the same disambiguated column names the write path produces, so
	 * collision-resolved columns round-trip back to their original property.
	 * Metadata columns are left out; a schema property whose name starts with
	 * an underscore stays.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, string> Property name per column.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function schemaColumnToPropertyMap(Schema $schema): array {
		$properties = $schema->getProperties();
		$map = [];
		foreach ($this->buildTableColumnsFromSchema(schema: $schema) as $propertyName => $columnDef) {
			if (str_starts_with((string)$propertyName, '_') === false || isset($properties[$propertyName]) === true) {
				$map[($columnDef['name'] ?? $this->sanitizeColumnName(name: $propertyName))] = $propertyName;
			}
		}

		return $map;
	}//end schemaColumnToPropertyMap()

	/**
	 * The object data of a row: its non-metadata columns under their property names.
	 *
	 * @param array $row                 The database row.
	 * @param array $columnToPropertyMap Property name per column.
	 *
	 * @return array The object data.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function rowObjectData(array $row, array $columnToPropertyMap): array {
		$metadata   = new MagicMetadataColumn();
		$objectData = [];
		foreach ($row as $column => $value) {
			if ($metadata->field(column: $column, columnToPropertyMap: $columnToPropertyMap) === null) {
				$objectData[($columnToPropertyMap[$column] ?? $column)] = $this->decodedColumnValue(value: $value);
			}
		}

		return $objectData;
	}//end rowObjectData()

	/**
	 * A column value, decoded when it is a string holding JSON.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return mixed The value.
	 */
	private function decodedColumnValue(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			return $decoded;
		}

		return $value;
	}//end decodedColumnValue()

	/**
	 * Check if a column exists in a database table.
	 *
	 * Queries information_schema to verify column existence. Used to prevent
	 * SQL errors when filtering on columns that don't exist in the table.
	 *
	 * @param string $tableName The table name (without oc_ prefix).
	 * @param string $columnName The column name to check.
	 *
	 * @return bool True if the column exists, false otherwise.
	 */
	private function columnExistsInTable(string $tableName, string $columnName): bool {
		try {
			$fullTableNameLower = $this->loadTableColumnCache(tableName: $tableName);

			return isset(self::$columnExistsCache[$fullTableNameLower][strtolower($columnName)]);
		} catch (\Exception $e) {
			$this->logColumnCheckFailure(error: $e, subject: ['tableName' => $tableName, 'column' => $columnName]);
			// Return false on error to prevent invalid queries.
			return false;
		}//end try
	}//end columnExistsInTable()

	/**
	 * Log a failed column-existence check.
	 *
	 * @param Exception            $error   The failure.
	 * @param array<string,string> $subject The table and column that were checked.
	 *
	 * @return void
	 */
	private function logColumnCheckFailure(Exception $error, array $subject): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to check column existence',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$subject, 'error' => $error->getMessage()]
		);
	}//end logColumnCheckFailure()

	/**
	 * Load a table's column names and types into the static caches, once per process.
	 *
	 * One information_schema query fills both $columnExistsCache (names, as
	 * columnExistsInTable() has always used it) and $columnTypeCache (types).
	 *
	 * @param string $tableName The table name (with or without the oc_ prefix).
	 *
	 * @return string The lower-cased, prefixed table name used as cache key.
	 *
	 * @throws \Exception If the information_schema query fails.
	 */
	private function loadTableColumnCache(string $tableName): string {
		$fullTableNameLower = $this->columnCacheKey(tableName: $tableName);

		// OPTIMIZATION: Check in-memory cache first.
		if (isset(self::$columnExistsCache[$fullTableNameLower]) === true
			&& isset(self::$columnTypeCache[$fullTableNameLower]) === true
		) {
			return $fullTableNameLower;
		}

		$columns = $this->tableColumnsOf(fullTableNameLower: $fullTableNameLower);
		self::$columnExistsCache[$fullTableNameLower] = $columns['names'];
		self::$columnTypeCache[$fullTableNameLower]   = $columns['types'];

		return $fullTableNameLower;
	}//end loadTableColumnCache()

	/**
	 * The column caches' key for a table: prefixed for the information_schema
	 * lookup and lower-cased, as PostgreSQL stores unquoted identifiers.
	 *
	 * @param string $tableName The table name (with or without the oc_ prefix).
	 *
	 * @return string The lower-cased, prefixed table name.
	 */
	private function columnCacheKey(string $tableName): string {
		$prefix = $this->getTablePrefix();
		if (str_starts_with($tableName, $prefix) === false) {
			$tableName = $prefix . $tableName;
		}

		return strtolower($tableName);
	}//end columnCacheKey()

	/**
	 * A table's column names and types: from SQLite's own catalogue, else the
	 * shared catalogue, else one information_schema query (whose answer is
	 * shared when the table exists).
	 *
	 * @param string $fullTableNameLower The column caches' key.
	 *
	 * @return array{names: array<string, true>, types: array<string, string>} The columns.
	 *
	 * @throws \Exception If the information_schema query fails.
	 */
	private function tableColumnsOf(string $fullTableNameLower): array {
		if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
			return $this->sqliteTableColumns(fullTableNameLower: $fullTableNameLower);
		}

		$known = $this->catalogue()->get(kind: 'columns', table: $fullTableNameLower);
		if (is_array($known) === true && isset($known['names'], $known['types']) === true) {
			return ['names' => $known['names'], 'types' => $known['types']];
		}

		$columns = $this->informationSchemaColumns(fullTableNameLower: $fullTableNameLower);

		// No columns means no table yet; only a real table's columns are shared.
		if ($columns['names'] !== []) {
			$this->catalogue()->set(kind: 'columns', table: $fullTableNameLower, value: $columns);
		}

		return $columns;
	}//end tableColumnsOf()

	/**
	 * A table's column names and types from SQLite's catalogue.
	 *
	 * @param string $fullTableNameLower The column caches' key.
	 *
	 * @return array{names: array<string, true>, types: array<string, string>} The columns.
	 */
	private function sqliteTableColumns(string $fullTableNameLower): array {
		$columns = ['names' => [], 'types' => []];
		foreach ((new SqliteCatalogue(db: $this->db))->columns(fullTableName: $fullTableNameLower) as $column) {
			$columns['names'][strtolower($column['column_name'])] = true;
			$columns['types'][strtolower($column['column_name'])] = $column['data_type'];
		}

		return $columns;
	}//end sqliteTableColumns()

	/**
	 * A table's column names and types from information_schema, in one query.
	 *
	 * Table_name is compared as stored (magic tables are created lower-case).
	 * Wrapping that column in a function keeps PostgreSQL from using the
	 * catalog index, so each lookup walked the columns of every table
	 * (89k columns over 1.7k magic tables: 18-33 ms against 3-4 ms).
	 *
	 * @param string $fullTableNameLower The column caches' key.
	 *
	 * @return array{names: array<string, true>, types: array<string, string>} The columns.
	 *
	 * @throws \Exception If the query fails.
	 */
	private function informationSchemaColumns(string $fullTableNameLower): array {
		$sql = 'SELECT LOWER(column_name) AS col, LOWER(data_type) AS col_type FROM information_schema.columns
                WHERE table_name = ? AND ' . $this->catalogueScope();

		$stmt = $this->db->prepare($sql);
		$stmt->execute([$fullTableNameLower]);

		$columns = ['names' => [], 'types' => []];
		// Stop on anything that is not a row: a driver or double that answers
		// null instead of false would otherwise loop for ever.
		while (is_array($row = $stmt->fetch()) === true) {
			$columns['names'][$row['col']] = true;
			$columns['types'][$row['col']] = (string)($row['col_type'] ?? '');
		}

		return $columns;
	}//end informationSchemaColumns()

	/**
	 * Read the catalogue of every table of the given register+schema pairs at once.
	 *
	 * @param array<int, array{register?: Register|null, schema?: Schema|null}> $registerSchemaPairs The pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-many-magic-tables-reads-their-catalogue-in-one-query
	 */
	private function primeTableCatalogueForPairs(array $registerSchemaPairs): void {
		$named      = array_map($this->tableNameOfPair(...), $registerSchemaPairs);
		$tableNames = array_values(array_filter($named, static fn (?string $name): bool => $name !== null));

		$this->primeTableCatalogue(tableNames: $tableNames);
	}//end primeTableCatalogueForPairs()

	/**
	 * Mark which tables of the given pairs exist, with one information_schema.tables read.
	 *
	 * Reading a table's columns costs the database about as much as opening
	 * the table; asking whether it exists does not. A search over every magic
	 * table needs the existence of all of them (the row probe reads only
	 * known tables) and the columns of the few that hold rows. Only tables the
	 * read finds are recorded: one it does not return keeps the one-table
	 * path, so a missing table is never cached as missing. SQLite has no
	 * information_schema; a failed read leaves the one-table path.
	 *
	 * @param array<int, array{register?: Register|null, schema?: Schema|null}> $registerSchemaPairs The pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.5
	 */
	private function primeTableExistenceForPairs(array $registerSchemaPairs): void {
		$wanted = $this->unprimedTablesOfPairs(registerSchemaPairs: $registerSchemaPairs);
		if (count($wanted) < 2) {
			return;
		}

		try {
			$this->markWantedTablesInChunks(wanted: $wanted);
		} catch (\Throwable $e) {
			$this->logBatchedExistenceFailed(error: $e);
		}
	}//end primeTableExistenceForPairs()

	/**
	 * Mark the wanted tables that exist: one sqlite_master read on SQLite, otherwise one catalogue query per chunk.
	 *
	 * @param array $wanted The tables whose existence is not yet known.
	 *
	 * @return void
	 */
	private function markWantedTablesInChunks(array $wanted): void {
		if (SqliteCatalogue::appliesTo(db: $this->db) === true) {
			$this->markExistingSqliteTables(wanted: $wanted);
			return;
		}

		foreach (array_chunk($wanted, self::CATALOGUE_PRIME_CHUNK, true) as $chunk) {
			$this->markExistingTables(chunk: $chunk);
		}
	}//end markWantedTablesInChunks()

	/**
	 * Log that the batched table existence read failed; the one-table path still answers every question.
	 *
	 * @param \Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logBatchedExistenceFailed(\Throwable $error): void {
		$this->logger->debug(
			message: '[MagicMapper] Batched table existence read failed, probing tables one by one',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
	}//end logBatchedExistenceFailed()

	/**
	 * The tables of the given pairs whose existence is not known yet.
	 *
	 * @param array<int, array{register?: Register|null, schema?: Schema|null}> $registerSchemaPairs The pairs.
	 *
	 * @return array<string, string> Unprimed table names, keyed by their lower-cased prefixed name.
	 */
	private function unprimedTablesOfPairs(array $registerSchemaPairs): array {
		$prefix = $this->getTablePrefix();
		$wanted = [];
		foreach ($registerSchemaPairs as $pair) {
			$tableName = $this->tableNameOfPair(pair: $pair);
			if ($tableName !== null && isset($this->requestMemo()->tableExists[$tableName]) === false) {
				$wanted[strtolower($prefix . $tableName)] = $tableName;
			}
		}

		return $wanted;
	}//end unprimedTablesOfPairs()

	/**
	 * The magic table name of a register/schema pair, or null when either half is missing.
	 *
	 * @param array{register?: Register|null, schema?: Schema|null} $pair The pair.
	 *
	 * @return string|null The unprefixed table name.
	 */
	private function tableNameOfPair(array $pair): ?string {
		['register' => $register, 'schema' => $schema] = ($pair + ['register' => null, 'schema' => null]);

		if ($register instanceof Register && $schema instanceof Schema) {
			return $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		}

		return null;
	}//end tableNameOfPair()

	/**
	 * Record which of the wanted tables exist on SQLite, with one sqlite_master read.
	 *
	 * SQLite has no information_schema. Without this, a cross-register search
	 * on SQLite knew none of its tables to exist, so the row probe left every
	 * empty table in the union (223 arms where 58 tables held rows).
	 *
	 * @param array<string, string> $wanted Table names keyed by their lower-cased prefixed name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	private function markExistingSqliteTables(array $wanted): void {
		$tables = (new SqliteCatalogue(db: $this->db))->tablesLike(
			pattern: $this->getTablePrefix() . MagicMapperInterface::TABLE_PREFIX . '%'
		);
		foreach ($tables as $row) {
			$found = strtolower($row['table_name']);
			if (isset($wanted[$found]) === true) {
				$this->requestMemo()->tableExists[$wanted[$found]] = true;
			}
		}
	}//end markExistingSqliteTables()

	/**
	 * Record which tables of one chunk exist, with one information_schema.tables read.
	 *
	 * @param array<string, string> $chunk Table names keyed by their lower-cased prefixed name.
	 *
	 * @return void
	 */
	private function markExistingTables(array $chunk): void {
		$sql  = 'SELECT table_name AS tbl FROM information_schema.tables WHERE table_name IN ('
			. implode(', ', array_fill(0, count($chunk), '?')) . ') AND ' . $this->catalogueScope();
		$stmt = $this->db->prepare($sql);
		$stmt->execute(array_keys($chunk));
		while (($row = $stmt->fetch()) !== false) {
			$found = strtolower((string)($row['tbl'] ?? $row['TBL'] ?? ''));
			if (isset($chunk[$found]) === true) {
				$this->requestMemo()->tableExists[$chunk[$found]] = true;
			}
		}
	}//end markExistingTables()

	/**
	 * The pairs of a plain text search whose tables hold at least one row.
	 *
	 * A cross-table search built, planned and ran an arm for every magic table
	 * the reader may search, also for the tables without a single row (31 of
	 * 43 on a fresh install): each arm costs ~0.5 ms to build in PHP and the
	 * same again in the database, whatever it finds. One `LIMIT 1` probe per
	 * table, all in one statement, says which tables hold rows; the others are
	 * left out. Their arms could not have matched, so the page and the total
	 * are the same. Only tables this request knows to exist are probed; a pair
	 * whose table is not known keeps its arm (and the create-on-demand path of
	 * unionTableForPair()). Queries with any key outside ROW_PROBE_SAFE_KEYS
	 * keep every arm, so a per-schema refusal still fires. A failed probe
	 * keeps every pair.
	 *
	 * @param array $query               The search or count query.
	 * @param array $registerSchemaPairs The pairs.
	 *
	 * @return array The pairs to build arms for, in their order.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	private function pairsWithRows(array $query, array $registerSchemaPairs): array {
		if (count($registerSchemaPairs) < 2 || array_diff(array_map('strval', array_keys($query)), self::ROW_PROBE_SAFE_KEYS) !== []) {
			return $registerSchemaPairs;
		}

		$tables = $this->knownTablesOfPairs(pairs: $registerSchemaPairs);
		if (count($tables) < 2) {
			return $registerSchemaPairs;
		}

		$holding = $this->tablesHoldingRowsOrNone(tables: $tables);
		if ($holding === null) {
			return $registerSchemaPairs;
		}

		$empty = array_filter($tables, static fn (string $table): bool => isset($holding[$table]) === false);
		return array_values(array_diff_key($registerSchemaPairs, $empty));
	}//end pairsWithRows()

	/**
	 * The table of each pair this request knows to exist, keyed by the pair's index.
	 *
	 * @param array $pairs The register/schema pairs.
	 *
	 * @return array<int|string, string> The known tables.
	 */
	private function knownTablesOfPairs(array $pairs): array {
		$tables = [];
		foreach ($pairs as $index => $pair) {
			$table = $this->knownTableOfPair(pair: $pair);
			if ($table !== null) {
				$tables[$index] = $table;
			}
		}

		return $tables;
	}//end knownTablesOfPairs()

	/**
	 * The tables that hold at least one row, or null when the probe failed.
	 *
	 * @param array<int|string, string> $tables The tables to probe.
	 *
	 * @return array|null The tables holding rows, keyed by name; null keeps every pair.
	 */
	private function tablesHoldingRowsOrNone(array $tables): ?array {
		try {
			return $this->tablesHoldingRows(tableNames: array_values(array_unique($tables)));
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[MagicMapper] Row probe failed, searching every table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end tablesHoldingRowsOrNone()

	/**
	 * The table of a pair when this request knows that table exists.
	 *
	 * @param array $pair The pair, with 'register' and 'schema'.
	 *
	 * @return string|null The table name without the database prefix, or null.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	private function knownTableOfPair(array $pair): ?string {
		$models = $this->modelsOf(found: $pair);
		if ($models === null) {
			return null;
		}

		$table = $this->getTableNameForRegisterSchema(register: $models[0], schema: $models[1]);
		if (($this->requestMemo()->tableExists[$table] ?? false) !== true) {
			return null;
		}

		return $table;
	}//end knownTableOfPair()

	/**
	 * Which of these tables hold at least one row, one `LIMIT 1` probe each in one statement per chunk.
	 *
	 * @param array<int, string> $tableNames Magic table names without the database prefix.
	 *
	 * @return array<string, true> The table names that hold a row.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	private function tablesHoldingRows(array $tableNames): array {
		$isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		$holding    = [];
		foreach (array_chunk($tableNames, self::UNION_ARM_BATCH_SIZE) as $chunk) {
			$holding += $this->holdingInChunk(chunk: $chunk, isPostgres: $isPostgres);
		}

		return $holding;
	}//end tablesHoldingRows()

	/**
	 * The tables of one chunk that hold at least one row, found with one UNION ALL probe.
	 *
	 * @param array<int,string> $chunk      The table names of the chunk.
	 * @param bool              $isPostgres Whether identifiers are quoted the PostgreSQL way.
	 *
	 * @return array<string,true> The holding table names as keys.
	 */
	private function holdingInChunk(array $chunk, bool $isPostgres): array {
		$arms = [];
		foreach ($chunk as $position => $tableName) {
			$table  = $this->quoteIdentifier(name: $this->getFullTableName(tableName: $tableName), isPostgres: $isPostgres);
			$arms[] = 'SELECT probe_index FROM (SELECT '.(int)$position.' AS probe_index FROM '.$table.' LIMIT 1) probe_'.(int)$position;
		}

		$stmt = $this->db->prepare(implode(' UNION ALL ', $arms));
		$stmt->execute();
		$holding = [];
		while (($row = $stmt->fetch()) !== false) {
			$holding[$chunk[(int)$row['probe_index']]] = true;
		}

		return $holding;
	}//end holdingInChunk()

	/**
	 * Fill the column caches and the table-exists memo of many tables with one catalogue query.
	 *
	 * A search across many magic tables asked information_schema twice per
	 * table: once whether the table exists, once for its columns (64 queries
	 * for 32 tables, ~10 ms of database time and the same again in PHP). A
	 * table with columns exists, so one `information_schema.columns` read over
	 * all of them answers both. Only what the read finds is recorded: a table
	 * it does not return keeps the one-table path (probe, create when magic
	 * mapping is on, then read its columns), so a missing table is never
	 * cached as missing. Tables already in the caches are not read again. A
	 * single table keeps the one-table query. SQLite has no information_schema.
	 *
	 * @param array<int, string> $tableNames Magic table names without the database prefix.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-many-magic-tables-reads-their-catalogue-in-one-query
	 */
	private function primeTableCatalogue(array $tableNames): void {
		$wanted = $this->tablesMissingFromCatalogueCaches(tableNames: $tableNames);
		if (count($wanted) < 2) {
			return;
		}

		foreach (array_chunk($wanted, self::CATALOGUE_PRIME_CHUNK, true) as $chunk) {
			if ($this->primeCatalogueChunk(chunk: $chunk) === false) {
				return;
			}
		}
	}//end primeTableCatalogue()

	/**
	 * Read one chunk of tables from the catalogue and record what it returns.
	 *
	 * @param array<string, string> $chunk Lower-cased full table name => unprefixed name.
	 *
	 * @return bool False when priming should stop (SQLite, or the batched read failed).
	 */
	private function primeCatalogueChunk(array $chunk): bool {
		$columns = $this->readCatalogueChunk(chunk: $chunk);
		if ($columns === null) {
			return false;
		}

		$this->recordCatalogueColumns(columns: $columns, chunk: $chunk);
		return true;
	}//end primeCatalogueChunk()

	/**
	 * Read the columns of one chunk of tables from the catalogue.
	 *
	 * @param array<string, string> $chunk Lower-cased full table name => unprefixed name.
	 *
	 * @return array<string, array{names: array, types: array}>|null Null on SQLite or when the batched read failed.
	 */
	private function readCatalogueChunk(array $chunk): ?array {
		try {
			if ($this->db->getDatabasePlatform() instanceof SqlitePlatform) {
				return null;
			}

			return $this->readCatalogueColumns(fullTableNames: array_keys($chunk));
		} catch (\Throwable $e) {
			// The one-table path still answers every question; it only costs more queries.
			$this->logger->debug(
				message: '[MagicMapper] Batched catalogue read failed, reading tables one by one',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end readCatalogueChunk()

	/**
	 * Cache the columns of every chunk table the catalogue read returned.
	 *
	 * @param array<string, array{names: array, types: array}> $columns The read result per table.
	 * @param array<string, string>                            $chunk   Lower-cased full table name => unprefixed name.
	 *
	 * @return void
	 */
	private function recordCatalogueColumns(array $columns, array $chunk): void {
		foreach ($columns as $fullTableNameLower => $tableColumns) {
			if (isset($chunk[$fullTableNameLower]) === false) {
				continue;
			}

			self::$columnExistsCache[$fullTableNameLower]       = $tableColumns['names'];
			self::$columnTypeCache[$fullTableNameLower]         = $tableColumns['types'];
			$this->requestMemo()->tableExists[$chunk[$fullTableNameLower]] = true;
		}
	}//end recordCatalogueColumns()

	/**
	 * The tables whose columns or existence this request has not read yet.
	 *
	 * @param array<int, string> $tableNames Magic table names without the database prefix.
	 *
	 * @return array<string, string> Lower-cased prefixed table name => the name as given.
	 */
	private function tablesMissingFromCatalogueCaches(array $tableNames): array {
		$prefix = $this->getTablePrefix();
		$wanted = [];
		foreach ($tableNames as $tableName) {
			$fullTableNameLower = strtolower($prefix . $tableName);
			$known = isset(self::$columnExistsCache[$fullTableNameLower], self::$columnTypeCache[$fullTableNameLower]);
			if ($known === false || isset($this->requestMemo()->tableExists[$tableName]) === false) {
				$wanted[$fullTableNameLower] = $tableName;
			}
		}

		return $wanted;
	}//end tablesMissingFromCatalogueCaches()

	/**
	 * Read the column names and types of the given tables in one query.
	 *
	 * The table_name column is compared as stored, like the one-table query,
	 * so the catalog index applies on PostgreSQL.
	 *
	 * @param array<int, string> $fullTableNames Lower-cased, prefixed table names.
	 *
	 * @return array<string, array{names: array<string, bool>, types: array<string, string>}> Per table that has columns.
	 *
	 * @throws \Exception If the information_schema query fails.
	 */
	private function readCatalogueColumns(array $fullTableNames): array {
		$placeholders = implode(', ', array_fill(0, count($fullTableNames), '?'));
		$sql = 'SELECT table_name AS tbl, LOWER(column_name) AS col, LOWER(data_type) AS col_type FROM information_schema.columns'
			. ' WHERE table_name IN (' . $placeholders . ') AND ' . $this->catalogueScope();

		$stmt = $this->db->prepare($sql);
		$stmt->execute(array_values($fullTableNames));

		$columns = [];
		while (($row = $stmt->fetch()) !== false) {
			$columns = $this->withCatalogueRow(columns: $columns, row: $row);
		}

		return $columns;
	}//end readCatalogueColumns()

	/**
	 * Add one information_schema row to the per-table column map.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $columns The map so far.
	 * @param array<string,mixed>                             $row     The catalogue row.
	 *
	 * @return array<string,array<string,array<string,mixed>>> The map with the row added.
	 */
	private function withCatalogueRow(array $columns, array $row): array {
		$table  = strtolower((string)self::rowValue(row: $row, lower: 'tbl', upper: 'TBL', default: ''));
		$column = (string)self::rowValue(row: $row, lower: 'col', upper: 'COL', default: '');
		if ($table !== '' && $column !== '') {
			$columns[$table]['names'][$column] = true;
			$columns[$table]['types'][$column] = (string)self::rowValue(row: $row, lower: 'col_type', upper: 'COL_TYPE', default: '');
		}

		return $columns;
	}//end withCatalogueRow()

	/**
	 * List the columns of a table whose real database type is a date or time stamp.
	 *
	 * PostgreSQL reports `date` and `timestamp with[out] time zone`; MySQL and
	 * MariaDB report `date`, `datetime` and `timestamp`. A property whose schema
	 * says date-time but whose column predates that format stays text, because
	 * the table sync adds columns and never retypes them. The search handler
	 * uses this list so it only wraps a real date column in COALESCE.
	 *
	 * @param string $tableName The table name (with or without the oc_ prefix).
	 *
	 * @return array<int, string> Lower-cased column names; empty when the lookup fails.
	 */
	private function getDateTimeColumns(string $tableName): array {
		try {
			$fullTableNameLower = $this->loadTableColumnCache(tableName: $tableName);
		} catch (\Exception $e) {
			$this->logColumnTypesFailed(tableName: $tableName, error: $e);
			return [];
		}

		$types = array_filter(
			(self::$columnTypeCache[$fullTableNameLower] ?? []),
			static fn ($type): bool => self::isDateTimeType(type: strtolower($type))
		);

		return array_map('strval', array_keys($types));
	}//end getDateTimeColumns()

	/**
	 * Whether a database column type holds a date or a time.
	 *
	 * @param string $type The lower-case column type.
	 *
	 * @return bool True for date, datetime and timestamp types.
	 */
	private static function isDateTimeType(string $type): bool {
		return $type === 'date' || $type === 'datetime' || str_starts_with($type, 'timestamp') === true;
	}//end isDateTimeType()

	/**
	 * Log that the column types of a table could not be read.
	 *
	 * @param string     $tableName The table.
	 * @param \Exception $error     The failure.
	 *
	 * @return void
	 */
	private function logColumnTypesFailed(string $tableName, \Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to read column types',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $tableName,
				'error' => $error->getMessage(),
			]
		);
	}//end logColumnTypesFailed()

	// ==================================================================================
	// ABSTRACT OBJECT MAPPER IMPLEMENTATION (public API facade methods)
	// ==================================================================================

	/**
	 * Extract register and schema from an ObjectEntity.
	 *
	 * @param ObjectEntity $entity The object entity.
	 *
	 * @return array{Register|null, Schema|null} Array with [register, schema].
	 */
	private function getResolvedRegisterAndSchema(ObjectEntity $entity): array {
		return [$this->resolvedEntityRegister(entity: $entity), $this->resolvedEntitySchema(entity: $entity)];
	}//end getResolvedRegisterAndSchema()

	/**
	 * The register of an entity, read without RBAC or multitenancy; null when it has none or it cannot be read.
	 *
	 * @param ObjectEntity $entity The object entity.
	 *
	 * @return Register|null The register.
	 */
	private function resolvedEntityRegister(ObjectEntity $entity): ?Register {
		if ($entity->getRegister() === null) {
			return null;
		}

		try {
			return $this->registerMapper->find(id: (int)$entity->getRegister(), _rbac: false, _multitenancy: false);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve register from entity',
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $entity->getRegister(), 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolvedEntityRegister()

	/**
	 * The schema of an entity, read without RBAC or multitenancy; null when it has none or it cannot be read.
	 *
	 * @param ObjectEntity $entity The object entity.
	 *
	 * @return Schema|null The schema.
	 */
	private function resolvedEntitySchema(ObjectEntity $entity): ?Schema {
		if ($entity->getSchema() === null) {
			return null;
		}

		try {
			return $this->schemaMapper->find(id: (int)$entity->getSchema(), _rbac: false, _multitenancy: false);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve schema from entity',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $entity->getSchema(), 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolvedEntitySchema()

	/**
	 * Find an object entity by identifier (ID, UUID, slug, or URI).
	 *
	 * When register+schema context is available, searches the specific magic table.
	 * Otherwise searches across all magic tables.
	 *
	 * @param string|int $identifier Object identifier (ID, UUID, slug, or URI).
	 * @param Register|null $register Optional register to filter by.
	 * @param Schema|null $schema Optional schema to filter by.
	 * @param bool $includeDeleted Whether to include deleted objects.
	 * @param bool $_rbac Whether to apply RBAC checks (default: true).
	 * @param bool $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple objects found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 *
	 * @deprecated Since this release; removed in the next major. Call findObject() with a MagicIdentifierFind instead.
	 */
	#[\Override]
	public function find(
		string|int $identifier,
		?Register $register = null,
		?Schema $schema = null,
		bool $includeDeleted = false,
		bool $_rbac = true,
		bool $_multitenancy = true,
	): ObjectEntity {
		$find  = new MagicIdentifierFind(identifier: $identifier, includeDeleted: $includeDeleted, registerIdScope: $register?->getId());
		$table = $this->registerSchemaOrNull(register: $register, schema: $schema);
		return $this->findObject(find: $find, table: $table, _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end find()

	/**
	 * Run a read as a timed select, labelled with the table it reads.
	 *
	 * @param callable            $run   The read.
	 * @param RegisterSchema|null $table The register and schema whose table it reads, or null for a scan.
	 *
	 * @return mixed What the read returns.
	 */
	private function timedSelect(callable $run, ?RegisterSchema $table): mixed {
		return $this->timedQuery(operation: 'select', run: $run, table: fn (): string => $this->timedTableName(table: $table));
	}//end timedSelect()

	/**
	 * Find an object by identifier, as one timed select: in its register+schema table when given, else across the magic tables.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count and, without a table, the register to narrow to.
	 * @param RegisterSchema|null $table         The register and schema whose table to search, or null to scan.
	 * @param bool                $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple objects found.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findObject(MagicIdentifierFind $find, ?RegisterSchema $table=null, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
		$run = function () use ($find, $table, $_rbac, $_multitenancy): ObjectEntity {
			if ($table !== null) {
				$entity = $this->findInTable(
					table: $table,
					find: new MagicIdentifierFind(identifier: $find->identifier, includeDeleted: $find->includeDeleted),
					_rbac: $_rbac,
					_multitenancy: $_multitenancy
				);
				$entity->setSource('orm');
				return $entity;
			}

			// A register WITHOUT a schema still bounds the search: only that
			// register's magic tables can hold the object. Passing it turns an
			// instance-wide union into a handful of branches.
			$result = $this->findAcross(find: $find, _rbac: $_rbac, _multitenancy: $_multitenancy);
			$result['object']->setSource('orm');
			return $result['object'];
		};

		return $this->timedSelect(run: $run, table: $table);
	}//end findObject()

	/**
	 * Find one live object as find() does, with the RBAC and multitenancy filters (ObjectReaderInterface).
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws DoesNotExistException If the object is not found.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function findOne(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity {
		return $this->find(identifier: $identifier, register: $table?->register, schema: $table?->schema);
	}//end findOne()

	/**
	 * Find one live object as find() does with `_rbac: false, _multitenancy: false` (ObjectReaderInterface).
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws DoesNotExistException If the object is not found.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function findUnscoped(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity {
		return $this->find(identifier: $identifier, register: $table?->register, schema: $table?->schema, _rbac: false, _multitenancy: false);
	}//end findUnscoped()

	/**
	 * Find all ObjectEntities of one register+schema table with filtering, pagination, ids, search and relation narrowing.
	 *
	 * @param MagicListRequest $request The table, the listing (limit unbounded for all rows) and the ids and relation to narrow to.
	 *
	 * @return ObjectEntity[]
	 * @throws \OCP\DB\Exception If a database error occurs.
	 * @psalm-return list<ObjectEntity>
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findAllListed(MagicListRequest $request): array {
		$table = $request->table;
		if ($table === null) {
			return $this->listedWithoutContext();
		}

		$entities = $this->findAllInRegisterSchemaTable(table: $table, listing: $this->listQueryOf(request: $request));
		foreach ($entities as $entity) {
			$entity->setSource('orm');
		}

		return $entities;
	}//end findAllListed()

	/**
	 * The listing query of a list request, with its filters narrowed to the uses.
	 *
	 * @param MagicListRequest $request The request.
	 *
	 * @return ListQuery The query.
	 */
	private function listQueryOf(MagicListRequest $request): ListQuery {
		$listing = $request->query;
		$filters = $this->narrowedToUses(query: $this->listFilters(request: $request), uses: $request->uses);
		return new ListQuery(limit: $listing->limit, offset: $listing->offset, filters: $filters, sort: $listing->sort);
	}//end listQueryOf()

	/**
	 * The empty answer for a listing asked for without register/schema context; it is logged.
	 *
	 * @return array<int, ObjectEntity> Always empty.
	 */
	private function listedWithoutContext(): array {
		$this->logger->warning(
			message: '[MagicMapper] findAllListed() called without register/schema context',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return [];
	}//end listedWithoutContext()

	/**
	 * The listing filters with `ids` and `search` threaded through as `_ids` and `_search`.
	 *
	 * Without this, `ids`/`search` passed to findAllListed() were silently dropped,
	 * so an in-request findAll(['ids' => [<just-written-uuid>]]) returned nothing
	 * even though the object exists.
	 *
	 * @param MagicListRequest $request The listing request.
	 *
	 * @return array The filters the register+schema search understands.
	 */
	private function listFilters(MagicListRequest $request): array {
		$filters = $request->query->filters;
		$search  = $request->query->search;
		if ($request->ids !== null && empty($request->ids) === false) {
			$filters['_ids'] = $request->ids;
		}

		if ($search !== null && trim($search) !== '') {
			$filters['_search'] = $search;
		}

		return $filters;
	}//end listFilters()

	/**
	 * Run an object query through the database query timer (production-observability).
	 *
	 * The timer is resolved lazily from the container, so tests and early boot
	 * without it still run the query, just untimed.
	 *
	 * @param string        $operation The operation (`select`, `insert`, `update`, `delete`).
	 * @param callable      $run       The query.
	 * @param callable|null $table     Gives the table name for the slow-query log.
	 *
	 * @return mixed What the query returned.
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	private function timedQuery(string $operation, callable $run, ?callable $table=null): mixed {
		try {
			$timer = $this->container->get(QueryTimerInterface::class);
		} catch (\Throwable) {
			return $run();
		}

		if ($timer instanceof QueryTimerInterface === false) {
			return $run();
		}

		return $timer->measure(operation: $operation, run: $run, table: $table);
	}//end timedQuery()

	/**
	 * The magic table name of a timed query for the slow-query log, empty when it cannot be told.
	 *
	 * @param RegisterSchema|null $table  The register and schema, when known.
	 * @param ObjectEntity|null   $entity The object, to resolve them from when not.
	 *
	 * @return string
	 */
	private function timedTableName(RegisterSchema|null $table, ObjectEntity|null $entity=null): string {
		if ($table === null && $entity !== null) {
			[$register, $schema] = $this->getResolvedRegisterAndSchema(entity: $entity);
			$table = $this->registerSchemaOrNull(register: $register, schema: $schema);
		}

		if ($table === null) {
			return '';
		}

		return $this->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);
	}//end timedTableName()

	/**
	 * The register and schema as one table, or null when either is missing.
	 *
	 * @param Register|null $register The register, if any.
	 * @param Schema|null   $schema   The schema, if any.
	 *
	 * @return RegisterSchema|null The pair, or null.
	 */
	private function registerSchemaOrNull(Register|null $register, Schema|null $schema): RegisterSchema|null {
		if ($register === null || $schema === null) {
			return null;
		}

		return new RegisterSchema(register: $register, schema: $schema);
	}//end registerSchemaOrNull()

	/**
	 * Find multiple objects by their IDs or UUIDs.
	 *
	 * @param array $ids Array of IDs or UUIDs.
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	#[\Override]
	public function findMultiple(array $ids): array {
		return $this->findMultipleAcrossAllMagicTables(uuids: $ids);
	}//end findMultiple()


	/**
	 * The names of the translatable properties of a schema, as the translation handler reads them.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function translatableProperties(Schema $schema): array {
		return $this->container->get(TranslationHandlerInterface::class)->getTranslatableProperties(schema: $schema);
	}//end translatableProperties()

	/**
	 * Whether and when a user last saw an object, as the read-state mapper stores it.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return ObjectReadState|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function readState(string $userId, string $objectUuid): ?ObjectReadState {
		return $this->container->get(ObjectReadStateMapperInterface::class)->findOne(userId: $userId, objectUuid: $objectUuid);
	}//end readState()

	/**
	 * Record that a user saw an object, at $seenAt or now; an existing read state is refreshed.
	 *
	 * @param string        $userId     The user.
	 * @param string        $objectUuid The object.
	 * @param string|null   $register   The object's register, when known.
	 * @param string|null   $schema     The object's schema, when known.
	 * @param DateTime|null $seenAt     When it was seen, or null for now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function markSeen(
		string $userId,
		string $objectUuid,
		?string $register=null,
		?string $schema=null,
		?DateTime $seenAt=null
	): void {
		$sighting = new ObjectReadState();
		$sighting->setUserId($userId);
		$sighting->setObjectUuid($objectUuid);
		$sighting->setRegister($register);
		$sighting->setSchema($schema);
		$sighting->setLastSeenAt($seenAt);
		$this->container->get(ObjectReadStateMapperInterface::class)->markSeen(sighting: $sighting);
	}//end markSeen()

	/**
	 * Put an object back to unread for a user.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return bool Whether a read state was removed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function markUnread(string $userId, string $objectUuid): bool {
		return $this->container->get(ObjectReadStateMapperInterface::class)->markUnread(userId: $userId, objectUuid: $objectUuid);
	}//end markUnread()

	/**
	 * Which of these UUIDs, all living in one register+schema table, may the caller read?
	 *
	 * The answer comes from the same access-control filter the single-object read
	 * applies (applyAccessControlToQuery: RBAC plus multitenancy, with every rule
	 * that widens or narrows them), so a name lookup can never disagree with
	 * `GET /api/objects/{register}/{schema}/{id}`. Soft-deleted rows are never
	 * readable here. Any failure answers "none": a lookup that cannot establish
	 * read access must not disclose.
	 *
	 * @param int           $registerId The register the table belongs to.
	 * @param int           $schemaId   The schema the table belongs to.
	 * @param array<string> $uuids      UUIDs to test, all expected in that table.
	 *
	 * @return array<int, string> The subset of $uuids the caller may read.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	#[\Override]
	public function filterReadableUuids(int $registerId, int $schemaId, array $uuids): array {
		return ($this->readableUuidsOrNull(registerId: $registerId, schemaId: $schemaId, uuids: $uuids) ?? []);
	}//end filterReadableUuids()

	/**
	 * The same filter as filterReadableUuids(), but a failure is told apart from "none".
	 *
	 * A caller that reports completeness (a tree that says which bound stopped
	 * it) must not read "read access could not be established" as "nothing is
	 * readable here": the first is an incomplete answer, the second is a
	 * complete one. Null means the check itself failed (and was logged);
	 * an empty array means it ran and the caller may read none of the uuids.
	 *
	 * @param int           $registerId The register the table belongs to.
	 * @param int           $schemaId   The schema the table belongs to.
	 * @param array<string> $uuids      UUIDs to test, all expected in that table.
	 *
	 * @return array<int, string>|null The readable subset, or null when read access could not be established.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	#[\Override]
	public function readableUuidsOrNull(int $registerId, int $schemaId, array $uuids): ?array {
		return $this->readableUuidsIn(ref: new RegisterSchemaRef(register: $registerId, schema: $schemaId), uuids: $uuids);
	}//end readableUuidsOrNull()

	/**
	 * The uuids of the given set the caller may read in one register+schema table, or null when that cannot be decided (see readableUuidsOrNull()).
	 *
	 * @param RegisterSchemaRef $ref   The register and schema ids of the table.
	 * @param array             $uuids The uuids to filter.
	 *
	 * @return array|null The readable uuids, or null.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function readableUuidsIn(RegisterSchemaRef $ref, array $uuids): ?array {
		$uuids = $this->distinctUuidStrings(uuids: $uuids);
		if (empty($uuids) === true) {
			return [];
		}

		try {
			return $this->readableUuidsInTable(ref: $ref, uuids: $uuids);
		} catch (\Throwable $e) {
			$this->logReadableUuidsFailed(ref: $ref, error: $e);
			return null;
		}
	}//end readableUuidsIn()

	/**
	 * Log that read access could not be established for a readable-uuid filter.
	 *
	 * @param RegisterSchemaRef $ref   The register and schema.
	 * @param \Throwable        $error The failure.
	 *
	 * @return void
	 */
	private function logReadableUuidsFailed(RegisterSchemaRef $ref, \Throwable $error): void {
		$this->logger->warning(
			message: '[MagicMapper] filterReadableUuids: read access could not be established; disclosing none',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => (int)$ref->register,
				'schemaId' => (int)$ref->schema,
				'error' => $error->getMessage(),
			]
		);
	}//end logReadableUuidsFailed()

	/**
	 * The distinct non-empty string uuids of a list, in first-seen order.
	 *
	 * @param array $uuids The raw uuid list.
	 *
	 * @return array<int, string>
	 */
	private function distinctUuidStrings(array $uuids): array {
		$strings = array_filter($uuids, static fn ($uuid): bool => is_string($uuid) === true && $uuid !== '');
		return array_values(array_unique($strings));
	}//end distinctUuidStrings()

	/**
	 * The readable subset of the uuids in one register+schema table; throws when read access cannot be established.
	 *
	 * Metadata lookups only: which table, and which rules. The rows themselves
	 * are filtered by the access-control seam in readableUuidChunk().
	 *
	 * @param RegisterSchemaRef  $ref   The register and schema ids of the table.
	 * @param array<int, string> $uuids Distinct non-empty uuids.
	 *
	 * @return array<int, string>
	 */
	private function readableUuidsInTable(RegisterSchemaRef $ref, array $uuids): array {
		$table = $this->existingReadTable(ref: $ref);
		if ($table === null) {
			return [];
		}

		// Chunked so a long list never exceeds the driver's parameter limit.
		$readable = [];
		foreach (array_chunk($uuids, 500) as $chunk) {
			$readable = array_merge($readable, $this->readableUuidChunk(table: $table, chunk: $chunk));
		}

		return $readable;
	}//end readableUuidsInTable()

	/**
	 * The magic table of a register+schema pair by ids, or null when it does not exist; metadata is read without access control.
	 *
	 * @param RegisterSchemaRef $ref The register and schema ids.
	 *
	 * @return MagicReadTable|null
	 */
	private function existingReadTable(RegisterSchemaRef $ref): ?MagicReadTable {
		$register = $this->registerMapper->find(id: (int)$ref->register, _rbac: false, _multitenancy: false);
		$schema   = $this->schemaMapper->find(id: (int)$ref->schema, _rbac: false, _multitenancy: false);
		if ($this->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
			return null;
		}

		return new MagicReadTable(
			schema: $schema,
			registerId: (int)$ref->register,
			tableName: $this->getTableNameForRegisterSchema(register: $register, schema: $schema)
		);
	}//end existingReadTable()

	/**
	 * The uuids of one chunk that survive the read access-control filters, with soft-deleted rows excluded.
	 *
	 * @param MagicReadTable     $table The table, with its schema and register id.
	 * @param array<int, string> $chunk At most 500 uuids.
	 *
	 * @return array<int, string>
	 */
	private function readableUuidChunk(MagicReadTable $table, array $chunk): array {
		$uuidCol = 't.' . self::METADATA_PREFIX . 'uuid';
		$qb      = $this->db->getQueryBuilder();
		$qb->select($uuidCol)
			->from((string)$table->tableName, 't')
			->where($qb->expr()->in($uuidCol, $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNull('t.' . self::METADATA_PREFIX . 'deleted'));

		$this->slots()->searchHandler->applyAccessControlToQuery(
			run: new TableFilterRun(qb: $qb, query: [], table: $table),
			posture: new ReadPosture(rbac: true, multitenancy: true, multitenancyExplicit: false)
		);

		return $this->uuidColumnValues(result: $qb->executeQuery());
	}//end readableUuidChunk()

	/**
	 * The string values of the uuid column of a result, closing its cursor.
	 *
	 * @param IResult $result The executed query.
	 *
	 * @return array<int, string>
	 */
	private function uuidColumnValues(IResult $result): array {
		$uuids = [];
		while (($row = $result->fetch()) !== false) {
			$uuid = $row[self::METADATA_PREFIX . 'uuid'] ?? null;
			if (is_string($uuid) === true) {
				$uuids[] = $uuid;
			}
		}

		$result->closeCursor();
		return $uuids;
	}//end uuidColumnValues()

	/**
	 * Find all objects for a given schema.
	 *
	 * Searches across all magic tables that belong to the given schema.
	 *
	 * PERF-13: the optional $limit/$offset/$filter arguments are pushed down
	 * into SQL (via findAllInRegisterSchemaTable) so callers that only need a
	 * bounded/filtered slice no longer pull every row of the schema into PHP.
	 * They are optional and default to the previous unbounded full-table read,
	 * so existing callers are unaffected.
	 *
	 * @param int $schemaId Schema ID.
	 * @param int|null $limit Optional maximum number of rows (pushed to SQL).
	 * @param int|null $offset Optional rows to skip for pagination (pushed to SQL).
	 * @param array|null $filter Optional filter criteria (pushed to SQL).
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	#[\Override]
	public function findBySchema(int $schemaId, ?int $limit = null, ?int $offset = null, ?array $filter = null): array {
		$listing = new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset, filters: ($filter ?? []));
		return $this->findBySchemaListed(schemaId: $schemaId, listing: $listing);
	}//end findBySchema()

	/**
	 * Find the objects of one schema across every register that holds it (see findBySchema()).
	 *
	 * @param int       $schemaId The schema id.
	 * @param ListQuery $listing  The limit (unbounded for all rows), offset and filters per table.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function findBySchemaListed(int $schemaId, ListQuery $listing): array {
		// The register+schema pairs of this schema, filtered by the catalog query.
		$results = [];

		foreach ($this->getRegisterSchemaPairsForSchema(schemaId: $schemaId) as $pair) {
			$results = array_merge($results, $this->entitiesOfPair(pair: $pair, listing: $listing));
		}

		return $results;
	}//end findBySchemaListed()

	/**
	 * The objects of one register+schema pair, or none when its table cannot be read.
	 *
	 * @param array{registerId: int, schemaId: int} $pair    The register and schema ids.
	 * @param ListQuery                              $listing The limit, offset and filters.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The objects.
	 */
	private function entitiesOfPair(array $pair, ListQuery $listing): array {
		try {
			$register = $this->registerMapper->find($pair['registerId'], _multitenancy: false, _rbac: false);
			$schema   = $this->schemaMapper->find($pair['schemaId'], _multitenancy: false, _rbac: false);

			return $this->findAllInRegisterSchemaTable(
				table: new RegisterSchema(register: $register, schema: $schema),
				listing: new ListQuery(limit: ($listing->limitOrNull() ?? ListQuery::UNBOUNDED), offset: $listing->offset, filters: $listing->filters)
			);
		} catch (\Exception $e) {
			$this->logPairFailure(pair: $pair, error: $e->getMessage());
			return [];
		}
	}//end entitiesOfPair()

	/**
	 * Log a register+schema pair whose table could not be searched.
	 *
	 * @param array{registerId: int, schemaId: int} $pair  The register and schema ids.
	 * @param string                                 $error The failure message.
	 *
	 * @return void
	 */
	private function logPairFailure(array $pair, string $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to search table for findBySchema',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $pair['registerId'],
				'schemaId' => $pair['schemaId'],
				'error' => $error,
			]
		);
	}//end logPairFailure()

	/**
	 * Insert a new object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to insert.
	 * @param Register|null $register Optional register for routing.
	 * @param Schema|null $schema Optional schema for routing.
	 * @param bool $failIfExists Insert-only: refuse instead of updating when the identifier is taken.
	 *
	 * @return ObjectEntity Inserted entity.
	 *
	 * @throws Exception If insertion fails.
	 */
	#[\Override]
	public function insert(Entity $entity, ?Register $register = null, ?Schema $schema = null, bool $failIfExists = false): Entity {
		if ($entity instanceof ObjectEntity === false) {
			throw new Exception('Entity must be an instance of ObjectEntity');
		}

		$insert = new MagicObjectInsert(entity: $entity, failIfExists: $failIfExists);
		$table  = $this->registerSchemaOrNull(register: $register, schema: $schema);
		return $this->timedQuery(
			operation: 'insert',
			run: fn () => $this->insertWith(insert: $insert, table: $table),
			table: fn (): string => $this->timedTableName(table: $table, entity: $entity)
		);
	}//end insert()

	/**
	 * Insert an object with event dispatching (see insert()).
	 *
	 * @param MagicObjectInsert   $insert The object and whether a taken identifier is refused.
	 * @param RegisterSchema|null $table  The register and schema to route to, or null to resolve them from the object.
	 *
	 * @return ObjectEntity Inserted entity.
	 * @throws Exception If insertion fails.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function insertWith(MagicObjectInsert $insert, ?RegisterSchema $table=null): ObjectEntity {
		// Taken first: a refused insert must not leave the deferral for the next one.
		$defer  = $this->takeDeferNextAnnouncement();
		$target = $this->insertTargetOf(insert: $insert, table: $table);

		\OCA\OpenRegister\Service\WritePhase::mark('mm:pre');
		$insertedEntity = $this->insertObjectIn(
			table: $target,
			insert: new MagicObjectInsert(entity: $insert->entity, dispatchEvents: true, failIfExists: $insert->failIfExists)
		);
		\OCA\OpenRegister\Service\WritePhase::mark('mm:DB-INSERT');
		$this->writeState()->holdThisInsert = $defer;
		$this->announceKeepingWriteAction(inserted: $insertedEntity, target: $target);
		\OCA\OpenRegister\Service\WritePhase::mark('mm:EVENT-DISPATCH');

		return $insertedEntity;
	}//end insertWith()

	/**
	 * Announce an insert, or hold its announcement when the write state says so, keeping the write action this insert set.
	 *
	 * A created-event listener may write this same object (an on-create step),
	 * which sets lastWriteAction to 'update'; the caller asks about THIS insert.
	 *
	 * @param ObjectEntity   $inserted The object inserted.
	 * @param RegisterSchema $target   The register and schema it was written to.
	 *
	 * @return void
	 */
	private function announceKeepingWriteAction(ObjectEntity $inserted, RegisterSchema $target): void {
		$writeAction = $this->writeState()->lastWriteAction;
		$this->announceOrHold(inserted: $inserted, target: $target);
		$this->writeState()->lastWriteAction = $writeAction;
	}//end announceKeepingWriteAction()

	/**
	 * The register and schema an insert writes to: the given table, else the entity's own.
	 *
	 * @param MagicObjectInsert   $insert The insert request.
	 * @param RegisterSchema|null $table  The table the caller named, if any.
	 *
	 * @return RegisterSchema The resolved register and schema.
	 *
	 * @throws Exception When neither the table nor the entity names a register and schema.
	 */
	private function insertTargetOf(MagicObjectInsert $insert, RegisterSchema|null $table): RegisterSchema {
		$register = $table?->register;
		$schema   = $table?->schema;

		if ($register === null || $schema === null) {
			[$register, $schema] = $this->getResolvedRegisterAndSchema(entity: $insert->entity);
		}

		if ($register === null || $schema === null) {
			throw new Exception('Cannot insert object without register and schema context');
		}

		return new RegisterSchema(register: $register, schema: $schema);
	}//end insertTargetOf()

	/**
	 * Hold back the created/updated event of the next insert until announceDeferredInsert() is called.
	 *
	 * SaveObject's create path uses it to write the create audit row first, so a listener that
	 * saves this same object on create cannot put its update row in the trail ahead of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function deferNextInsertAnnouncement(): void {
		$this->writeState()->holdNextInsert = true;
	}//end deferNextInsertAnnouncement()

	/**
	 * Read and clear the one-shot defer flag, so inserts made on the way (cascades) announce as usual.
	 *
	 * @return bool Whether this insert holds its announcement back.
	 */
	private function takeDeferNextAnnouncement(): bool {
		$defer = $this->writeState()->holdNextInsert;
		$this->writeState()->holdNextInsert = false;
		return $defer;
	}//end takeDeferNextAnnouncement()

	/**
	 * Announce an insert now, or keep it for announceDeferredInsert() when the caller asked to hold it.
	 *
	 * Reads and clears holdThisInsert, which insertWith() sets right before this call.
	 *
	 * @param ObjectEntity   $inserted The object as written.
	 * @param RegisterSchema $target   Where it was written.
	 *
	 * @return void
	 */
	private function announceOrHold(ObjectEntity $inserted, RegisterSchema $target): void {
		$hold = $this->writeState()->holdThisInsert;
		$this->writeState()->holdThisInsert = false;
		if ($hold === false) {
			$this->announceInsert(inserted: $inserted, target: $target);
			return;
		}

		$this->writeState()->heldAnnouncements[spl_object_id($inserted)] = [
			'entity'   => $inserted,
			'target'   => $target,
			'replaced' => $this->writeState()->replacedByLastInsert,
		];
		$this->writeState()->replacedByLastInsert = null;
	}//end announceOrHold()

	/**
	 * Announce an insert the caller asked to hold back, once it is done with the row.
	 *
	 * Silent for an object that was not deferred, so the caller can call it from a `finally`.
	 *
	 * @param ObjectEntity $inserted The object returned by the deferred insert.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function announceDeferredInsert(ObjectEntity $inserted): void {
		$held = ($this->writeState()->heldAnnouncements[spl_object_id($inserted)] ?? null);
		if ($held === null) {
			return;
		}

		unset($this->writeState()->heldAnnouncements[spl_object_id($inserted)]);
		// A listener writing this object must not change what the insert answers about this row.
		$writeAction = $this->writeState()->lastWriteAction;
		$this->writeState()->replacedByLastInsert = $held['replaced'];
		$this->announceInsert(inserted: $held['entity'], target: $held['target']);
		$this->writeState()->lastWriteAction = $writeAction;
		\OCA\OpenRegister\Service\WritePhase::mark('mm:EVENT-DISPATCH');
	}//end announceDeferredInsert()

	/**
	 * Announce what an insert did: an update of the stored row when its identifier was taken, else a creation.
	 *
	 * Which event that is, is decided in ObjectEventGate (decision 227). A draft is never
	 * deferred: only the listeners that keep the stored draft right receive its event, and
	 * they need it now.
	 *
	 * @param ObjectEntity   $inserted The object as written.
	 * @param RegisterSchema $target   Where it was written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-written-as-an-update-is-announced-as-an-update
	 */
	private function announceInsert(ObjectEntity $inserted, RegisterSchema $target): void {
		$replaced = $this->writeState()->replacedByLastInsert;
		$this->writeState()->replacedByLastInsert = null;
		if ($this->suppressLifecycleEvents() === true) {
			$this->freshenFacetsAfterCommit(object: $inserted);
			return;
		}

		if ($this->dispatchInsertEvent(inserted: $inserted, where: [$target, $replaced]) === true) {
			$this->freshenFacetsAfterCommit(object: $inserted);
		}
	}//end announceInsert()

	/**
	 * Fire the event for an inserted row: updated when it replaced one, created otherwise (or deferred).
	 *
	 * @param ObjectEntity        $inserted The object as inserted.
	 * @param array{0: RegisterSchema, 1: ObjectEntity|null} $where The register and schema it went to, and the row it replaced, if any.
	 *
	 * @return bool True when the created event went to a job, so the facet counter still has to move.
	 */
	private function dispatchInsertEvent(ObjectEntity $inserted, array $where): bool {
		[$target, $replaced] = $where;
		$gate = new ObjectEventGate(events: $this->eventDispatcher);
		if ($replaced !== null) {
			$gate->updated(new: $inserted, old: $replaced);
			return false;
		}

		if ($inserted->isDraft() === true
			|| $this->dispatchCreatedDeferred(entity: $inserted, table: $target) === false
		) {
			$gate->created(object: $inserted);
			return false;
		}

		return true;
	}//end dispatchInsertEvent()

	/**
	 * Move the facet freshness counter now for a write whose event went to a job.
	 *
	 * FacetCacheInvalidationListener bumps the counter when the lifecycle event
	 * is dispatched. With `defer_object_events` on, that dispatch waits for the
	 * background job, so until cron runs it the facet response cached before the
	 * write stays reachable, and a filter offers no option for the value just
	 * written while the list beside it already shows the row. Freshness is not a
	 * side effect the caller may wait for: it is bumped once the write commits,
	 * in this request. The job's own dispatch bumps it again, which only costs
	 * one extra recomputation.
	 *
	 * A write inside SystemOperationContext dispatches no lifecycle event at all
	 * (suppressLifecycleEvents), so the listener never runs for it. Its facet
	 * freshness is not a listener's side effect either: the counter is bumped
	 * here too, or a seeded or repaired object stays out of the facet buckets
	 * for up to an hour.
	 *
	 * @param ObjectEntity $object The object written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-an-object-write-must-invalidate-the-facet-response-derived-from-it
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares by design.
	 */
	private function freshenFacetsAfterCommit(ObjectEntity $object): void {
		$versions = $this->facetCacheVersions();
		if ($versions === null) {
			return;
		}

		$register = $object->getRegister();
		$schema   = $object->getSchema();
		(new AfterCommitQueue())->defer(
			static function () use ($versions, $register, $schema): void {
				$versions->bump(register: $register, schema: $schema);
			}
		);
	}//end freshenFacetsAfterCommit()

	/**
	 * The facet cache version service, or null when the container cannot provide one.
	 *
	 * @return FacetCacheVersionInterface|null The service, or null.
	 */
	private function facetCacheVersions(): ?FacetCacheVersionInterface {
		try {
			$versions = $this->container->get(FacetCacheVersionInterface::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($versions instanceof FacetCacheVersionInterface === false) {
			return null;
		}

		return $versions;
	}//end facetCacheVersions()

	/**
	 * Hand the created-event off to a background job instead of dispatching it inline.
	 *
	 * `ObjectCreatedEvent` has roughly two dozen listeners across the fleet, and
	 * dispatched inline the caller waits for all of them. Measured 2026-07-29,
	 * that dispatch was 234-501 ms of a ~530 ms create, against a 76 ms insert.
	 * None of it is needed to tell the caller its object was saved.
	 *
	 * OPT-IN, and deliberately so. Deferring changes an observable contract: a
	 * 2xx stops meaning "and every side effect has been applied". A synchronous
	 * flow (`executionMode: sync`) in particular exists precisely so its effects
	 * land before the save returns, and deferring would silently break that
	 * promise. So this stays off until an instance decides it wants the trade,
	 * via `occ config:app:set openregister defer_object_events --value=1`.
	 * A caller that needs the side effects before the response sends
	 * `X-OpenRegister-Effects: sync` (ObjectEventDeferral), and that request's
	 * event is dispatched inline as without deferral.
	 *
	 * The job is added through AfterCommitQueue: inside the save's write
	 * transaction it is queued only after the commit, and never for a write
	 * that rolled back. If adding it fails then, the event is dispatched
	 * inline at that moment instead.
	 *
	 * Returns false — meaning "dispatch it inline yourself" — whenever the
	 * deferral cannot be set up, so a misconfiguration degrades to the current
	 * behaviour rather than to silently losing every event.
	 *
	 * @param ObjectEntity   $entity The object just inserted.
	 * @param RegisterSchema $table  Its register and schema.
	 *
	 * @return boolean True when the event was queued and must NOT be dispatched inline.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares by design; an injected
	 * instance would split it.
	 */
	private function dispatchCreatedDeferred(ObjectEntity $entity, RegisterSchema $table): bool {
		if ((new ObjectEventDeferral(appConfig: $this->appConfig, request: $this->currentRequest()))->defers() === false) {
			return false;
		}

		$add = $this->deferredCreatedAdder(entity: $entity, table: $table);
		if ($add === null) {
			return false;
		}

		$this->queueCreatedAfterCommit(entity: $entity, add: $add);

		return true;
	}//end dispatchCreatedDeferred()

	/**
	 * Build the closure that queues the deferred created-event job, or null when it cannot be deferred.
	 *
	 * @param ObjectEntity   $entity The object just inserted.
	 * @param RegisterSchema $table  Its register and schema.
	 *
	 * @return \Closure|null The job adder, or null to dispatch inline.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	private function deferredCreatedAdder(ObjectEntity $entity, RegisterSchema $table): ?\Closure {
		$uuid = (string)$entity->getUuid();
		if ($uuid === '') {
			// Without an identifier the job cannot re-read the object, so there is nothing to defer TO.
			return null;
		}

		$jobList = $this->deferralJobList(uuid: $uuid);
		if ($jobList === null) {
			return null;
		}

		$argument = $this->deferredCreatedArgument(uuid: $uuid, table: $table);

		return static function () use ($jobList, $argument): void {
			$jobList->add(\OCA\OpenRegister\BackgroundJob\JobHandles::DEFERRED_OBJECT_EVENT, $argument);
		};
	}//end deferredCreatedAdder()

	/**
	 * The background job list, or null (logged) when the container cannot give it.
	 *
	 * @param string $uuid The object the job would be for.
	 *
	 * @return \OCP\BackgroundJob\IJobList|null The job list.
	 */
	private function deferralJobList(string $uuid): ?\OCP\BackgroundJob\IJobList {
		try {
			return $this->container->get(\OCP\BackgroundJob\IJobList::class);
		} catch (\Throwable $e) {
			$this->logDeferralFailure(error: $e, uuid: $uuid);
			return null;
		}
	}//end deferralJobList()

	/**
	 * The deferred created-event job argument; the acting user travels WITH the job.
	 *
	 * A background job has no session, and OpenRegister reads are organisation-filtered against the session
	 * user, so without the user a listener asking for active subscriptions is told "no" and silently does
	 * nothing (verified 2026-07-29: zero CloudEvents where the inline path produced one).
	 *
	 * @param string         $uuid  Object UUID.
	 * @param RegisterSchema $table Its register and schema.
	 *
	 * @return array<string, mixed> The job argument.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	private function deferredCreatedArgument(string $uuid, RegisterSchema $table): array {
		$argument = [
			'uuid'       => $uuid,
			'registerId' => (int)($table->register->getId() ?? 0),
			'schemaId'   => (int)($table->schema->getId() ?? 0),
			'action'     => 'created',
			'user'       => ($this->userSession->getUser()?->getUID() ?? ''),
		];

		// The job runs outside the quiet scope, so a quiet write's event says so in its argument.
		if ((new QuietWrites())->active() === true) {
			$argument['quiet'] = true;
		}

		return $argument;
	}//end deferredCreatedArgument()

	/**
	 * Queue the job only once the write transaction commits; a rolled-back write queues nothing.
	 *
	 * @param ObjectEntity $entity The object just inserted.
	 * @param \Closure     $add    Adds the job to the job list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares by design.
	 */
	private function queueCreatedAfterCommit(ObjectEntity $entity, \Closure $add): void {
		// A quiet write that falls back to the inline event announces it quietly too.
		$quiet    = new QuietWrites();
		$wasQuiet = $quiet->active();
		(new AfterCommitQueue())->defer(function () use ($add, $entity, $quiet, $wasQuiet): void {
			try {
				$add();
			} catch (\Throwable $e) {
				$this->logDeferralFailure(error: $e, uuid: (string)$entity->getUuid());
				$announce = function () use ($entity): void {
					(new ObjectEventGate(events: $this->eventDispatcher))->created(object: $entity);
				};
				if ($wasQuiet === true) {
					$quiet->during(operation: $announce);
					return;
				}

				$announce();
			}
		});
	}//end queueCreatedAfterCommit()

	/**
	 * Log that a deferred object event could not be queued and is dispatched inline instead.
	 *
	 * @param \Throwable $error The failure.
	 * @param string     $uuid  The object's uuid.
	 *
	 * @return void
	 */
	private function logDeferralFailure(\Throwable $error, string $uuid): void {
		$this->logger->warning(
			message: '[MagicMapper] Could not queue a deferred object event; dispatching inline instead: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);
	}//end logDeferralFailure()

	/**
	 * The current request, or null when this write runs outside one (a job, occ).
	 *
	 * @return \OCP\IRequest|null The request.
	 */
	private function currentRequest(): ?\OCP\IRequest {
		try {
			$request = $this->container->get(\OCP\IRequest::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($request instanceof \OCP\IRequest === false) {
			return null;
		}

		return $request;
	}//end currentRequest()

	/**
	 * Update an existing object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to update.
	 * @param Register|null $register Optional register for routing.
	 * @param Schema|null $schema Optional schema for routing.
	 * @param ObjectEntity|null $oldEntity Old entity for comparison.
	 *
	 * @return ObjectEntity Updated entity.
	 *
	 * @throws Exception If update fails.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	#[\Override]
	public function update(
		Entity $entity,
		?Register $register = null,
		?Schema $schema = null,
		?ObjectEntity $oldEntity = null,
	): Entity {
		if ($entity instanceof ObjectEntity === false) {
			throw new Exception('Entity must be an instance of ObjectEntity');
		}

		$change = new MagicObjectChange(entity: $entity, oldEntity: $oldEntity);
		return $this->timedUpdate(change: $change, table: $this->registerSchemaOrNull(register: $register, schema: $schema));
	}//end update()

	/**
	 * Run an update as a timed query, labelled with the table it writes.
	 *
	 * @param MagicObjectChange   $change The object to write and, when known, the object as stored.
	 * @param RegisterSchema|null $table  The register and schema to route to, or null to resolve them from the object.
	 *
	 * @return ObjectEntity The updated object.
	 */
	private function timedUpdate(MagicObjectChange $change, ?RegisterSchema $table): ObjectEntity {
		return $this->timedQuery(
			operation: 'update',
			run: fn () => $this->updateChange(change: $change, table: $table),
			table: fn (): string => $this->timedTableName(table: $table, entity: $change->entity)
		);
	}//end timedUpdate()

	/**
	 * Update an existing object with event dispatching (see update()).
	 *
	 * @param MagicObjectChange   $change The object to write and, when known, the object as stored.
	 * @param RegisterSchema|null $table  The register and schema to route to, or null to resolve them from the object.
	 *
	 * @return ObjectEntity Updated entity.
	 * @throws ObjectLookupFailedException If the stored object cannot be read first.
	 * @throws Exception If update fails.
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function updateChange(MagicObjectChange $change, ?RegisterSchema $table=null): ObjectEntity {
		$entity = $change->entity;
		[$register, $schema] = $this->updateRoute(entity: $entity, table: $table);
		$oldEntity           = $change->oldEntity ?? $this->storedBeforeUpdate(entity: $entity, registerAndSchema: [$register, $schema]);

		if ($register === null || $schema === null) {
			throw new Exception('Cannot update object without register and schema context');
		}

		$updatedEntity = $this->updateObjectEntity(entity: $entity, register: $register, schema: $schema, oldEntity: $oldEntity);
		$written       = new MagicObjectChange(entity: $updatedEntity, oldEntity: $oldEntity);
		$this->dispatchUpdated(written: $written, table: new RegisterSchema(register: $register, schema: $schema));

		return $updatedEntity;
	}//end updateChange()

	/**
	 * The register and schema an update writes to: the ones given, otherwise the ones
	 * resolved from the object.
	 *
	 * @param ObjectEntity        $entity The object about to be written.
	 * @param RegisterSchema|null $table  The register and schema to route to, or null.
	 *
	 * @return array{0: Register|null, 1: Schema|null} The register and schema, either may be null.
	 */
	private function updateRoute(ObjectEntity $entity, ?RegisterSchema $table): array {
		if ($table === null) {
			return $this->getResolvedRegisterAndSchema(entity: $entity);
		}

		return [$table->register, $table->schema];
	}//end updateRoute()

	/**
	 * Read the object as stored before an update; an update without it is refused.
	 *
	 * @param ObjectEntity $entity            The object about to be written.
	 * @param array        $registerAndSchema The register and schema to read it from ([Register|null, Schema|null]).
	 *
	 * @return ObjectEntity The object as stored.
	 * @throws ObjectLookupFailedException If the stored object cannot be read.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function storedBeforeUpdate(ObjectEntity $entity, array $registerAndSchema): ObjectEntity {
		try {
			return $this->find(
				identifier: $entity->getUuid(),
				register: $registerAndSchema[0],
				schema: $registerAndSchema[1],
				includeDeleted: false,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Exception $e) {
			$this->logStoredReadFailed(entity: $entity, error: $e);
			throw new ObjectLookupFailedException(message: 'The stored object could not be read, so it was not updated.', previous: $e);
		}//end try
	}//end storedBeforeUpdate()

	/**
	 * Log that the stored object could not be read before an update.
	 *
	 * @param ObjectEntity $entity The entity being updated.
	 * @param \Exception   $error  The failure.
	 *
	 * @return void
	 */
	private function logStoredReadFailed(ObjectEntity $entity, \Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Could not read the stored object before an update; the update is refused',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityId' => $entity->getId(),
				'entityUuid' => $entity->getUuid(),
				'exception' => get_class($error),
			]
		);
	}//end logStoredReadFailed()

	/**
	 * Dispatch ObjectUpdatedEvent for a written object, inline or deferred to the commit.
	 *
	 * @param MagicObjectChange $written The object as written and as it was stored before.
	 * @param RegisterSchema    $table   The register and schema it was written to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function dispatchUpdated(MagicObjectChange $written, RegisterSchema $table): void {
		$this->logger->debug(
			message: '[MagicMapper] Dispatching ObjectUpdatedEvent',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityUuid' => $written->entity->getUuid(),
			]
		);
		if ($this->suppressLifecycleEvents() === true || $this->deferOrDispatchUpdated(written: $written, table: $table) === true) {
			$this->freshenFacetsAfterCommit(object: $written->entity);
		}
	}//end dispatchUpdated()

	/**
	 * Hand the update event to the commit, or fire it inline when nothing defers it.
	 *
	 * @param MagicObjectChange $written The object as written and as it was stored before.
	 * @param RegisterSchema    $table   The register and schema it was written to.
	 *
	 * @return bool True when the event was deferred to the commit.
	 */
	private function deferOrDispatchUpdated(MagicObjectChange $written, RegisterSchema $table): bool {
		$gate     = new ObjectEventGate(events: $this->eventDispatcher);
		$inline   = static fn () => $gate->updated(new: $written->entity, old: $written->oldEntity);
		$deferred = $this->deferredChangeEvents()->updated(
			new: $written->entity,
			old: $written->oldEntity,
			table: $table,
			inline: $inline
		);
		if ($deferred === false) {
			$inline();
			return false;
		}

		return true;
	}//end deferOrDispatchUpdated()

	/**
	 * The deferral of updated and deleted events (see DeferredChangeEvents).
	 *
	 * @return DeferredChangeEvents
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function deferredChangeEvents(): DeferredChangeEvents {
		return new DeferredChangeEvents(
			deferral: new ObjectEventDeferral(appConfig: $this->appConfig, request: $this->currentRequest()),
			snapshots: new DeferredEventSnapshots(db: $this->db),
			queue: new DeferredEventQueue(jobList: $this->optionalJobList(), userSession: $this->userSession, logger: $this->logger)
		);
	}//end deferredChangeEvents()

	/**
	 * The background job list, or null when the container cannot provide one.
	 *
	 * @return \OCP\BackgroundJob\IJobList|null The job list, or null.
	 */
	private function optionalJobList(): ?\OCP\BackgroundJob\IJobList {
		try {
			$found = $this->container->get(\OCP\BackgroundJob\IJobList::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($found instanceof \OCP\BackgroundJob\IJobList === true) {
			return $found;
		}

		return null;
	}//end optionalJobList()

	/**
	 * Whether object lifecycle events should be withheld for this write.
	 *
	 * Eight apps in the fleet subscribe to ObjectCreatedEvent/ObjectUpdatedEvent
	 * — docudesk, softwarecatalog, opencatalogi, openbuild, hermiq,
	 * zaakafhandelapp, hrmq and more. Every one of them wakes for every object
	 * written. During a configuration import that is a fan-out over baseline
	 * content: measured on this instance mid-repair, 155 "DocuDesk: Processing
	 * event", 116 compliance-subscriber calls and 116 queued extraction jobs,
	 * for SEED data — a document-extraction pass over content that shipped with
	 * the app, and a compliance score for a module nobody has configured yet.
	 *
	 * Seeding is not a user action, and there is no user intent for a listener
	 * to react to. SystemOperationContext already marks exactly that condition
	 * and is already trusted for RBAC decisions in RenderObject and
	 * PermissionHandlerInterface; nothing had yet used it for events.
	 *
	 * Gating the DISPATCH rather than each listener is deliberate: it is one
	 * change here instead of eight across apps we do not all own, and it cannot
	 * be half-adopted — a listener that never learns of the event cannot forget
	 * to check.
	 *
	 * This is scoped to writes made INSIDE SystemOperationContext::run(). A
	 * normal save is unaffected.
	 *
	 * @return bool True when the caller is a system operation and events are withheld.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function suppressLifecycleEvents(): bool {
		if ((new SystemOperationContext())->isActive() === false) {
			return false;
		}

		$this->logger->debug(
			message: '[MagicMapper] System operation in progress; withholding object lifecycle event',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return true;
	}//end suppressLifecycleEvents()

	/**
	 * Delete an object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to delete.
	 *
	 * @return ObjectEntity Deleted entity.
	 *
	 * @throws Exception If deletion fails.
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		$table         = $this->deleteTable(entity: $entity);
		$deletedEntity = $this->timedDelete(entity: $entity, table: $table);
		$this->announceDeleted(object: $deletedEntity, table: $table);

		return $deletedEntity;
	}//end delete()

	/**
	 * Resolve the register and schema a delete runs against.
	 *
	 * @param Entity $entity Entity to delete.
	 *
	 * @return RegisterSchema Its register and schema.
	 *
	 * @throws Exception If the entity is no object or has no register and schema context.
	 */
	private function deleteTable(Entity $entity): RegisterSchema {
		if ($entity instanceof ObjectEntity === false) {
			throw new Exception('Entity must be an instance of ObjectEntity');
		}

		[$register, $schema] = $this->getResolvedRegisterAndSchema(entity: $entity);

		if ($register === null || $schema === null) {
			throw new Exception('Cannot delete object without register and schema context');
		}

		return new RegisterSchema(register: $register, schema: $schema);
	}//end deleteTable()

	/**
	 * Hard-delete the object inside the timed-query wrapper.
	 *
	 * @param Entity         $entity Entity to delete.
	 * @param RegisterSchema $table  Its register and schema.
	 *
	 * @return ObjectEntity The deleted entity.
	 *
	 * @throws Exception If the entity is no object.
	 */
	private function timedDelete(Entity $entity, RegisterSchema $table): ObjectEntity {
		if ($entity instanceof ObjectEntity === false) {
			throw new Exception('Entity must be an instance of ObjectEntity');
		}

		return $this->timedQuery(
			operation: 'delete',
			run: fn () => $this->deleteObjectIn(
				table: $table,
				delete: new MagicObjectDelete(entity: $entity, hardDelete: true, dispatchEvents: true)
			),
			table: fn (): string => $this->timedTableName(table: $table)
		);
	}//end timedDelete()

	/**
	 * Dispatch the deleted event inline, or defer it and freshen facets after commit.
	 *
	 * @param ObjectEntity   $object The deleted object.
	 * @param RegisterSchema $table  Its register and schema.
	 *
	 * @return void
	 */
	private function announceDeleted(ObjectEntity $object, RegisterSchema $table): void {
		$gate   = new ObjectEventGate(events: $this->eventDispatcher);
		$inline = static fn () => $gate->deleted(object: $object);
		if ($this->deferredChangeEvents()->deleted(object: $object, table: $table, inline: $inline) === false) {
			$inline();
			return;
		}

		$this->freshenFacetsAfterCommit(object: $object);
	}//end announceDeleted()

	/**
	 * Lock an object.
	 *
	 * @param string $uuid The object UUID
	 * @param int|null $lockDuration Lock duration in seconds
	 *
	 * @return array Lock result.
	 *
	 * @psalm-return array{locked: mixed, uuid: string}
	 */
	#[\Override]
	public function lockObject(string $uuid, ?int $lockDuration = null): array {
		$result = $this->findAcross(find: new MagicIdentifierFind(identifier: $uuid), _rbac: false, _multitenancy: false);
		$locked = $this->lockIn(
			table: new RegisterSchema(register: $result['register'], schema: $result['schema']),
			lock: new MagicObjectLock(entity: $result['object'], duration: $lockDuration)
		);

		return ['locked' => $locked->getLocked(), 'uuid' => $uuid];
	}//end lockObject()

	/**
	 * Unlock an object.
	 *
	 * @param string $uuid The object UUID
	 *
	 * @return bool True on success
	 */
	#[\Override]
	public function unlockObject(string $uuid): bool {
		$result = $this->findAcross(find: new MagicIdentifierFind(identifier: $uuid), _rbac: false, _multitenancy: false);
		$entity = $result['object'];
		$register = $result['register'];
		$schema = $result['schema'];

		$this->unlockIn(
			table: new RegisterSchema(register: $register, schema: $schema),
			unlock: new MagicObjectUnlock(entity: $entity, runUuid: null, break: false)
		);

		return true;
	}//end unlockObject()

	/**
	 * Restore a soft-deleted object by clearing its `_deleted` marker.
	 *
	 * Objects live in per-register/schema magic tables (oc_openregister_table_*),
	 * NOT in the legacy generic `openregister_objects` table. A direct
	 * `UPDATE openregister_objects` therefore matches zero rows — which is why
	 * the previous restore reported success but never un-deleted anything. This
	 * resolves the object's owning magic table (including deleted rows) and
	 * sets `_deleted = NULL` on the correct table.
	 *
	 * @param string $uuid The UUID (or id/slug) of the deleted object.
	 *
	 * @return ObjectEntity The restored object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the object is not found.
	 * @throws Exception If register/schema context cannot be resolved.
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	#[\Override]
	public function restoreObject(string $uuid): ObjectEntity {
		$target     = $this->resolveRestoreTarget(uuid: $uuid);
		$restoredAt = new DateTime();

		$this->executeRestoreUpdate(target: $target, restoredAt: $restoredAt);
		$this->finishRestore(target: $target, restoredAt: $restoredAt);

		return $target['object'];
	}//end restoreObject()

	/**
	 * Find the deleted object to restore, its owning magic table and the slug
	 * it gets back.
	 *
	 * The slug it held may have been given to another object since the delete
	 * (#4037). Resolved lazily: the handler needs this mapper.
	 *
	 * @param string $uuid The UUID (or id/slug) of the deleted object.
	 *
	 * @return array{object: ObjectEntity, tableName: string, slug: string|null} The restore target.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the object is not found.
	 * @throws Exception If register/schema context cannot be resolved.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function resolveRestoreTarget(string $uuid): array {
		$result   = $this->findAcross(find: new MagicIdentifierFind(identifier: $uuid, includeDeleted: true), _rbac: false, _multitenancy: false);
		$register = $result['register'];
		$schema   = $result['schema'];

		if ($register === null || $schema === null) {
			throw new Exception('Cannot restore object without resolvable register and schema context');
		}

		return [
			'object'    => $result['object'],
			'tableName' => $this->getTableNameForRegisterSchema(register: $register, schema: $schema),
			'slug'      => $this->restoredSlugFor(result: $result),
		];
	}//end resolveRestoreTarget()

	/**
	 * The slug a restored object gets back (it may have been given away since the delete).
	 *
	 * @param array $result The located object with its register and schema.
	 *
	 * @return string|null The slug to restore.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function restoredSlugFor(array $result): ?string {
		return $this->container->get(ObjectSlugTargetInterface::class)->slugForRestore(
			entity: $result['object'],
			table: new RegisterSchema(register: $result['register'], schema: $result['schema'])
		);
	}//end restoredSlugFor()

	/**
	 * Clear the soft-delete marker directly on the owning magic table.
	 *
	 * A native UPDATE avoids the Entity-layer array->null serialisation quirk
	 * for JSON columns. A restore is a change: `updated` moves to the restore
	 * moment (incremental-sync-for-api-consumers, REQ-SYNC-001).
	 *
	 * @param array    $target     The restore target.
	 * @param DateTime $restoredAt The restore moment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function executeRestoreUpdate(array $target, DateTime $restoredAt): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($target['tableName'])
			->set(self::METADATA_PREFIX . 'deleted', $qb->createNamedParameter(null, \PDO::PARAM_NULL))
			->set(self::METADATA_PREFIX . 'updated', $qb->createNamedParameter($restoredAt, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($target['object']->getUuid())));
		$this->setRestoredSlug(qb: $qb, target: $target);

		$qb->executeStatement();
	}//end executeRestoreUpdate()

	/**
	 * Give the restored object its (possibly re-issued) slug on the update.
	 *
	 * @param IQueryBuilder $qb     The restore update.
	 * @param array         $target The restore target.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function setRestoredSlug(IQueryBuilder $qb, array $target): void {
		$entity = $target['object'];
		if ($target['slug'] === $entity->getSlug()) {
			return;
		}

		$slugType = \PDO::PARAM_STR;
		if ($target['slug'] === null) {
			$slugType = \PDO::PARAM_NULL;
		}

		$qb->set(self::METADATA_PREFIX . 'slug', $qb->createNamedParameter($target['slug'], $slugType));
		$entity->setSlug($target['slug']);
	}//end setRestoredSlug()

	/**
	 * Refresh the object index and the entity after a restore, and log it.
	 *
	 * @param array    $target     The restore target.
	 * @param DateTime $restoredAt The restore moment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function finishRestore(array $target, DateTime $restoredAt): void {
		$entity    = $target['object'];
		$tableName = $target['tableName'];
		$this->objectIndex()?->markDeleted(tableName: $tableName, uuids: [$entity->getUuid()], deleted: false);
		$this->objectIndex()?->setSlug(tableName: $tableName, uuid: (string)$entity->getUuid(), slug: $entity->getSlug());

		$entity->setDeleted(null);
		$entity->setUpdated($restoredAt);

		$this->logger->debug(
			message: '[MagicMapper] Restored soft-deleted object in register+schema table',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $entity->getUuid(), 'tableName' => $tableName]
		);
	}//end finishRestore()

	/**
	 * Record the node id of an object's files folder as bookkeeping, not as an edit of the object.
	 *
	 * The files folder is made on demand, often by a request that only lists
	 * the object's files (a portal showing a case's documents). Storing its id
	 * through update() ran the whole save path for that read: the updating and
	 * updated events, so every save-time listener (calculations, quality
	 * scoring, retention, other apps' handlers) ran as whoever was reading,
	 * with no audit row and no version bump to show for it. This write touches
	 * the `_folder` column of the one row and nothing else, dispatches no
	 * lifecycle event, and only lands while the stored value is still empty or
	 * what the caller read, so it never repoints a folder another request
	 * recorded first. It mirrors RegisterFolderRecorder for registers.
	 *
	 * @param ObjectEntity $entity The object whose folder was made.
	 * @param string|null $expected The folder value read before the folder was made: null or '' for none,
	 *                              or the legacy path that no longer resolves.
	 * @param string $folderId The node id of the folder the file service made or found.
	 *
	 * @return bool True when this call recorded the id; false when another request recorded one first.
	 *
	 * @throws Exception If the object has no uuid or its register and schema cannot be resolved.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-recording-an-objects-folder-id-is-bookkeeping-req-ofib-001
	 */
	#[\Override]
	public function recordFolder(ObjectEntity $entity, ?string $expected, string $folderId): bool {
		return $this->recordFolderOf(entity: $entity, record: new FolderRecord(expected: $expected, folderId: $folderId));
	}//end recordFolder()

	/**
	 * Record the folder an object's files live in (see recordFolder()).
	 *
	 * @param ObjectEntity $entity The object whose folder was made.
	 * @param FolderRecord $record The folder value read before and the folder node id.
	 *
	 * @return bool See recordFolder().
	 * @throws Exception When the object has no uuid or no register and schema context.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function recordFolderOf(ObjectEntity $entity, FolderRecord $record): bool {
		return $this->folderRecordQuery(target: $this->folderRecordTarget(entity: $entity), record: $record)->executeStatement() > 0;
	}//end recordFolderOf()

	/**
	 * The uuid and table of the row a folder is recorded on.
	 *
	 * @param ObjectEntity $entity The object.
	 *
	 * @return array{0: string, 1: string} The uuid and the table name.
	 *
	 * @throws Exception When the object has no uuid, or no register and schema context.
	 */
	private function folderRecordTarget(ObjectEntity $entity): array {
		$uuid = $entity->getUuid();
		if ($uuid === null || $uuid === '') {
			throw new Exception('Cannot record an object folder without the object uuid');
		}

		[$register, $schema] = $this->getResolvedRegisterAndSchema(entity: $entity);
		if ($register === null || $schema === null) {
			throw new Exception('Cannot record an object folder without register and schema context');
		}

		return [$uuid, $this->getTableNameForRegisterSchema(register: $register, schema: $schema)];
	}//end folderRecordTarget()

	/**
	 * The UPDATE that records a folder id while the folder is still the expected one (or unset).
	 *
	 * @param array{0: string, 1: string} $target The uuid and the table name.
	 * @param FolderRecord                $record The folder id and the folder it is expected to replace.
	 *
	 * @return IQueryBuilder The query, not yet executed.
	 */
	private function folderRecordQuery(array $target, FolderRecord $record): IQueryBuilder {
		$folderCol = self::METADATA_PREFIX . 'folder';
		$qb        = $this->db->getQueryBuilder();
		$qb->update($target[1])
			->set($folderCol, $qb->createNamedParameter($record->folderId))
			->where($qb->expr()->eq(self::METADATA_PREFIX . 'uuid', $qb->createNamedParameter($target[0])))
			->andWhere(
				$qb->expr()->orX(
					$qb->expr()->isNull($folderCol),
					$qb->expr()->eq($folderCol, $qb->createNamedParameter((string)$record->expected))
				)
			);

		return $qb;
	}//end folderRecordQuery()

	/**
	 * Ultra-fast bulk save operation with automatic routing.
	 *
	 * Returns complete objects with database-computed classification (created/updated/unchanged).
	 * A caller that knows the register, the schema or that nothing downstream reads the
	 * pre-update rows passes them in a MagicBulkSaveGroup to ultraFastBulkSaveGroup().
	 *
	 * @param array $insertObjects Objects to insert/upsert
	 * @param array $updateObjects Objects to update (legacy parameter, not read)
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $updateObjects is part of the AbstractObjectMapper signature.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function ultraFastBulkSave(array $insertObjects = [], array $updateObjects = []): array {
		return $this->ultraFastBulkSaveGroup(group: new MagicBulkSaveGroup(insertObjects: $insertObjects));
	}//end ultraFastBulkSave()

	/**
	 * Bulk save a batch of new objects, split per register+schema when no schema is given.
	 *
	 * @param MagicBulkSaveGroup $group The objects, the pre-update-state flag and the register and schema, if known.
	 *
	 * @return array The saved rows.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function ultraFastBulkSaveGroup(MagicBulkSaveGroup $group): array {
		$this->logBulkSaveCall(group: $group);

		// MIXED SCHEMA SUPPORT: without a schema, objects of different schemas are saved per register+schema.
		if ($group->schema === null && count($group->insertObjects) > 0) {
			$schemaGroups = $this->groupBulkInsertsBySchema(insertObjects: $group->insertObjects, register: $group->register);
			if (count($schemaGroups) > 1) {
				return $this->bulkSaveEachSchemaGroup(group: $group, schemaGroups: $schemaGroups);
			}
		}

		$single = new MagicBulkSaveGroup(insertObjects: $group->insertObjects, needsPreUpdateState: $group->needsPreUpdateState);
		$single->register = $group->register;
		$single->schema   = $group->schema;
		return $this->ultraFastBulkSaveSingleSchema(group: $single);
	}//end ultraFastBulkSaveGroup()

	/**
	 * Log a bulk save call: how many inserts, and whether the register and schema are known.
	 *
	 * @param MagicBulkSaveGroup $group The objects and the register and schema, if known.
	 *
	 * @return void
	 */
	private function logBulkSaveCall(MagicBulkSaveGroup $group): void {
		$this->logger->debug(
			message: '[MagicMapper] ultraFastBulkSave called',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'insertCount' => count($group->insertObjects),
				// This path only inserts: update rows were never written, only counted here.
				'updateCount' => 0,
				'hasRegister' => $group->register !== null,
				'hasSchema' => $group->schema !== null,
			]
		);
	}//end logBulkSaveCall()

	/**
	 * Save each register+schema group of a mixed batch on its own and return all saved rows in group order.
	 *
	 * @param MagicBulkSaveGroup                 $group        The mixed batch; its register and pre-update-state flag carry over.
	 * @param array<string, array<int, mixed>>   $schemaGroups The objects keyed by `<registerId>_<schemaId>`.
	 *
	 * @return array The saved rows.
	 */
	private function bulkSaveEachSchemaGroup(MagicBulkSaveGroup $group, array $schemaGroups): array {
		$allResults = [];
		foreach ($schemaGroups as $groupKey => $groupObjects) {
			[$groupRegisterId, $groupSchemaId] = explode('_', $groupKey);

			$part = new MagicBulkSaveGroup(insertObjects: $groupObjects, needsPreUpdateState: $group->needsPreUpdateState);
			$part->register = $this->bulkGroupRegister(register: $group->register, registerId: $groupRegisterId);
			$part->schema   = $this->bulkGroupSchema(schemaId: $groupSchemaId);
			$allResults     = array_merge($allResults, $this->ultraFastBulkSaveSingleSchema(group: $part));
		}

		return $allResults;
	}//end bulkSaveEachSchemaGroup()

	/**
	 * Group bulk inserts by their register and schema; objects without a schema are left out.
	 *
	 * @param array         $insertObjects The objects to insert.
	 * @param Register|null $register      The register an object without its own falls back to.
	 *
	 * @return array<string, array> The objects per "registerId_schemaId" key, in first-seen order.
	 */
	private function groupBulkInsertsBySchema(array $insertObjects, ?Register $register): array {
		$schemaGroups = [];
		foreach ($insertObjects as $obj) {
			$groupKey = $this->bulkGroupKey(obj: $obj, register: $register);
			if ($groupKey !== null) {
				$schemaGroups[$groupKey][] = $obj;
			}
		}

		return $schemaGroups;
	}//end groupBulkInsertsBySchema()

	/**
	 * The register and schema key a bulk-saved object is grouped under, or null when it names no schema.
	 *
	 * @param array         $obj      The object data.
	 * @param Register|null $register The register the save defaults to.
	 *
	 * @return string|null The group key, or null.
	 */
	private function bulkGroupKey(array $obj, ?Register $register): ?string {
		$objSchemaId = $obj['@self']['schema'] ?? null;
		if ($objSchemaId === null) {
			return null;
		}

		$objRegisterId = $this->bulkGroupRegisterId(obj: $obj, register: $register);
		return "{$objRegisterId}_{$objSchemaId}";
	}//end bulkGroupKey()

	/**
	 * The register id a bulk-saved object names, else the one the save defaults to.
	 *
	 * @param array         $obj      The object data.
	 * @param Register|null $register The register the save defaults to.
	 *
	 * @return mixed The register id, or null.
	 */
	private function bulkGroupRegisterId(array $obj, ?Register $register): mixed {
		return ($obj['@self']['register'] ?? ($register?->getId()));
	}//end bulkGroupRegisterId()

	/**
	 * The register one schema group of a bulk save writes to.
	 *
	 * @param Register|null $register   The register given for the whole save, if any.
	 * @param string        $registerId The group's register id.
	 *
	 * @return Register|null The register, or null when it cannot be found.
	 */
	private function bulkGroupRegister(?Register $register, string $registerId): ?Register {
		if ($register !== null) {
			return $register;
		}

		try {
			return $this->registerMapper->find(id: (int)$registerId, _multitenancy: false);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve register for group',
				context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $registerId]
			);
			return null;
		}
	}//end bulkGroupRegister()

	/**
	 * The schema one schema group of a bulk save writes to.
	 *
	 * @param string $schemaId The group's schema id.
	 *
	 * @return Schema|null The schema, or null when it cannot be found.
	 */
	private function bulkGroupSchema(string $schemaId): ?Schema {
		try {
			return $this->schemaMapper->find(id: (int)$schemaId, _multitenancy: false);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve schema for group',
				context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $schemaId]
			);
			return null;
		}
	}//end bulkGroupSchema()

	/**
	 * Ultra-fast bulk save for a single schema (internal method).
	 *
	 * A register or schema the group lacks is read from the `@self` of its
	 * first object.
	 *
	 * @param MagicBulkSaveGroup $group The objects and their table context.
	 *
	 * @throws Exception When the register or schema cannot be resolved.
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function ultraFastBulkSaveSingleSchema(MagicBulkSaveGroup $group): array {
		[$register, $schema] = $this->bulkGroupContext(group: $group);
		$this->ensureTableForRegisterSchema(register: $register, schema: $schema);

		return $this->bulkUpsert(
			command: new BulkUpsertCommand(
				objects: $group->insertObjects,
				table: new RegisterSchema(register: $register, schema: $schema),
				tableName: 'openregister_table_' . $register->getId() . '_' . $schema->getId(),
				needsPreUpdateState: $group->needsPreUpdateState
			)
		);
	}//end ultraFastBulkSaveSingleSchema()

	/**
	 * Resolves the register and schema a bulk group saves into.
	 *
	 * @param MagicBulkSaveGroup $group The group, whose register and schema are filled in when missing.
	 *
	 * @throws Exception When no register and schema can be found.
	 *
	 * @return array{0: Register, 1: Schema} The register and schema.
	 */
	private function bulkGroupContext(MagicBulkSaveGroup $group): array {
		$self = $this->firstSelfBlock(group: $group);
		$group->register ??= $this->findBulkRegister(id: ($self['register'] ?? null));
		$group->schema   ??= $this->findBulkSchema(id: ($self['schema'] ?? null), register: $group->register);
		$this->assertBulkContext(group: $group);

		return [$group->register, $group->schema];
	}//end bulkGroupContext()

	/**
	 * The `@self` block of the first object a bulk save inserts, or an empty one.
	 *
	 * @param MagicBulkSaveGroup $group The group.
	 *
	 * @return array<string,mixed> The block.
	 */
	private function firstSelfBlock(MagicBulkSaveGroup $group): array {
		return (($group->insertObjects[0] ?? [])['@self'] ?? []);
	}//end firstSelfBlock()

	/**
	 * Refuse a bulk save group that has no register or no schema.
	 *
	 * @param MagicBulkSaveGroup $group The group.
	 *
	 * @return void
	 *
	 * @throws Exception When the register or the schema is missing.
	 */
	private function assertBulkContext(MagicBulkSaveGroup $group): void {
		if ($group->register === null || $group->schema === null) {
			throw new Exception('Cannot bulk save without register and schema context');
		}
	}//end assertBulkContext()

	/**
	 * The register a bulk save names in its first object, or null.
	 *
	 * @param mixed $id The register id from `@self`, or null.
	 *
	 * @return Register|null The register, or null when absent or not found.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function findBulkRegister(mixed $id): ?Register {
		if ($id === null) {
			return null;
		}

		try {
			return $this->registerMapper->find(id: $id, _multitenancy: false);
		} catch (\Exception $e) {
			$this->logger->warning(message: '[MagicMapper] Failed to resolve register', context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id]);
			return null;
		}
	}//end findBulkRegister()

	/**
	 * The schema a bulk save names in its first object, or null.
	 *
	 * @param mixed         $id       The schema id from `@self`, or null.
	 * @param Register|null $register The bulk save's register; a slug is looked up among its schemas first.
	 *
	 * @return Schema|null The schema, or null when absent or not found.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function findBulkSchema(mixed $id, ?Register $register = null): ?Schema {
		if ($id === null) {
			return null;
		}

		try {
			return (new SchemaRefInRegister(schemas: $this->schemaMapper))->find(schemaRef: $id, register: $register, _multitenancy: false);
		} catch (\Exception $e) {
			$this->logger->warning(message: '[MagicMapper] Failed to resolve schema', context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id]);
			return null;
		}
	}//end findBulkSchema()

	/**
	 * Delete multiple objects.
	 *
	 * @param array $uuids Object UUIDs to delete
	 * @param bool $hardDelete Whether to hard delete
	 *
	 * @return array Delete results
	 *
	 * @psalm-return list<mixed>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Hard delete toggle controls permanent vs soft delete
	 */
	#[\Override]
	public function deleteObjects(array $uuids = [], bool $hardDelete = false): array {
		$results = [];
		foreach ($this->deletableUuidsByTable(uuids: $uuids) as $group) {
			$count = $this->deleteObjectsByUuids(
				register: $group['register'],
				schema: $group['schema'],
				uuids: $group['uuids'],
				hardDelete: $hardDelete
			);
			$results[] = ['count' => $count, 'uuids' => $group['uuids']];
		}

		return $results;
	}//end deleteObjects()

	/**
	 * The uuids to delete grouped by register+schema; uuids that cannot be found are skipped.
	 *
	 * @param array<int, string> $uuids The uuids.
	 *
	 * @return array<string, array{register: Register, schema: Schema, uuids: array<int, string>}> The groups.
	 *
	 * @throws \Exception When a found object may not be deleted.
	 */
	private function deletableUuidsByTable(array $uuids): array {
		$grouped = [];
		foreach ($uuids as $uuid) {
			$result = $this->deletableObjectOrNull(uuid: $uuid);
			if ($result === null) {
				continue;
			}

			$key = $result['register']->getId() . '-' . $result['schema']->getId();
			$grouped[$key] ??= ['register' => $result['register'], 'schema' => $result['schema'], 'uuids' => []];
			$grouped[$key]['uuids'][] = $uuid;
		}

		return $grouped;
	}//end deletableUuidsByTable()

	/**
	 * Find an object to delete across all sources and assert it may be deleted; null when it cannot be found.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array|null The object with its register and schema.
	 *
	 * @throws \Exception When the object may not be deleted.
	 */
	private function deletableObjectOrNull(string $uuid): ?array {
		try {
			$result = $this->findAcross(find: new MagicIdentifierFind(identifier: $uuid), _rbac: false, _multitenancy: false);
		} catch (\Exception $e) {
			// Skip UUIDs that can't be found.
			return null;
		}

		$this->assertDeletable(entity: $result['object']);
		return $result;
	}//end deletableObjectOrNull()

	/**
	 * Get statistics for objects across all magic tables.
	 *
	 * @param StatisticsScope $scope The registers and schemas to cover and the pairs to leave out; every table when omitted.
	 *
	 * @return int[] Statistics data
	 *
	 * @psalm-return array{total: int, size: int, invalid: int, deleted: int, locked: int}
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	#[\Override]
	public function getStatistics(StatisticsScope $scope=new StatisticsScope()): array {
		return $this->slots()->statisticsHandler->getStatistics(scope: $scope);
	}//end getStatistics()

	/**
	 * Run read-only statistics work that counts each register/schema pair at most once.
	 *
	 * @param callable(): T $work Read-only work; it must not write objects.
	 *
	 * @return T What $work returns.
	 *
	 * @template T
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	#[\Override]
	public function rememberPairCounts(callable $work): mixed {
		return $this->slots()->statisticsHandler->rememberPairCounts(work: $work);
	}//end rememberPairCounts()

	/**
	 * Get object statistics grouped by schema for multiple schemas.
	 *
	 * Returns per-schema statistics using one count query per register-schema pair,
	 * grouped by schema ID. Replaces N individual getStatistics() calls.
	 *
	 * @param int[] $schemaIds Array of schema IDs to get statistics for.
	 *
	 * @return array<int, array{total: int, size: int}> Map of schemaId => statistics array.
	 */
	#[\Override]
	public function getStatisticsGroupedBySchema(array $schemaIds): array {
		return $this->slots()->statisticsHandler->getStatisticsGroupedBySchema(schemaIds: $schemaIds);
	}//end getStatisticsGroupedBySchema()

	/**
	 * Get register chart data.
	 *
	 * @param int|null $registerId Register ID filter
	 * @param int|null $schemaId Schema ID filter
	 *
	 * @return (int|mixed|string)[][] Chart data
	 *
	 * @psalm-return array{labels: array<'Unknown'|mixed>, series: array<int>}
	 */
	#[\Override]
	public function getRegisterChartData(?int $registerId = null, ?int $schemaId = null): array {
		return $this->slots()->statisticsHandler->getRegisterChartData(
			registerId: $registerId,
			schemaId: $schemaId
		);
	}//end getRegisterChartData()

	/**
	 * Get schema chart data.
	 *
	 * @param int|null $registerId Register ID filter
	 * @param int|null $schemaId Schema ID filter
	 *
	 * @return (int|mixed|string)[][] Chart data
	 *
	 * @psalm-return array{labels: array<'Unknown'|mixed>, series: array<int>}
	 */
	#[\Override]
	public function getSchemaChartData(?int $registerId = null, ?int $schemaId = null): array {
		return $this->slots()->statisticsHandler->getSchemaChartData(
			registerId: $registerId,
			schemaId: $schemaId
		);
	}//end getSchemaChartData()

	/**
	 * Get simple facets.
	 *
	 * Routes to the correct faceting method based on query parameters: several schemas over one or
	 * more registers facet as a union, one register and one schema facet their own table.
	 *
	 * @param array $query Search query containing register, schema, and _facets configuration.
	 *
	 * @return array Facets data.
	 */
	#[\Override]
	public function getSimpleFacets(array $query = []): array {
		$schemaIds = $this->facetQueryParam(query: $query, keys: ['schemas', '_schemas']);
		$registerIds = $this->facetRequestRegisterIds(query: $query);
		if (is_array($schemaIds) === true && $registerIds !== null) {
			return $this->getMultiSchemaFacets(query: $query, registerIds: $registerIds);
		}

		$registerId = $this->facetQueryParam(query: $query, keys: ['register', '_register', 'register']);
		$schemaId = $this->facetQueryParam(query: $query, keys: ['schema', '_schema', 'schema']);
		if ($registerId !== null && $schemaId !== null) {
			return $this->getSingleSchemaFacets(query: $query, ids: [(int)$registerId, (int)$schemaId]);
		}

		return [];
	}//end getSimpleFacets()

	/**
	 * One facet request parameter: `@self[<first key>]`, then each further key at the top level.
	 *
	 * @param array    $query The facet request.
	 * @param string[] $keys  The `@self` key first, then the top-level keys in order of precedence.
	 *
	 * @return mixed The first value that is set, or null.
	 */
	private function facetQueryParam(array $query, array $keys): mixed {
		$value = $query['@self'][$keys[0]] ?? null;
		foreach (array_slice($keys, 1) as $key) {
			$value = $value ?? $query[$key] ?? null;
		}

		return $value;
	}//end facetQueryParam()

	/**
	 * The register ids a multi-schema facet request spans: its non-empty `registers` list, else its single
	 * register, else null.
	 *
	 * @param array $query The facet request.
	 *
	 * @return int[]|null The register ids, or null when the request names no register.
	 */
	private function facetRequestRegisterIds(array $query): ?array {
		$registerIds = $this->facetQueryParam(query: $query, keys: ['registers', '_registers']);
		if (is_array($registerIds) === true && count($registerIds) > 0) {
			return array_map('intval', $registerIds);
		}

		$registerId = $this->facetQueryParam(query: $query, keys: ['register', '_register', 'register']);
		if ($registerId === null) {
			return null;
		}

		return [(int)$registerId];
	}//end facetRequestRegisterIds()

	/**
	 * Facets over several schemas in one or more registers, as one union.
	 *
	 * @param array $query       The facet request; its schema list names the schemas.
	 * @param int[] $registerIds The registers to facet over.
	 *
	 * @return array Facets data, empty when no register holds one of the schemas.
	 */
	private function getMultiSchemaFacets(array $query, array $registerIds): array {
		$schemaIds = $this->facetQueryParam(query: $query, keys: ['schemas', '_schemas']);
		$registerSchemaPairs = $this->facetRegisterSchemaPairs(
			registers: $this->facetRegisters(registerIds: $registerIds),
			schemaIds: array_map('intval', $schemaIds)
		);
		if (empty($registerSchemaPairs) === true) {
			return [];
		}

		return $this->getSimpleFacetsUnion(query: $query, registerSchemaPairs: $registerSchemaPairs);
	}//end getMultiSchemaFacets()

	/**
	 * Facets over one register and schema table; any failure to resolve or facet it is logged and yields none.
	 *
	 * @param array $query The facet request.
	 * @param int[] $ids   The register id and the schema id.
	 *
	 * @return array Facets data.
	 */
	private function getSingleSchemaFacets(array $query, array $ids): array {
		try {
			$table = new RegisterSchema(
				register: $this->registerMapper->find($ids[0], _multitenancy: false, _rbac: false),
				schema: $this->schemaMapper->find($ids[1], _multitenancy: false, _rbac: false)
			);

			return $this->getSimpleFacetsFromRegisterSchemaTable(table: $table, query: $query);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve register/schema for facets',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end getSingleSchemaFacets()

	/**
	 * The registers of a multi-schema facet request, keyed by id; a register that cannot be found is skipped.
	 *
	 * @param array $registerIds Array of register IDs to search.
	 *
	 * @return array<int, Register> The registers found.
	 */
	private function facetRegisters(array $registerIds): array {
		$registers = [];
		foreach ($registerIds as $regId) {
			try {
				$register = $this->registerMapper->find($regId, _multitenancy: false, _rbac: false);
				$registers[$register->getId()] = $register;
			} catch (\Exception $e) {
				$this->logger->warning(
					message: '[MagicMapper] Failed to find register for multi-schema facets',
					context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $regId, 'error' => $e->getMessage()]
				);
			}
		}

		return $registers;
	}//end facetRegisters()

	/**
	 * Pair each schema of a multi-schema facet request with the register that holds it.
	 *
	 * @param array<int, Register> $registers The registers of the request, at least one for any pair.
	 * @param array                $schemaIds Array of schema IDs to aggregate.
	 *
	 * @return list<array{register: Register, schema: Schema}> The pairs; a schema that cannot be found is skipped.
	 */
	private function facetRegisterSchemaPairs(array $registers, array $schemaIds): array {
		if (empty($registers) === true) {
			return [];
		}

		$registerSchemaPairs = [];
		foreach ($schemaIds as $sId) {
			$pair = $this->facetPairOrNull(registers: $registers, schemaId: $sId);
			if ($pair !== null) {
				$registerSchemaPairs[] = $pair;
			}
		}

		return $registerSchemaPairs;
	}//end facetRegisterSchemaPairs()

	/**
	 * The register that lists a schema, paired with the loaded schema; null and a warning when the schema is gone.
	 *
	 * @param array $registers The registers to choose from
	 * @param mixed $schemaId  The schema id
	 *
	 * @return array<string, mixed>|null
	 */
	private function facetPairOrNull(array $registers, mixed $schemaId): ?array {
		try {
			$schema = $this->schemaMapper->find($schemaId, _multitenancy: false, _rbac: false);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to find schema for multi-schema facets',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}

		return ['register' => $this->registerHoldingSchema(registers: $registers, schemaId: $schemaId), 'schema' => $schema];
	}//end facetPairOrNull()

	/**
	 * The first register that lists the schema, else the first register.
	 *
	 * A register's schemas are a list of ids, so only the values are matched: a list's
	 * positions are not schema ids, and matching them paired schema 1 with any register
	 * listing two schemas.
	 *
	 * @param array<int, Register> $registers The registers, at least one.
	 * @param int                  $schemaId  The schema id.
	 *
	 * @return Register The register.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function registerHoldingSchema(array $registers, int $schemaId): Register {
		foreach ($registers as $register) {
			if ($register->listsSchema(schemaId: $schemaId) === true) {
				return $register;
			}
		}

		$first = reset($registers);
		if ($first === false) {
			throw new InvalidArgumentException('At least one register is required.');
		}

		return $first;
	}//end registerHoldingSchema()

	/**
	 * Get facetable fields from schemas.
	 *
	 * Collects facetable fields from all schemas referenced in the query.
	 *
	 * @param array $baseQuery Base query
	 *
	 * @return array[] Facetable fields
	 *
	 * @psalm-return array<string, array>
	 */
	#[\Override]
	public function getFacetableFieldsFromSchemas(array $baseQuery = []): array {
		$facetableFields = [];
		foreach (self::facetSchemaIds(baseQuery: $baseQuery) as $sId) {
			foreach ($this->schemaPropertiesOrNone(schemaId: $sId) as $propName => $propConfig) {
				if (isset($facetableFields[$propName]) === false) {
					$facetableFields[$propName] = $propConfig;
				}
			}
		}

		return $facetableFields;
	}//end getFacetableFieldsFromSchemas()

	/**
	 * The schema ids a facet query names: its schema list, else its single schema, else none.
	 *
	 * @param array<string, mixed> $baseQuery The facet query.
	 *
	 * @return array The schema ids.
	 */
	private static function facetSchemaIds(array $baseQuery): array {
		$schemaIds = self::facetSchemaList(baseQuery: $baseQuery);
		$schemaId  = self::facetSingleSchema(baseQuery: $baseQuery);
		if ($schemaId !== null && $schemaIds === null) {
			$schemaIds = [$schemaId];
		}

		if (is_array($schemaIds) === true) {
			return $schemaIds;
		}

		return [];
	}//end facetSchemaIds()

	/**
	 * The schema ids a facet base query lists, or null.
	 *
	 * @param array<string,mixed> $baseQuery The base query.
	 *
	 * @return mixed The list, or null.
	 */
	private static function facetSchemaList(array $baseQuery): mixed {
		return ($baseQuery['@self']['schemas'] ?? $baseQuery['_schemas'] ?? null);
	}//end facetSchemaList()

	/**
	 * The one schema id a facet base query names, or null.
	 *
	 * @param array<string,mixed> $baseQuery The base query.
	 *
	 * @return mixed The schema id, or null.
	 */
	private static function facetSingleSchema(array $baseQuery): mixed {
		return ($baseQuery['@self']['schema'] ?? $baseQuery['_schema'] ?? $baseQuery['schema'] ?? null);
	}//end facetSingleSchema()

	/**
	 * A schema's properties, or none when the schema cannot be loaded (logged and skipped).
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return array The properties.
	 */
	private function schemaPropertiesOrNone(mixed $schemaId): array {
		try {
			return $this->schemaMapper->find((int)$schemaId, _multitenancy: false, _rbac: false)->getProperties();
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipping facetable fields of a schema that could not be loaded',
				context: ['schemaId' => $schemaId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end schemaPropertiesOrNone()

	/**
	 * Whether the query names more registers or schemas than the single-table
	 * path can answer for.
	 *
	 * Schemas decide it: the UNION path resolves one table per schema, so a
	 * register set with no schema set has nothing to union and is left to the
	 * caller's own fail-closed branch rather than guessed at.
	 *
	 * @param mixed $registerRaw The register bound exactly as the query carries it.
	 * @param mixed $schemaRaw The schema bound exactly as the query carries it.
	 *
	 * @return bool True when the search must go through the multi-schema path.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function namesSeveral(mixed $registerRaw, mixed $schemaRaw): bool {
		$schemaIds = $this->identifierList(value: $schemaRaw);
		if (count($schemaIds) === 0) {
			return false;
		}

		return (count($schemaIds) > 1 || count($this->identifierList(value: $registerRaw)) > 1);
	}//end namesSeveral()

	/**
	 * The numeric ids a register or schema bound names.
	 *
	 * @param mixed $value A single id, a list of them, or null.
	 *
	 * @return array<int, int> The de-duplicated numeric ids, list-indexed.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function identifierList(mixed $value): array {
		if ($value === null) {
			return [];
		}

		$ids = [];
		foreach ($this->valuesOf(value: $value) as $candidate) {
			if ($this->isNumericIdentifier(value: $candidate) === true) {
				$ids[(int)$candidate] = true;
			}
		}

		return array_keys($ids);
	}//end identifierList()

	/**
	 * A value as a list of candidates: an array stays as it is, anything else becomes a one-item list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array The candidates.
	 */
	private function valuesOf(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end valuesOf()

	/**
	 * Whether a value is a numeric id: an int, or a string of digits only.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return bool
	 */
	private function isNumericIdentifier(mixed $value): bool {
		if (is_int($value) === true) {
			return true;
		}

		return is_string($value) === true && ctype_digit($value) === true;
	}//end isNumericIdentifier()

	/**
	 * Whether a value can be an identifier as stored: a string or an int.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return bool
	 */
	private function isStoredIdentifier(mixed $value): bool {
		return is_string($value) === true || is_int($value) === true;
	}//end isStoredIdentifier()

	/**
	 * The one identifier a bound names, or null when it names none or several.
	 *
	 * Returning the value as stored rather than as an int is deliberate: the
	 * mappers resolve an id, a uuid or a slug, and only a caller that already
	 * knows the bound is numeric may narrow it.
	 *
	 * @param mixed $value A single identifier, a list holding exactly one, or null.
	 *
	 * @return string|int|null The sole identifier, or null when there is not exactly one.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function soleIdentifier(mixed $value): string|int|null {
		if (is_array($value) === true) {
			if (count($value) !== 1) {
				return null;
			}

			$value = array_values($value)[0];
		}

		if ($this->isStoredIdentifier(value: $value) === false) {
			return null;
		}

		return $value;
	}//end soleIdentifier()

	/**
	 * Search objects.
	 *
	 * @param array $query Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool $_rbac Apply RBAC
	 * @param bool $_multitenancy Apply multitenancy
	 * @param array|null $ids Specific IDs
	 * @param string|null $uses Uses filter
	 *
	 * @return list<ObjectEntity>|int
	 *
	 * @psalm-suppress                              LessSpecificImplementedReturnType
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-of-selected-ids-holds-only-those-objects
	 *
	 * @deprecated Since this release; removed in the next major. Call searchBy() with a MagicSearchRequest instead.
	 */
	#[\Override]
	public function searchObjects(
		array $query = [],
		?string $_activeOrgUuid = null,
		bool $_rbac = true,
		bool $_multitenancy = true,
		?array $ids = null,
		?string $uses = null,
	): array|int {
		return $this->searchBy(search: new MagicSearchRequest(query: $query, ids: $ids, uses: $uses), _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end searchObjects()

	/**
	 * Search objects of the register(s) and schema(s) the query names, as one timed select.
	 *
	 * @param MagicSearchRequest $search        The search parameters and the ids and relation to narrow to.
	 * @param bool               $_rbac         Whether to apply RBAC checks.
	 * @param bool               $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity>|int The objects.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function searchBy(MagicSearchRequest $search, bool $_rbac=true, bool $_multitenancy=true): array|int {
		$flags = ['_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
		return $this->timedQuery(operation: 'select', run: fn () => $this->searchUntimed(search: $search, flags: $flags));
	}//end searchBy()

	/**
	 * The search of searchBy(), without its timing.
	 *
	 * @param MagicSearchRequest $search The search parameters and the ids and relation to narrow to.
	 * @param array<string,bool> $flags  The `_rbac` and `_multitenancy` flags of the call.
	 *
	 * @return array|int The objects.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function searchUntimed(MagicSearchRequest $search, array $flags): array|int {
		$query = $this->preparedQuery(search: $search);
		if ($query === null) {
			return [];
		}

		return $this->searchPrepared(query: $query, flags: $flags);
	}//end searchUntimed()

	/**
	 * Search a prepared query: several tables when it names several, else the one table it names.
	 *
	 * @param array<string,mixed> $query The prepared query.
	 * @param array<string,bool>  $flags The `_rbac` and `_multitenancy` flags of the call.
	 *
	 * @return array|int The objects.
	 */
	private function searchPrepared(array $query, array $flags): array|int {
		$registerRaw = $this->namedInQuery(query: $query, key: 'register');
		$schemaRaw = $this->namedInQuery(query: $query, key: 'schema');

		// A view-scoped search reaches this entry point with `@self.register` and
		// `@self.schema` as ARRAYS - ViewScopeApplier merges a view's registers
		// and schemas into lists. `(int)` on a non-empty array is 1, silently and
		// without a warning, so such a read targeted register 1 / schema 1 rather
		// than the ones the view names. On an anonymous access link the view is
		// the ONLY bound left on the query, which made that somebody else's data.
		// searchObjectsPaginated() has branched on the array form since the
		// unified-search work; this entry point never did.
		if ($this->namesSeveral(registerRaw: $registerRaw, schemaRaw: $schemaRaw) === true) {
			return ($this->severalTablesPage(query: $query, _rbac: $flags['_rbac'], _multitenancy: $flags['_multitenancy'])['results'] ?? []);
		}

		$found = $this->searchSoleTable(query: array_merge($query, $flags));
		if ($found !== null) {
			return $found;
		}

		return $this->withoutSearchContext();
	}//end searchPrepared()

	/**
	 * Log that a search named no register/schema context and answer nothing.
	 *
	 * @return array The empty result.
	 */
	private function withoutSearchContext(): array {
		$this->logger->warning(
			message: '[MagicMapper] searchObjects() called without register/schema context',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return [];
	}//end withoutSearchContext()

	/**
	 * Search the one register/schema table a query names, or null when it names no single pair or cannot resolve it.
	 *
	 * An encrypted-field filter or a refused `_where` tree fails loud (the caller
	 * answers 400 with its node path) instead of degrading into an empty result.
	 *
	 * @param array<string,mixed> $query The search query, with its `_rbac` and `_multitenancy` flags.
	 *
	 * @return array|null The result, or null when no single table is named or resolvable.
	 */
	private function searchSoleTable(array $query): ?array {
		$refs = $this->soleRefs(query: $query);
		if ($refs === null) {
			return null;
		}

		try {
			return $this->searchObjectsInRegisterSchemaTable(table: $this->soleTable(registerId: $refs[0], schemaId: $refs[1]), query: $query);
		} catch (EncryptedFieldFilterException | ConditionGroupException | UntranslatableCalculationException $e) {
			throw $e;
		} catch (\Exception $e) {
			return $this->unresolvedSearch(error: $e);
		}//end try
	}//end searchSoleTable()

	/**
	 * The register and schema references a query names, or null unless it names exactly one of each.
	 *
	 * @param array<string,mixed> $query The search query.
	 *
	 * @return array{0: int|string, 1: int|string}|null
	 */
	private function soleRefs(array $query): ?array {
		$registerId = $this->soleIdentifier(value: $this->namedInQuery(query: $query, key: 'register'));
		$schemaId = $this->soleIdentifier(value: $this->namedInQuery(query: $query, key: 'schema'));
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		return [$registerId, $schemaId];
	}//end soleRefs()

	/**
	 * Log that a search's register/schema could not be resolved and answer null.
	 *
	 * @param \Exception $error The resolution failure.
	 *
	 * @return null
	 */
	private function unresolvedSearch(\Exception $error): null {
		$this->logger->warning(
			message: '[MagicMapper] Failed to resolve register/schema for search',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
		return null;
	}//end unresolvedSearch()

	/**
	 * Resolve the register/schema pair a search names by id, uuid or slug.
	 *
	 * @param int|string $registerId The register reference.
	 * @param int|string $schemaId   The schema reference.
	 *
	 * @return RegisterSchema The pair.
	 */
	private function soleTable(int|string $registerId, int|string $schemaId): RegisterSchema {
		// Passed through as given, NOT cast: find() resolves an id, a uuid
		// or a slug, and `(int)` turned every non-numeric identifier into 0.
		$register = $this->registerMapper->find($registerId, _multitenancy: false, _rbac: false);
		// Inside that register first: a slug two apps share names its schema.
		$schema = (new SchemaRefInRegister(schemas: $this->schemaMapper))
			->find(schemaRef: $schemaId, register: $register, _rbac: false, _multitenancy: false);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end soleTable()

	/**
	 * A search's query narrowed to its ids and its relation, or null when the ids select nothing.
	 *
	 * @param MagicSearchRequest $search The search.
	 *
	 * @return array<string,mixed>|null
	 */
	private function preparedQuery(MagicSearchRequest $search): ?array {
		$query = $this->narrowedToIds(query: $search->query, ids: $search->ids);
		if ($this->selectsNothing(query: $query, ids: $search->ids) === true) {
			return null;
		}

		return $this->narrowedToUses(query: $query, uses: $search->uses);
	}//end preparedQuery()

	/**
	 * The register or schema a query names: `@self.<key>`, else `_<key>`, else `<key>`.
	 *
	 * @param array<string,mixed> $query The search query.
	 * @param string              $key   'register' or 'schema'.
	 *
	 * @return mixed One identifier, a list of them, or null.
	 */
	private function namedInQuery(array $query, string $key): mixed {
		return $query['@self'][$key] ?? $query['_'.$key] ?? $query[$key] ?? null;
	}//end namedInQuery()

	/**
	 * The paginated multi-table answer for a query that names several registers or schemas.
	 *
	 * @param array<string,mixed> $query         The search query.
	 * @param bool                $_rbac         Whether RBAC applies.
	 * @param bool                $_multitenancy Whether multitenancy applies.
	 *
	 * @return array<string,mixed> The page, with `results` and `total`.
	 */
	private function severalTablesPage(array $query, bool $_rbac, bool $_multitenancy): array {
		return $this->searchObjectsPaginatedMultiSchema(
			search: (new MultiSchemaSearch(
				searchQuery: $query,
				countQuery: $query,
				registerIds: $this->identifierList(value: $this->namedInQuery(query: $query, key: 'register')),
				schemaIds: $this->identifierList(value: $this->namedInQuery(query: $query, key: 'schema'))
			))->securedBy(rbac: $_rbac, multitenancy: $_multitenancy)
		);
	}//end severalTablesPage()

	/**
	 * The query narrowed to the given ids, within any `_ids` it already carries.
	 *
	 * @param array      $query The search query.
	 * @param array|null $ids   The ids to keep, or null for no narrowing.
	 *
	 * @return array The query.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-of-selected-ids-holds-only-those-objects
	 */
	private function narrowedToIds(array $query, ?array $ids): array {
		if ($ids === null) {
			return $query;
		}

		$given = ($query['_ids'] ?? null);
		if (is_array($given) === true) {
			$ids = array_intersect($given, $ids);
		}

		$query['_ids'] = array_values($ids);

		return $query;
	}//end narrowedToIds()

	/**
	 * Whether a given id list left nothing to select.
	 *
	 * @param array      $query The narrowed search query.
	 * @param array|null $ids   The ids the caller gave, or null for none.
	 *
	 * @return bool True when no row can match.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-of-selected-ids-holds-only-those-objects
	 */
	private function selectsNothing(array $query, ?array $ids): bool {
		return ($ids !== null && $query['_ids'] === []);
	}//end selectsNothing()

	/**
	 * The query narrowed to the objects that use the given object.
	 *
	 * A relation the query already asks for stays: the objects have to use both.
	 *
	 * @param array       $query The search query.
	 * @param string|null $uses  The object they have to use, or null or empty for no narrowing.
	 *
	 * @return array The query.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function narrowedToUses(array $query, ?string $uses): array {
		if ($uses === null || $uses === '') {
			return $query;
		}

		$query['_relations_contains'] = $this->relationsContainingUses(existing: ($query['_relations_contains'] ?? []), uses: $uses);

		return $query;
	}//end narrowedToUses()

	/**
	 * The `_relations_contains` value once a `uses` uuid is added to the ones already asked for.
	 *
	 * @param mixed  $existing The relation uuids already in the query.
	 * @param string $uses     The `uses` uuid.
	 *
	 * @return array|string The uuid alone, or the list of every distinct uuid.
	 */
	private function relationsContainingUses(mixed $existing, string $uses): array|string {
		$relations = array_unique([...(array)$existing, $uses]);

		if (count($relations) > 1) {
			return array_values($relations);
		}

		return $uses;
	}//end relationsContainingUses()

	/**
	 * Count search objects.
	 *
	 * @param array $query Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool $_rbac Apply RBAC
	 * @param bool $_multitenancy Apply multitenancy
	 * @param array|null $ids Specific IDs
	 * @param string|null $uses Uses filter
	 *
	 * @return int Object count
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-of-selected-ids-holds-only-those-objects
	 *
	 * @deprecated Since this release; removed in the next major. Call MagicMapper::countBy() with a MagicSearchRequest instead.
	 */
	#[\Override]
	public function countSearchObjects(
		array $query = [],
		?string $_activeOrgUuid = null,
		bool $_rbac = true,
		bool $_multitenancy = true,
		?array $ids = null,
		?string $uses = null,
	): int {
		return $this->countBy(search: new MagicSearchRequest(query: $query, ids: $ids, uses: $uses), _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end countSearchObjects()

	/**
	 * Count the objects a search matches (see countSearchObjects()).
	 *
	 * @param MagicSearchRequest $search        The search parameters and the ids and relation to narrow to.
	 * @param bool               $_rbac         Whether to apply RBAC checks.
	 * @param bool               $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return int The count.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	#[\Override]
	public function countBy(MagicSearchRequest $search, bool $_rbac=true, bool $_multitenancy=true): int {
		$query = $this->preparedQuery(search: $search);
		if ($query === null) {
			return 0;
		}

		// Same array collapse as searchObjects(): a count that silently answered
		// for register 1 is the same defect wearing a different return type.
		$registerRaw = $this->namedInQuery(query: $query, key: 'register');
		$schemaRaw   = $this->namedInQuery(query: $query, key: 'schema');
		if ($this->namesSeveral(registerRaw: $registerRaw, schemaRaw: $schemaRaw) === true) {
			return (int)($this->severalTablesPage(query: $query, _rbac: $_rbac, _multitenancy: $_multitenancy)['total'] ?? 0);
		}

		return $this->countSoleTable(query: $query);
	}//end countBy()

	/**
	 * Count in the one register+schema table a query names; 0 when it names none or cannot be resolved.
	 *
	 * Fail loud (design intent): a filter on an encrypted property, or a refused
	 * `_where` tree, is rethrown, never degraded to a silent count of 0.
	 *
	 * @param array<string,mixed> $query The search query.
	 *
	 * @return int The count.
	 */
	private function countSoleTable(array $query): int {
		$refs = $this->soleRefs(query: $query);
		if ($refs === null) {
			return 0;
		}

		try {
			$table = $this->soleTable(registerId: $refs[0], schemaId: $refs[1]);
			return $this->countObjectsInRegisterSchemaTable(query: $query, register: $table->register, schema: $table->schema);
		} catch (EncryptedFieldFilterException | ConditionGroupException | UntranslatableCalculationException $e) {
			throw $e;
		} catch (\Exception $e) {
			return $this->unresolvedCount(error: $e);
		}
	}//end countSoleTable()

	/**
	 * Log that a count's register/schema could not be resolved and answer 0.
	 *
	 * @param \Exception $error The resolution failure.
	 *
	 * @return int Always 0.
	 */
	private function unresolvedCount(\Exception $error): int {
		$this->logger->warning(
			message: '[MagicMapper] Failed to resolve register/schema for count',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
		return 0;
	}//end unresolvedCount()

	/**
	 * Count all objects with optional filtering.
	 *
	 * @param array|null $_filters Filters
	 * @param Schema|null $schema Schema filter
	 * @param Register|null $register Register filter
	 *
	 * @return int Object count
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	#[\Override]
	public function countAll(array|null $_filters = null, Schema|null $schema = null, Register|null $register = null): int {
		// If register+schema context provided, count in the specific table.
		if ($register !== null && $schema !== null) {
			return $this->countObjectsInRegisterSchemaTable(
				query: $_filters ?? [],
				register: $register,
				schema: $schema
			);
		}

		return $this->countInPairs(pairs: $this->pairsInScope(register: $register, schema: $schema), filters: ($_filters ?? []));
	}//end countAll()

	/**
	 * Count the rows with no organisation in every table of a schema that match the filters.
	 *
	 * Ignores RBAC and any active organisation context; see MagicSearchHandler::countOrganisationless().
	 *
	 * @param array  $filters The filters.
	 * @param Schema $schema  The schema.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	public function countOrganisationless(array $filters, Schema $schema): int {
		$total = 0;
		foreach ($this->pairsInScope(register: null, schema: $schema) as $pair) {
			$total += $this->organisationlessPairCount(pair: $pair, filters: $filters);
		}

		return $total;
	}//end countOrganisationless()

	/**
	 * The organisation-less count of one register and schema pair; 0 when either is gone or has no table.
	 *
	 * @param array $pair    The register and schema ids
	 * @param array $filters The filters
	 *
	 * @return int
	 */
	private function organisationlessPairCount(array $pair, array $filters): int {
		$live = $this->livePair(pair: $pair);
		if ($live === null) {
			return 0;
		}

		$target = $this->resolveCountTable(register: $live['register'], schema: $live['schema']);
		if ($target === null) {
			return 0;
		}

		return $this->slots()->searchHandler->countOrganisationless(
			query: $filters,
			tableSearch: $this->tableSearchOf(live: $live, tableName: $target->tableName)
		);
	}//end organisationlessPairCount()

	/**
	 * A table search for a live register and schema pair.
	 *
	 * @param array  $live      The register and schema
	 * @param string $tableName The table name
	 *
	 * @return TableSearch
	 */
	private function tableSearchOf(array $live, string $tableName): TableSearch {
		return new TableSearch(
			table: new RegisterSchema(register: $live['register'], schema: $live['schema']),
			tableName: $tableName
		);
	}//end tableSearchOf()

	/**
	 * The register and schema of a pair of ids, or null when either no longer exists.
	 *
	 * @param array $pair The register and schema ids
	 *
	 * @return array<string, mixed>|null
	 */
	private function livePair(array $pair): ?array {
		try {
			return [
				'register' => $this->registerMapper->find($pair['registerId'], _multitenancy: false, _rbac: false),
				'schema'   => $this->schemaMapper->find($pair['schemaId'], _multitenancy: false, _rbac: false),
			];
		} catch (\Exception $e) {
			return null;
		}
	}//end livePair()

	/**
	 * The register+schema pairs of every magic table, narrowed to a register and a schema when given.
	 *
	 * @param Register|null $register Register filter.
	 * @param Schema|null   $schema   Schema filter.
	 *
	 * @return array<int, array{registerId: int|string, schemaId: int|string}> The pairs.
	 */
	private function pairsInScope(?Register $register, ?Schema $schema): array {
		return array_values(
			array_filter(
				$this->getAllRegisterSchemaPairs(),
				static fn (array $pair): bool => self::pairInRegister(pair: $pair, register: $register)
					&& self::pairInSchema(pair: $pair, schema: $schema)
			)
		);
	}//end pairsInScope()

	/**
	 * Whether a register+schema pair belongs to the register, or any register when none is given.
	 *
	 * @param array{registerId: int|string, schemaId: int|string} $pair     The pair.
	 * @param Register|null                                       $register Register filter.
	 *
	 * @return bool
	 */
	private static function pairInRegister(array $pair, ?Register $register): bool {
		return $register === null || (int)$pair['registerId'] === $register->getId();
	}//end pairInRegister()

	/**
	 * Whether a register+schema pair belongs to the schema, or any schema when none is given.
	 *
	 * @param array{registerId: int|string, schemaId: int|string} $pair   The pair.
	 * @param Schema|null                                         $schema Schema filter.
	 *
	 * @return bool
	 */
	private static function pairInSchema(array $pair, ?Schema $schema): bool {
		return $schema === null || (int)$pair['schemaId'] === $schema->getId();
	}//end pairInSchema()

	/**
	 * The sum of the counts in each pair's table; a table that cannot be counted is skipped.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs   The pairs.
	 * @param array                                                           $filters The filters.
	 *
	 * @return int The total.
	 */
	private function countInPairs(array $pairs, array $filters): int {
		$total = 0;
		foreach ($pairs as $pair) {
			try {
				$pairRegister = $this->registerMapper->find($pair['registerId'], _multitenancy: false, _rbac: false);
				$pairSchema = $this->schemaMapper->find($pair['schemaId'], _multitenancy: false, _rbac: false);

				$total += $this->countObjectsInRegisterSchemaTable(query: $filters, register: $pairRegister, schema: $pairSchema);
			} catch (\Exception $e) {
				// Skip.
			}
		}

		return $total;
	}//end countInPairs()

	/**
	 * Get query builder instance.
	 *
	 * @return IQueryBuilder Query builder instance
	 */
	#[\Override]
	public function getQueryBuilder(): IQueryBuilder {
		return $this->db->getQueryBuilder();
	}//end getQueryBuilder()

	/**
	 * Get max allowed packet size.
	 *
	 * @return int Max packet size
	 */
	#[\Override]
	public function getMaxAllowedPacketSize(): int {
		// `SHOW VARIABLES` is a MySQL-ism. On PostgreSQL the statement is a
		// syntax error — and although the exception is swallowed here, a
		// failed statement inside an OPEN TRANSACTION aborts the whole
		// transaction on postgres (SQLSTATE 25P02: "current transaction is
		// aborted"), breaking any caller that wraps a save in a transaction
		// (e.g. the ADR-051 handoff engine). Only probe on MySQL/MariaDB.
		if ($this->db->getDatabaseProvider() !== \OCP\IDBConnection::PLATFORM_MYSQL) {
			return 16777216;
		}

		return $this->probedMaxPacketSize() ?? 16777216;
	}//end getMaxAllowedPacketSize()

	/**
	 * The `max_allowed_packet` variable of a MySQL/MariaDB server, or null when it cannot be read.
	 *
	 * @return int|null
	 */
	private function probedMaxPacketSize(): ?int {
		try {
			$row = $this->db->executeQuery("SHOW VARIABLES LIKE 'max_allowed_packet'")->fetch();
			if ($row !== false && isset($row['Value']) === true) {
				return (int)$row['Value'];
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to get max_allowed_packet',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end probedMaxPacketSize()

	/**
	 * Optimized paginated search that loads register/schema once and performs both search and count.
	 *
	 * @param array $searchQuery Query for search (with _limit, _offset).
	 * @param array $countQuery Query for count (without pagination).
	 * @param string|null $_activeOrgUuid Active organization UUID.
	 * @param bool $_rbac Whether to apply RBAC.
	 * @param bool $_multitenancy Whether to apply multitenancy.
	 * @param array|null $ids Optional ID filter.
	 * @param string|null $uses Optional uses filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 *
	 * @deprecated Since this release; removed in the next major. Call MagicMapper::searchPaginatedBy() with a MagicPaginatedSearch instead.
	 */
	#[\Override]
	public function searchObjectsPaginated(
		array $searchQuery = [],
		array $countQuery = [],
		?string $_activeOrgUuid = null,
		bool $_rbac = true,
		bool $_multitenancy = true,
		?array $ids = null,
		?string $uses = null,
	): array {
		$search = new MagicPaginatedSearch(searchQuery: $searchQuery, countQuery: $countQuery, ids: $ids, uses: $uses);
		return $this->searchPaginatedBy(search: $search, _rbac: $_rbac, _multitenancy: $_multitenancy, _activeOrgUuid: $_activeOrgUuid);
	}//end searchObjectsPaginated()

	/**
	 * Paginated search that loads register/schema once and performs both search and count (see searchObjectsPaginated()).
	 *
	 * @param MagicPaginatedSearch $search         The page query, the count query and the ids and relation to narrow to.
	 * @param bool                 $_rbac          Whether to apply RBAC checks.
	 * @param bool                 $_multitenancy  Whether to apply multitenancy filtering.
	 * @param string|null          $_activeOrgUuid Active organization UUID.
	 *
	 * @return array<string, mixed>
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	#[\Override]
	public function searchPaginatedBy(MagicPaginatedSearch $search, bool $_rbac=true, bool $_multitenancy=true, ?string $_activeOrgUuid=null): array {
		$request = $this->paginatedRequest(
			search: $search,
			flags: ['activeOrgUuid' => $_activeOrgUuid, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy]
		);
		if ($this->selectsNothing(query: $request['search'], ids: $search->ids) === true) {
			return ['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []];
		}

		$scope = $this->paginatedSearchScope(searchQuery: $this->narrowedToIds(query: $search->searchQuery, ids: $search->ids));

		return ($this->searchMultiSchema(request: $request, scope: $scope)
			?? $this->searchSingleSchema(request: $request, scope: $scope)
			?? $this->searchUnresolvedScope(request: $request, scope: $scope));
	}//end searchPaginatedBy()

	/**
	 * The search request of a paginated search: both queries narrowed to its ids and relation, plus its flags.
	 *
	 * @param MagicPaginatedSearch $search The page query, the count query and the ids and relation to narrow to.
	 * @param array                $flags  The active organisation uuid, RBAC and multitenancy flags
	 *
	 * @return array<string, mixed>
	 */
	private function paginatedRequest(MagicPaginatedSearch $search, array $flags): array {
		$ids  = $search->ids;
		$uses = $search->uses;

		return [
			'search'        => $this->narrowedToUses(query: $this->narrowedToIds(query: $search->searchQuery, ids: $ids), uses: $uses),
			'count'         => $this->narrowedToUses(query: $this->narrowedToIds(query: $search->countQuery, ids: $ids), uses: $uses),
			'activeOrgUuid' => $flags['activeOrgUuid'],
			'rbac'          => $flags['rbac'],
			'multitenancy'  => $flags['multitenancy'],
			'ids'           => $ids,
			'uses'          => $uses,
		];
	}//end paginatedRequest()

	/**
	 * A search that resolved no register and schema: given ids or `uses` narrow
	 * a search of those, so alone they select nothing.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $scope   The search scope
	 *
	 * @return array<string, mixed>
	 */
	private function searchUnresolvedScope(array $request, array $scope): array {
		if ($request['ids'] !== null || ($request['uses'] ?? '') !== '') {
			return ['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []];
		}

		return $this->searchWithoutSchema(request: $request, scope: $scope);
	}//end searchUnresolvedScope()

	/**
	 * A multi-schema search, or null when the scope does not name a set of schemas.
	 *
	 * Fires whenever a non-empty set of schema ids is given, even with NO register
	 * filter. The unified-search provider passes a searchable-schema set and no
	 * register; previously that fell through to the (empty) central table and returned
	 * nothing. Without a register filter the register list is left empty and
	 * searchObjectsPaginatedMultiSchema() resolves each schema's owning register.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $scope   The search scope
	 *
	 * @return array<string, mixed>|null
	 */
	private function searchMultiSchema(array $request, array $scope): ?array {
		if ($scope['schemaId'] !== null || is_array($scope['schemaIds']) === false || count($scope['schemaIds']) === 0) {
			return null;
		}

		return $this->searchObjectsPaginatedMultiSchema(
			search: (new MultiSchemaSearch(
				searchQuery: $request['search'],
				countQuery: $request['count'],
				registerIds: $this->multiSchemaRegisterIds(scope: $scope),
				schemaIds: $scope['schemaIds']
			))->securedBy(rbac: $request['rbac'], multitenancy: $request['multitenancy'])
		);
	}//end searchMultiSchema()

	/**
	 * The register and schema filters of a paginated search, from `@self`, `_` or plain keys.
	 *
	 * A schema given as a list in `@self.schema` is a multi-schema search.
	 *
	 * @param array $searchQuery The search query
	 *
	 * @return array{registerId: mixed, schemaId: mixed, schemaIds: mixed, registerIds: mixed}
	 */
	private function paginatedSearchScope(array $searchQuery): array {
		$schemaId  = $this->scopeValue(query: $searchQuery, key: 'schema', fallbacks: ['_schema', 'schema']);
		$schemaIds = $this->scopeValue(query: $searchQuery, key: 'schemas', fallbacks: ['_schemas']);
		if (is_array($schemaId) === true && count($schemaId) > 0) {
			$schemaIds = $schemaId;
			$schemaId  = null;
		}

		return [
			'registerId'  => $this->scopeValue(query: $searchQuery, key: 'register', fallbacks: ['_register', 'register']),
			'schemaId'    => $schemaId,
			'schemaIds'   => $schemaIds,
			'registerIds' => $this->scopeValue(query: $searchQuery, key: 'registers', fallbacks: ['_registers']),
		];
	}//end paginatedSearchScope()

	/**
	 * A scope value of a search query: its `@self` entry, else the first fallback key it carries.
	 *
	 * @param array<string, mixed> $query     The search query.
	 * @param string               $key       The key inside `@self`.
	 * @param array<int, string>   $fallbacks The top-level keys to try next, in order.
	 *
	 * @return mixed The value, or null when none is set.
	 */
	private function scopeValue(array $query, string $key, array $fallbacks): mixed {
		$value = ($query['@self'][$key] ?? null);
		foreach ($fallbacks as $fallback) {
			$value ??= ($query[$fallback] ?? null);
		}

		return $value;
	}//end scopeValue()

	/**
	 * The registers a multi-schema search is limited to: the register list, else the
	 * single register, else none (each schema's owning register is then looked up).
	 *
	 * @param array $scope The search scope
	 *
	 * @return int[]
	 */
	private function multiSchemaRegisterIds(array $scope): array {
		if (is_array($scope['registerIds']) === true && count($scope['registerIds']) > 0) {
			return array_map('intval', $scope['registerIds']);
		}

		if ($scope['registerId'] !== null) {
			return [(int)$scope['registerId']];
		}

		return [];
	}//end multiSchemaRegisterIds()

	/**
	 * Search and count one register and schema table, or null when the scope does not name both.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $scope   The search scope
	 *
	 * @return array<string, mixed>|null
	 */
	private function searchSingleSchema(array $request, array $scope): ?array {
		if ($scope['registerId'] === null || $scope['schemaId'] === null) {
			return null;
		}

		$pair = $this->resolvedScopePair(scope: $scope);
		if ($pair === null) {
			return null;
		}

		return $this->searchRegisterSchemaPage(request: $request, pair: $pair);
	}//end searchSingleSchema()

	/**
	 * The register and schema a scope names, both serialised for the response, or null when either is unknown.
	 *
	 * @param array $scope The search scope
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolvedScopePair(array $scope): ?array {
		try {
			$register = $this->registerMapper->find((int)$scope['registerId'], _multitenancy: false, _rbac: false);
			$schema   = $this->schemaMapper->find((int)$scope['schemaId'], _multitenancy: false, _rbac: false);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to resolve register/schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}

		return $this->serialisedPair(register: $register, schema: $schema);
	}//end resolvedScopePair()

	/**
	 * A register and schema with both serialised for the response.
	 *
	 * @param \OCA\OpenRegister\Db\Register $register The register
	 * @param \OCA\OpenRegister\Db\Schema   $schema   The schema
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedPair(Register $register, Schema $schema): array {
		return [
			'register'  => $register,
			'schema'    => $schema,
			'registers' => [$register->getId() => $register->jsonSerialize()],
			'schemas'   => [$schema->getId() => $schema->jsonSerialize()],
		];
	}//end serialisedPair()

	/**
	 * One page of a register and schema table with its total, both timed.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $pair    The register and schema, and both serialised for the response
	 *
	 * @return array<string, mixed>
	 */
	private function searchRegisterSchemaPage(array $request, array $pair): array {
		return $this->pageAnswer(pair: $pair, timed: $this->timedPage(request: $request, pair: $pair));
	}//end searchRegisterSchemaPage()

	/**
	 * Search and count one register and schema table, each timed.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $pair    The register and schema, and both serialised for the response
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function timedPage(array $request, array $pair): array {
		$flags = ['_rbac' => $request['rbac'], '_multitenancy' => $request['multitenancy']];

		return [
			'search' => $this->timedMilliseconds(
				work: fn() => $this->searchObjectsInRegisterSchemaTable(
					table: new RegisterSchema(register: $pair['register'], schema: $pair['schema']),
					query: array_replace($request['search'], $flags)
				)
			),
			'count'  => $this->timedMilliseconds(
				work: fn() => $this->countPageObjects(pair: $pair, query: array_replace($request['count'], $flags))
			),
		];
	}//end timedPage()

	/**
	 * Count the objects of one register and schema table.
	 *
	 * @param array $pair  The register and schema, and both serialised for the response
	 * @param array $query The count query with its flags
	 *
	 * @return int
	 */
	private function countPageObjects(array $pair, array $query): int {
		return $this->countObjectsInRegisterSchemaTable(
			query: $query,
			register: $pair['register'],
			schema: $pair['schema']
		);
	}//end countPageObjects()

	/**
	 * The response of one timed page: results, total, the serialised pair and both timings.
	 *
	 * @param array $pair  The register and schema, and both serialised for the response
	 * @param array $timed The timed search and count, each with its value and milliseconds
	 *
	 * @return array<string, mixed>
	 */
	private function pageAnswer(array $pair, array $timed): array {
		return [
			'results' => $timed['search']['value'],
			'total' => $timed['count']['value'],
			'registers' => $pair['registers'],
			'schemas' => $pair['schemas'],
			'ignoredFilters' => $this->getIgnoredFilters(),
			'metrics' => [
				'search_ms' => $timed['search']['ms'],
				'count_ms' => $timed['count']['ms'],
			],
		];
	}//end pageAnswer()

	/**
	 * Run a piece of work and report its result with its duration in milliseconds.
	 *
	 * @param callable $work The work to run
	 *
	 * @return array{value: mixed, ms: float}
	 */
	private function timedMilliseconds(callable $work): array {
		$start = microtime(true);
		$value = $work();

		return ['value' => $value, 'ms' => round((microtime(true) - $start) * 1000.0, 2)];
	}//end timedMilliseconds()

	/**
	 * A search without a resolved register and schema: by ids, by relation, or by text
	 * across every table; an empty answer and a warning otherwise.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $scope   The search scope
	 *
	 * @return array<string, mixed>
	 */
	private function searchWithoutSchema(array $request, array $scope): array {
		$queryIds = ($request['search']['_ids'] ?? null);
		if (is_array($queryIds) === true && count($queryIds) > 0) {
			return $this->searchByIds(request: $request, queryIds: $queryIds);
		}

		$answer = $this->unscopedAnswer(request: $request, scope: $scope);
		if ($answer !== null) {
			return $answer;
		}

		return $this->emptySearchWithoutContext();
	}//end searchWithoutSchema()

	/**
	 * The relation or text search across every table, when the scope names neither a register nor a schema.
	 *
	 * @param array $request The search request: queries and flags
	 * @param array $scope   The search scope
	 *
	 * @return array<string, mixed>|null The answer, or null when the scope names a register or schema or the request names neither
	 *     a relation nor a term.
	 */
	private function unscopedAnswer(array $request, array $scope): ?array {
		if ($scope['registerId'] !== null || $scope['schemaId'] !== null) {
			return null;
		}

		return $this->searchUnscoped(request: $request);
	}//end unscopedAnswer()

	/**
	 * The empty answer to a search that names no register, schema, ids, relation or term; logs a warning.
	 *
	 * @return array<string, mixed>
	 */
	private function emptySearchWithoutContext(): array {
		$this->logger->warning(
			message: '[MagicMapper] searchObjectsPaginated() called without register/schema context',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return ['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []];
	}//end emptySearchWithoutContext()

	/**
	 * Answer a search by object ids across every magic table the caller may read.
	 *
	 * @param array $request  The search request: queries and flags
	 * @param array $queryIds The ids to look up
	 *
	 * @return array<string, mixed>
	 */
	private function searchByIds(array $request, array $queryIds): array {
		$pairs = $this->tablesOfRows(rows: $this->findMultipleAcrossAllMagicTables(uuids: $queryIds, includeDeleted: false));
		return $this->searchTables(pairs: $this->purposeReadableTables(pairs: $pairs, request: $request), request: $request);
	}//end searchByIds()

	/**
	 * Answer a search that has no register or schema scope: by relation, or by text across every table.
	 *
	 * @param array $request The search request: queries and flags
	 *
	 * @return array<string, mixed>|null The answer, or null when the request names neither a relation nor a term.
	 */
	private function searchUnscoped(array $request): ?array {
		$relationsContains = ($request['search']['_relations_contains'] ?? null);
		if ($this->isNonEmptyKey(value: $relationsContains) === true) {
			return $this->searchRelatedTables(request: $request, uuid: $relationsContains);
		}

		return $this->searchUnscopedByTerm(request: $request);
	}//end searchUnscoped()

	/**
	 * Search the tables that hold a row relating to a uuid, as far as the caller may read them.
	 *
	 * @param array  $request The search request.
	 * @param string $uuid    The related uuid.
	 *
	 * @return array The search answer.
	 */
	private function searchRelatedTables(array $request, string $uuid): array {
		$relResults = $this->findByRelationAcrossAllMagicTables(uuid: $uuid, includeDeleted: false);
		$readable   = $this->purposeBoundTables()->readable(pairs: $this->tablesOfRows(rows: $relResults));

		return $this->searchTables(pairs: $readable, request: $request);
	}//end searchRelatedTables()

	/**
	 * Search every table for a text term, or null when the request has no usable term.
	 *
	 * @param array $request The search request.
	 *
	 * @return array|null The search answer, or null.
	 */
	private function searchUnscopedByTerm(array $request): ?array {
		if ($this->isNonBlankTerm(value: ($request['search']['_search'] ?? null)) === true) {
			return $this->searchObjectsGloballyBySearch(request: $request);
		}

		return null;
	}//end searchUnscopedByTerm()

	/**
	 * Whether a search value is a usable relation uuid: a non-empty string.
	 *
	 * @param mixed $value The `_relations_contains` value.
	 *
	 * @return bool True when it is a string that is not empty.
	 */
	private function isNonEmptyKey(mixed $value): bool {
		return is_string($value) === true && empty($value) === false;
	}//end isNonEmptyKey()

	/**
	 * Whether a search value is a usable text term: a string with something other than whitespace.
	 *
	 * @param mixed $value The `_search` value.
	 *
	 * @return bool True when it is a non-blank string.
	 */
	private function isNonBlankTerm(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isNonBlankTerm()

	/**
	 * Extract integer schema ids from a register's `schemas` membership list.
	 *
	 * The list may hold ids by value or by key, as ints or numeric strings;
	 * this normalises all forms to a flat list of distinct integer ids.
	 *
	 * @param array $registerSchemas The register's getSchemas()/decoded schemas array.
	 *
	 * @return int[] Distinct integer schema ids.
	 */
	private function extractSchemaIds(array $registerSchemas): array {
		// A plain list (`[4306, 4307]`) carries ids by VALUE; its integer keys
		// are positional, not ids. An id-keyed map (`{4310: "Pet"}`) carries
		// ids by KEY. Only consider keys for the map shape so a list of
		// non-numeric values can never inject positional indices as schema ids.
		$isList = array_is_list($registerSchemas);
		$ids    = [];
		foreach ($registerSchemas as $schemaKey => $schemaValue) {
			$candidates = [$schemaKey, $schemaValue];
			if ($isList === true) {
				$candidates = [$schemaValue];
			}

			foreach (array_filter($candidates, fn (mixed $candidate): bool => $this->isSchemaIdLike(candidate: $candidate)) as $candidate) {
				$ids[(int)$candidate] = true;
			}
		}

		return array_keys($ids);
	}//end extractSchemaIds()

	/**
	 * Whether a schema list entry is an integer or a numeric string, so it can be a schema id.
	 *
	 * @param mixed $candidate The list key or value
	 *
	 * @return bool
	 */
	private function isSchemaIdLike(mixed $candidate): bool {
		return is_int($candidate) === true || (is_string($candidate) === true && ctype_digit($candidate) === true);
	}//end isSchemaIdLike()

	/**
	 * Resolve which register owns each schema, and load those registers.
	 *
	 * A schema belongs to exactly one register, and the magic table is named
	 * after the pair. Pairing a schema with the wrong register asks a table
	 * that does not exist, which is what made cross-schema search answer
	 * nothing. A schema whose owning register cannot be resolved is left out of
	 * the map and skipped (logged) by the caller rather than guessed at.
	 *
	 * @param array $registerIds The register filter, or an empty array when the
	 *                           query names schemas only (unified search).
	 *
	 * @return array{registers: array, registersCache: array, schemaToRegisterId: array<int, int>}
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function resolveSchemaOwnership(array $registerIds): array {
		if (empty($registerIds) === false) {
			return $this->ownershipFromRegisters(registerIds: $registerIds);
		}

		return [
			'registers' => [],
			'registersCache' => [],
			'schemaToRegisterId' => $this->ownershipFromRegisterTable(),
		];
	}//end resolveSchemaOwnership()

	/**
	 * Load the filtered registers and map each of their schemas to its first owner.
	 *
	 * @param array $registerIds The register filter.
	 *
	 * @return array{registers: array, registersCache: array, schemaToRegisterId: array<int, int>}
	 */
	private function ownershipFromRegisters(array $registerIds): array {
		$ownership = ['registers' => [], 'registersCache' => [], 'schemaToRegisterId' => []];
		foreach ($registerIds as $regId) {
			$this->claimRegister(ownership: $ownership, regId: $regId);
		}

		return $ownership;
	}//end ownershipFromRegisters()

	/**
	 * Load one filtered register into the ownership map; a register that cannot be loaded is logged and skipped.
	 *
	 * @param array $ownership The ownership map being built, updated in place.
	 * @param mixed $regId     The register to load.
	 *
	 * @return void
	 */
	private function claimRegister(array &$ownership, mixed $regId): void {
		try {
			$register = $this->registerMapper->find($regId, _multitenancy: false, _rbac: false);
			$registerId = $register->getId();
			$ownership['registers'][$registerId] = $register;
			$ownership['registersCache'][$registerId] = $register->jsonSerialize();
			$schemaIds = $this->extractSchemaIds(registerSchemas: $register->getSchemas());
			// The first register that claims a schema keeps it.
			$ownership['schemaToRegisterId'] += array_fill_keys($schemaIds, $registerId);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to find register for multi-schema search',
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $regId, 'error' => $e->getMessage()]
			);
		}
	}//end claimRegister()

	/**
	 * Map every schema any register lists to the first register that lists it.
	 *
	 * @return array<int, int> Schema id to owning register id; empty when the registers cannot be read.
	 */
	private function ownershipFromRegisterTable(): array {
		$schemaToRegisterId = [];
		try {
			$this->collectSchemaClaims(schemaToRegisterId: $schemaToRegisterId);
		} catch (\Throwable $e) {
			// What was collected before the failure is kept.
			$this->logger->warning(
				message: '[MagicMapper] Failed to build schema->register map for multi-schema search',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return $schemaToRegisterId;
	}//end ownershipFromRegisterTable()

	/**
	 * Read every register row and add the schemas it claims to the map.
	 *
	 * @param array<int, int> $schemaToRegisterId The map being built, updated in place.
	 *
	 * @return void
	 */
	private function collectSchemaClaims(array &$schemaToRegisterId): void {
		$rqb = $this->db->getQueryBuilder();
		$rqb->select('id', 'schemas')->from('openregister_registers');
		$res = $rqb->executeQuery();
		while (($row = $res->fetch()) !== false) {
			// The first register that claims a schema keeps it.
			$schemaToRegisterId += $this->schemaClaimsOfRow(row: $row);
		}

		$res->closeCursor();
	}//end collectSchemaClaims()

	/**
	 * The schemas one register row claims, each mapped to that register's id.
	 *
	 * @param array $row One row of openregister_registers (id, schemas).
	 *
	 * @return array<int, int> Schema id to the row's register id; empty when its schemas are not a JSON array.
	 */
	private function schemaClaimsOfRow(array $row): array {
		$schemas = json_decode((string)($row['schemas'] ?? '[]'), true);
		if (is_array($schemas) === false) {
			return [];
		}

		return array_fill_keys($this->extractSchemaIds(registerSchemas: $schemas), (int)$row['id']);
	}//end schemaClaimsOfRow()

	/**
	 * Search objects across multiple schemas using UNION queries.
	 *
	 * Each searched schema is paired with its REAL owning register, so the right
	 * magic table is targeted; a schema with no owning register is skipped (logged)
	 * rather than forced onto an unrelated register.
	 *
	 * @param MultiSchemaSearch $search The queries, scope and flags of the search.
	 *
	 * @return array{results: ObjectEntity[], total: int, registers: array, schemas: array}
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function searchObjectsPaginatedMultiSchema(MultiSchemaSearch $search): array {
		$this->adoptSchemaOwnership(search: $search);

		if (empty($search->schemaToRegisterId) === true) {
			return ['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []];
		}

		$this->addSchemasToMultiSchemaSearch(search: $search);
		$results = $this->runMultiSchemaSearch(search: $search);

		return $this->multiSchemaResult(search: $search, results: $results);
	}//end searchObjectsPaginatedMultiSchema()

	/**
	 * Shape the result of a multi-schema search.
	 *
	 * @param MultiSchemaSearch $search  The finished search.
	 * @param array             $results The result rows.
	 *
	 * @return array The result envelope.
	 */
	private function multiSchemaResult(MultiSchemaSearch $search, array $results): array {
		return [
			'results' => $results,
			'total' => $search->total,
			'registers' => $search->registersCache,
			'schemas' => $search->schemasCache,
			'ignoredFilters' => [],
			'source' => 'magic_mapper',
		];
	}//end multiSchemaResult()

	/**
	 * Preload and add every searched schema's table to a multi-schema search.
	 *
	 * @param MultiSchemaSearch $search The search.
	 *
	 * @return void
	 */
	private function addSchemasToMultiSchemaSearch(MultiSchemaSearch $search): void {
		// One query each for every register and schema the loop below finds by id.
		$this->registerMapper->preloadUnfiltered(ids: array_values($search->schemaToRegisterId));
		$this->schemaMapper->preloadUnfiltered(ids: $search->schemaIds);

		foreach ($search->schemaIds as $schemaId) {
			$this->addSchemaToMultiSchemaSearch(search: $search, schemaId: $schemaId);
		}
	}//end addSchemasToMultiSchemaSearch()

	/**
	 * Read the register->schema membership into the search.
	 *
	 * With no register filter (unified search passes a searchable-schema set only)
	 * it is read with a DIRECT query, NOT registerMapper::findAll: findAll applies
	 * an organisation filter that can hide most schemas' owning registers and make
	 * cross-schema search return nothing.
	 *
	 * @param MultiSchemaSearch $search The search to fill.
	 *
	 * @return void
	 */
	private function adoptSchemaOwnership(MultiSchemaSearch $search): void {
		$ownership = $this->resolveSchemaOwnership(registerIds: $search->registerIds);
		$search->registers          = $ownership['registers'];
		$search->registersCache     = $ownership['registersCache'];
		$search->schemaToRegisterId = $ownership['schemaToRegisterId'];
	}//end adoptSchemaOwnership()

	/**
	 * Run the union search of a multi-schema search and record its total.
	 *
	 * A query that filters on properties is counted per table first: that count
	 * refuses a filter on an encrypted property before any search runs (see
	 * searchObjectsGloballyBySearch()). Otherwise the single-statement UNION
	 * counted its own total, or each table is counted afterwards.
	 *
	 * @param MultiSchemaSearch $search The search.
	 *
	 * @return array The result rows.
	 */
	private function runMultiSchemaSearch(MultiSchemaSearch $search): array {
		$countedFirst = self::filtersOnProperties(query: $search->countQuery);
		if ($countedFirst === true) {
			$search->total = $this->countMultiSchemaTables(search: $search);
		}

		$results = $this->unionMultiSchemaPairs(search: $search);

		if ($countedFirst === false) {
			$search->total = ($this->requestMemo()->unionRowTotal ?? $this->countMultiSchemaTables(search: $search));
		}

		return $results;
	}//end runMultiSchemaSearch()

	/**
	 * Run the UNION search over the register/schema pairs of a multi-schema search.
	 *
	 * @param MultiSchemaSearch $search The search.
	 *
	 * @return array The result rows.
	 */
	private function unionMultiSchemaPairs(MultiSchemaSearch $search): array {
		$this->requestMemo()->unionRowTotal = null;
		if (empty($search->pairs) === true) {
			return [];
		}

		return $this->searchAcrossMultipleTables(
			query: $search->withFlags(query: $search->searchQuery),
			registerSchemaPairs: $search->pairs
		);
	}//end unionMultiSchemaPairs()

	/**
	 * Add one schema's table to a multi-schema search.
	 *
	 * @param MultiSchemaSearch $search   The search.
	 * @param mixed             $schemaId The schema id as the caller gave it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 */
	private function addSchemaToMultiSchemaSearch(MultiSchemaSearch $search, mixed $schemaId): void {
		$schemaIdInt = (int)$schemaId;
		$register    = $this->owningRegisterForSchema(search: $search, schemaId: $schemaIdInt);
		if ($register === null) {
			$this->logger->debug(
				message: '[MagicMapper] Skipping schema with no resolvable owning register',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaIdInt]
			);
			return;
		}

		$this->addSchemaPair(search: $search, pair: ['register' => $register, 'schemaId' => $schemaIdInt]);
	}//end addSchemaToMultiSchemaSearch()

	/**
	 * Load a schema and add it with its register to a multi-schema search; warn when it cannot be loaded.
	 *
	 * @param MultiSchemaSearch $search The search, its pairs added
	 * @param array             $pair   The owning register and the schema id
	 *
	 * @return void
	 */
	private function addSchemaPair(MultiSchemaSearch $search, array $pair): void {
		try {
			$schema = $this->schemaMapper->find($pair['schemaId'], _multitenancy: false, _rbac: false);
			$search->schemasCache[$schema->getId()] = $schema->jsonSerialize();
			$search->pairs[] = ['register' => $pair['register'], 'schema' => $schema];
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to load schema for multi-schema search',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $pair['schemaId'], 'error' => $e->getMessage()]
			);
		}//end try
	}//end addSchemaPair()

	/**
	 * Sum the per-table counts of a multi-schema search.
	 *
	 * Used when the search did not count its own total (several batches, the
	 * sequential path, or an empty page).
	 *
	 * @param MultiSchemaSearch $search The search, its pairs added.
	 *
	 * @throws \OCA\OpenRegister\Exception\EncryptedFieldFilterException When a count filters on an encrypted field.
	 *
	 * @return int The total.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 */
	private function countMultiSchemaTables(MultiSchemaSearch $search): int {
		$total = 0;
		foreach ($search->pairs as $pair) {
			$total += $this->countMultiSchemaPair(search: $search, pair: $pair);
		}

		return $total;
	}//end countMultiSchemaTables()

	/**
	 * The count of one schema of a multi-schema search; 0 and a warning when the count fails.
	 *
	 * @param MultiSchemaSearch $search The search
	 * @param array             $pair   The register and schema
	 *
	 * @throws \OCA\OpenRegister\Exception\EncryptedFieldFilterException When a count filters on an encrypted field.
	 *
	 * @return int
	 */
	private function countMultiSchemaPair(MultiSchemaSearch $search, array $pair): int {
		try {
			return $this->countObjectsInRegisterSchemaTable(
				query: $this->schemaScopedCountQuery(search: $search, pair: $pair),
				register: $pair['register'],
				schema: $pair['schema']
			);
		} catch (EncryptedFieldFilterException | ConditionGroupException | UntranslatableCalculationException $e) {
			// Fail loud: never silently drop a schema from the total because its
			// count hit an encrypted-field filter or a refused `_where` tree.
			throw $e;
		} catch (\Exception $e) {
			$this->logMultiSchemaCountFailure(pair: $pair, error: $e);
		}

		return 0;
	}//end countMultiSchemaPair()

	/**
	 * Warn that the count of one schema of a multi-schema search failed.
	 *
	 * @param array      $pair  The register and schema
	 * @param \Exception $error The failure
	 *
	 * @return void
	 */
	private function logMultiSchemaCountFailure(array $pair, \Exception $error): void {
		$this->logger->warning(
			message: '[MagicMapper] Failed to count a schema of a multi-schema search',
			context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $pair['schema']->getId(), 'error' => $error->getMessage()]
		);
	}//end logMultiSchemaCountFailure()

	/**
	 * The count query of a multi-schema search scoped to one of its schemas.
	 *
	 * Re-applying a large `@self.schema` allow-list as an IN() on each single-table count is
	 * redundant and trips the database's 1000-element IN-list cap.
	 *
	 * @param MultiSchemaSearch $search The search
	 * @param array             $pair   The register and schema
	 *
	 * @return array<string, mixed>
	 */
	private function schemaScopedCountQuery(MultiSchemaSearch $search, array $pair): array {
		$countQuery = $search->withFlags(query: $search->countQuery);
		$countQuery['@self']['schema'] = $pair['schema']->getId();

		return $countQuery;
	}//end schemaScopedCountQuery()

	/**
	 * The owning register of a schema, loaded on first use.
	 *
	 * The lookup runs with _multitenancy:false so it resolves regardless of the active
	 * organisation; a register that fails to load is logged and answers null.
	 *
	 * @param MultiSchemaSearch $search   The search.
	 * @param int               $schemaId The schema id.
	 *
	 * @return Register|null The owning register, or null when it cannot be resolved.
	 */
	private function owningRegisterForSchema(MultiSchemaSearch $search, int $schemaId): ?Register {
		$registerId = ($search->schemaToRegisterId[$schemaId] ?? null);
		if ($registerId === null) {
			return null;
		}

		$this->ensureOwningRegisterLoaded(search: $search, registerId: $registerId);

		return ($search->registers[$registerId] ?? null);
	}//end owningRegisterForSchema()

	/**
	 * Load the owning register into the search's cache unless it is already there.
	 *
	 * @param MultiSchemaSearch $search     The search.
	 * @param mixed             $registerId The owning register id.
	 *
	 * @return void
	 */
	private function ensureOwningRegisterLoaded(MultiSchemaSearch $search, mixed $registerId): void {
		if (isset($search->registers[$registerId]) === false) {
			$this->loadOwningRegister(search: $search, registerId: $registerId);
		}
	}//end ensureOwningRegisterLoaded()

	/**
	 * Load the owning register of a multi-schema search into its caches; warn when it cannot be loaded.
	 *
	 * @param MultiSchemaSearch $search     The search
	 * @param mixed             $registerId The register id
	 *
	 * @return void
	 */
	private function loadOwningRegister(MultiSchemaSearch $search, mixed $registerId): void {
		try {
			$register = $this->registerMapper->find($registerId, _multitenancy: false, _rbac: false);
			$search->registers[$register->getId()]      = $register;
			$search->registersCache[$register->getId()] = $register->jsonSerialize();
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to load owning register for multi-schema search',
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $registerId, 'error' => $e->getMessage()]
			);
		}
	}//end loadOwningRegister()

	/**
	 * The search, run on the tables that hold the rows a cross-table scan found.
	 *
	 * A cross-table scan applies no read rules, so its rows only name the
	 * tables; the answer comes from the search of those tables.
	 *
	 * @param array $pairs   The register and schema of each table.
	 * @param array $request The search request: queries and flags
	 *
	 * @return array{results: array, total: int, registers: array, schemas: array}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	private function searchTables(array $pairs, array $request): array {
		$query   = self::tableQuery(request: $request);
		$results = $this->searchAcrossMultipleTables(query: $query, registerSchemaPairs: $pairs);

		return [
			'results' => $results,
			'total'   => $this->countAcrossMultipleTables(query: $query, registerSchemaPairs: $pairs),
		] + $this->serialisedTablesOfPage(results: $results, pairs: $pairs);
	}//end searchTables()

	/**
	 * The query of a table search, with the request's read rules.
	 *
	 * @param array $request The search request: queries and flags
	 *
	 * @return array The query.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	private static function tableQuery(array $request): array {
		return array_replace($request['search'], ['_rbac' => $request['rbac'], '_multitenancy' => $request['multitenancy']]);
	}//end tableQuery()

	/**
	 * The tables a search by ids may run on.
	 *
	 * A table that asks for a purpose the request does not carry refuses the
	 * search only when the caller may read one of the rows in it. A row the
	 * caller may not read answers as a missing row does.
	 *
	 * @param array $pairs   The register and schema of each table.
	 * @param array $request The search request: queries and flags
	 *
	 * @return array The tables the search may run on.
	 *
	 * @throws \OCA\OpenRegister\Service\Audit\PurposeRefusedException When the caller may read a row in a table that refuses.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function purposeReadableTables(array $pairs, array $request): array {
		$tables = $this->purposeBoundTables();
		$query  = self::tableQuery(request: $request);
		foreach ($tables->unreadable(pairs: $pairs) as $pair) {
			if ($this->countAcrossMultipleTables(query: $query, registerSchemaPairs: [$pair]) > 0) {
				$tables->refuseUnbound(pairs: [$pair]);
			}
		}

		return $tables->readable(pairs: $pairs);
	}//end purposeReadableTables()

	/**
	 * The purpose rule of each table, for a search that finds its own tables.
	 *
	 * @return PurposeBoundTables
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function purposeBoundTables(): PurposeBoundTables {
		return new PurposeBoundTables(guard: $this->container->get(ReadPurposeGuardInterface::class));
	}//end purposeBoundTables()

	/**
	 * The register and schema of every table the rows come from, each table once.
	 *
	 * @param ObjectEntity[] $rows The rows.
	 *
	 * @return list<array{register: Register, schema: Schema}> The pairs.
	 */
	private function tablesOfRows(array $rows): array {
		$pairs = [];
		foreach ($rows as $row) {
			$table = $row->getRegister().'_'.$row->getSchema();
			if (array_key_exists($table, $pairs) === false) {
				$pairs[$table] = $this->tableOfRow(row: $row);
			}
		}

		return array_values(array_filter($pairs));
	}//end tablesOfRows()

	/**
	 * The register and schema of a row, or null when one of them is gone.
	 *
	 * @param ObjectEntity $row The row.
	 *
	 * @return array{register: Register, schema: Schema}|null The pair.
	 */
	private function tableOfRow(ObjectEntity $row): ?array {
		try {
			return [
				'register' => $this->registerMapper->find((int)$row->getRegister(), _multitenancy: false, _rbac: false),
				'schema'   => $this->schemaMapper->find((int)$row->getSchema(), _multitenancy: false, _rbac: false),
			];
		} catch (\Exception $e) {
			return null;
		}
	}//end tableOfRow()

	/**
	 * The serialised registers and schemas of the rows on a page, and no others.
	 *
	 * @param array $results The page.
	 * @param array $pairs   The searched tables.
	 *
	 * @return array{registers: array, schemas: array}
	 */
	private function serialisedTablesOfPage(array $results, array $pairs): array {
		$onPage = [];
		foreach ($results as $row) {
			$onPage[$row->getRegister().'_'.$row->getSchema()] = true;
		}

		$tables = ['registers' => [], 'schemas' => []];
		foreach ($pairs as $pair) {
			if (isset($onPage[$pair['register']->getId().'_'.$pair['schema']->getId()]) === true) {
				$tables['registers'][$pair['register']->getId()] = $pair['register']->jsonSerialize();
				$tables['schemas'][$pair['schema']->getId()]     = $pair['schema']->jsonSerialize();
			}
		}

		return $tables;
	}//end serialisedTablesOfPage()

	/**
	 * Search for objects across ALL magic tables using a text search term.
	 *
	 * Reads the search query (with `_search`), the count query and the RBAC and
	 * multitenancy flags from the search request; both queries carry the flags.
	 * A query without property filters takes its total from the search
	 * statement itself when it ran as one UNION and returned rows, else from
	 * one count statement across the tables. A query that filters on
	 * properties (or carries a `_where` tree) is counted per table first, as
	 * before: the per-table count is what refuses a filter on an encrypted
	 * property, and the raw UNION arms do not repeat that refusal.
	 *
	 * @param array $request The search request: `search`, `count`, `rbac`, `multitenancy`.
	 *
	 * @return array Search results with pagination info.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 */
	private function searchObjectsGloballyBySearch(array $request): array {
		$tables = $this->globallyReadableTables(query: $request['search']);
		if (empty($tables['pairs']) === true) {
			return $this->emptyGlobalSearch(tables: $tables);
		}

		return $this->globalSearchPage(request: $request, tables: $tables);
	}//end searchObjectsGloballyBySearch()

	/**
	 * The global text search result when no table is readable.
	 *
	 * @param array $tables The readable pairs, registers and schemas.
	 *
	 * @return array The empty result.
	 */
	private function emptyGlobalSearch(array $tables): array {
		return [
			'results' => [],
			'total' => 0,
			'registers' => $tables['registers'],
			'schemas' => $tables['schemas'],
			'@self' => ['source' => 'magic_mapper'],
		];
	}//end emptyGlobalSearch()

	/**
	 * One page of the global text search over the readable tables.
	 *
	 * @param array $request The search request: `search`, `count`, `rbac`, `multitenancy`.
	 * @param array $tables  The readable pairs, registers and schemas.
	 *
	 * @return array Search results with pagination info.
	 */
	private function globalSearchPage(array $request, array $tables): array {
		$flags      = ['_rbac' => $request['rbac'], '_multitenancy' => $request['multitenancy']];
		$countQuery = array_replace($request['count'], $flags);
		$total      = $this->perTableTotal(countQuery: $countQuery, pairs: $tables['pairs']);
		$this->requestMemo()->unionRowTotal = null;
		$results = $this->searchAcrossMultipleTables(query: array_replace($request['search'], $flags), registerSchemaPairs: $tables['pairs']);
		$total ??= ($this->requestMemo()->unionRowTotal
			?? $this->countAcrossMultipleTables(query: $countQuery, registerSchemaPairs: $tables['pairs']));

		return array_merge(['results' => $results, 'total' => $total], self::globalSearchScope(tables: $tables));
	}//end globalSearchPage()

	/**
	 * The part of a global search page that names what was searched: the registers and schemas,
	 * no ignored filters, and the magic mapper as the source.
	 *
	 * @param array $tables The resolved tables: `registers` and `schemas` as the page reports them.
	 *
	 * @return array{registers: mixed, schemas: mixed, ignoredFilters: array, '@self': array{source: string}}
	 */
	private static function globalSearchScope(array $tables): array {
		return [
			'registers' => $tables['registers'],
			'schemas' => $tables['schemas'],
			'ignoredFilters' => [],
			'@self' => ['source' => 'magic_mapper'],
		];
	}//end globalSearchScope()

	/**
	 * The per-table count a property filter needs, or null when nothing filters.
	 *
	 * Counted per table first: that count refuses a filter on an encrypted
	 * property before any search runs.
	 *
	 * @param array $countQuery The count query.
	 * @param array $pairs      The register/schema pairs.
	 *
	 * @return int|null The total, or null.
	 */
	private function perTableTotal(array $countQuery, array $pairs): ?int {
		if (self::filtersOnProperties(query: $countQuery) !== true) {
			return null;
		}

		return $this->countInTables(pairs: $pairs, countQuery: $countQuery);
	}//end perTableTotal()

	/**
	 * Whether a query filters on object properties: any key that is not
	 * `_`-prefixed or `@self`, or a `_where` tree.
	 *
	 * @param array $query The query.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-global-text-search-counts-its-total-in-one-statement
	 */
	private static function filtersOnProperties(array $query): bool {
		foreach (array_keys($query) as $key) {
			$key = (string)$key;
			if ($key === '_where' || ($key !== '@self' && str_starts_with($key, '_') === false)) {
				return true;
			}
		}

		return false;
	}//end filtersOnProperties()

	/**
	 * Sum the count query over the given register+schema tables, one count per table.
	 *
	 * @param list<array{register: Register, schema: Schema}> $pairs      The tables
	 * @param array                                           $countQuery The count query, flags included
	 *
	 * @return int
	 */
	private function countInTables(array $pairs, array $countQuery): int {
		$total = 0;
		foreach ($pairs as $pair) {
			$total += $this->countObjectsInRegisterSchemaTable(query: $countQuery, register: $pair['register'], schema: $pair['schema']);
		}

		return $total;
	}//end countInTables()

	/**
	 * Every register+schema table the purpose gate lets this request read, with its serialised register and schema.
	 *
	 * A pair whose register or schema cannot be loaded is skipped. The
	 * registers and schemas are loaded with one query each first.
	 *
	 * Tables without a single row are left out before anything is loaded when
	 * the query is a plain text search (see pairsWithRows()), so their
	 * registers and schemas are neither loaded nor listed in the response.
	 *
	 * @param array $query The search query, which decides whether empty tables may be left out.
	 *
	 * @return array{pairs: list<array{register: Register, schema: Schema}>, registers: array, schemas: array}
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-every-table-loads-its-registers-and-schemas-in-one-query-each
	 */
	private function globallyReadableTables(array $query=[]): array {
		$idPairs = $this->idPairsWithRows(query: $query, idPairs: $this->getAllRegisterSchemaPairs());
		$gate    = $this->purposeBoundTables();
		$found   = ['pairs' => [], 'registers' => [], 'schemas' => []];

		// One query each for every register and schema the loop below finds by id.
		$this->preloadPairEntities(idPairs: $idPairs);
		foreach ($idPairs as $idPair) {
			$table = $this->readableTableOf(idPair: $idPair, gate: $gate);
			if ($table === null) {
				continue;
			}

			$found = $this->withReadableTable(found: $found, idPair: $idPair, table: $table);
		}

		return $found;
	}//end globallyReadableTables()

	/**
	 * The id pairs of a plain text search whose tables hold at least one row.
	 *
	 * The id pairs come from the list of magic tables, so each names a table
	 * that exists. One `LIMIT 1` probe per table, all in one statement, says
	 * which hold rows; the others are left out before their registers and
	 * schemas are loaded. Queries with any key outside ROW_PROBE_SAFE_KEYS keep
	 * every pair, so a per-schema refusal still fires. A failed probe keeps
	 * every pair.
	 *
	 * @param array                                      $query   The search query.
	 * @param array<array{registerId: int, schemaId: int}> $idPairs The register/schema id pairs.
	 *
	 * @return array<array{registerId: int, schemaId: int}> The id pairs to load, in their order.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
	 */
	private function idPairsWithRows(array $query, array $idPairs): array {
		if (count($idPairs) < 2 || array_diff(array_map('strval', array_keys($query)), self::ROW_PROBE_SAFE_KEYS) !== []) {
			return $idPairs;
		}

		$tables  = $this->probeableTables(idPairs: $idPairs);
		$holding = null;
		if (count($tables) >= 2) {
			$holding = $this->tablesHoldingRowsOrNone(tables: $tables);
		}

		if ($holding === null) {
			return $idPairs;
		}

		$empty = array_filter($tables, static fn (string $table): bool => isset($holding[$table]) === false);
		return array_values(array_diff_key($idPairs, $empty));
	}//end idPairsWithRows()

	/**
	 * The magic table name of each id pair that a row probe can name, keyed by the pair's index.
	 *
	 * A table named by a hash (ids too long for the name) is not probed and keeps its pair.
	 *
	 * @param array<array{registerId: int, schemaId: int}> $idPairs The register/schema id pairs.
	 *
	 * @return array<int|string, string> The table names, keyed by the index of their pair.
	 */
	private function probeableTables(array $idPairs): array {
		$tables = [];
		foreach ($idPairs as $index => $idPair) {
			$table = self::TABLE_PREFIX . $idPair['registerId'] . '_' . $idPair['schemaId'];
			if (strlen($table) <= self::MAX_TABLE_NAME_LENGTH) {
				$tables[$index] = $table;
			}
		}

		return $tables;
	}//end probeableTables()

	/**
	 * Add one readable table to the globally readable set.
	 *
	 * @param array                 $found  The set so far.
	 * @param array<string,mixed>   $idPair The register and schema ids of the table.
	 * @param array<string,mixed>   $table  The loaded table.
	 *
	 * @return array The set with the table added.
	 */
	private function withReadableTable(array $found, array $idPair, array $table): array {
		$found['registers'][$idPair['registerId']] ??= $table['registerJson'];
		$found['schemas'][$idPair['schemaId']]     ??= $table['schemaJson'];
		$found['pairs'][] = ['register' => $table['register'], 'schema' => $table['schema']];

		return $found;
	}//end withReadableTable()

	/**
	 * Load every register and schema of the id pairs in one query each.
	 *
	 * @param array<int,array<string,mixed>> $idPairs Rows with registerId and schemaId.
	 *
	 * @return void
	 */
	private function preloadPairEntities(array $idPairs): void {
		$this->registerMapper->preloadUnfiltered(ids: array_column($idPairs, 'registerId'));
		$this->schemaMapper->preloadUnfiltered(ids: array_column($idPairs, 'schemaId'));
	}//end preloadPairEntities()

	/**
	 * Load one register+schema pair, or null when it cannot be loaded or the purpose gate refuses it.
	 *
	 * @param array{registerId: int, schemaId: int} $idPair The register and schema ids
	 * @param PurposeBoundTables                    $gate   The purpose gate of this request
	 *
	 * @return array{register: Register, schema: Schema, registerJson: array, schemaJson: array}|null
	 */
	private function readableTableOf(array $idPair, PurposeBoundTables $gate): ?array {
		try {
			$register = $this->registerMapper->find($idPair['registerId'], _multitenancy: false, _rbac: false);
			$schema   = $this->schemaMapper->find($idPair['schemaId'], _multitenancy: false, _rbac: false);
			if ($gate->readable(pairs: [['register' => $register, 'schema' => $schema]]) === []) {
				return null;
			}

			return ['register' => $register, 'schema' => $schema, 'registerJson' => $register->jsonSerialize(), 'schemaJson' => $schema->jsonSerialize()];
		} catch (\Exception $e) {
			return null;
		}
	}//end readableTableOf()

	/**
	 * Get size distribution chart data for objects.
	 *
	 * @param int|null $registerId Optional register ID filter.
	 * @param int|null $schemaId Optional schema ID filter.
	 *
	 * @return array{labels: list<string>, series: list<int>} Chart data.
	 */
	#[\Override]
	public function getSizeDistributionChartData(?int $registerId = null, ?int $schemaId = null): array {
		return [
			'labels' => [],
			'series' => [],
		];
	}//end getSizeDistributionChartData()
}//end class

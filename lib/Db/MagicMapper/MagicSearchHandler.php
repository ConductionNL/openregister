<?php

/**
 * MagicMapper Search Handler
 *
 * This handler provides advanced search capabilities for dynamic schema-based tables.
 * It implements sophisticated search functionality including metadata filtering,
 * object field searching, full-text search, and complex query building for
 * dynamically created tables.
 *
 * KEY RESPONSIBILITIES:
 * - Dynamic table search operations
 * - Metadata and object field filtering
 * - Full-text search within dynamic tables
 * - Query optimization for schema-specific tables
 * - Integration with ObjectEntity conversion
 *
 * SEARCH CAPABILITIES:
 * - Metadata searches (register, schema, owner, organization, etc.)
 * - Object field searches (JSON property searches)
 * - Combined searches with complex boolean logic
 * - Optimized counting and sizing operations
 * - Support for pagination and sorting
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 2.0.0 Initial implementation for MagicMapper search capabilities
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use DateTime;
use Exception;
use LogicException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;
use OCA\OpenRegister\Db\ObjectReadStateMapper;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\LikeOperator;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\ReferenceFilterParser;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Exception\ConditionGroupException;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\EncryptedFieldSortException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Exception\UnknownMetadataFieldException;
use OCA\OpenRegister\Kernel\Contracts\Core\FollowTableInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Service\Search\TextSearchSql;
use OCA\OpenRegister\Service\Object\DraftListLens;
use OCA\OpenRegister\Service\Object\PreservedListLens;
use OCA\OpenRegister\Service\Object\PreservedListing;
use OCA\OpenRegister\Service\Object\DraftListing;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Service\Search\SearchGrammar;
use OCA\OpenRegister\Service\Search\SearchTermParserInterface;
use OCA\OpenRegister\Service\Search\SearchTermSqlCompilerInterface;
use OCA\OpenRegister\Support\FilterParams;
use OCA\OpenRegister\Db\MagicMapper\NullFilter;
use OCA\OpenRegister\Db\MagicMapper\OrderParameter;
use OCA\OpenRegister\Db\MagicMapper\QueryLimit;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Dynamic table search handler for MagicMapper
 *
 * This class provides comprehensive search functionality for dynamically created
 * schema-based tables, optimized for schema-specific table structures.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Search handler requires many specialized query building methods
 * @SuppressWarnings(PHPMD.TooManyMethods)           Search requires per-operator and per-type conversion methods
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Search handler bridges schema, register, and query builder layers
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 */
class MagicSearchHandler implements MagicFacetQueryInterface {
	use MagicColumnNameTrait;
	use PropertyReadTypeTrait;

	/**
	 * The `_fuzzy` values that ask for a relevance score.
	 *
	 * @var array<int, bool|int|string>
	 */
	private const FUZZY_ON = [true, 'true', '1', 1];

	/**
	 * The reserved underscore query parameters: pagination, sorting, lenses and internal flags, never property filters.
	 *
	 * @var array<int, string>
	 */
	private const RESERVED_PARAMS = [
		'_limit',
		'_offset',
		'_page',
		'_order',
		'_sort',
		'_search',
		'_snippet',
		'_extend',
		'_fields',
		'_filter',
		'_unset',
		'_facets',
		'_facetable',
		'_aggregations',
		'_debug',
		'_rbac',
		'_multitenancy',
		'_validation',
		'_events',
		'_register',
		'_schema',
		'_schemas',
		'_ids',
		'_unread',
		'_unreadFor',
		'_favourite',
		'_watching',
		'_watchingFor',
		'_recent',
		'_recentFor',
		'_recentViews',
		'_recentLens',
		'_count',
		'_childCount',
		'_roots',
		'_includeDeleted',
		'_deleted',
		'_archived',
		DraftListLens::PARAMETER,
		PreservedListLens::PARAMETER,
		'_relations_contains',
		'_multitenancy_explicit',
		'_fuzzy',
		'_empty',
	];

	/**
	 * Comparison operators accepted inside a filter's value bag.
	 *
	 * Declared once and shared by the schema-property path and the `@self`
	 * metadata path so the two dialects cannot drift apart again. Bare keys,
	 * never `$`-prefixed — `$`-style belongs to OperatorEvaluator's policy
	 * language, which is a different subsystem.
	 *
	 * @var string[]
	 */
	private const COMPARISON_OPERATORS = ['gte', 'lte', 'gt', 'lt', 'in', 'notIn', 'ne', 'isnull', LikeOperator::KEY, NullFilter::IN_OR_EMPTY];

	/**
	 * The SQL comparison of each archiefactiedatum range bound among the `tmlo.` filters.
	 */
	private const TMLO_ARCHIEFACTIE_RANGE = ['archiefactiedatum[from]' => '>=', 'archiefactiedatum[to]' => '<='];

	/**
	 * The expression-builder method of each comparison operator on a metadata column, in binding order.
	 */
	private const METADATA_COMPARISON_METHODS = ['gte' => 'gte', 'lte' => 'lte', 'gt' => 'gt', 'lt' => 'lt', 'ne' => 'neq'];

	/**
	 * The SQL operator of each comparison operator on a metadata column, in binding order.
	 */
	private const METADATA_SQL_OPERATORS = ['gte' => '>=', 'lte' => '<=', 'gt' => '>', 'lt' => '<', 'ne' => '<>'];

	/**
	 * The builder of the translatable ORDER BY expression per platform-class fragment, first match wins.
	 */
	private const TRANSLATABLE_SORT_BUILDERS = [
		'PostgreSQL' => 'postgresTranslatableSortSql',
		'MySQL'      => 'mysqlTranslatableSortSql',
		'MariaDB'    => 'mysqlTranslatableSortSql',
		'Sqlite'     => 'sqliteTranslatableSortSql',
	];

	/**
	 * Metadata columns a search may order by under their own name.
	 *
	 * @var array<int, string>
	 */
	private const SORTABLE_METADATA_COLUMNS = [
		'_created',
		'_updated',
		'_name',
		'_description',
		'_summary',
		'_uuid',
		'_register',
		'_schema',
		'_owner',
		'_organisation',
	];

	/**
	 * The metadata columns a person reads as text, ordered case-insensitively.
	 *
	 * @var array<int, string>
	 */
	private const STRING_METADATA_SORT_COLUMNS = MagicUnionOrder::TEXT_METADATA_COLUMNS;

	/**
	 * The metadata columns a row sets on its entity, in the order they are set, with how
	 * each is stored: a scalar, a datetime, the deleted marker, a float, or JSON whose
	 * fallback is an empty array (`json`) or null (`json-or-null`).
	 *
	 * @var array<string, string>
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	private const ROW_METADATA_KINDS = [
		'uuid'               => 'scalar',
		'name'               => 'scalar',
		'description'        => 'scalar',
		'summary'            => 'scalar',
		'image'              => 'scalar',
		'slug'               => 'scalar',
		'uri'                => 'scalar',
		'owner'              => 'scalar',
		'organisation'       => 'scalar',
		'created'            => 'datetime',
		'updated'            => 'datetime',
		'last_user_activity' => 'datetime',
		'deleted'            => 'deleted',
		'relevance'          => 'float',
		'relations'          => 'json',
		'files'              => 'json',
		'locked'             => 'json-or-null',
		'groups'             => 'json',
		'authorization'      => 'json',
		'validation'         => 'json',
		// The data-quality assessment the on-save listener writes; without it a
		// list read drops `@self.quality` and the data quality page counts nothing.
		'quality'            => 'json',
		'geo'                => 'json',
		'retention'          => 'json',
		'version'            => 'scalar',
		'folder'             => 'scalar',
		'application'        => 'scalar',
		'size'               => 'scalar',
		// The lifecycle status: without it every listed draft reads as an
		// ordinary object, and the draft sweep can never find one.
		'status'             => 'scalar',
	];

	/**
	 * The metadata blocks a `@self` filter may read inside, as NestedPathFilter reads a property.
	 *
	 * Only the archival blocks: `retention` and `tmlo` hold plain values (dates,
	 * nominations, categories) a list asks about. A path into the access columns
	 * (authorization, groups) would be an oracle on who may read what, so those
	 * stay addressable as a whole only.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-self-filter-can-name-a-field-inside-the-archival-metadata
	 */
	private const METADATA_PATH_ROOTS = [
		'retention' => ['type' => 'object'],
		'tmlo'      => ['type' => 'object'],
	];

	/**
	 * The working set: archived rows are left out. The default.
	 *
	 * @var string
	 */
	public const ARCHIVED_EXCLUDE = 'exclude';

	/**
	 * The archived lens: archived rows and nothing else.
	 *
	 * @var string
	 */
	public const ARCHIVED_ONLY = 'only';

	/**
	 * Both lenses at once. The literal is the parameter value callers send
	 * (`_archived=any`), so the two cannot drift apart.
	 *
	 * @var string
	 */
	public const ARCHIVED_ANY = 'any';

	/**
	 * The deleted lens alone, for a consumer that checks whether this
	 * OpenRegister offers `_deleted` (dossiq's Deleted cases page does).
	 *
	 * @var string
	 */
	public const DELETED_ONLY = DeletedLens::ONLY;

	/**
	 * Metadata columns every magic table carries.
	 *
	 * Mirrors MagicMapper::getMetadataColumns(); kept as a literal here so a
	 * `@self` filter can be rejected by name before it ever reaches SQL, rather
	 * than being interpolated into a query that fails as an opaque HTTP 500.
	 *
	 * @var string[]
	 */
	private const METADATA_COLUMNS = [
		'_id',
		'_uuid',
		'_slug',
		'_uri',
		'_version',
		'_register',
		'_schema',
		'_schema_version',
		'_owner',
		'_organisation',
		'_application',
		'_name',
		'_description',
		'_summary',
		'_image',
		'_folder',
		'_size',
		'_created',
		'_updated',
		'_last_user_activity',
		'_expires',
		'_deleted',
		'_archived',
		'_frozen',
		'_status',
		'_locked',
		'_files',
		'_relations',
		'_geo',
		'_groups',
		'_retention',
		'_tmlo',
		'_validation',
		'_authorization',
	];

	/**
	 * Tracks filter properties that don't exist in the schema during search.
	 * Reset at the start of each searchObjects call.
	 *
	 * @var array<int|string>
	 */
	private array $ignoredFilters = [];

	/**
	 * The organisation boundary decisions, created on first use (see getOrganisationBoundary()).
	 *
	 * @var OrganisationBoundaryRules|null
	 */
	private ?OrganisationBoundaryRules $organisationBoundary = null;

	/**
	 * The pg_trgm probe, built on first use.
	 *
	 * @var MagicPgTrgmProbe|null
	 */
	private ?MagicPgTrgmProbe $trgmProbe = null;

	/**
	 * The unaccent probe, built on first use.
	 *
	 * @var MagicUnaccentProbe|null
	 */
	private ?MagicUnaccentProbe $unaccentProbe = null;

	/**
	 * PERF-4: request-scoped memo of the per-schema property-type and
	 * column-to-property maps, keyed by schema id. Building these ran
	 * sanitizeColumnName for every property on every row; memoising it makes
	 * it once-per-schema instead of once-per-row.
	 *
	 * @var array<int, array{types: array<string, string>, formats: array<string, string>, columns: array<string, string>}>
	 */
	private array $schemaColumnMapCache = [];

	/**
	 * The connection, logger and value converters.
	 *
	 * @var MagicSearchCore
	 */
	private readonly MagicSearchCore $core;

	/**
	 * What limits the search to the rows the caller may see.
	 *
	 * @var MagicSearchAccess
	 */
	private readonly MagicSearchAccess $access;

	/**
	 * Languages, metadata columns and the property search profile.
	 *
	 * @var MagicSearchColumns
	 */
	private readonly MagicSearchColumns $columns;

	/**
	 * Accent folding, stemmed text search and the probe cache.
	 *
	 * @var MagicSearchSettings
	 */
	private readonly MagicSearchSettings $settings;

	/**
	 * Parser for boolean search terms.
	 *
	 * Built here rather than injected: it is pure and dependency-free, and
	 * adding a seventh constructor argument would break every caller that
	 * constructs this handler positionally.
	 *
	 * @var SearchTermParserInterface
	 */
	private SearchTermParserInterface $termParser;

	/**
	 * Compiler turning a parsed term into SQL.
	 *
	 * @var SearchTermSqlCompilerInterface
	 */
	private SearchTermSqlCompilerInterface $termCompiler;

	/**
	 * Tells metadata columns from underscore-named property columns.
	 *
	 * @var MagicMetadataColumn
	 */
	private MagicMetadataColumn $columnRoles;

	/**
	 * Reads filters on a path inside an object property and writes their SQL.
	 *
	 * @var NestedPathFilter
	 */
	private NestedPathFilter $nestedPaths;

	/**
	 * Constructor for MagicSearchHandler
	 *
	 * @param MagicSearchCore                $core                 The connection, logger and value converters
	 * @param MagicSearchAccess              $access               What limits the search to the rows the caller may see
	 * @param MagicSearchColumns|null        $columns              Languages, metadata columns and the property search
	 *                                                             profile; none sorts and matches without them
	 * @param MagicSearchSettings|null       $settings             Accent folding, stemmed text search and the probe
	 *                                                             cache; none folds wherever the database can and
	 *                                                             probes every request
	 * @param OrganisationBoundaryRules|null $organisationBoundary The organisation boundary decisions the caller also
	 *                                                             reads, so both share one state; none creates them
	 *                                                             on first use
	 */
	public function __construct(
		MagicSearchCore $core,
		MagicSearchAccess $access,
		?MagicSearchColumns $columns = null,
		?MagicSearchSettings $settings = null,
		?OrganisationBoundaryRules $organisationBoundary = null,
	) {
		$this->organisationBoundary = $organisationBoundary;
		$this->core     = $core;
		$this->access   = $access;
		$this->columns  = ($columns ?? new MagicSearchColumns());
		$this->settings = ($settings ?? new MagicSearchSettings());
		$this->termParser = SearchGrammar::termParser();
		$this->termCompiler = SearchGrammar::termCompiler();
		$this->columnRoles  = new MagicMetadataColumn();
		$this->nestedPaths  = new NestedPathFilter();
	}//end __construct()

	/**
	 * Check if PostgreSQL pg_trgm extension is available for fuzzy search.
	 *
	 * This extension provides the similarity() function and % operator
	 * for fuzzy text searching. Result is cached for the request lifetime.
	 *
	 * @return bool True if pg_trgm is available, false otherwise.
	 */
	public function hasPgTrgmExtension(): bool {
		$this->trgmProbe ??= new MagicPgTrgmProbe(db: $this->core->db, logger: $this->core->logger, cache: $this->settings->probeCache);

		return $this->trgmProbe->available();
	}//end hasPgTrgmExtension()

	/**
	 * The accent folding of a search, or null for the historical comparison.
	 *
	 * Folded when the platform can fold (PostgreSQL with `openregister_fold()`,
	 * MariaDB and MySQL through their accent-insensitive collation), the
	 * administrator has not switched it off, and the request did not ask
	 * `_accents=exact`. Null otherwise, and when the check itself fails, so
	 * every caller keeps the SQL it has always produced.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return SearchFolding|null The folding, or null for the exact comparison.
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	public function searchFolding(array $query): ?SearchFolding {
		if (SearchFolding::requestsExact(value: ($query['_accents'] ?? null)) === true) {
			return null;
		}

		try {
			return $this->configuredFolding();
		} catch (\Throwable $e) {
			return null;
		}
	}//end searchFolding()

	/**
	 * The accent folding the administrator wants and the database can do, if any.
	 *
	 * @return SearchFolding|null The folding, or null for the exact comparison.
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md
	 */
	private function configuredFolding(): ?SearchFolding {
		if ($this->foldingWanted() === false) {
			return null;
		}

		$this->unaccentProbe ??= new MagicUnaccentProbe(db: $this->core->db, logger: $this->core->logger, cache: $this->settings->probeCache);
		$folding = $this->unaccentProbe->folding(wanted: true);
		if ($folding->isFolded() === false) {
			return null;
		}

		return $folding;
	}//end configuredFolding()

	/**
	 * Whether the administrator wants accent folding; on without an app config.
	 *
	 * @return bool True when folding is wanted.
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	private function foldingWanted(): bool {
		if ($this->settings->appConfig === null) {
			return true;
		}

		return (new AccentFoldingSetting(appConfig: $this->settings->appConfig))->enabled();
	}//end foldingWanted()

	/**
	 * Get the list of filter properties that were ignored during the last search.
	 *
	 * These are properties that were requested as filters but don't exist in the schema.
	 *
	 * @return array<string> List of ignored filter property names
	 */
	public function getIgnoredFilters(): array {
		return $this->ignoredFilters;
	}//end getIgnoredFilters()

	/**
	 * The count query of one register+schema table, built but not run: the
	 * filters, RBAC, multi-tenancy and root scope of searchTable(), selecting
	 * `COUNT(*) AS count`.
	 *
	 * @param array       $query       Search query array with filters (pagination is ignored).
	 * @param TableSearch $tableSearch The register, schema and table name counted.
	 *
	 * @return IQueryBuilder The count query.
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-1
	 */
	public function countQueryBuilder(array $query, TableSearch $tableSearch): IQueryBuilder {
		$this->ignoredFilters = [];
		$queryBuilder = $this->buildFilteredQuery(query: $query, table: self::readTableOf(search: $tableSearch));
		$this->applyRootScope(qb: $queryBuilder, read: new TableQuery(query: $query, tableSearch: $tableSearch));

		return $this->countSelect(queryBuilder: $queryBuilder);
	}//end countQueryBuilder()

	/**
	 * The table a search reads, as the filtered query addresses it.
	 *
	 * @param TableSearch $search The register, schema and table name searched.
	 *
	 * @return MagicReadTable The table to filter.
	 */
	private static function readTableOf(TableSearch $search): MagicReadTable {
		return new MagicReadTable(schema: $search->table->schema, registerId: $search->table->register->getId(), tableName: $search->tableName);
	}//end readTableOf()

	/**
	 * Select the row count on a filtered query.
	 *
	 * @param IQueryBuilder $queryBuilder The filtered query.
	 *
	 * @return IQueryBuilder The same query, selecting `COUNT(*) AS count`.
	 */
	private function countSelect(IQueryBuilder $queryBuilder): IQueryBuilder {
		$queryBuilder->selectAlias($queryBuilder->createFunction('COUNT(*)'), 'count');

		return $queryBuilder;
	}//end countSelect()

	/**
	 * Search one register+schema table (see searchObjects()).
	 *
	 * @param array       $query       Search query array with filters and options.
	 * @param TableSearch $tableSearch The register, schema, table name and date-time columns searched.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity[]|int Array of ObjectEntity objects or count if _count=true
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @psalm-return int|list<ObjectEntity>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function searchTable(array $query, TableSearch $tableSearch): array|int {
		if (($query['_count'] ?? false) === true) {
			// The very query a count runs, so a batched count (UnionCounts) is the same SQL.
			return (int)$this->countQueryBuilder(query: $query, tableSearch: $tableSearch)->executeQuery()->fetchOne();
		}

		// Reset ignored filters tracking for this search.
		$this->ignoredFilters = [];

		// Extract options from query (prefixed with _).
		// `_limit` is normalised to a positive row count or null (= unlimited).
		// Doctrine reads null on setMaxResults() as "retrieve all results", so
		// this is the one place that decides whether the SQL carries a LIMIT.
		// Before normalisation `_limit=0` reached setMaxResults(0) and produced
		// `LIMIT 0` — an empty page, HTTP 200, no explanation.
		$limit = QueryLimit::normalise($query['_limit'] ?? null);
		$offset = $this->pageOffset(query: $query, limit: $limit);

		// Build filtered query (applies all WHERE conditions).
		$queryBuilder = $this->buildFilteredQuery(query: $query, table: self::readTableOf(search: $tableSearch));

		// A `_roots=true` read of a hierarchy: the roots, plus the readable
		// records whose parent the caller may not read (records-tree-view).
		// Applied before the count branch, so the total matches the page.
		$read          = new TableQuery(query: $query, tableSearch: $tableSearch);
		$hiddenParents = $this->applyRootScope(qb: $queryBuilder, read: $read);

		// Relevance column and sorting, BEFORE pagination so the query optimizer
		// can use indexes for ORDER BY … LIMIT instead of sorting the full result set.
		$this->selectAndOrderPage(qb: $queryBuilder, read: $read);

		$queryBuilder->setMaxResults($limit)
			->setFirstResult($offset);

		$objects = $this->executeSearchQuery(qb: $queryBuilder, search: $tableSearch);
		// `@self.viewedAt` on a `_recent` page (read-history-on-audit-trail).
		$this->applyViewedAt(objects: $objects, recentViews: ($query['_recentViews'] ?? null));
		// `@self.childCount` on a `_childCount=true` page of a hierarchy (records-tree-view).
		$this->applyChildCounts(objects: $objects, query: $query, tableSearch: $tableSearch);
		$this->markHiddenParents(objects: $objects, hiddenParents: $hiddenParents, tableSearch: $tableSearch);

		return $objects;
	}//end searchTable()

	/**
	 * Select the page's columns, with a relevance score when fuzzy search asks for one, and apply its order.
	 *
	 * @param IQueryBuilder $qb   The filtered query.
	 * @param TableQuery    $read The search query and the table being searched.
	 *
	 * @return void
	 */
	private function selectAndOrderPage(IQueryBuilder $qb, TableQuery $read): void {
		$sort = $this->sortRequestOf(read: $read);

		// A count returned before this (countQueryBuilder()); this is a search.
		$qb->select('t.*');

		// Add relevance score column when fuzzy search is enabled.
		// This allows us to return the similarity score as a percentage in @self.relevance.
		if ($this->fuzzyEnabled(query: $read->query) === true && $sort->searchTerm !== null) {
			$score = $this->relevanceScore(termParameter: (string)$qb->createNamedParameter($sort->searchTerm), folding: $sort->folding);
			$qb->addSelect($qb->createFunction('ROUND(' . $score . ' * 100)::integer AS _relevance'));
		}

		$sort->referenceOrder = $this->referenceOrderJoin(qb: $qb, read: $read);
		$this->applyResultOrder(qb: $qb, sort: $sort);
	}//end selectAndOrderPage()

	/**
	 * The sort request of a search: its `_order`, search term, folding, recent views, date-time columns and sort languages.
	 *
	 * The reference-order join is left to the caller, because it joins onto the query.
	 *
	 * @param TableQuery $read The search query and the table being searched.
	 *
	 * @return SortRequest The sort request, without its reference-order join.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function sortRequestOf(TableQuery $read): SortRequest {
		$query = $read->query;
		$sort  = new SortRequest(order: (new OrderParameter(order: $query['_order'] ?? []))->fields(), schema: $read->tableSearch->table->schema);

		$sort->searchTerm      = $this->searchTermOf(query: $query);
		$sort->folding         = $this->foldingFor(query: $query, searchTerm: $sort->searchTerm);
		$sort->recentViews     = ($query['_recentViews'] ?? null);
		$sort->dateTimeColumns = $read->tableSearch->dateTimeColumns;
		$sort->sortLanguages   = $this->sortLanguageChain(register: $read->tableSearch->table->register);

		return $sort;
	}//end sortRequestOf()

	/**
	 * The row offset of a search: `_offset`, or else the start of the 1-indexed `_page`
	 *
	 * Page 1 is offset 0, page 2 offset $limit, and so on. A page without a
	 * limit, or neither given, leaves the offset null.
	 *
	 * @param array    $query The search query.
	 * @param int|null $limit The normalised row limit, null for unlimited.
	 *
	 * A negative offset (`_offset=-1`, or `_page=0`) starts at the first row:
	 * Doctrine refuses a negative OFFSET with an exception, which reached the
	 * caller as an HTML 500 on every list that passes `_offset` through.
	 *
	 * @return int|null The offset, at least 0, or null when none was asked for
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 */
	private function pageOffset(array $query, ?int $limit): ?int {
		$offset = $query['_offset'] ?? null;
		if ($offset !== null) {
			return max(0, (int)$offset);
		}

		return self::offsetOfPage(page: ($query['_page'] ?? null), limit: $limit);
	}//end pageOffset()

	/**
	 * The row offset of a 1-based page, or null when the page or the limit is absent
	 *
	 * @param mixed    $page  The requested `_page`.
	 * @param int|null $limit The page size.
	 *
	 * @return int|null The offset, never negative
	 */
	private static function offsetOfPage(mixed $page, ?int $limit): ?int {
		if ($page === null || $limit === null) {
			return null;
		}

		return max(0, ((int)$page - 1) * $limit);
	}//end offsetOfPage()

	/**
	 * The trimmed `_search` term of a query, or null when it is absent or blank
	 *
	 * @param array $query The search query.
	 *
	 * @return string|null The term
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 */
	private function searchTermOf(array $query): ?string {
		$search = $query['_search'] ?? null;
		if ($search === null || trim($search) === '') {
			return null;
		}

		return trim($search);
	}//end searchTermOf()

	/**
	 * Whether a query asks for fuzzy relevance and the database can score it
	 *
	 * @param array $query The search query.
	 *
	 * @return bool True when `_fuzzy` is on and pg_trgm is installed
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 */
	private function fuzzyEnabled(array $query): bool {
		if (in_array($query['_fuzzy'] ?? null, self::FUZZY_ON, true) === false) {
			return false;
		}

		return $this->hasPgTrgmExtension();
	}//end fuzzyEnabled()

	/**
	 * The folding of a text search, or null without a search term
	 *
	 * @param array       $query      The search query.
	 * @param string|null $searchTerm The trimmed search term, null for none.
	 *
	 * @return SearchFolding|null The folding, or null without a term or folding
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 */
	private function foldingFor(array $query, ?string $searchTerm): ?SearchFolding {
		if ($searchTerm === null) {
			return null;
		}

		return $this->searchFolding(query: $query);
	}//end foldingFor()

	/**
	 * The fuzzy relevance of a row's name to the search term, between 0 and 1
	 *
	 * The plain trigram similarity of the name, or the folding's score when
	 * the search folds accents or case.
	 *
	 * @param string             $termParameter The search term's named parameter placeholder.
	 * @param SearchFolding|null $folding       The search's folding, if any.
	 *
	 * @return string The SQL expression
	 */
	private function relevanceScore(string $termParameter, ?SearchFolding $folding): string {
		if ($folding === null) {
			return "similarity(t._name::text, {$termParameter})";
		}

		return $folding->score(textExpression: 't._name::text', quotedLiteral: $termParameter);
	}//end relevanceScore()

	/**
	 * Narrow a `_roots=true` read of a hierarchy to its top level.
	 *
	 * The top level is every record with no parent, and every readable record
	 * whose parent the caller may not read: such a record would otherwise sit
	 * under no node the caller can open (design D-4). Which parents are hidden
	 * is read through buildFilteredQuery(), the access path the list takes, so
	 * "hidden" means exactly "not listable by this caller". A failed read is
	 * logged and leaves only the records with no parent.
	 *
	 * @param IQueryBuilder $qb   The page query.
	 * @param TableQuery    $read The page's query and the table read.
	 *
	 * @return array<int, string>|null The hidden parent uuids, or null when this is no root read.
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	private function applyRootScope(IQueryBuilder $qb, TableQuery $read): ?array {
		$parent = AccessDeclarationValidators::hierarchyParentOf(schema: $read->tableSearch->table->schema);
		if ($this->isExplicitlyTrue(value: ($read->query['_roots'] ?? null)) === false || $parent === null) {
			return null;
		}

		$column = $this->hierarchyParentColumn(parent: $parent);
		$hidden = $this->rootScopeHiddenParents(scope: new HierarchyParentScope(column: $column, tableSearch: $read->tableSearch), query: $read->query);
		$this->addRootScope(qb: $qb, column: $column, hidden: $hidden);

		return $hidden;
	}//end applyRootScope()

	/**
	 * The quoted column of a hierarchy's parent property on the table alias.
	 *
	 * @param string $parent The parent property name.
	 *
	 * @return string The column reference.
	 */
	private function hierarchyParentColumn(string $parent): string {
		return 't.' . $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $parent), isPostgres: $this->isPostgresPlatform());
	}//end hierarchyParentColumn()

	/**
	 * The parent uuids hidden from this caller, memoised for the page and its total count.
	 *
	 * The page and its total count ask the same question back to back; the
	 * answer depends on the table, the access context and the caller. A failed
	 * read is not memoised and hides nothing.
	 *
	 * @param HierarchyParentScope $scope The quoted parent column and the table read.
	 * @param array<string, mixed> $query The page's query.
	 *
	 * @return array<int, string> The hidden parent uuids.
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	private function rootScopeHiddenParents(HierarchyParentScope $scope, array $query): array {
		$context = array_intersect_key($query, array_flip(self::CHILD_COUNT_CONTEXT));
		$memoKey = $this->hiddenParentsMemoKey(scope: $scope, context: $context);
		$memoised = $this->memoisedHiddenParents(memoKey: $memoKey);
		if ($memoised !== null) {
			return $memoised;
		}

		$hidden = $this->readHiddenParents(scope: $scope, context: $context);
		if ($memoKey !== false && $hidden !== null) {
			$this->hiddenParentsMemo = ['key' => $memoKey, 'hidden' => $hidden];
		}

		return ($hidden ?? []);
	}//end rootScopeHiddenParents()

	/**
	 * The key a request memoises its hidden parents under: the table, column, query context and user.
	 *
	 * @param HierarchyParentScope $scope   The hierarchy scope.
	 * @param array                $context The child-count context of the query.
	 *
	 * @return string|false The JSON key, or false when it cannot be encoded.
	 */
	private function hiddenParentsMemoKey(HierarchyParentScope $scope, array $context): string|false {
		ksort($context);

		return json_encode([$scope->tableSearch->tableName, $scope->column, $context, $this->access->rbacHandler->getCurrentUserId()]);
	}//end hiddenParentsMemoKey()

	/**
	 * The hidden parents memoised under this key, if any.
	 *
	 * @param string|false $memoKey The memo key; false when it could not be encoded.
	 *
	 * @return array<int, string>|null The memoised uuids, or null on a miss.
	 */
	private function memoisedHiddenParents(string|false $memoKey): ?array {
		if ($memoKey === false || $this->hiddenParentsMemo === null || $this->hiddenParentsMemo['key'] !== $memoKey) {
			return null;
		}

		return $this->hiddenParentsMemo['hidden'];
	}//end memoisedHiddenParents()

	/**
	 * The readable records whose parent the caller may not read; null when they could not be read.
	 *
	 * @param HierarchyParentScope $scope   The quoted parent column and the table being searched.
	 * @param array<string, mixed> $context The access context of the query.
	 *
	 * @return array<int, mixed>|null The hidden parents, or null on a failed read (logged).
	 */
	private function readHiddenParents(HierarchyParentScope $scope, array $context): ?array {
		try {
			return $this->hiddenParentsOf(scope: $scope, query: $context);
		} catch (\Throwable $e) {
			$this->core->logger->warning(
				message: '[MagicSearchHandler] Hidden parents could not be read; the root page holds only records without a parent',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $scope->tableSearch->tableName, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end readHiddenParents()

	/**
	 * Narrow a query to the records without a parent and those under a hidden parent.
	 *
	 * @param IQueryBuilder      $qb     The query.
	 * @param string             $column The quoted parent column, `t.`-prefixed.
	 * @param array<int, string> $hidden The hidden parent uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	private function addRootScope(IQueryBuilder $qb, string $column, array $hidden): void {
		$top = [$qb->expr()->isNull($qb->createFunction($column))];
		if ($hidden !== []) {
			$top[] = $qb->expr()->in($qb->createFunction($column), $qb->createNamedParameter($hidden, IQueryBuilder::PARAM_STR_ARRAY));
		}

		$qb->andWhere($qb->expr()->orX(...$top));
	}//end addRootScope()

	/**
	 * The parents that readable records name but the caller may not read.
	 *
	 * Two reads on the list's access path: the distinct parents the readable
	 * records point at, then which of those are themselves readable.
	 *
	 * @param HierarchyParentScope $scope The quoted parent column and the table.
	 * @param array<string, mixed> $query The access and lifecycle parameters.
	 *
	 * @return array<int, string> The hidden parent uuids.
	 */
	private function hiddenParentsOf(HierarchyParentScope $scope, array $query): array {
		$referenced = $this->referencedParentUuids(scope: $scope, query: $query);
		if ($referenced === []) {
			return [];
		}

		$readable = $this->readableAmong(
			uuids: array_map('strval', array_keys($referenced)),
			scoped: fn (): IQueryBuilder => $this->buildFilteredQuery(query: $query, table: $scope->readTable())
		);

		return array_values(array_map('strval', array_keys(array_diff_key($referenced, $readable))));
	}//end hiddenParentsOf()

	/**
	 * The set of parent uuids the filtered rows point at.
	 *
	 * @param HierarchyParentScope $scope The hierarchy scope.
	 * @param array                $query The page's query.
	 *
	 * @return array The parent uuids as a set (keys).
	 */
	private function referencedParentUuids(HierarchyParentScope $scope, array $query): array {
		$named = $this->buildFilteredQuery(query: $query, table: $scope->readTable());
		$named->select($named->createFunction($scope->column . ' AS parent_uuid'))
			->andWhere($named->expr()->isNotNull($named->createFunction($scope->column)))
			->groupBy($named->createFunction($scope->column));

		return self::uuidSet(result: $named->executeQuery(), column: 'parent_uuid');
	}//end referencedParentUuids()

	/**
	 * The non-empty uuids of one column of a result, as a set; the cursor is closed after.
	 *
	 * @param IResult $result The rows.
	 * @param string  $column The column carrying the uuid.
	 *
	 * @return array<string, true> The uuids as keys.
	 */
	private static function uuidSet(IResult $result, string $column): array {
		$uuids = [];
		foreach ($result->fetchAll() as $row) {
			$uuid = (string)$row[$column];
			if ($uuid !== '') {
				$uuids[$uuid] = true;
			}
		}

		$result->closeCursor();

		return $uuids;
	}//end uuidSet()

	/**
	 * Which of the uuids the caller may read, asked in chunks of 1000 on the list's access path.
	 *
	 * @param array<int, string> $uuids  The uuids to look up.
	 * @param \Closure():IQueryBuilder $scoped Builds the filtered query of the table, unselected.
	 *
	 * @return array<string, true> The readable uuids as keys.
	 */
	private function readableAmong(array $uuids, \Closure $scoped): array {
		$readable = [];
		foreach (array_chunk($uuids, 1000) as $chunk) {
			$visible = $scoped();
			$visible->select('t._uuid')
				->andWhere($visible->expr()->in('t._uuid', $visible->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			$readable += self::uuidSet(result: $visible->executeQuery(), column: '_uuid');
		}

		return $readable;
	}//end readableAmong()

	/**
	 * Mark the objects of a root page whose parent is hidden from the caller.
	 *
	 * @param array<int, ObjectEntity>  $objects       The page.
	 * @param array<int, string>|null   $hiddenParents The hidden parents, null when this was no root read.
	 * @param TableSearch               $tableSearch   The table read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	private function markHiddenParents(array $objects, ?array $hiddenParents, TableSearch $tableSearch): void {
		$parent = AccessDeclarationValidators::hierarchyParentOf(schema: $tableSearch->table->schema);
		if ($parent === null) {
			return;
		}

		// Null when this was no root read: nothing is marked.
		$hidden = ($hiddenParents ?? []);
		foreach ($objects as $object) {
			if (in_array($this->parentIdOf(object: $object, parent: $parent), $hidden, true) === true) {
				$object->setParentHidden(true);
			}
		}
	}//end markHiddenParents()

	/**
	 * The last hidden-parents answer of a root read, keyed by table, column, access context and caller.
	 *
	 * One entry only: a root page and its total count ask the same question
	 * one after the other, and nothing older is kept.
	 *
	 * @var array{key: string, hidden: array<int, string>}|null
	 */
	private ?array $hiddenParentsMemo = null;

	/**
	 * The id an object's hierarchy parent property holds, or null when it holds none
	 *
	 * The property holds the id itself, or a reference object carrying it as
	 * `value` or else `id`.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $parent The hierarchy's parent property.
	 *
	 * @return string|null The parent id
	 */
	private function parentIdOf(ObjectEntity $object, string $parent): ?string {
		$value = ($object->getObject()[$parent] ?? null);
		if (is_array($value) === true) {
			$value = ($value['value'] ?? ($value['id'] ?? null));
		}

		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end parentIdOf()

	/**
	 * The access and lifecycle parameters a child count takes over from the page's query.
	 *
	 * Property filters are left out: a node counts all its readable children,
	 * not the ones that also match the page's filter.
	 *
	 * @var array<int, string>
	 */
	private const CHILD_COUNT_CONTEXT = [
		'_rbac',
		'_multitenancy',
		'_multitenancy_explicit',
		'_includeDeleted',
		'_deleted',
		'_archived',
	];

	/**
	 * Set `@self.childCount` on each object of a page, in one grouped count.
	 *
	 * Only on a `_childCount=true` read of a schema that declares
	 * `x-openregister-hierarchy`. The count is built on buildFilteredQuery(),
	 * the same access path the list takes, so a node counts exactly the
	 * children the caller could list under it. A failed count is logged and
	 * leaves the counts out rather than failing the page.
	 *
	 * @param array<int, ObjectEntity> $objects     The page.
	 * @param array<string, mixed>     $query       The page's query.
	 * @param TableSearch              $tableSearch The table read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-the-tree-loads-one-level-at-a-time-with-child-counts
	 */
	private function applyChildCounts(array $objects, array $query, TableSearch $tableSearch): void {
		if ($objects === []) {
			return;
		}

		$parent = $this->childCountParentOf(query: $query, schema: $tableSearch->table->schema);
		if ($parent === null) {
			return;
		}

		$column = $this->sanitizeColumnName(name: $parent);
		$count  = fn (): array => $this->childCountsOf(
			uuids: self::pageUuids(objects: $objects),
			count: new ChildCountQuery(filtered: $this->childCountFiltered(query: $query, tableSearch: $tableSearch), parentColumn: $column)
		);
		self::setChildCounts(objects: $objects, counts: $this->childCountsOrNone(count: $count, tableName: $tableSearch->tableName));
	}//end applyChildCounts()

	/**
	 * The non-empty uuids of a page, in page order.
	 *
	 * @param array<int, ObjectEntity> $objects The page.
	 *
	 * @return array<int, string> The uuids.
	 */
	private static function pageUuids(array $objects): array {
		return array_values(array_filter(array_map(static fn (ObjectEntity $object): string => (string)$object->getUuid(), $objects)));
	}//end pageUuids()

	/**
	 * The rows a grouped child count reads: the list's own access path, narrowed to the access context of the query.
	 *
	 * @param array<string, mixed> $query       The page's query.
	 * @param TableSearch          $tableSearch The table read.
	 *
	 * @return IQueryBuilder The filtered query.
	 */
	private function childCountFiltered(array $query, TableSearch $tableSearch): IQueryBuilder {
		$table = $tableSearch->table;
		return $this->buildFilteredQuery(
			query: array_intersect_key($query, array_flip(self::CHILD_COUNT_CONTEXT)),
			table: new MagicReadTable(schema: $table->schema, registerId: $table->register->getId(), tableName: $tableSearch->tableName)
		);
	}//end childCountFiltered()

	/**
	 * Set each object's child count from the counts per uuid; nothing when the counts could not be read.
	 *
	 * @param array<int, ObjectEntity>  $objects The page.
	 * @param array<string, int>|null   $counts  The counts per parent uuid, or null.
	 *
	 * @return void
	 */
	private static function setChildCounts(array $objects, ?array $counts): void {
		if ($counts === null) {
			return;
		}

		foreach ($objects as $object) {
			$object->setChildCount((int)($counts[(string)$object->getUuid()] ?? 0));
		}
	}//end setChildCounts()

	/**
	 * The hierarchy parent property to count children under, or null when no count is due
	 *
	 * A count is due when the query sets `_childCount=true` for a schema
	 * that declares `x-openregister-hierarchy`.
	 *
	 * @param array<string, mixed> $query  The page's query.
	 * @param Schema               $schema The schema read.
	 *
	 * @return string|null The parent property
	 */
	private function childCountParentOf(array $query, Schema $schema): ?string {
		if ($this->isExplicitlyTrue(value: ($query['_childCount'] ?? null)) === false) {
			return null;
		}

		return AccessDeclarationValidators::hierarchyParentOf(schema: $schema);
	}//end childCountParentOf()

	/**
	 * Run the child count, or log why it could not be read and answer null.
	 *
	 * @param \Closure $count     Reads the counts per parent uuid.
	 * @param string   $tableName The table read.
	 *
	 * @return array<string, int>|null The counts, or null when they could not be read.
	 */
	private function childCountsOrNone(\Closure $count, string $tableName): ?array {
		try {
			return $count();
		} catch (\Throwable $e) {
			$this->core->logger->warning(
				message: '[MagicSearchHandler] Child counts could not be read; the page is returned without them',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end childCountsOrNone()

	/**
	 * The number of readable children per parent uuid, in one grouped query.
	 *
	 * @param array<int, string> $uuids The parents.
	 * @param ChildCountQuery    $count The table's filtered read and the parent column.
	 *
	 * @return array<string, int> Parent uuid => child count, parents without children absent.
	 */
	private function childCountsOf(array $uuids, ChildCountQuery $count): array {
		if ($uuids === []) {
			return [];
		}

		$qb     = $count->filtered;
		$column = 't.' . $this->quoteIdentifier(name: $count->parentColumn, isPostgres: $this->isPostgresPlatform());
		$qb->select($qb->createFunction($column . ' AS parent_uuid'), $qb->createFunction('COUNT(*) AS child_count'))
			->andWhere($qb->expr()->in($qb->createFunction($column), $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy($qb->createFunction($column));

		return self::countsByParent(result: $qb->executeQuery());
	}//end childCountsOf()

	/**
	 * The grouped child-count rows as parent uuid => count; closes the cursor.
	 *
	 * @param IResult $result The grouped query's result.
	 *
	 * @return array<string, int> Parent uuid => child count.
	 */
	private static function countsByParent(IResult $result): array {
		$counts = [];
		foreach ($result->fetchAll() as $row) {
			$counts[(string)$row['parent_uuid']] = (int)$row['child_count'];
		}

		$result->closeCursor();

		return $counts;
	}//end countsByParent()

	/**
	 * Count the rows with no organisation that match a query, ignoring RBAC and any active organisation context.
	 *
	 * Org-less rows belong to no tenant, so reading past the context here
	 * reaches no other organisation's rows. The organisation filter is forced
	 * to IS NULL whatever the query says.
	 *
	 * @param array       $query       The filters.
	 * @param TableSearch $tableSearch The table to count in.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function countOrganisationless(array $query, TableSearch $tableSearch): int {
		$query['@self']         = array_merge((array) ($query['@self'] ?? []), ['organisation' => 'IS NULL']);
		$query['_rbac']         = false;
		$query['_multitenancy'] = false;
		$query['_count']        = true;

		return (int) $this->getOrganisationBoundary()->outsideOrganisationContext(
			read: fn (): array|int => $this->searchTable(query: $query, tableSearch: $tableSearch)
		);
	}//end countOrganisationless()

	/**
	 * The organisation boundary decisions this handler's reads take.
	 *
	 * The handler's own SQL is built from these decisions. MagicMapper
	 * creates the rules and passes them in, so it reads the same decision
	 * without going through this handler.
	 *
	 * @return OrganisationBoundaryRules The rules, given or created on first use.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getOrganisationBoundary(): OrganisationBoundaryRules {
		if ($this->organisationBoundary === null) {
			$this->organisationBoundary = new OrganisationBoundaryRules(access: $this->access);
		}

		return $this->organisationBoundary;
	}//end getOrganisationBoundary()

	/**
	 * Apply the SAME multitenancy + RBAC access-control filters used by the
	 * list/search path to an arbitrary query builder.
	 *
	 * The single-object read path (MagicMapper::findInTable)
	 * historically skipped org/RBAC filtering entirely, creating a cross-org
	 * IDOR: a non-admin in org B could read an org-A object by id even though
	 * the list path correctly hid it. This method exposes the search path's
	 * access-control logic so the single-object read can enforce the exact
	 * same isolation, returning no row (→ 404, no existence leak) for objects
	 * the caller may not see.
	 *
	 * The query builder MUST already use the table alias `t` in its FROM clause,
	 * because the underlying org/RBAC conditions reference `t._organisation`,
	 * `t._owner`, etc.
	 *
	 * Public-published reads are preserved: resolveMultitenancyFlag() drops the
	 * org filter for schemas that grant `public` read, and the RBAC filter then
	 * grants the read — matching the list path exactly.
	 *
	 * @param TableFilterRun $run     The query builder (must use FROM alias `t`) and the table: the schema for
	 *                                the access-control rules, the register of the table being read (for shared
	 *                                master data) and the bare magic table, so a `_status` column it could not be
	 *                                given is left out of the draft predicate. Its query is not read.
	 * @param ReadPosture    $posture Whether RBAC and multitenancy filtering apply; its multitenancyExplicit
	 *                                is not read, a single-object read never asks for it explicitly.
	 *
	 * @return void
	 */
	public function applyAccessControlToQuery(TableFilterRun $run, ReadPosture $posture): void {
		// Mirror the list path: public schemas bypass multitenancy by default.
		// No explicit multitenancy request exists on the single-object read path,
		// so multitenancyExplicit is always false here.
		$resolvedMultitenancy = $this->resolveMultitenancyFlag(
			_multitenancy: $posture->multitenancy,
			multitenancyExplicit: false,
			schema: $run->table->schema
		);

		$this->applyAccessControlFilters(
			run: $run,
			posture: new ReadPosture(rbac: $posture->rbac, multitenancy: $resolvedMultitenancy, multitenancyExplicit: false)
		);
	}//end applyAccessControlToQuery()

	/**
	 * Build a filtered query for one magic table with all WHERE conditions applied.
	 *
	 * The SINGLE SOURCE OF TRUTH for query filtering.
	 * Returns a QueryBuilder with FROM and WHERE clauses, but NO SELECT.
	 *
	 * @param array          $query Search parameters including filters.
	 * @param MagicReadTable $table The table to query, with its schema and register. A null
	 *                              register is read from the query's reserved `register` key,
	 *                              which is how the facet paths carry it.
	 *
	 * @return IQueryBuilder QueryBuilder with all filters applied.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function buildFilteredQuery(array $query, MagicReadTable $table): IQueryBuilder {
		$schema = $table->schema;
		// A plain `id`/`uuid` filter the schema does not declare selects by identifier.
		$query = (new IdentifierFilterLift())->lift(query: $query, properties: $schema->getProperties());
		$this->refuseUnreadableQuery(query: $query, schema: $schema);

		$queryBuilder = $this->core->db->getQueryBuilder();
		$queryBuilder->from((string) $table->tableName, 't');

		$run = new TableFilterRun(qb: $queryBuilder, query: $query, table: $this->withQueryRegister(table: $table, query: $query));
		$this->applyAllFilters(run: $run, posture: $this->readPostureOf(query: $query, schema: $schema));

		return $queryBuilder;
	}//end buildFilteredQuery()

	/**
	 * The table with its register filled in from the query when it has none.
	 *
	 * The register falls back to the query's reserved `register` key, for the
	 * access-control filter and the related-row filter alike.
	 *
	 * @param MagicReadTable $table The table to query, possibly without a register.
	 * @param array          $query The search parameters.
	 *
	 * @return MagicReadTable The same table, with the query's register when it had none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function withQueryRegister(MagicReadTable $table, array $query): MagicReadTable {
		return new MagicReadTable(
			schema: $table->schema,
			registerId: ($table->registerId ?? $this->registerIdFromQuery(query: $query)),
			tableName: $table->tableName
		);
	}//end withQueryRegister()

	/**
	 * Refuse a query that filters or sorts on a value the caller may not read in the clear.
	 *
	 * @param array  $query  The search parameters.
	 * @param Schema $schema The schema being queried.
	 *
	 * @return void
	 */
	private function refuseUnreadableQuery(array $query, Schema $schema): void {
		// A filter or sort on a value that is only shown masked would read it without the reveal.
		$this->access->explicitReveal?->refuseOracleQuery(query: $query, schema: $schema);
		$this->refuseUnreadablePropertyQuery(query: $query, schema: $schema);
	}//end refuseUnreadableQuery()

	/**
	 * Apply every WHERE condition of a read, in order.
	 *
	 * @param TableFilterRun $run     The query run to narrow.
	 * @param ReadPosture    $posture The read posture of the query.
	 *
	 * @return void
	 */
	private function applyAllFilters(TableFilterRun $run, ReadPosture $posture): void {
		// Basic filters (deleted, archived, drafts), then multi-tenancy and RBAC access control.
		$this->applyBasicFilters(run: $run);
		$this->applyAccessControlFilters(run: $run, posture: $posture);

		// Metadata, object-field and ID filters, then the unread / favourites / recent
		// lenses, full-text search and relation filters.
		$this->applyContentFilters(run: $run);
		$this->applyLensAndSearchFilters(run: $run);

		// Rows of ANOTHER schema that point at this one (`_related`; each block becomes an
		// EXISTS subquery with the related schema's own access predicate), then one
		// element of an array property (`_element`). The related filter uses the same
		// register fallback as the access-control filter: the facet path passes no register id.
		$this->applyRelatedRowFilters(run: $run);
		$this->applyArrayElementFilters(run: $run);
	}//end applyAllFilters()

	/**
	 * The read posture a query asks for: `_rbac`, and `_multitenancy` resolved against public schema access and an explicit request.
	 *
	 * @param array<string, mixed> $query  The search query.
	 * @param Schema               $schema The schema being read.
	 *
	 * @return ReadPosture The posture.
	 */
	private function readPostureOf(array $query, Schema $schema): ReadPosture {
		$multitenancyExplicit = $this->isExplicitlyTrue(value: $query['_multitenancy_explicit'] ?? false);
		return new ReadPosture(
			rbac: ($query['_rbac'] ?? true),
			multitenancy: $this->resolveMultitenancyFlag(
				_multitenancy: ($query['_multitenancy'] ?? true),
				multitenancyExplicit: $multitenancyExplicit,
				schema: $schema
			),
			multitenancyExplicit: $multitenancyExplicit
		);
	}//end readPostureOf()

	/**
	 * Narrow the query by `_element` blocks: an object matches when one element
	 * of the named array property carries every field of a block.
	 *
	 * A block on a property the schema does not declare as an array, or one
	 * the caller may not read, matches nothing and is reported as an ignored
	 * filter, the way an unknown nested path is. An encrypted property refuses.
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When the array property is encrypted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-match-one-element-of-an-array-property
	 */
	private function applyArrayElementFilters(TableFilterRun $run): void {
		$elements = new ArrayElementFilter();
		$paths    = new ObjectFilterRun(table: $run, properties: $run->schema()->getProperties(), isPostgres: $this->isPostgresPlatform());
		foreach ($elements->blocks(query: $run->query) as $block) {
			$this->applyArrayElementBlock(paths: $paths, block: $block);
		}
	}//end applyArrayElementFilters()

	/**
	 * Apply one `_element` block, or make it match nothing
	 *
	 * @param ObjectFilterRun      $paths The object-filter pass: filter pass, declared properties, platform.
	 * @param array<string, mixed> $block The block: `root` and `fields`.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When the array property is encrypted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-match-one-element-of-an-array-property
	 */
	private function applyArrayElementBlock(ObjectFilterRun $paths, array $block): void {
		$root = $block['root'];
		$this->refuseEncryptedElementRoot(paths: $paths, root: $root);

		$qb        = $paths->table->qb;
		$condition = $this->arrayElementCondition(paths: $paths, block: $block);
		if ($condition === null) {
			$this->ignoredFilters[] = ArrayElementFilter::KEY.'['.$root.']';
			$qb->andWhere('1 = 0');
			return;
		}

		$qb->andWhere($condition);
	}//end applyArrayElementBlock()

	/**
	 * The condition of one `_element` block, or null when its root is not a
	 * readable array property or the block yields no condition
	 *
	 * @param ObjectFilterRun      $paths The object-filter pass: filter pass, declared properties, platform.
	 * @param array<string, mixed> $block The block: `root` and `fields`.
	 *
	 * @return string|null The condition, or null when the block matches nothing
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-match-one-element-of-an-array-property
	 */
	private function arrayElementCondition(ObjectFilterRun $paths, array $block): ?string {
		$root = $block['root'];
		if ($this->mayFilterElementsOf(paths: $paths, root: $root) === false) {
			return null;
		}

		$qb     = $paths->table->qb;
		$column = new NestedPathTarget(
			expression: $paths->rootColumn(root: $root),
			bind: static fn (string $value): string => (string)$qb->createNamedParameter($value),
			isPostgres: $paths->isPostgres
		);
		return (new ArrayElementFilter())->condition(column: $column, fields: $block['fields']);
	}//end arrayElementCondition()

	/**
	 * Refuse a filter on elements of an encrypted property, which would read it without the reveal.
	 *
	 * @param ObjectFilterRun $paths The filter run.
	 * @param string          $root  The root property of the `_element` block.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When the property is encrypted.
	 */
	private function refuseEncryptedElementRoot(ObjectFilterRun $paths, string $root): void {
		if (($paths->properties[$root]['x-openregister-encrypted'] ?? false) === true) {
			throw new EncryptedFieldFilterException(property: $root);
		}
	}//end refuseEncryptedElementRoot()

	/**
	 * Whether the root is an array property the caller may read, so its elements can be filtered.
	 *
	 * @param ObjectFilterRun $paths The filter run.
	 * @param string          $root  The root property of the `_element` block.
	 *
	 * @return bool True when elements of the property may be filtered.
	 */
	private function mayFilterElementsOf(ObjectFilterRun $paths, string $root): bool {
		return ($paths->properties[$root]['type'] ?? null) === 'array'
			&& $this->access->relatedRows->mayReadProperty(schema: $paths->table->schema(), property: $root) !== false;
	}//end mayFilterElementsOf()

	/**
	 * Narrow the query by `_related`, `_referenced` and `_ref` blocks, or refuse it.
	 *
	 * 🔴 A REFUSAL HERE IS DELIBERATE AND MUST NOT BECOME A LOG LINE. Every
	 * other filter on this path that cannot be honoured is recorded in
	 * `$ignoredFilters` and skipped, which is right for a filter that narrows
	 * nothing. It is wrong for this one: a dropped `_related` block answers the
	 * UNFILTERED set to a deliberately narrow question, and the caller cannot
	 * tell from the response that the narrowing was never applied. So the
	 * exception travels.
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a block names a schema that cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applyRelatedRowFilters(TableFilterRun $run): void {
		$query = $run->query;
		if (self::asksForRelatedRows(query: $query) === false) {
			return;
		}

		$this->access->relatedRows->apply(
			target: new RelatedRowFilterTarget(
				qb: $run->qb,
				register: self::relatedRowsRegister(registerId: $run->table->registerId),
				organisationScopeFor: $this->relatedOrganisationScopes(query: $query)
			),
			query: $query,
			schema: $run->table->schema
		);
	}//end applyRelatedRowFilters()

	/**
	 * The register a related-row filter looks the related schema up in; refused without one.
	 *
	 * @param int|null $registerId The table's register id, or null.
	 *
	 * @return Register The register.
	 *
	 * @throws InvalidArgumentException When the table names no register.
	 */
	private static function relatedRowsRegister(?int $registerId): Register {
		if ($registerId === null) {
			throw new InvalidArgumentException(
				'A related-row filter needs to know which register to look the related schema up in. '
				. 'Filtering without it would read a table belonging to another register.'
			);
		}

		return self::registerWithId(registerId: $registerId);
	}//end relatedRowsRegister()

	/**
	 * Whether the query carries a related-row filter: `_related`, `_referenced` or `_ref`.
	 *
	 * @param array $query The request query.
	 *
	 * @return bool True when one of the keys is present.
	 */
	private static function asksForRelatedRows(array $query): bool {
		return array_key_exists('_related', $query) === true
			|| array_key_exists('_referenced', $query) === true
			|| array_key_exists(ReferenceFilterParser::KEY, $query) === true;
	}//end asksForRelatedRows()

	/**
	 * An unsaved register carrying only its id, as the related-row filters look schemas up by it.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return Register The register.
	 */
	private static function registerWithId(int $registerId): Register {
		$register = new Register();
		$register->setId($registerId);

		return $register;
	}//end registerWithId()

	/**
	 * The organisation scope of a related schema's table, decided under this query's access posture.
	 *
	 * @param array $query The request query, for `_rbac` and `_multitenancy`.
	 *
	 * @return \Closure(Schema, ?int): array{mode: string, uuids: array<int, string>} The scope per related table.
	 */
	private function relatedOrganisationScopes(array $query): \Closure {
		return fn (Schema $related, ?int $relatedRegisterId): array => $this->organisationScopeForRelated(
			query: $query,
			related: new MagicReadTable(schema: $related, registerId: $relatedRegisterId)
		);
	}//end relatedOrganisationScopes()

	/**
	 * The filtered query of a facet over a field of a referenced object, grouped per value.
	 *
	 * `_facets[_ref][<property>][<field>]`: the same filtered query the list
	 * runs, joined to the object `<property>` points to under that schema's own
	 * access predicate and organisation scope, counting each queried object
	 * once per value.
	 *
	 * @param array          $query    The request query, without `_facets`.
	 * @param MagicReadTable $table    The queried table.
	 * @param string         $property The reference property.
	 * @param string         $field    The field of the referenced schema.
	 *
	 * @return IQueryBuilder|null The grouped query (`facet_value`, `doc_count`), or null to omit the facet.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable, or the register is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function referenceFacetQuery(array $query, MagicReadTable $table, string $property, string $field): ?IQueryBuilder {
		$registerId = $this->facetRegisterId(query: $query, table: $table);
		$qb         = $this->buildFilteredQuery(query: $query, table: $table);
		$expression = $this->access->relatedRows->joinReferenceForFacet(
			target: $this->facetTarget(qb: $qb, query: $query, registerId: $registerId),
			reference: new ReferencedField(schema: $table->schema, property: $property, field: $field)
		);
		if ($expression === null) {
			return null;
		}

		return self::countedPerValue(qb: $qb, expression: $expression);
	}//end referenceFacetQuery()

	/**
	 * The related-row target a reference facet joins through.
	 *
	 * @param IQueryBuilder $qb         The filtered query.
	 * @param array         $query      The search query.
	 * @param int           $registerId The register the facet reads.
	 *
	 * @return RelatedRowFilterTarget The target.
	 */
	private function facetTarget(IQueryBuilder $qb, array $query, int $registerId): RelatedRowFilterTarget {
		return new RelatedRowFilterTarget(
			qb: $qb,
			register: self::registerWithId(registerId: $registerId),
			organisationScopeFor: $this->relatedOrganisationScopes(query: $query)
		);
	}//end facetTarget()

	/**
	 * The register a facet through a reference looks the referenced schema up in.
	 *
	 * @param array          $query The request query.
	 * @param MagicReadTable $table The queried table.
	 *
	 * @return int The register id.
	 *
	 * @throws InvalidArgumentException When neither the table nor the query names a register.
	 */
	private function facetRegisterId(array $query, MagicReadTable $table): int {
		$registerId = ($table->registerId ?? $this->registerIdFromQuery(query: $query));
		if ($registerId === null) {
			throw new InvalidArgumentException(
				'A facet through a reference needs to know which register to look the referenced schema up in.'
			);
		}

		return $registerId;
	}//end facetRegisterId()

	/**
	 * Select each value of an expression with the number of distinct objects carrying it.
	 *
	 * @param IQueryBuilder $qb         The filtered, joined query.
	 * @param string        $expression The SQL expression of the value.
	 *
	 * @return IQueryBuilder The grouped query (`facet_value`, `doc_count`).
	 */
	private static function countedPerValue(IQueryBuilder $qb, string $expression): IQueryBuilder {
		$value = $qb->createFunction($expression);
		$qb->selectAlias($value, 'facet_value')
			->addSelect($qb->createFunction('COUNT(DISTINCT t._uuid) AS doc_count'))
			->groupBy($value);

		return $qb;
	}//end countedPerValue()

	/**
	 * Refuse a query carrying `_related`, `_referenced`, `_ref` or `_element` where it cannot be honoured.
	 *
	 * 🔴 REFUSE, DO NOT DROP. The related-row filters are written for the
	 * QueryBuilder path (applyRelatedRowFilters). Underscore keys are skipped by
	 * the raw-SQL builder, so a cross-table UNION search or UNION facet carrying
	 * one answered the UNFILTERED set to a deliberately narrow question, and its
	 * counts disagreed with the single-schema facet for the same query.
	 *
	 * @param array<mixed> $query The request query.
	 *
	 * @return void
	 *
	 * @throws RelatedRowFilterNotSupportedException When the query carries either key.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
	 */
	#[\Override]
	public function refuseRelatedRowFilters(array $query): void {
		foreach (['_related', '_referenced', ReferenceFilterParser::KEY, ArrayElementFilter::KEY, RegistryLens::KEY] as $key) {
			if (array_key_exists($key, $query) === true) {
				throw new RelatedRowFilterNotSupportedException(
					message: sprintf(
						'\'%s\' filters are not supported on a query across several schemas; narrow the query to one schema. '
						. 'Answering without the filter would return rows it was meant to exclude.',
						$key
					)
				);
			}
		}
	}//end refuseRelatedRowFilters()

	/**
	 * The organisation scope a related-row subquery must apply to the related table.
	 *
	 * The SAME decision the list path takes for a table (`multitenancyApplies()`,
	 * the cascade widening, `resolveOrganizationScope()`), made for the RELATED
	 * schema with the request's own flags, so the subquery cannot consult rows
	 * the list of that table would not return. `SCOPE_ALL` when the boundary does
	 * not apply (system context, admin bypass, an RBAC rule that waives it).
	 *
	 * @param array<mixed>   $query   The request query, for `_rbac` and `_multitenancy`.
	 * @param MagicReadTable $related The related schema and the register its table lives in.
	 *
	 * @return array{mode: string, uuids: array<int, string>} The decided scope.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) admitOrganisationless() is a pure transform of the decided scope.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function organisationScopeForRelated(array $query, MagicReadTable $related): array {
		$schema  = $related->schema;
		$posture = $this->relatedReadPosture(query: $query, schema: $schema);
		$applies = $this->multitenancyApplies(schema: $schema, posture: $posture);
		if ($applies === false) {
			return ['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []];
		}

		return $this->resolvedRelatedScope(related: $related, posture: $posture);
	}//end organisationScopeForRelated()

	/**
	 * The organisation scope of a related schema, with organisationless rows admitted when the posture allows.
	 *
	 * @param MagicReadTable $related The related table.
	 * @param ReadPosture    $posture The read posture of the related read.
	 *
	 * @return array The scope, with its mode and uuids.
	 */
	private function resolvedRelatedScope(MagicReadTable $related, ReadPosture $posture): array {
		$schema = $related->schema;
		$scope  = $this->access->organizationHandler->resolveOrganizationScope(
			adminBypassEnabled: $this->access->organizationHandler->isAdminOverrideEnabled(),
			registerId: $related->registerId,
			schemaId: $schema->getId()
		);
		if ($this->organisationlessRowsAdmitted(schema: $schema, posture: $posture) === true) {
			$scope = MagicOrganizationHandler::admitOrganisationless(scope: $scope);
		}

		return $scope;
	}//end resolvedRelatedScope()

	/**
	 * The read posture a query asks for on a related schema: `_rbac`, and `_multitenancy` resolved for that schema.
	 *
	 * @param array<mixed> $query  The request query.
	 * @param Schema       $schema The related schema.
	 *
	 * @return ReadPosture The posture.
	 */
	private function relatedReadPosture(array $query, Schema $schema): ReadPosture {
		$multitenancyExplicit = $this->isExplicitlyTrue(value: ($query['_multitenancy_explicit'] ?? false));
		$resolved             = $this->resolveMultitenancyFlag(
			_multitenancy: $this->flagFromQuery(value: ($query['_multitenancy'] ?? true)),
			multitenancyExplicit: $multitenancyExplicit,
			schema: $schema
		);

		return new ReadPosture(
			rbac: $this->flagFromQuery(value: ($query['_rbac'] ?? true)),
			multitenancy: $resolved,
			multitenancyExplicit: $multitenancyExplicit
		);
	}//end relatedReadPosture()

	/**
	 * Apply metadata, object-field and ID filters to the query.
	 *
	 * Extracted from {@see buildFilteredQuery()} as a cohesive block; each filter
	 * guards itself so no-op filters add no conditions.
	 *
	 * Reserved params (e.g. `register`, `schema`, `registers`, `schemas`,
	 * `extend`) carry query CONTEXT, not object-field filters. They are NOT
	 * underscore-prefixed, so without the {@see isObjectFieldFilterKey()} guard
	 * they leak into applyObjectFilters(), which treats them as unknown schema
	 * properties and emits a `1 = 0` condition — silently returning ZERO results.
	 * This is why `ObjectService::findAll(['filters' => ['register' => …,
	 * 'schema' => …, …]])` (which always injects register/schema into the
	 * filters) could not surface a just-written object in-request. Mirror the
	 * raw-SQL UNION path, which already excludes getReservedParams().
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 */
	private function applyContentFilters(TableFilterRun $run): void {
		// Apply metadata filters.
		$metadataFilters = $run->query['@self'] ?? [];
		if (empty($metadataFilters) === false) {
			$this->applyMetadataFilters(qb: $run->qb, filters: $metadataFilters);
		}

		// Apply object field filters (schema-specific columns).
		$objectFilters = $this->objectFieldFilters(query: $run->query);
		if (empty($objectFilters) === false) {
			$this->applyObjectFilters(run: $run, filters: $objectFilters);
		}

		// Apply ID filtering if provided.
		$ids = $run->query['_ids'] ?? null;
		if ($ids !== null && empty($ids) === false) {
			$this->applyIdFilters(qb: $run->qb, ids: $ids);
		}

		// The `_where` condition tree: one parenthesised expression, after the
		// flat filters and before RBAC and organisation scoping, which stay
		// outside it and cannot be widened by an OR.
		$this->applyConditionGroup(run: $run);
	}//end applyContentFilters()

	/**
	 * The query keys that filter on an object field, without the reserved context params.
	 *
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return array<string, mixed> The object-field filters.
	 */
	private function objectFieldFilters(array $query): array {
		return array_filter(
			$query,
			fn ($key): bool => $this->isObjectFieldFilterKey(key: $key),
			ARRAY_FILTER_USE_KEY
		);
	}//end objectFieldFilters()

	/**
	 * Apply the personal lenses, full-text search and relation filters.
	 *
	 * Extracted from {@see buildFilteredQuery()} as a cohesive block. The lenses
	 * are resolved IN the query so the page, the total and the facets cannot
	 * disagree about what was excluded; each filter guards itself so this method
	 * keeps its branch count and no-op filters add no conditions.
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
	 */
	private function applyLensAndSearchFilters(TableFilterRun $run): void {
		$qb     = $run->qb;
		$query  = $run->query;
		// The unread lens, resolved IN the query so the page, the total and the
		// facets cannot disagree about what was excluded.
		$this->applyUnreadFilter(qb: $qb, userId: ($query['_unreadFor'] ?? null));

		// The following lens, resolved in the query for the same reason.
		// `_watchingFor` also answers the deprecated `_favourite=true`, since a
		// favourite is a follow (`merge-follow-and-favourites`). The recent lens
		// needs no filter here: it arrives as `_ids`, resolved from the audit
		// trail's read history at the edge (SearchQueryHandler), so every search
		// path honours it, the cross-table UNION included.
		$this->applyPersonalLensFilter(qb: $qb, userId: ($query['_watchingFor'] ?? null));

		// The registry subscription lenses, `_registry[state]` / `_registry[updatedBefore]`.
		$this->applyRegistryLens(qb: $qb, query: $query);

		// Apply full-text search if provided.
		// Fuzzy matching is only enabled when _fuzzy=true parameter is explicitly set.
		$search = $query['_search'] ?? null;
		if ($search !== null && trim($search) !== '') {
			$fuzzyEnabled = $this->isFuzzySearchEnabled(fuzzyParam: $query['_fuzzy'] ?? null);
			$this->applyFullTextSearch(run: $run, fuzzyEnabled: $fuzzyEnabled);
		}

		$this->applyRelationsContains(qb: $qb, query: $query);

		// Apply dotted relation-field filters: `_relations.<field>` => <id>.
		$this->applyRelationFieldFilters(qb: $qb, query: $query);
	}//end applyLensAndSearchFilters()

	/**
	 * Refuse a filter or sort on a property the caller may not read; reserved keys are not filters.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ExplicitRevealQueryException When the query filters or sorts on such a property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	private function refuseUnreadablePropertyQuery(array $query, Schema $schema): void {
		$this->access->relatedRows->refuseUnreadableFilterOrSort(
			query: array_filter(
				$query,
				fn ($key): bool => str_starts_with((string)$key, '_') === true || $this->isObjectFieldFilterKey(key: (string)$key) === true,
				ARRAY_FILTER_USE_KEY
			),
			schema: $schema
		);
	}//end refuseUnreadablePropertyQuery()

	/**
	 * Decide whether a query key is a genuine object-field filter.
	 *
	 * Excludes the `@self` metadata bag, every underscore-prefixed system
	 * param, and every reserved context param (`register`, `schema`,
	 * `registers`, `schemas`, `extend`). Without the reserved-param exclusion,
	 * context keys leak into applyObjectFilters() and force a `1 = 0` condition
	 * (they are not schema columns), silently returning zero results.
	 *
	 * @param string $key The query key to classify.
	 *
	 * @return bool True when the key is an object-field filter.
	 */
	private function isObjectFieldFilterKey(string $key): bool {
		if ($key === '@self' || str_starts_with($key, '_') === true) {
			return false;
		}

		return in_array($key, $this->getReservedParams(), true) === false;
	}//end isObjectFieldFilterKey()

	/**
	 * Apply every dotted relation-field filter (`_relations.<field>` => <id>)
	 * present in the query to the QueryBuilder.
	 *
	 * Each pair matches only objects whose `_relations` references <id> under
	 * the named relation field (honouring the filter VALUE, not merely the
	 * presence of the relation field).
	 *
	 * @param IQueryBuilder $qb Query builder to modify.
	 * @param array<string,mixed> $query The full search query.
	 *
	 * @return void
	 */
	private function applyRelationFieldFilters(IQueryBuilder $qb, array $query): void {
		foreach ($this->extractRelationFieldFilters(query: $query) as $relField => $relValue) {
			$this->applyRelationFieldFilter(qb: $qb, match: new RelationFieldMatch(field: $relField, value: $relValue));
		}
	}//end applyRelationFieldFilters()

	/**
	 * Build WHERE conditions as raw SQL for one magic table (see buildWhereConditionsSql()).
	 *
	 * @param WhereClauseRequest $request The request query, the table and its known columns.
	 *
	 * @return string[] Array of SQL WHERE conditions (without leading AND/WHERE).
	 *
	 * @throws UnknownMetadataFieldException When a `@self` key names no metadata column.
	 * @throws RelatedRowFilterNotSupportedException When the query carries `_related` or `_referenced`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 */
	#[\Override]
	public function buildWhereClause(WhereClauseRequest $request): array {
		$query = $this->admittedWhereQuery(request: $request);

		// Get connection for value quoting through QueryBuilder.
		$qb = $this->core->db->getQueryBuilder();
		$connection = $qb->getConnection();
		// Detect platform once and pass down (avoids per-UNION-arm DBAL lookups).
		$isPostgres = $this->isPostgresPlatform();
		$run = new ConditionSqlRun(query: $query, table: $request->table, connection: $connection, isPostgres: $isPostgres);

		return $this->whereConditionsSql(run: $run, existingColumns: $request->existingColumns);
	}//end buildWhereClause()

	/**
	 * The request query with plain identifier filters lifted, after the refusals a UNION arm applies.
	 *
	 * @param WhereClauseRequest $request The request query, the table and its known columns.
	 *
	 * @return array<string, mixed> The query to build conditions from.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the query carries `_related` or `_referenced`.
	 */
	private function admittedWhereQuery(WhereClauseRequest $request): array {
		$schema = $request->table->schema;
		// A plain `id`/`uuid` filter the schema does not declare selects by identifier.
		$query = (new IdentifierFilterLift())->lift(query: $request->query, properties: $schema->getProperties());
		$this->refuseRelatedRowFilters(query: $query);
		$this->access->explicitReveal?->refuseOracleQuery(query: $query, schema: $schema);
		$this->refuseUnreadablePropertyQuery(query: $query, schema: $schema);
		return $query;
	}//end admittedWhereQuery()

	/**
	 * Every WHERE condition of one UNION arm, in the order buildWhereClause() documents.
	 *
	 * @param ConditionSqlRun         $run             The query, the table, the connection and the platform.
	 * @param array<int, string>|null $existingColumns The columns the table has; null when unknown.
	 *
	 * @return string[] The SQL conditions.
	 *
	 * @throws UnknownMetadataFieldException When a `@self` key names no metadata column.
	 */
	private function whereConditionsSql(ConditionSqlRun $run, ?array $existingColumns): array {
		$conditions = array_merge(
			$this->lifecycleConditionsSql(run: $run),
			$this->boundaryConditionsSql(run: $run)
		);

		// 3. `@self` metadata filters.
		// This step was missing entirely: the comment numbering jumped 2 → 4 and
		// buildObjectFilterConditionsSql() skips every `@`-prefixed key, so a
		// metadata filter was silently DROPPED on the UNION path. A dropped
		// filter returns too MANY rows, which is the dangerous direction — the
		// single-table path returned too few for the same query.
		$conditions = array_merge($conditions, $this->buildMetadataFilterConditionsSql(run: $run));

		// `_ids`, as applyIdFilters() applies it on the QueryBuilder path. It
		// was missing here, so a cross-table `_recent=true` search (the lens
		// arrives as `_ids`) returned every row of every arm.
		// 4. Full-text search filter with optional fuzzy matching. Either may be absent.
		$optional = array_filter(
			[
				$this->idConditionSql(query: $run->query, connection: $run->connection),
				$this->fullTextConditionSql(run: $run, existingColumns: $existingColumns),
			],
			static fn (?string $condition): bool => $condition !== null
		);

		return array_merge($conditions, array_values($optional), $this->fieldConditionsSql(run: $run));
	}//end whereConditionsSql()

	/**
	 * The full-text `_search` condition of one UNION arm, with optional fuzzy matching; null without a search term.
	 *
	 * @param ConditionSqlRun         $run             The query, the table, the connection and the platform.
	 * @param array<int, string>|null $existingColumns The columns the table has; null when unknown.
	 *
	 * @return string|null The SQL condition.
	 */
	private function fullTextConditionSql(ConditionSqlRun $run, ?array $existingColumns): ?string {
		$query  = $run->query;
		$search = $query['_search'] ?? null;
		if ($search === null || trim($search) === '') {
			return null;
		}

		$scope = new SearchLeafScope(schema: $run->schema(), isPostgres: $run->isPostgres);
		$scope->fuzzyEnabled    = $this->isFuzzySearchEnabled(fuzzyParam: $query['_fuzzy'] ?? null);
		$scope->connection      = $run->connection;
		$scope->existingColumns = $existingColumns;
		$scope->folding         = $this->searchFolding(query: $query);
		$scope->stemming        = $this->stemmingConfiguration(isPostgres: $run->isPostgres, query: $query);
		return $this->buildSearchConditionSql(search: trim($search), scope: $scope);
	}//end fullTextConditionSql()

	/**
	 * The field conditions of one UNION arm: object fields, TMLO metadata fields and dotted relation fields.
	 *
	 * @param ConditionSqlRun $run The query, the table, the connection and the platform.
	 *
	 * @return array<int, string> The SQL conditions.
	 */
	private function fieldConditionsSql(ConditionSqlRun $run): array {
		return array_merge(
			// 5. Object field filters (non-reserved, non-metadata).
			$this->buildObjectFilterConditionsSql(run: $run),
			// 6. TMLO metadata JSON field filters (tmlo.archiefstatus, tmlo.archiefnominatie, etc.).
			$this->buildTmloFilterConditionsSql(query: $run->query, connection: $run->connection, isPostgres: $run->isPostgres),
			// 7. Dotted relation-field filters (`_relations.<field>` => <id>).
			$this->buildRelationFilterConditionsSql(query: $run->query, connection: $run->connection)
		);
	}//end fieldConditionsSql()

	/**
	 * The `_ids` restriction, as one SQL fragment: uuid or slug.
	 *
	 * The string-built twin of applyIdFilters(). Every value is quoted by the
	 * connection, because this SQL is concatenated and cannot bind.
	 *
	 * @param array $query      The query parameters.
	 * @param mixed $connection The connection, for value quoting.
	 *
	 * @return string|null The condition, or null when no `_ids` restriction was asked.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function idConditionSql(array $query, mixed $connection): ?string {
		$ids = ($query['_ids'] ?? null);
		if (is_array($ids) === false || $ids === []) {
			return null;
		}

		$quoted = implode(
			', ',
			array_map(static fn ($id): string => (string) $connection->quote((string) $id), array_values($ids))
		);

		return '(_uuid IN ('.$quoted.') OR _slug IN ('.$quoted.'))';
	}//end idConditionSql()

	/**
	 * The deleted and archived predicates, as SQL fragments.
	 *
	 * Spelled here as well as in `applyBasicFilters()` because the two paths
	 * build the same WHERE by different means, and a condition added to only
	 * one of them is exactly the drift that made the UNION path silently
	 * return MORE rows than the single-table path for the same query. Too many
	 * rows is the dangerous direction, and an archived record surfacing in a
	 * working list is that failure with a record attached.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] The conditions, without leading AND.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function lifecycleConditionsSql(ConditionSqlRun $run): array {
		$query   = $run->query;
		$columns = new LifecycleColumns(prefix: '', missing: $this->missingMetadataColumns(tableName: $run->table->tableName));
		$lens    = new DeletedLens();

		// Decision 201: drafts stay out of a list unless asked for, on this
		// path as on applyBasicFilters(), with the caller's own kept in view.
		$conditions = [
			$lens->condition(mode: $lens->mode(query: $query), columnPrefix: ''),
			$this->archivedConditionSql(mode: $this->resolveArchivedMode(query: $query), columns: $columns),
			$this->draftConditionSql(
				columns: $columns,
				request: new DraftListRequest(query: $query, schema: $run->schema(), owner: $this->quotedDraftOwner())
			),
			$this->preservedConditionSql(query: $query, schema: $run->schema(), columns: $columns),
		];

		return array_values(array_filter($conditions, static fn (?string $condition): bool => $condition !== null));
	}//end lifecycleConditionsSql()

	/**
	 * The current user as a quoted SQL literal, the owner whose drafts stay in view; null without a user.
	 *
	 * @return string|null The quoted user id.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-list-must-hide-drafts-unless-asked
	 */
	private function quotedDraftOwner(): ?string {
		$userId = $this->access->rbacHandler->getCurrentUserId();
		if ($userId === null || $userId === '') {
			return null;
		}

		return (string)$this->core->db->getQueryBuilder()->getConnection()->quote($userId);
	}//end quotedDraftOwner()

	/**
	 * The preservation predicate, or null when it puts no condition on the list.
	 *
	 * Spelled once in PreservedListLens for this path and applyBasicFilters().
	 * A table without a `_tmlo` column holds no preserved row.
	 *
	 * @param array<string, mixed> $query   The search query.
	 * @param Schema|null          $schema  The schema listed.
	 * @param LifecycleColumns     $columns The table alias and the metadata columns this table lacks.
	 *
	 * @return string|null The predicate, without a leading AND.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	private function preservedConditionSql(array $query, ?Schema $schema, LifecycleColumns $columns): ?string {
		$lens = new PreservedListLens();

		return $lens->clauseFor(
			listing: new PreservedListing(
				mode: $lens->modeFor(query: $query),
				schema: $schema,
				platform: (string)$this->core->db->getDatabaseProvider(),
				columnMissing: $columns->lacks(column: PreservedListLens::COLUMN)
			),
			columnPrefix: $columns->prefix
		);
	}//end preservedConditionSql()

	/**
	 * The metadata columns a table is known to lack after an attempt to heal it.
	 *
	 * Empty in the normal case: a table is healed on its first use, before it
	 * is queried. Only a table the healer could not alter (no permission, or a
	 * DDL deferred out of an open transaction) answers non-empty.
	 *
	 * @param string|null $tableName Bare magic table name, null when unknown.
	 *
	 * @return string[] Missing metadata column names.
	 */
	private function missingMetadataColumns(?string $tableName): array {
		if ($this->columns->metadataColumns === null || $tableName === null || $tableName === '') {
			return [];
		}

		return $this->columns->metadataColumns->missingFor(tableName: $tableName);
	}//end missingMetadataColumns()

	/**
	 * The archive predicate, or null when it puts no condition on the list.
	 *
	 * A table without an `_archived` column holds no archived row, so the
	 * working set is every row and the archived lens is empty. Saying so in SQL
	 * is exact, not an approximation, and it keeps a table that could not be
	 * healed answering instead of failing every request.
	 *
	 * @param string           $mode    One of the ARCHIVED_* constants.
	 * @param LifecycleColumns $columns The table alias and the metadata columns this table lacks.
	 *
	 * @return string|null The predicate, without a leading AND.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function archivedConditionSql(string $mode, LifecycleColumns $columns): ?string {
		if ($mode === self::ARCHIVED_ANY) {
			return null;
		}

		if ($columns->lacks(column: '_archived') === true) {
			return $this->archivedWithoutColumnSql(mode: $mode);
		}

		if ($mode === self::ARCHIVED_ONLY) {
			return $columns->prefix.'_archived IS NOT NULL';
		}

		return $columns->prefix.'_archived IS NULL';
	}//end archivedConditionSql()

	/**
	 * The archive predicate of a table without an `_archived` column: it holds
	 * no archived row, so the archived lens is empty and the working set is all of it.
	 *
	 * @param string $mode One of the ARCHIVED_* constants.
	 *
	 * @return string|null The predicate, or null when every row is in scope.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function archivedWithoutColumnSql(string $mode): ?string {
		if ($mode === self::ARCHIVED_ONLY) {
			return '1=0';
		}

		return null;
	}//end archivedWithoutColumnSql()

	/**
	 * The draft predicate (decision 201), or null when it puts no condition on the list.
	 *
	 * Without a `_status` column no row is a draft, so the default lens keeps
	 * every row and the drafts-only lens is empty.
	 *
	 * @param LifecycleColumns $columns The column prefix and the metadata columns the table lacks.
	 * @param DraftListRequest $request The query, the schema listed and the caller.
	 *
	 * @return string|null The predicate, without a leading AND.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-schema-must-be-able-to-keep-the-callers-own-drafts-out-of-its-lists
	 */
	private function draftConditionSql(LifecycleColumns $columns, DraftListRequest $request): ?string {
		$lens = new DraftListLens();
		$mode = $lens->modeFor(query: $request->query, schema: $request->schema);

		if ($columns->lacks(column: '_status') === true) {
			if ($mode === DraftListLens::ONLY) {
				return '1=0';
			}

			return null;
		}

		return $lens->clauseFor(listing: new DraftListing(mode: $mode, owner: $request->owner), columnPrefix: $columns->prefix);
	}//end draftConditionSql()

	/**
	 * The organisation and RBAC predicates, as SQL fragments.
	 *
	 * The organisation boundary used to be missing here, and missing meant
	 * OPEN. The RBAC half has carried the scope-and-grant predicate since
	 * object-level-sharing landed, so the union path decided private scope and
	 * per-object grants correctly while returning rows from OTHER
	 * organisations, measured by
	 * `PrivateScopeParityIntegrationTest::testUnionPathDoesNotCrossTheTenantEdge`,
	 * which asserted the leak so that closing it would fail the test rather
	 * than pass unnoticed.
	 *
	 * The decision is the SAME one the QueryBuilder path takes
	 * (`multitenancyApplies()`); only the rendering differs, because these
	 * callers build SQL by string concatenation and cannot bind parameters.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] The conditions, without leading AND.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function boundaryConditionsSql(ConditionSqlRun $run): array {
		$conditions = $this->organisationBoundaryConditionsSql(run: $run);
		if (($run->query['_rbac'] ?? true) === true) {
			return array_merge($conditions, $this->rbacConditionsSql(run: $run));
		}

		// A read that skips RBAC (an administrator's) still honours a scale that binds administrators.
		return array_merge($conditions, $this->administratorScaleConditionsSql(run: $run));
	}//end boundaryConditionsSql()

	/**
	 * The RBAC condition of a read that applies RBAC; none when the schema grants the caller everything.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] The RBAC condition, or none.
	 */
	private function rbacConditionsSql(ConditionSqlRun $run): array {
		$rbacCondition = $this->buildRbacConditionSql(schema: $run->schema(), tableName: $run->table->tableName);
		if ($rbacCondition === null) {
			return [];
		}

		return [$rbacCondition];
	}//end rbacConditionsSql()

	/**
	 * The classification condition a scale that binds administrators puts on a read that skips RBAC.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] The classification condition, or none.
	 */
	private function administratorScaleConditionsSql(ConditionSqlRun $run): array {
		$classification = $this->access->rbacHandler->administratorClassificationSql(
			call: (new RbacAccessCall(schema: $run->schema()))->onTable(tableName: $run->table->tableName)
		);
		if ($classification === null) {
			return [];
		}

		return [$classification];
	}//end administratorScaleConditionsSql()

	/**
	 * The organisation predicate of the union path, when multitenancy applies to the read
	 *
	 * The decision is the SAME one the QueryBuilder path takes
	 * (`multitenancyApplies()`); only the rendering differs.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] The organisation condition, or none.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function organisationBoundaryConditionsSql(ConditionSqlRun $run): array {
		$posture = $this->boundaryPosture(run: $run);
		$applies = $this->multitenancyApplies(schema: $run->schema(), posture: $posture);
		if ($applies === false) {
			return [];
		}

		return $this->scopedOrganisationConditionsSql(run: $run, posture: $posture);
	}//end organisationBoundaryConditionsSql()

	/**
	 * The read posture a union-path query asks for: its `_rbac` flag, its
	 * resolved `_multitenancy` flag and whether multitenancy was asked explicitly
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return ReadPosture The posture.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function boundaryPosture(ConditionSqlRun $run): ReadPosture {
		$query                = $run->query;
		$multitenancyExplicit = $this->isExplicitlyTrue(value: $query['_multitenancy_explicit'] ?? false);
		$resolvedMultitenancy = $this->resolveMultitenancyFlag(
			_multitenancy: $this->flagFromQuery(value: ($query['_multitenancy'] ?? true)),
			multitenancyExplicit: $multitenancyExplicit,
			schema: $run->schema()
		);

		return new ReadPosture(
			rbac: $this->flagFromQuery(value: ($query['_rbac'] ?? true)),
			multitenancy: $resolvedMultitenancy,
			multitenancyExplicit: $multitenancyExplicit
		);
	}//end boundaryPosture()

	/**
	 * The organisation condition of the union path, widened by the schema's
	 * cross-organisation branch unless multitenancy was asked explicitly
	 *
	 * @param ConditionSqlRun $run     The condition pass: query, table, connection and platform.
	 * @param ReadPosture     $posture The read posture of the query.
	 *
	 * @return string[] The condition, or none when every row is in scope.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function scopedOrganisationConditionsSql(ConditionSqlRun $run, ReadPosture $posture): array {
		$orgCondition = $this->buildOrganizationConditionSql(
			boundary: $this->organisationBoundaryFor(run: $run, posture: $posture),
			connection: $run->connection
		);
		$crossBranch  = $this->crossOrganisationBranchSql(schema: $run->schema(), posture: $posture);
		if ($orgCondition === null) {
			return [];
		}

		return [$this->orWithBranch(condition: $orgCondition, branch: $crossBranch)];
	}//end scopedOrganisationConditionsSql()

	/**
	 * A condition OR-ed with a branch when there is one.
	 *
	 * @param string      $condition The condition.
	 * @param string|null $branch    The branch to OR with, or null for none.
	 *
	 * @return string The condition, parenthesised with its branch when the branch exists.
	 */
	private function orWithBranch(string $condition, ?string $branch): string {
		if ($branch === null) {
			return $condition;
		}

		return '(' . $condition . ' OR ' . $branch . ')';
	}//end orWithBranch()

	/**
	 * The organisation boundary of a union-path read: its register, schema, and
	 * whether org-less rows are admitted through the RBAC cascade
	 *
	 * @param ConditionSqlRun $run     The condition pass: query, table, connection and platform.
	 * @param ReadPosture     $posture The read posture of the query.
	 *
	 * @return OrganisationBoundary The boundary.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function organisationBoundaryFor(ConditionSqlRun $run, ReadPosture $posture): OrganisationBoundary {
		$schema = $run->schema();
		return new OrganisationBoundary(
			registerId: ($run->table->registerId ?? $this->registerIdFromQuery(query: $run->query)),
			schemaId: $schema->getId(),
			withOrgless: $this->organisationlessRowsAdmitted(schema: $schema, posture: $posture)
		);
	}//end organisationBoundaryFor()

	/**
	 * The schema's cross-organisation branch, unless multitenancy was asked explicitly
	 *
	 * @param Schema      $schema  The schema read.
	 * @param ReadPosture $posture The read posture of the query.
	 *
	 * @return string|null The branch SQL, or null when there is none.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function crossOrganisationBranchSql(Schema $schema, ReadPosture $posture): ?string {
		if ($posture->multitenancyExplicit === false && $this->access->rbacHandler->hasCrossOrganisationBranch(schema: $schema) === true) {
			return $this->access->rbacHandler->getCrossOrganisationBranchSql(schema: $schema);
		}

		return null;
	}//end crossOrganisationBranchSql()

	/**
	 * Read a reserved boolean flag out of a query, failing closed.
	 *
	 * Query-string parameters arrive as strings, so `"false"` must not be read
	 * as the boolean true simply because it is a non-empty string, and `"true"`
	 * must not be read as false because it is not identical to true. A value
	 * that means neither (an array, an object, a typo) leaves the boundary ON:
	 * the only flag this reads is one that TURNS ACCESS CONTROL OFF, and an
	 * unreadable request is not permission to skip it.
	 *
	 * @param mixed $value The raw query value.
	 *
	 * @return bool The flag, defaulting to true.
	 */
	private function flagFromQuery(mixed $value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		$parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		if ($parsed === null) {
			return true;
		}

		return $parsed;
	}//end flagFromQuery()

	/**
	 * Whether the organisation filter applies to this read; OrganisationBoundaryRules decides.
	 *
	 * @param Schema      $schema  The schema being read.
	 * @param ReadPosture $posture The read posture.
	 *
	 * @return bool True when the organisation filter must be emitted.
	 */
	private function multitenancyApplies(Schema $schema, ReadPosture $posture): bool {
		return $this->getOrganisationBoundary()->multitenancyApplies(schema: $schema, posture: $posture);
	}//end multitenancyApplies()

	/**
	 * Whether rows without an organisation are admitted; OrganisationBoundaryRules decides.
	 *
	 * @param Schema      $schema  The schema being read.
	 * @param ReadPosture $posture The read posture.
	 *
	 * @return bool True when organisation-less rows are admitted.
	 */
	private function organisationlessRowsAdmitted(Schema $schema, ReadPosture $posture): bool {
		return $this->getOrganisationBoundary()->organisationlessRowsAdmitted(schema: $schema, posture: $posture);
	}//end organisationlessRowsAdmitted()

	/**
	 * Render the organisation boundary as raw SQL, for the string-built paths.
	 *
	 * The DECISION is {@see MagicOrganizationHandler::resolveOrganizationScope()},
	 * the single source of truth; this only renders it, the way
	 * `AggregationRunner` renders the same decision for its native SQL. The
	 * column is unqualified (`_organisation`, not `t._organisation`) because
	 * every caller of {@see buildWhereConditionsSql()} builds `FROM <table>`
	 * with no alias, exactly as the `_deleted IS NULL` condition above does.
	 *
	 * An unknown mode FAILS CLOSED here rather than returning null. The
	 * aggregation renderer can answer an unknown mode by refusing and falling
	 * back to the PHP path; a UNION arm has nothing to fall back to, so the only
	 * safe answer to "I cannot render this boundary" is to return no rows.
	 *
	 * @param OrganisationBoundary $boundary   The register, schema and org-less admission of the table.
	 * @param object               $connection The connection that quotes the organisation uuids.
	 *
	 * @return string|null The SQL condition, or null when every row is in scope.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) admitOrganisationless() is a pure transform of the decided scope.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function buildOrganizationConditionSql(OrganisationBoundary $boundary, object $connection): ?string {
		$scope = $this->organisationScopeFor(boundary: $boundary);

		// Read the mode rather than assume it: a decision that arrives without
		// one is a decision this renderer cannot read, and the answer to that is
		// the empty set, not the whole table.
		$mode = ($scope['mode'] ?? null);

		if ($mode === MagicOrganizationHandler::SCOPE_ALL) {
			return null;
		}

		if ($mode === MagicOrganizationHandler::SCOPE_NULL_ONLY) {
			return '_organisation IS NULL';
		}

		if (in_array($mode, [MagicOrganizationHandler::SCOPE_IN, MagicOrganizationHandler::SCOPE_IN_OR_NULL], true) === false) {
			// SCOPE_NONE, and anything this renderer does not know.
			return '1 = 0';
		}

		return $this->organisationInConditionSql(scope: $scope, connection: $connection);
	}//end buildOrganizationConditionSql()

	/**
	 * The `_organisation IN (...)` condition of a scope that names organisations
	 *
	 * @param array{mode: string, uuids?: array<int, mixed>} $scope      The decided scope, SCOPE_IN or SCOPE_IN_OR_NULL.
	 * @param object                                         $connection The connection that quotes the organisation uuids.
	 *
	 * @return string The SQL condition.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
	 */
	private function organisationInConditionSql(array $scope, object $connection): string {
		$uuids = array_values(array_filter(
			($scope['uuids'] ?? []),
			static fn ($uuid): bool => is_string($uuid) === true && $uuid !== ''
		));

		if (empty($uuids) === true) {
			// "In these organisations" with no organisations named is the empty
			// set, not everything.
			return '1 = 0';
		}

		$quoted    = array_map(static fn (string $uuid): string => $connection->quote($uuid), $uuids);
		$condition = '_organisation IN (' . implode(', ', $quoted) . ')';
		if ($scope['mode'] === MagicOrganizationHandler::SCOPE_IN_OR_NULL) {
			// SQL `IN` never matches NULL, so the org-less rows an admin may see
			// need their own disjunct. Leaving it out is how the aggregation API
			// once made every org-less row invisible.
			$condition = '(' . $condition . ' OR _organisation IS NULL)';
		}

		return $condition;
	}//end organisationInConditionSql()

	/**
	 * Build the RBAC SQL condition
	 *
	 * @param Schema      $schema    Schema for RBAC rules
	 * @param string|null $tableName The bare magic table, so a missing `_status` column is left out of the draft predicate
	 *
	 * @return string|null SQL condition or null if no RBAC filtering needed
	 */
	private function buildRbacConditionSql(Schema $schema, ?string $tableName = null): ?string {
		$rbacResult = $this->access->rbacHandler->buildRbacConditionsSql(call: (new RbacAccessCall(schema: $schema))->onTable(tableName: $tableName));

		// Bypass: no RBAC filtering needed, the user has full access.
		if ($rbacResult['bypass'] === true) {
			return null;
		}

		// No access conditions met: deny all.
		if (empty($rbacResult['conditions']) === true) {
			return '1=0';
		}

		// OR together all RBAC conditions (access if ANY matches).
		return '(' . implode(' OR ', $rbacResult['conditions']) . ')';
	}//end buildRbacConditionSql()

	/**
	 * Build the full-text search SQL condition with optional fuzzy matching
	 *
	 * Fuzzy matching (pg_trgm similarity) is only enabled when _fuzzy=true parameter is set.
	 * This gives users control over the performance vs typo-tolerance trade-off.
	 * Without _fuzzy=true: ~140ms (ILIKE only)
	 * With _fuzzy=true: ~160ms (ILIKE + similarity on _name)
	 *
	 * A term carrying AND/OR/NOT, brackets, a quoted phrase or a wildcard is
	 * parsed and compiled; anything else keeps the substring match this search
	 * has always applied, byte for byte.
	 *
	 * @param string          $search Trimmed search term
	 * @param SearchLeafScope $scope  The schema, connection, platform, columns and fuzzy flag
	 *
	 * @return string The SQL condition.
	 */
	private function buildSearchConditionSql(string $search, SearchLeafScope $scope): string {
		if ($this->termParser->needsParsing(term: $search) === true) {
			return $this->compileParsedSearch(search: $search, scope: $scope);
		}

		$leaf     = $scope->term(pattern: ('%' . $search . '%'), literal: $search);
		$leafSql  = $this->buildSearchLeafSql(leaf: $leaf);
		$stemmed  = $this->stemmedLeafConditions(leaf: $leaf);
		if ($stemmed === []) {
			return $leafSql;
		}

		return '(' . $leafSql . ' OR ' . implode(' OR ', $stemmed) . ')';
	}//end buildSearchConditionSql()

	/**
	 * Compile a search term with operators (quotes, OR, minus) into one SQL condition.
	 *
	 * @param string          $search The raw search term.
	 * @param SearchLeafScope $scope  The scope the leaves are built in.
	 *
	 * @return string The SQL condition.
	 */
	private function compileParsedSearch(string $search, SearchLeafScope $scope): string {
		return $this->termCompiler->compile(
			node: $this->termParser->parse(term: $search),
			leafBuilder: fn (string $pattern, string $literal): string => $this->buildSearchLeafSql(
				leaf: $scope->nullSafeTerm(pattern: $pattern, literal: $literal)
			)
		);
	}//end compileParsedSearch()

	/**
	 * The stemmed matches of an operator-free term on the UNION path: name,
	 * description and summary in one expression, then each searchable property.
	 *
	 * @param SearchLeaf $leaf The term in its scope.
	 *
	 * @return array<int, string> The conditions; none when the scope does not stem.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function stemmedLeafConditions(SearchLeaf $leaf): array {
		$config = $leaf->scope->stemming;
		if ($config === null) {
			return [];
		}

		$query      = TextSearchSql::query(config: $config, quotedTerm: $leaf->quote(value: $leaf->literal));
		$conditions = [TextSearchSql::metadataVector(config: $config) . ' @@ ' . $query];
		foreach (array_keys($this->searchableProperties(scope: $leaf->scope)) as $propName) {
			$column       = $this->searchColumn(scope: $leaf->scope, propName: $propName);
			$conditions[] = TextSearchSql::vector(config: $config, column: $column) . ' @@ ' . $query;
		}

		return $conditions;
	}//end stemmedLeafConditions()

	/**
	 * The configuration this search stems with: the saved one on PostgreSQL, unless it is `simple`.
	 *
	 * None for `_accents=exact`: a language's stemmer strips accents itself
	 * (Dutch folds é to e before stemming), so the stemmed match would still
	 * find "Café" for `cafe` where the request asked to compare accents.
	 *
	 * @param bool                 $isPostgres Whether the platform is PostgreSQL.
	 * @param array<string, mixed> $query      The search query.
	 *
	 * @return string|null The configuration, or null for the substring match alone.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	private function stemmingConfiguration(bool $isPostgres, array $query = []): ?string {
		if ($this->stemmingSuppressed(isPostgres: $isPostgres, query: $query) === true) {
			return null;
		}

		$config = $this->settings->textSearch->configured();
		if ($config === 'simple') {
			return null;
		}

		return $config;
	}//end stemmingConfiguration()

	/**
	 * Whether a search skips stemming: not PostgreSQL, no text search configured, or exact accents asked
	 *
	 * @param bool  $isPostgres Whether the database is PostgreSQL.
	 * @param array $query      The search query.
	 *
	 * @return bool True when no stemming configuration applies
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 */
	private function stemmingSuppressed(bool $isPostgres, array $query): bool {
		if ($isPostgres === false || $this->settings->textSearch === null) {
			return true;
		}

		return SearchFolding::requestsExact(value: ($query['_accents'] ?? null)) === true;
	}//end stemmingSuppressed()

	/**
	 * Build the SQL for one literal term across every searchable column.
	 *
	 * The boolean compiler calls it once per leaf while the column rules stay in one place.
	 *
	 * @param SearchLeaf $leaf The term in its scope.
	 *
	 * @return string The SQL condition, already parenthesised.
	 */
	private function buildSearchLeafSql(SearchLeaf $leaf): string {
		$searchConditions = array_merge($this->propertyLeafConditions(leaf: $leaf), $this->metadataLeafConditions(leaf: $leaf));

		// Add fuzzy matching ONLY for _name when explicitly requested via _fuzzy=true.
		// This uses pg_trgm similarity() for typo tolerance at ~13% performance cost.
		if ($leaf->scope->fuzzyEnabled === true) {
			$searchConditions[] = $leaf->similarity(plain: '_name::text', text: '_name::text');
		}

		return '(' . implode(' OR ', $searchConditions) . ')';
	}//end buildSearchLeafSql()

	/**
	 * The text match of a search leaf on the metadata text fields.
	 *
	 * @param SearchLeaf $leaf The search leaf.
	 *
	 * @return array<int, string> One condition per metadata text column.
	 */
	private function metadataLeafConditions(SearchLeaf $leaf): array {
		$likePattern = $leaf->quote(value: $leaf->pattern);
		$conditions  = [];
		foreach (['_name', '_description', '_summary'] as $metadataColumn) {
			$conditions[] = $leaf->columnMatch(column: $metadataColumn, likePattern: $likePattern);
		}

		return $conditions;
	}//end metadataLeafConditions()

	/**
	 * The raw-SQL conditions of one term over the schema's own columns.
	 *
	 * @param SearchLeaf $leaf The term in its scope.
	 *
	 * @return array<int, string> One condition per searchable column.
	 */
	private function propertyLeafConditions(SearchLeaf $leaf): array {
		$conditions = [];
		foreach ($this->searchableProperties(scope: $leaf->scope) as $propName => $propDef) {
			$conditions[] = $this->propertyLeafCondition(leaf: $leaf, propName: $propName, propDef: $propDef);
		}

		return $conditions;
	}//end propertyLeafConditions()

	/**
	 * The search condition of one searchable property.
	 *
	 * @param SearchLeaf $leaf     The search leaf.
	 * @param int|string $propName The property name.
	 * @param array      $propDef  The property definition.
	 *
	 * @return string The condition.
	 */
	private function propertyLeafCondition(SearchLeaf $leaf, int|string $propName, array $propDef): string {
		$quotedCol = $this->searchColumn(scope: $leaf->scope, propName: $propName);
		$matchType = $this->searchProfile()->matchTypeFor(property: $propDef);
		// The similarity() function is pg_trgm's: without the extension a fuzzy property keeps the substring match.
		// It takes text, and an object or array property is a jsonb column, so the column is cast on both
		// paths as columnMatch() does; otherwise openregister_fold(jsonb) fails the whole schema chunk.
		if ($matchType === PropertySearchProfileInterface::MATCH_FUZZY && $leaf->scope->isPostgres === true && $this->hasPgTrgmExtension() === true) {
			return $leaf->similarity(plain: "{$quotedCol}::text", text: "{$quotedCol}::text");
		}

		$pattern = $this->patternForMatchType(matchType: $matchType, leaf: $leaf, property: $propDef);

		return $leaf->columnMatch(column: $quotedCol, likePattern: $leaf->quote(value: $pattern));
	}//end propertyLeafCondition()

	/**
	 * The schema properties a free-text term is matched against, in schema order.
	 *
	 * Which properties the scan reads is the property's own business; in UNION
	 * contexts only the columns that exist in the table take part.
	 *
	 * @param SearchLeafScope $scope The search scope.
	 *
	 * @return array<string, array> The searchable property definitions, by name.
	 */
	private function searchableProperties(SearchLeafScope $scope): array {
		$searchable = [];
		foreach ($scope->schema->getProperties() as $propName => $propDef) {
			if (is_array($propDef) === true
				&& $this->searchProfile()->participatesInFreeText(property: $propDef) === true
				&& $scope->hasColumn(columnName: $this->sanitizeColumnName(name: $propName)) === true
			) {
				$searchable[$propName] = $propDef;
			}
		}

		return $searchable;
	}//end searchableProperties()

	/**
	 * Search's rules for a property's match type and free-text participation.
	 *
	 * @return PropertySearchProfileInterface The profile MagicMapper passed in.
	 *
	 * @throws LogicException When the handler was built without one; MagicMapper always passes it.
	 */
	private function searchProfile(): PropertySearchProfileInterface {
		if ($this->columns->searchProfile === null) {
			throw new LogicException('MagicSearchHandler needs the property search profile to search properties.');
		}

		return $this->columns->searchProfile;
	}//end searchProfile()

	/**
	 * The quoted column of a property, so reserved words (e.g. 'case', 'status') stay valid SQL.
	 *
	 * @param SearchLeafScope $scope    The search scope.
	 * @param int|string      $propName The property name; PHP keeps a numeric array key as an int.
	 *
	 * @return string The quoted column name.
	 */
	private function searchColumn(SearchLeafScope $scope, int|string $propName): string {
		return $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $propName), isPostgres: $scope->isPostgres);
	}//end searchColumn()

	/**
	 * The LIKE pattern one property wants for this term.
	 *
	 * `fulltext` keeps the pattern the term itself produced, wildcards and all.
	 * `exact` and `prefix` are the property speaking over the term: an
	 * identifier column that declares `exact` should not answer to half an
	 * identifier, whatever the caller typed around it.
	 *
	 * @param string     $matchType The resolved match type.
	 * @param SearchLeaf $leaf      The term.
	 * @param array      $property  The property definition; a list matches per element.
	 *
	 * @return string The pattern to compare this column against.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchGrammar::likeEscape() is a pure function over a
	 *                                      string, shared so a declared match type escapes a
	 *                                      user's `%` exactly as a parsed term does.
	 */
	private function patternForMatchType(string $matchType, SearchLeaf $leaf, array $property = []): string {
		if (self::isListProperty(property: $property) === true) {
			return (self::listElementPattern(matchType: $matchType, literal: $leaf->literal) ?? $leaf->pattern);
		}

		if ($matchType === PropertySearchProfileInterface::MATCH_EXACT) {
			return SearchGrammar::likeEscape(value: $leaf->literal);
		}

		if ($matchType === PropertySearchProfileInterface::MATCH_PREFIX) {
			return SearchGrammar::likeEscape(value: $leaf->literal) . '%';
		}

		return $leaf->pattern;
	}//end patternForMatchType()

	/**
	 * Whether a property holds a list, stored as JSON text.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True for `type: array`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function isListProperty(array $property): bool {
		return strtolower((string)($property['type'] ?? '')) === 'array';
	}//end isListProperty()

	/**
	 * Whether a property is stored in a json column: a list or an object.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True for `type: array` and `type: object`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function isJsonProperty(array $property): bool {
		return in_array(strtolower((string)($property['type'] ?? '')), ['array', 'object'], true);
	}//end isJsonProperty()

	/**
	 * The LIKE pattern that matches one element of a list column's JSON text.
	 *
	 * `exact` asks for an element (or a value inside an element object) equal to the
	 * term, `prefix` for one that starts with it: the JSON text quotes each string,
	 * so the quotes bound the match. Other match types keep the term's own pattern.
	 *
	 * @param string $matchType The property's match type.
	 * @param string $literal   The term.
	 *
	 * @return string|null The pattern, or null to keep the term's own.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchGrammar's escape is a pure function.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function listElementPattern(string $matchType, string $literal): ?string {
		$escaped = SearchGrammar::likeEscape(value: $literal);
		if ($matchType === PropertySearchProfileInterface::MATCH_EXACT) {
			return '%"' . $escaped . '"%';
		}

		if ($matchType === PropertySearchProfileInterface::MATCH_PREFIX) {
			return '%"' . $escaped . '%';
		}

		return null;
	}//end listElementPattern()

	/**
	 * Build a `like` condition with bound parameters.
	 *
	 * @param BoundQueryColumn $column The column and the query builder that binds values.
	 * @param mixed            $value  The `like` operand: one term or a list of terms.
	 *
	 * @return string|null The SQL condition, or null when no term is left.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function likeCondition(BoundQueryColumn $column, mixed $value): ?string {
		$like = new LikeOperator(databasePlatform: $this->core->db->getDatabasePlatform());
		$placeholders = [];
		foreach ($like->terms(value: $value) as $term) {
			$placeholders[] = (string)$column->qb->createNamedParameter($like->pattern(term: $term));
		}

		return $like->anyCondition(column: $column->ref, patternSqls: $placeholders);
	}//end likeCondition()

	/**
	 * Build a `like` condition for the raw UNION path.
	 *
	 * That path joins conditions as SQL text and has no parameters to bind, like
	 * every other condition it builds, so the escaped pattern goes through the
	 * platform's quote().
	 *
	 * @param QuotedSqlColumn $column The column and the connection that quotes values.
	 * @param mixed           $value  The `like` operand: one term or a list of terms.
	 *
	 * @return string|null The SQL condition, or null when no term is left.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function likeConditionSql(QuotedSqlColumn $column, mixed $value): ?string {
		$like = new LikeOperator(databasePlatform: $this->core->db->getDatabasePlatform());
		$quoted = [];
		foreach ($like->terms(value: $value) as $term) {
			$quoted[] = $column->connection->quote($like->pattern(term: $term));
		}

		return $like->anyCondition(column: $column->name, patternSqls: $quoted);
	}//end likeConditionSql()

	/**
	 * Whether an `isnull` operator value asks for IS NULL rather than IS NOT NULL.
	 *
	 * The operator is documented as a QUERY-STRING filter (`?afgehandeld_op_isnull=true`,
	 * openspec/specs/zoeken-filteren), and a query string can only ever deliver
	 * strings — so a strict `=== true` comparison against a PHP boolean can never
	 * match, and reading the value as raw truthiness would make the string "false"
	 * mean true. `FILTER_VALIDATE_BOOLEAN` accepts true/"true"/"1"/1/"on"/"yes" and
	 * reads everything else, "false"/"0"/"" included, as false.
	 *
	 * @param mixed $value The raw operator value as the request layer delivered it.
	 *
	 * @return bool True when the caller asked for IS NULL.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::isNullOperatorAsksForNull() is a pure function shared with the aggregation path.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function isNullOperatorAsksForNull(mixed $value): bool {
		return NullFilter::isNullOperatorAsksForNull(value: $value);
	}//end isNullOperatorAsksForNull()

	/**
	 * Build object field filter SQL conditions for non-reserved query parameters
	 *
	 * Column identifiers are quoted via quoteIdentifier() so that schema properties
	 * named with SQL reserved words (e.g. 'status', 'case', 'order', 'group', 'key')
	 * do not break the generated query. Mirrors the same defence the search path
	 * already applies in buildSearchConditionSql().
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] Array of SQL WHERE conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function buildObjectFilterConditionsSql(ConditionSqlRun $run): array {
		$schema     = $run->schema();
		$properties = $schema->getProperties();

		[$query, $nestedFilters] = $this->nestedPaths->split(filters: $run->query, properties: $properties);
		$conditions = $this->nestedFilterConditionsSql(run: $run, nestedFilters: $nestedFilters);
		$conditions = array_merge($conditions, $this->fieldFilterConditionsSql(run: $run, query: $query));
		$tree       = $this->conditionGroupOf(where: ($run->query['_where'] ?? null));
		if ($tree !== null) {
			$this->refuseUnknownLeaves(group: $tree, properties: $properties);
			$conditions[] = $this->conditionGroupSql(run: $run, group: $tree);
		}

		return $conditions;
	}//end buildObjectFilterConditionsSql()

	/**
	 * The conditions of every nested-path filter.
	 *
	 * @param ConditionSqlRun $run           The condition run.
	 * @param array           $nestedFilters The nested-path filters.
	 *
	 * @return array<int, string> The conditions, in filter order.
	 */
	private function nestedFilterConditionsSql(ConditionSqlRun $run, array $nestedFilters): array {
		$conditions = [];
		foreach ($nestedFilters as $filter) {
			array_push($conditions, ...$this->nestedPathConditionsSql(run: $run, filter: $filter));
		}

		return $conditions;
	}//end nestedFilterConditionsSql()

	/**
	 * The `_where` tree as one raw SQL condition: each leaf through the flat
	 * filter's own condition code, groups joined with AND or OR in parentheses.
	 *
	 * @param ConditionSqlRun $run   The condition pass the tree belongs to.
	 * @param ConditionGroup  $group The group.
	 *
	 * @return string The parenthesised condition.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function conditionGroupSql(ConditionSqlRun $run, ConditionGroup $group): string {
		$parts = [];
		foreach ($group->children as $child) {
			if ($child instanceof ConditionGroup) {
				$parts[] = $this->conditionGroupSql(run: $run, group: $child);
				continue;
			}

			$leaf    = new ConditionSqlRun(query: $child->asFlatFilter(), table: $run->table, connection: $run->connection, isPostgres: $run->isPostgres);
			$parts[] = $this->joinedSql(conditions: $this->buildObjectFilterConditionsSql(run: $leaf), glue: ' AND ');
		}

		return $this->joinedSql(conditions: $parts, glue: ' ' . $group->type . ' ');
	}//end conditionGroupSql()

	/**
	 * Conditions joined in parentheses; none holds always.
	 *
	 * @param array<int, string> $conditions The conditions.
	 * @param string             $glue       ` AND ` or ` OR `.
	 *
	 * @return string
	 */
	private function joinedSql(array $conditions, string $glue): string {
		if ($conditions === []) {
			return '1=1';
		}

		return '(' . implode($glue, $conditions) . ')';
	}//end joinedSql()

	/**
	 * Parse a `_where` parameter, or null when the query carries none.
	 *
	 * @param mixed $where The parameter: a JSON string, a decoded array or a parsed tree.
	 *
	 * @return ConditionGroup|null
	 *
	 * @throws ConditionGroupException When the tree is malformed (with its node path).
	 */
	private function conditionGroupOf(mixed $where): ?ConditionGroup {
		if (in_array($where, [null, '', []], true) === true) {
			return null;
		}

		if ($where instanceof ConditionGroup) {
			return $where;
		}

		return (new ConditionGroupParser())->parse(where: $where);
	}//end conditionGroupOf()

	/**
	 * Refuse a leaf the schema cannot answer, with its node path: a metadata
	 * (`@self.`) leaf, which this build does not take yet, a property the schema
	 * does not declare, or an encrypted one. Refused loudly, because a leaf
	 * that silently matched everything or nothing would change what an OR returns.
	 *
	 * @param ConditionGroup            $group      The tree.
	 * @param array<string, mixed>|null $properties The schema's declared properties.
	 *
	 * @return void
	 *
	 * @throws ConditionGroupException For the first leaf refused.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function refuseUnknownLeaves(ConditionGroup $group, ?array $properties): void {
		foreach ($group->leaves() as $leaf) {
			$this->refuseUnknownLeaf(leaf: $leaf, properties: $properties);
		}
	}//end refuseUnknownLeaves()

	/**
	 * Refuse one `_where` leaf the schema cannot answer (see refuseUnknownLeaves())
	 *
	 * @param ConditionLeaf             $leaf       The leaf.
	 * @param array<string, mixed>|null $properties The schema's declared properties.
	 *
	 * @return void
	 *
	 * @throws ConditionGroupException When the leaf is refused.
	 */
	private function refuseUnknownLeaf(ConditionLeaf $leaf, ?array $properties): void {
		if (str_starts_with($leaf->field, '@') === true) {
			throw new ConditionGroupException(message: 'A _where leaf on a metadata column is not supported yet: ' . $leaf->field, path: $leaf->path);
		}

		$root = explode('.', $leaf->field)[0];
		if (isset($properties[$root]) === false) {
			throw new ConditionGroupException(message: 'The schema does not declare the property ' . $root, path: $leaf->path);
		}

		if (($properties[$root]['x-openregister-encrypted'] ?? false) === true) {
			throw new ConditionGroupException(message: 'The property ' . $root . ' is encrypted and cannot be filtered', path: $leaf->path);
		}
	}//end refuseUnknownLeaf()

	/**
	 * Apply the `_where` tree on the QueryBuilder path as one expression.
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 *
	 * @throws ConditionGroupException When the tree is malformed or names a leaf the schema cannot answer.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applyConditionGroup(TableFilterRun $run): void {
		$tree = $this->conditionGroupOf(where: ($run->query['_where'] ?? null));
		if ($tree === null) {
			return;
		}

		$properties = $run->schema()->getProperties();
		$this->refuseUnknownLeaves(group: $tree, properties: $properties);
		$fields = new ObjectFilterRun(table: $run, properties: $properties, isPostgres: $this->isPostgresPlatform());
		$run->qb->andWhere($this->conditionGroupExpression(fields: $fields, group: $tree));
	}//end applyConditionGroup()

	/**
	 * One group as an `andX()` / `orX()` expression over its children.
	 *
	 * @param ObjectFilterRun $fields The object-filter pass.
	 * @param ConditionGroup  $group  The group.
	 *
	 * @return ICompositeExpression
	 */
	private function conditionGroupExpression(ObjectFilterRun $fields, ConditionGroup $group): ICompositeExpression {
		$parts = [];
		foreach ($group->children as $child) {
			$parts[] = $this->conditionChildExpression(fields: $fields, child: $child);
		}

		$expr = $fields->table->qb->expr();
		if ($group->type === ConditionGroup::TYPE_OR) {
			return $expr->orX(...$parts);
		}

		return $expr->andX(...$parts);
	}//end conditionGroupExpression()

	/**
	 * The expression of one child of a condition group: a nested group or a leaf.
	 *
	 * @param ObjectFilterRun             $fields The filter run.
	 * @param ConditionGroup|ConditionLeaf $child  The child.
	 *
	 * @return string|\Stringable|ICompositeExpression The expression.
	 */
	private function conditionChildExpression(ObjectFilterRun $fields, ConditionGroup|ConditionLeaf $child): string|\Stringable|ICompositeExpression {
		if ($child instanceof ConditionGroup) {
			return $this->conditionGroupExpression(fields: $fields, group: $child);
		}

		return $this->conditionLeafExpression(fields: $fields, leaf: $child);
	}//end conditionChildExpression()

	/**
	 * One leaf as the conditions its flat filter would add, ANDed into one
	 * expression. A property the caller may not read matches nothing, as the
	 * flat filter does; a leaf that adds no condition holds always.
	 *
	 * @param ObjectFilterRun $fields The object-filter pass.
	 * @param ConditionLeaf   $leaf   The leaf.
	 *
	 * @return string|\Stringable|ICompositeExpression
	 */
	private function conditionLeafExpression(ObjectFilterRun $fields, ConditionLeaf $leaf): string|\Stringable|ICompositeExpression {
		[$flat, $nested] = $this->nestedPaths->split(filters: $leaf->asFlatFilter(), properties: $fields->properties);
		$conditions      = array_merge(
			$this->leafNestedPathConditions(fields: $fields, nested: $nested),
			$this->leafFlatFieldConditions(fields: $fields, flat: $flat)
		);

		return $this->andOfConditions(fields: $fields, conditions: $conditions);
	}//end conditionLeafExpression()

	/**
	 * Combine the conditions of a leaf: always-true for none, the condition itself for one, an AND for several.
	 *
	 * @param ObjectFilterRun $fields     The filter run.
	 * @param array           $conditions The leaf's conditions.
	 *
	 * @return string|\Stringable|ICompositeExpression The combined condition.
	 */
	private function andOfConditions(ObjectFilterRun $fields, array $conditions): string|\Stringable|ICompositeExpression {
		if ($conditions === []) {
			return '1 = 1';
		}

		if (count($conditions) === 1) {
			return $conditions[0];
		}

		return $fields->table->qb->expr()->andX(...$conditions);
	}//end andOfConditions()

	/**
	 * The conditions of a leaf's nested-path filters; a path the caller may not read matches nothing.
	 *
	 * @param ObjectFilterRun                   $fields The object-filter pass.
	 * @param array<int, array<string, mixed>> $nested The nested-path filters.
	 *
	 * @return array<int, mixed> The conditions.
	 */
	private function leafNestedPathConditions(ObjectFilterRun $fields, array $nested): array {
		$conditions = [];
		foreach ($nested as $filter) {
			$target = $this->readableNestedPathTarget(paths: $fields, filter: $filter);
			if ($target === null) {
				$conditions[] = '1 = 0';
				continue;
			}

			array_push($conditions, ...$this->nestedPathCriterionConditions(target: $target, value: $filter['value']));
		}

		return $conditions;
	}//end leafNestedPathConditions()

	/**
	 * The conditions of a leaf's flat field filters; a field the caller may not read matches nothing.
	 *
	 * @param ObjectFilterRun      $fields The object-filter pass.
	 * @param array<string, mixed> $flat   The flat filters, by field.
	 *
	 * @return array<int, mixed> The conditions.
	 */
	private function leafFlatFieldConditions(ObjectFilterRun $fields, array $flat): array {
		$conditions = [];
		foreach ($flat as $field => $value) {
			$filter = $fields->fieldFilter(field: $field);
			if ($filter === null) {
				$conditions[] = '1 = 0';
				continue;
			}

			array_push($conditions, ...$this->objectFieldFilterConditions(filter: $filter, value: $value));
		}

		return $conditions;
	}//end leafFlatFieldConditions()

	/**
	 * The conditions of one filter on a path inside an object property, on the raw UNION path
	 *
	 * A filter on a path inside an object property is an oracle on that
	 * property: one the caller may not read matches nothing.
	 *
	 * @param ConditionSqlRun      $run    The condition pass: query, table, connection and platform.
	 * @param array<string, mixed> $filter The nested filter: `root`, `path` and `value`.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 */
	private function nestedPathConditionsSql(ConditionSqlRun $run, array $filter): array {
		if ($this->access->relatedRows->mayReadProperty(schema: $run->schema(), property: $filter['root']) === false) {
			return ['1=0'];
		}

		$target = $this->nestedPathTargetSql(run: $run, filter: $filter);
		if ($target === null) {
			return ['1=0'];
		}

		return $this->nestedPathCriterionConditions(target: $target, value: $filter['value']);
	}//end nestedPathConditionsSql()

	/**
	 * The quoted expression a nested filter's path resolves to, or null when it resolves to none
	 *
	 * @param ConditionSqlRun      $run    The condition pass: query, table, connection and platform.
	 * @param array<string, mixed> $filter The nested filter: `root`, `path` and `value`.
	 *
	 * @return NestedPathTarget|null The target, or null when the path has no expression
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 */
	private function nestedPathTargetSql(ConditionSqlRun $run, array $filter): ?NestedPathTarget {
		$connection = $run->connection;
		$isPostgres = $run->isPostgres;
		$quote      = static fn (string $value): string => (string)$connection->quote($value);
		$target     = static fn (string $expr): NestedPathTarget => new NestedPathTarget(expression: $expr, bind: $quote, isPostgres: $isPostgres);
		$column     = $target($this->quoteIdentifier(name: $this->sanitizeColumnName(name: $filter['root']), isPostgres: $isPostgres));
		$expression = $this->nestedPaths->expression(column: $column, path: $filter['path']);

		if ($expression === null) {
			return null;
		}

		return $target($expression);
	}//end nestedPathTargetSql()

	/**
	 * The conditions a nested filter's criterion puts on its target, honouring `orNull`
	 *
	 * @param NestedPathTarget $target The resolved path expression and its binder.
	 * @param mixed            $value  The filter criterion.
	 *
	 * @return list<string|\Stringable> The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::conditionsFor() is the one reader of `orNull`, shared by every filter path.
	 */
	private function nestedPathCriterionConditions(NestedPathTarget $target, mixed $value): array {
		return NullFilter::conditionsFor(
			criterion: $value,
			column: $target->expression,
			postgres: fn (): bool => $this->isPostgresPlatform(),
			build: fn (mixed $criterion): array => $this->nestedPaths->conditions(target: $target, value: $criterion)
		);
	}//end nestedPathCriterionConditions()

	/**
	 * The conditions of every plain object-field filter of a query, on the raw UNION path
	 *
	 * @param ConditionSqlRun      $run   The condition pass: query, table, connection and platform.
	 * @param array<string, mixed> $query The query without its nested-path filters.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function fieldFilterConditionsSql(ConditionSqlRun $run, array $query): array {
		$conditions = [];
		foreach ($query as $key => $value) {
			if ($this->isRawFilterSkipped(key: $key) === true) {
				continue;
			}

			$field = $this->rawObjectFieldFilter(run: $run, key: $key);
			array_push($conditions, ...$this->rawFieldFilterConditionsSql(field: $field, value: $value));
		}

		return $conditions;
	}//end fieldFilterConditionsSql()

	/**
	 * Whether a raw-path query key is not an object-field filter: a reserved,
	 * underscore-prefixed or `@` metadata param
	 *
	 * @param int|string $key The query key.
	 *
	 * @return bool True when the key is skipped
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function isRawFilterSkipped(int|string $key): bool {
		return in_array($key, $this->getReservedParams(), true) === true
			|| str_starts_with($key, '_') === true
			|| str_starts_with($key, '@') === true;
	}//end isRawFilterSkipped()

	/**
	 * The raw-path filter on the column of a declared property, or null when the schema does not declare it
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 * @param int|string      $key The property name.
	 *
	 * @return RawObjectFieldFilter|null The field, or null for an undeclared property
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawObjectFieldFilter(ConditionSqlRun $run, int|string $key): ?RawObjectFieldFilter {
		$properties = $run->schema()->getProperties();
		if (isset($properties[$key]) === false) {
			return null;
		}

		return new RawObjectFieldFilter(
			quotedCol: $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $key), isPostgres: $run->isPostgres),
			propertyType: $properties[$key]['type'] ?? 'string',
			connection: $run->connection,
			isPostgres: $run->isPostgres,
			translatable: (($properties[$key]['translatable'] ?? false) === true)
		);
	}//end rawObjectFieldFilter()

	/**
	 * The conditions of one plain object-field filter, honouring `orNull`
	 *
	 * A property the schema does not declare gets an impossible condition.
	 *
	 * @param RawObjectFieldFilter|null $field The field, or null for an undeclared property.
	 * @param mixed                     $value The filter criterion.
	 *
	 * @return list<string|\Stringable> The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::conditionsFor() is the one reader of `orNull`, shared by every filter path.
	 */
	private function rawFieldFilterConditionsSql(?RawObjectFieldFilter $field, mixed $value): array {
		if ($field === null) {
			return ['1=0'];
		}

		return NullFilter::conditionsFor(
			criterion: $value,
			column: $field->quotedCol,
			postgres: fn (): bool => $this->isPostgresPlatform(),
			build: fn (mixed $criterion): array => $this->objectFieldConditionsSql(value: $criterion, field: $field)
		);
	}//end rawFieldFilterConditionsSql()

	/**
	 * The SQL conditions one object-field filter contributes on the raw UNION path
	 *
	 * @param mixed                $value The filter value, without its `orNull` modifier
	 * @param RawObjectFieldFilter $field The column, its declared type, the quoting connection and the platform
	 *
	 * @return string[] The field's conditions, to be ANDed
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function objectFieldConditionsSql(mixed $value, RawObjectFieldFilter $field): array {
		$fieldConditions = [];

		// `like` first, for every column type; see applyObjectFilters().
		if (is_array($value) === true && array_key_exists(LikeOperator::KEY, $value) === true) {
			$fieldConditions = $this->rawLikeConditionsSql(field: $field, value: $value[LikeOperator::KEY]);
			unset($value[LikeOperator::KEY]);
			if ($value === []) {
				return $fieldConditions;
			}
		}

		return array_merge($fieldConditions, $this->typedFieldConditionsSql(value: $value, field: $field));
	}//end objectFieldConditionsSql()

	/**
	 * The `like` condition of a raw-path field, when a term is left
	 *
	 * @param RawObjectFieldFilter $field The field being filtered.
	 * @param mixed                $value The `like` operand.
	 *
	 * @return string[] The condition, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function rawLikeConditionsSql(RawObjectFieldFilter $field, mixed $value): array {
		$quoted        = new QuotedSqlColumn(name: $field->quotedCol, connection: $field->connection);
		$likeCondition = $this->likeConditionSql(column: $quoted, value: $value);
		if ($likeCondition === null) {
			return [];
		}

		return [$likeCondition];
	}//end rawLikeConditionsSql()

	/**
	 * The conditions of a raw-path field value by the column's declared type
	 *
	 * @param mixed                $value The filter value, without its `like` operand.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function typedFieldConditionsSql(mixed $value, RawObjectFieldFilter $field): array {
		// Handle array-type properties (JSONB columns) with JSON containment operator.
		if ($field->propertyType === 'array') {
			return [$this->rawArrayPropertyConditionSql(field: $field, value: $value)];
		}

		// A PHP boolean compares in its string form (boolean-filter-values).
		$value = (new ComparableFilterValue())->of(value: $value, propertyType: $field->propertyType);
		if (is_array($value) === true) {
			return $this->listFieldConditionsSql(value: $value, field: $field);
		}

		// Simple equality filter. Cast numeric columns to text when filtered
		// by a non-numeric (e.g. UUID) value so PostgreSQL does not abort the
		// whole UNION query with SQLSTATE[22P02].
		return [$this->equalitySql(field: $field, value: $value)];
	}//end typedFieldConditionsSql()

	/**
	 * The equality condition of a scalar field value; a translatable string also matches its translations.
	 *
	 * @param RawObjectFieldFilter $field The field being filtered.
	 * @param mixed                $value The filter value.
	 *
	 * @return string The condition
	 */
	private function equalitySql(RawObjectFieldFilter $field, mixed $value): string {
		$colRef   = $this->rawColumnRef(field: $field, value: $value);
		$equality = "{$colRef} = ".$field->quote(value: $value);
		if ($field->translatable !== true || is_string($value) === false) {
			return $equality;
		}

		$match = new TranslatableValueMatch(databasePlatform: $this->core->db->getDatabasePlatform());
		return $match->conditionSql(
			column: $field->quotedCol,
			equalitySql: $equality,
			patternSqls: array_map(static fn (string $pattern): string => $field->quote(value: $pattern), $match->patterns(value: $value))
		);
	}//end equalitySql()

	/**
	 * The JSON containment condition of a raw-path array-type (JSONB) field
	 *
	 * @param RawObjectFieldFilter $field The field being filtered.
	 * @param mixed                $value The filter value (single value or list).
	 *
	 * @return string The condition
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawArrayPropertyConditionSql(RawObjectFieldFilter $field, mixed $value): string {
		// `contains`: one entry holding every given key and value.
		if (JsonArrayContainment::applies(value: $value) === true) {
			$json = JsonArrayContainment::json(value: $value);
			if ($json === null) {
				return JsonArrayContainment::NO_MATCH;
			}

			return JsonArrayContainment::condition(column: $field->quotedCol, json: $field->quote(value: $json), isPostgres: $field->isPostgres);
		}

		return $this->buildArrayPropertyConditionSql(
			column: new QuotedSqlColumn(name: $field->quotedCol, connection: $field->connection),
			value: $value,
			isPostgres: $field->isPostgres
		);
	}//end rawArrayPropertyConditionSql()

	/**
	 * The conditions of a raw-path field whose value is a list: comparison
	 * operators (gte/lte/gt/lt/in/notIn/ne) or a bare IN clause
	 *
	 * @param array                $value The comparable list or operator bag.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function listFieldConditionsSql(array $value, RawObjectFieldFilter $field): array {
		if (empty(array_intersect(array_keys($value), self::COMPARISON_OPERATORS)) === false) {
			return $this->objectOperatorConditionsSql(value: $value, field: $field);
		}

		if (empty($value) === true) {
			return [];
		}

		$colRef = $this->rawColumnRef(field: $field, value: $value);
		return ["{$colRef} IN (".$field->quoteList(values: $value).')'];
	}//end listFieldConditionsSql()

	/**
	 * The conditions of one object field's operator bag on the raw UNION path
	 *
	 * @param array                $value The operator bag, in its comparable form
	 * @param RawObjectFieldFilter $field The column, its declared type, the quoting connection and the platform
	 *
	 * @return string[] The conditions, to be ANDed
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function objectOperatorConditionsSql(array $value, RawObjectFieldFilter $field): array {
		return array_merge(
			$this->rawComparisonConditionsSql(value: $value, field: $field),
			$this->rawInConditionsSql(value: $value, field: $field),
			$this->rawNotInConditionsSql(value: $value, field: $field),
			$this->rawNeConditionsSql(value: $value, field: $field),
			$this->rawIsNullConditionsSql(value: $value, field: $field)
		);
	}//end objectOperatorConditionsSql()

	/**
	 * The gte, lte, gt and lt conditions of an object field's operator bag.
	 *
	 * @param array                $value The operator bag.
	 * @param RawObjectFieldFilter $field The raw field filter.
	 *
	 * @return array<int, string> One condition per comparison operator present.
	 */
	private function rawComparisonConditionsSql(array $value, RawObjectFieldFilter $field): array {
		$conditions = [];
		foreach (['gte' => '>=', 'lte' => '<=', 'gt' => '>', 'lt' => '<'] as $operator => $sqlOperator) {
			if (isset($value[$operator]) === true) {
				$colRef       = $this->rawColumnRef(field: $field, value: $value[$operator]);
				$conditions[] = "{$colRef} {$sqlOperator} ".$field->quote(value: $value[$operator]);
			}
		}

		return $conditions;
	}//end rawComparisonConditionsSql()

	/**
	 * The `in` condition of a raw-path operator bag, when it carries one
	 *
	 * @param array                $value The operator bag.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The condition, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawInConditionsSql(array $value, RawObjectFieldFilter $field): array {
		if (isset($value['in']) === false) {
			return [];
		}

		$inValues = $this->operandList(value: $value['in']);
		$colRef   = $this->rawColumnRef(field: $field, value: $inValues);
		return ["{$colRef} IN (".$field->quoteList(values: $inValues).')'];
	}//end rawInConditionsSql()

	/**
	 * The `notIn` condition of a raw-path operator bag, when it excludes anything
	 *
	 * @param array                $value The operator bag.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The condition, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawNotInConditionsSql(array $value, RawObjectFieldFilter $field): array {
		if (isset($value['notIn']) === false) {
			return [];
		}

		$notInValues = $this->operandList(value: $value['notIn']);
		// An empty exclusion list excludes nothing — skip the
		// clause rather than emit `NOT IN ()`.
		if (count($notInValues) === 0) {
			return [];
		}

		$colRef = $this->rawColumnRef(field: $field, value: $notInValues);
		return ["{$colRef} NOT IN (".$field->quoteList(values: $notInValues).')'];
	}//end rawNotInConditionsSql()

	/**
	 * The `ne` condition of a raw-path operator bag, when it carries one
	 *
	 * @param array                $value The operator bag.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The condition, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawNeConditionsSql(array $value, RawObjectFieldFilter $field): array {
		if (isset($value['ne']) === false) {
			return [];
		}

		$colRef = $this->rawColumnRef(field: $field, value: $value['ne']);
		return ["{$colRef} <> ".$field->quote(value: $value['ne'])];
	}//end rawNeConditionsSql()

	/**
	 * The `isnull` condition of a raw-path operator bag, when it carries one
	 *
	 * No column-ref cast: a null check is about the column's presence, not
	 * its type, and casting a NULL would only obscure it.
	 *
	 * @param array                $value The operator bag.
	 * @param RawObjectFieldFilter $field The field being filtered.
	 *
	 * @return string[] The condition, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function rawIsNullConditionsSql(array $value, RawObjectFieldFilter $field): array {
		if (isset($value['isnull']) === false) {
			return [];
		}

		if ($this->isNullOperatorAsksForNull(value: $value['isnull']) === true) {
			return ["{$field->quotedCol} IS NULL"];
		}

		return ["{$field->quotedCol} IS NOT NULL"];
	}//end rawIsNullConditionsSql()

	/**
	 * The column reference of a raw-path field, text-cast when a value is not numeric.
	 *
	 * @param RawObjectFieldFilter $field The field being filtered.
	 * @param mixed                $value The value (or values) it is compared with.
	 *
	 * @return string The (optionally text-cast) column reference.
	 */
	private function rawColumnRef(RawObjectFieldFilter $field, mixed $value): string {
		return $this->buildFilterColumnRef(
			column: new TypedColumnRef(ref: $field->quotedCol, propertyType: $field->propertyType, isPostgres: $field->isPostgres),
			value: $value
		);
	}//end rawColumnRef()

	/**
	 * Build SQL condition for array-type (JSONB) property filtering
	 *
	 * Checks that a JSON array column contains the given value(s): PostgreSQL's
	 * JSONB containment operator (@>), JSON_CONTAINS on MySQL and MariaDB.
	 *
	 * @param QuotedSqlColumn $column     The JSON column and the connection that quotes values.
	 * @param mixed           $value      The filter value (single value or array of values).
	 * @param bool            $isPostgres Whether the active platform is PostgreSQL.
	 *
	 * @return string SQL condition for the array property filter
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function buildArrayPropertyConditionSql(QuotedSqlColumn $column, mixed $value, bool $isPostgres): string {
		$values = self::filterValues(value: $value);

		// Single value (or empty): the JSON array contains this value.
		if (count($values) <= 1) {
			$json = self::quotedJsonArray(column: $column, value: ($values[0] ?? ''));
			return $this->arrayContainsSql(column: $column->name, json: $json, isPostgres: $isPostgres);
		}

		// Multiple values: the JSON array contains ANY of them (OR logic).
		$orParts = [];
		foreach ($values as $one) {
			$json      = self::quotedJsonArray(column: $column, value: $one);
			$orParts[] = $this->arrayContainsSql(column: $column->name, json: $json, isPostgres: $isPostgres);
		}

		return '(' . implode(' OR ', $orParts) . ')';
	}//end buildArrayPropertyConditionSql()

	/**
	 * A filter value as a list of values: an array as it is, anything else as its only value.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return array The values.
	 */
	private static function filterValues(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end filterValues()

	/**
	 * One value as a quoted JSON array, the operand of a containment check.
	 *
	 * @param QuotedSqlColumn $column The JSON column and the connection that quotes values.
	 * @param mixed           $value  The value the array must contain.
	 *
	 * @return string The quoted JSON literal.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function quotedJsonArray(QuotedSqlColumn $column, mixed $value): string {
		return $column->connection->quote(json_encode([$value]));
	}//end quotedJsonArray()

	/**
	 * Build SQL conditions for `@self` metadata filters on the UNION path
	 *
	 * The raw-SQL multi-table path had no metadata step at all, so a `@self`
	 * filter was silently discarded and the query returned rows the caller had
	 * explicitly excluded. This mirrors applyMetadataFilters() one-for-one —
	 * same operator vocabulary, same null sentinels, same unknown-field
	 * rejection — so the two paths cannot answer the same question differently.
	 *
	 * Columns are unqualified here (each UNION arm selects from one table) and
	 * quoted through quoteIdentifier(), matching the object-filter builder.
	 *
	 * @param ConditionSqlRun $run The condition pass: query, table, connection and platform.
	 *
	 * @return string[] Array of SQL conditions
	 *
	 * @throws UnknownMetadataFieldException When a `@self` key names no metadata column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-self-filter-can-name-a-field-inside-the-archival-metadata
	 */
	private function buildMetadataFilterConditionsSql(ConditionSqlRun $run): array {
		$metadataFilters = ($run->query['@self'] ?? []);
		if (is_array($metadataFilters) === false || empty($metadataFilters) === true) {
			return [];
		}

		[$metadataFilters, $paths] = $this->nestedPaths->split(filters: $metadataFilters, properties: self::METADATA_PATH_ROOTS);

		return array_merge(
			$this->metadataPathsConditionsSql(run: $run, paths: $paths),
			$this->metadataFieldsConditionsSql(run: $run, filters: $metadataFilters)
		);
	}//end buildMetadataFilterConditionsSql()

	/**
	 * The conditions of the `@self` keys that name a field inside a metadata column (`archive.nominatie`).
	 *
	 * @param ConditionSqlRun          $run   The condition pass: query, table, connection and platform.
	 * @param array<int, array<mixed>> $paths The nested paths the filters named.
	 *
	 * @return string[] The SQL conditions.
	 */
	private function metadataPathsConditionsSql(ConditionSqlRun $run, array $paths): array {
		$connection = $run->connection;
		$quote      = static fn (string $text): string => (string)$connection->quote($text);
		$conditions = [];
		foreach ($paths as $path) {
			$column     = $this->quoteIdentifier(name: '_' . $path['root'], isPostgres: $run->isPostgres);
			$target     = new NestedPathTarget(expression: $column, bind: $quote, isPostgres: $run->isPostgres);
			$conditions = array_merge($conditions, $this->metadataPathConditions(path: $path, root: $target));
		}

		return $conditions;
	}//end metadataPathsConditionsSql()

	/**
	 * The conditions of the `@self` keys that name a metadata column.
	 *
	 * @param ConditionSqlRun      $run     The condition pass: query, table, connection and platform.
	 * @param array<string, mixed> $filters The `@self` key => value or operator bag.
	 *
	 * @return string[] The SQL conditions.
	 *
	 * @throws UnknownMetadataFieldException When a key names no metadata column.
	 */
	private function metadataFieldsConditionsSql(ConditionSqlRun $run, array $filters): array {
		$conditions = [];
		foreach ($filters as $field => $value) {
			$column     = $this->quotedMetadataColumn(run: $run, field: $field);
			$conditions = array_merge($conditions, $this->metadataValueConditionsSql(column: $column, value: $value));
		}

		return $conditions;
	}//end metadataFieldsConditionsSql()

	/**
	 * The quoted metadata column a `@self` key names, with the connection that quotes its values
	 *
	 * @param ConditionSqlRun $run   The condition pass: query, table, connection and platform.
	 * @param int|string      $field The `@self` key.
	 *
	 * @return QuotedSqlColumn The column
	 *
	 * @throws UnknownMetadataFieldException When the key names no metadata column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 */
	private function quotedMetadataColumn(ConditionSqlRun $run, int|string $field): QuotedSqlColumn {
		$column = $this->quoteIdentifier(
			name: $this->resolveMetadataColumn(field: (string)$field),
			isPostgres: $run->isPostgres
		);
		return new QuotedSqlColumn(name: $column, connection: $run->connection);
	}//end quotedMetadataColumn()

	/**
	 * The raw-SQL conditions of one `@self` value: a null sentinel, an operator bag (or bare list), or an equality
	 *
	 * @param QuotedSqlColumn $column The metadata column and the connection that quotes values.
	 * @param mixed           $value  The filter value.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 */
	private function metadataValueConditionsSql(QuotedSqlColumn $column, mixed $value): array {
		if ($value === 'IS NOT NULL') {
			return ["{$column->name} IS NOT NULL"];
		}

		if ($value === 'IS NULL') {
			return ["{$column->name} IS NULL"];
		}

		if (is_array($value) === true) {
			return $this->buildMetadataOperatorConditionsSql(column: $column, value: $value);
		}

		return ["{$column->name} = " . $column->connection->quote((string)$value)];
	}//end metadataValueConditionsSql()

	/**
	 * Build the SQL for one metadata column's operator bag (or bare IN list)
	 *
	 * @param QuotedSqlColumn     $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return string[] Array of SQL conditions
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::conditionsFor() is the one reader of `orNull`, shared by every filter path.
	 */
	private function buildMetadataOperatorConditionsSql(QuotedSqlColumn $column, array $value): array {
		return NullFilter::conditionsFor(
			criterion: $value,
			column: $column->name,
			postgres: fn (): bool => $this->isPostgresPlatform(),
			build: fn (array $bag): array => $this->metadataBagConditionsSql(column: $column, value: $bag)
		);
	}//end buildMetadataOperatorConditionsSql()

	/**
	 * The SQL conditions of one metadata operator bag (or bare IN list), to be ANDed
	 *
	 * @param QuotedSqlColumn     $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return string[] Array of SQL conditions
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function metadataBagConditionsSql(QuotedSqlColumn $column, array $value): array {
		$hasLike        = array_key_exists(LikeOperator::KEY, $value);
		$likeConditions = $this->metadataLikeConditionsSql(column: $column, value: $value);
		unset($value[LikeOperator::KEY]);
		if ($hasLike === true && $value === []) {
			return $likeConditions;
		}

		// No operator key at all: a bare list keeps its historical IN(...) meaning.
		if (empty(array_intersect(array_keys($value), self::COMPARISON_OPERATORS)) === true) {
			return [$this->metadataInConditionSql(column: $column, values: $value)];
		}

		return array_merge($likeConditions, $this->metadataOperatorFamiliesSql(column: $column, value: $value));
	}//end metadataBagConditionsSql()

	/**
	 * The `like` condition of a metadata operator bag; none without a `like` key or for an empty pattern.
	 *
	 * @param QuotedSqlColumn      $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return string[] The like condition, or none.
	 */
	private function metadataLikeConditionsSql(QuotedSqlColumn $column, array $value): array {
		if (array_key_exists(LikeOperator::KEY, $value) === false) {
			return [];
		}

		$likeCondition = $this->likeConditionSql(column: $column, value: $value[LikeOperator::KEY]);
		if ($likeCondition === null) {
			return [];
		}

		return [$likeCondition];
	}//end metadataLikeConditionsSql()

	/**
	 * The comparison, list and null conditions of a metadata operator bag.
	 *
	 * Three families, in the order they have always been emitted. They were
	 * one method until phpmd counted 486 paths through it; each family is
	 * independent of the others, so splitting them changes nothing but the
	 * number of ways to read the code.
	 *
	 * @param QuotedSqlColumn      $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag, without its `like` key.
	 *
	 * @return string[] The SQL conditions.
	 */
	private function metadataOperatorFamiliesSql(QuotedSqlColumn $column, array $value): array {
		return array_merge(
			$this->metadataComparisonConditionsSql(column: $column, value: $value),
			$this->metadataListConditionsSql(column: $column, value: $value),
			$this->metadataNullConditionsSql(column: $column->name, value: $value)
		);
	}//end metadataOperatorFamiliesSql()

	/**
	 * Quote every value in a bag, accepting a bare scalar as a one-item list
	 *
	 * @param mixed $values A list of values, or a single value
	 * @param object $connection Database connection for value quoting
	 *
	 * @return string[] The quoted values
	 */
	private function quoteMetadataValues(mixed $values, object $connection): array {
		if (is_array($values) === false) {
			$values = [$values];
		}

		return array_map(
			static fn (mixed $item): string => $connection->quote((string)$item),
			$values
		);
	}//end quoteMetadataValues()

	/**
	 * `IN (...)` for one bag, or the always-false condition an empty bag means
	 *
	 * @param QuotedSqlColumn $column The column and the connection that quotes values.
	 * @param mixed           $values One value or a list.
	 *
	 * @return string One SQL condition
	 */
	private function metadataInConditionSql(QuotedSqlColumn $column, mixed $values): string {
		$quoted = $this->quoteMetadataValues(values: $values, connection: $column->connection);
		if (empty($quoted) === true) {
			// An empty IN () is a syntax error and matches nothing by definition.
			return '1 = 0';
		}

		return $column->name . ' IN (' . implode(', ', $quoted) . ')';
	}//end metadataInConditionSql()

	/**
	 * The scalar comparison operators, in their emitted order
	 *
	 * @param QuotedSqlColumn     $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return string[] Array of SQL conditions
	 */
	private function metadataComparisonConditionsSql(QuotedSqlColumn $column, array $value): array {
		$conditions = [];
		foreach (self::METADATA_SQL_OPERATORS as $operator => $sqlOperator) {
			if (isset($value[$operator]) === true) {
				$conditions[] = "{$column->name} {$sqlOperator} " . $column->connection->quote((string)$value[$operator]);
			}
		}

		return $conditions;
	}//end metadataComparisonConditionsSql()

	/**
	 * The `in` and `notIn` operators
	 *
	 * @param QuotedSqlColumn     $column The column and the connection that quotes values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return string[] Array of SQL conditions
	 */
	private function metadataListConditionsSql(QuotedSqlColumn $column, array $value): array {
		$conditions = [];
		if (isset($value['in']) === true) {
			$conditions[] = $this->metadataInConditionSql(column: $column, values: $value['in']);
		}

		if (isset($value['notIn']) === true) {
			array_push($conditions, ...$this->metadataNotInConditionSql(column: $column, values: $value['notIn']));
		}

		return $conditions;
	}//end metadataListConditionsSql()

	/**
	 * The NOT IN condition of a metadata column, as a list of zero or one condition.
	 *
	 * @param QuotedSqlColumn $column The quoted column.
	 * @param mixed           $values The values to exclude.
	 *
	 * @return array<int, string> The condition, or none when there is nothing to exclude.
	 */
	private function metadataNotInConditionSql(QuotedSqlColumn $column, mixed $values): array {
		$quoted = $this->quoteMetadataValues(values: $values, connection: $column->connection);
		// An empty NOT IN () is a syntax error and means "exclude nothing".
		if (empty($quoted) === true) {
			return [];
		}

		return [$column->name . ' NOT IN (' . implode(', ', $quoted) . ')'];
	}//end metadataNotInConditionSql()

	/**
	 * The `isnull` operator
	 *
	 * @param string $column Quoted column identifier
	 * @param array $value Operator bag
	 *
	 * @return string[] Array of SQL conditions
	 */
	private function metadataNullConditionsSql(string $column, array $value): array {
		if (isset($value['isnull']) === false) {
			return [];
		}

		$predicate = 'IS NOT NULL';
		if ($this->isNullOperatorAsksForNull(value: $value['isnull']) === true) {
			$predicate = 'IS NULL';
		}

		return [$column . ' ' . $predicate];
	}//end metadataNullConditionsSql()

	/**
	 * Build SQL conditions for TMLO metadata JSON field filters.
	 *
	 * Supports dot-notation filters like:
	 * - tmlo.archiefstatus=semi_statisch (exact match on JSON sub-field)
	 * - tmlo.archiefnominatie=vernietigen (exact match)
	 * - tmlo.archiefactiedatum[from]=2025-01-01 (range filter)
	 * - tmlo.archiefactiedatum[to]=2025-12-31 (range filter)
	 * - tmlo.vernietigingsCategorie=cat1 (exact match)
	 *
	 * Reads the sub-field with PostgreSQL's ->> operator, JSON_EXTRACT on MySQL and MariaDB.
	 *
	 * @param array  $query      The full query array
	 * @param object $connection Database connection for value quoting
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string[] Array of SQL conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function buildTmloFilterConditionsSql(array $query, object $connection, bool $isPostgres): array {
		$conditions = [];
		$range      = [];
		foreach ($this->tmloSubFilters(query: $query) as [$subField, $value]) {
			// Handle date range filters for archiefactiedatum.
			if (isset(self::TMLO_ARCHIEFACTIE_RANGE[$subField]) === true) {
				$range[self::TMLO_ARCHIEFACTIE_RANGE[$subField]] = $value;
				continue;
			}

			$conditions[] = $this->tmloExactConditionSql(subField: (string) $subField, value: $value, connection: $connection, isPostgres: $isPostgres);
		}

		return array_merge($conditions, $this->tmloRangeConditionsSql(range: $range, connection: $connection, isPostgres: $isPostgres));
	}//end buildTmloFilterConditionsSql()

	/**
	 * The exact match condition on a TMLO JSON sub-field.
	 *
	 * @param string $subField   The TMLO sub-field.
	 * @param mixed  $value      The value to match.
	 * @param object $connection The database connection, for quoting.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string The condition.
	 */
	private function tmloExactConditionSql(string $subField, mixed $value, object $connection, bool $isPostgres): string {
		$quotedValue = $connection->quote((string)$value);

		return $this->tmloSubFieldSql(subField: $subField, connection: $connection, isPostgres: $isPostgres) . " = {$quotedValue}";
	}//end tmloExactConditionSql()

	/**
	 * The `tmlo.` filters of a query, as sub-field and value pairs in query order
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return list<array{0: string, 1: mixed}> The sub-field (the key without `tmlo.`) and its value
	 */
	private function tmloSubFilters(array $query): array {
		$subFilters = [];
		foreach ($query as $key => $value) {
			if (str_starts_with($key, 'tmlo.') === true) {
				$subFilters[] = [substr($key, 5), $value];
			}
		}

		return $subFilters;
	}//end tmloSubFilters()

	/**
	 * The archiefactiedatum range conditions, lower bound first
	 *
	 * @param array<string, mixed> $range      The bound per SQL comparison operator.
	 * @param object               $connection Database connection for value quoting.
	 * @param bool                 $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string[] The conditions
	 */
	private function tmloRangeConditionsSql(array $range, object $connection, bool $isPostgres): array {
		$conditions = [];
		$column     = $this->tmloSubFieldSql(subField: 'archiefactiedatum', connection: $connection, isPostgres: $isPostgres);
		foreach (['>=', '<='] as $sqlOperator) {
			if (($range[$sqlOperator] ?? null) !== null) {
				$conditions[] = "{$column} {$sqlOperator} " . $connection->quote($range[$sqlOperator]);
			}
		}

		return $conditions;
	}//end tmloRangeConditionsSql()

	/**
	 * One `_tmlo` sub-field as SQL text: PostgreSQL's ->> operator, JSON_EXTRACT on MySQL and MariaDB.
	 *
	 * @param string $subField   The sub-field name.
	 * @param object $connection Database connection for value quoting.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function tmloSubFieldSql(string $subField, object $connection, bool $isPostgres): string {
		if ($isPostgres === true) {
			return '_tmlo::jsonb ->> ' . $connection->quote($subField);
		}

		$path = '$."' . str_replace(['\\', '"'], ['\\\\', '\\"'], $subField) . '"';
		return 'JSON_UNQUOTE(JSON_EXTRACT(_tmlo, ' . $connection->quote($path) . '))';
	}//end tmloSubFieldSql()

	/**
	 * Get the list of reserved query parameter names
	 *
	 * These parameters are used for pagination, sorting, and internal flags
	 * and should not be treated as object field filters.
	 *
	 * @return string[] List of reserved parameter names
	 */
	private function getReservedParams(): array {
		return [
			...self::RESERVED_PARAMS,
			// The non-underscore tail lives in FilterParams, because the
			// filter-spelling normalisation has to exclude exactly the same
			// names (openregister#3611). Two hand-kept copies of this list
			// would drift, and the way they drift is a context parameter read
			// as a property filter, which answers `1 = 0` and says nothing.
			...FilterParams::OBJECT_CONTEXT_PARAMS,
		];
	}//end getReservedParams()

	/**
	 * Apply basic filters like deleted status
	 *
	 * @param TableFilterRun $run The filter pass: query builder, request query and table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-list-must-hide-drafts-unless-asked
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function applyBasicFilters(TableFilterRun $run): void {
		$qb      = $run->qb;
		$columns = new LifecycleColumns(prefix: 't.', missing: $this->missingMetadataColumns(tableName: $run->table->tableName));
		$lens    = new DeletedLens();
		$deleted = $lens->condition(mode: $lens->mode(query: $run->query), columnPrefix: 't.');
		if ($deleted !== null) {
			$qb->andWhere($qb->createFunction($deleted));
		}

		$this->applyArchivedFilter(run: $run, columns: $columns);
		$this->applyDraftFilter(run: $run, columns: $columns);
		$this->applyPreservedFilter(run: $run, columns: $columns);
	}//end applyBasicFilters()

	/**
	 * Apply the archive lens on the QueryBuilder path
	 *
	 * Exclusion is the DEFAULT rather than a filter the caller has to remember,
	 * so a caller who forgets the parameter gets the working set — the safe
	 * answer. Asking for both is the only way to see an archived row beside an
	 * open one.
	 *
	 * @param TableFilterRun   $run     The filter pass: query builder, query and table.
	 * @param LifecycleColumns $columns The table alias and the metadata columns this table lacks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function applyArchivedFilter(TableFilterRun $run, LifecycleColumns $columns): void {
		$qb              = $run->qb;
		$archivedMode    = $this->resolveArchivedMode(query: $run->query);
		$archivedMissing = $columns->lacks(column: '_archived');
		if ($archivedMode === self::ARCHIVED_EXCLUDE && $archivedMissing === false) {
			$qb->andWhere($qb->expr()->isNull('t._archived'));
		}

		if ($archivedMode === self::ARCHIVED_ONLY) {
			$qb->andWhere($this->archivedOnlyPredicate(qb: $qb, archivedMissing: $archivedMissing));
		}
	}//end applyArchivedFilter()

	/**
	 * The predicate of the archived lens alone on the QueryBuilder path
	 *
	 * @param IQueryBuilder $qb              The query builder.
	 * @param bool          $archivedMissing Whether the table lacks the `_archived` column.
	 *
	 * @return mixed The predicate
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	private function archivedOnlyPredicate(IQueryBuilder $qb, bool $archivedMissing): mixed {
		if ($archivedMissing === true) {
			// No column, so no archived row: the archived lens is empty.
			return $qb->createFunction('1=0');
		}

		return $qb->expr()->isNotNull('t._archived');
	}//end archivedOnlyPredicate()

	/**
	 * Apply the draft lens on the QueryBuilder path
	 *
	 * Decision 201: drafts stay out of a list unless asked for, whoever asks.
	 * The read RBAC keeps a draft to its owner, but an administrator and an
	 * app's service listing with RBAC off pass that by, and their work lists
	 * are the ones the decision is about. The caller's own drafts stay in
	 * view. Raw SQL through createFunction(), spelled once in DraftListLens for
	 * this path and lifecycleConditionsSql().
	 *
	 * @param TableFilterRun   $run     The filter pass: query builder, query and table.
	 * @param LifecycleColumns $columns The table alias and the metadata columns this table lacks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-list-must-hide-drafts-unless-asked
	 */
	private function applyDraftFilter(TableFilterRun $run, LifecycleColumns $columns): void {
		$qb     = $run->qb;
		$owner  = $this->boundDraftOwner(qb: $qb);
		$drafts = $this->draftConditionSql(columns: $columns, request: new DraftListRequest(query: $run->query, schema: $run->schema(), owner: $owner));
		if ($drafts !== null) {
			$qb->andWhere($qb->createFunction($drafts));
		}
	}//end applyDraftFilter()

	/**
	 * Apply the preservation lens on the QueryBuilder path
	 *
	 * A preserved object leaves the working views as an archived one does, on a
	 * schema that offers the regime (archiving-as-a-process-with-sign-off).
	 * Spelled once in PreservedListLens for this path and lifecycleConditionsSql().
	 *
	 * @param TableFilterRun   $run     The filter pass: query builder, query and table.
	 * @param LifecycleColumns $columns The table alias and the metadata columns this table lacks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	private function applyPreservedFilter(TableFilterRun $run, LifecycleColumns $columns): void {
		$qb        = $run->qb;
		$preserved = $this->preservedConditionSql(query: $run->query, schema: $run->schema(), columns: $columns);
		if ($preserved !== null) {
			$qb->andWhere($qb->createFunction($preserved));
		}
	}//end applyPreservedFilter()

	/**
	 * The current user as a bound parameter, the owner whose drafts stay in view; null without a user.
	 *
	 * @param IQueryBuilder $qb The query builder that binds the value.
	 *
	 * @return string|null The parameter placeholder.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-list-must-hide-drafts-unless-asked
	 */
	private function boundDraftOwner(IQueryBuilder $qb): ?string {
		$userId = $this->access->rbacHandler->getCurrentUserId();
		if ($userId === null || $userId === '') {
			return null;
		}

		return (string)$qb->createNamedParameter($userId);
	}//end boundDraftOwner()

	/**
	 * Resolve the archive lens a query asks for; ArchivedLens holds the rule.
	 *
	 * @param array $query The search query parameters.
	 *
	 * @return string One of the ARCHIVED_* constants.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	private function resolveArchivedMode(array $query): string {
		return (new ArchivedLens())->modeOf(query: $query);
	}//end resolveArchivedMode()

	/**
	 * Check if a mixed value represents an explicit boolean true
	 *
	 * Handles string, integer, and boolean representations of true.
	 *
	 * @param mixed $value The value to check
	 *
	 * @return bool True if the value is explicitly true
	 */
	private function isExplicitlyTrue(mixed $value): bool {
		return $value === true
			|| $value === 'true'
			|| $value === '1'
			|| $value === 1;
	}//end isExplicitlyTrue()

	/**
	 * Resolve the multitenancy flag for a schema; OrganisationBoundaryRules decides.
	 *
	 * @param bool   $_multitenancy        Current multitenancy flag
	 * @param bool   $multitenancyExplicit Whether multitenancy was explicitly requested
	 * @param Schema $schema               Schema to check for public access
	 *
	 * @return bool Resolved multitenancy flag
	 */
	private function resolveMultitenancyFlag(bool $_multitenancy, bool $multitenancyExplicit, Schema $schema): bool {
		return $this->getOrganisationBoundary()->resolveMultitenancyFlag(
			_multitenancy: $_multitenancy,
			multitenancyExplicit: $multitenancyExplicit,
			schema: $schema
		);
	}//end resolveMultitenancyFlag()

	/**
	 * Read the register id out of a search query's reserved `register` key.
	 *
	 * The facet paths build their query from a base query rather than from a
	 * Register entity, and that base query carries `register` as a reserved
	 * parameter. Reading it here means a register-level shared master data
	 * declaration is honoured by the facets as well as by the list, instead of
	 * the two disagreeing about which rows exist.
	 *
	 * @param array $query The search query.
	 *
	 * @return int|null The register id, or null when the query does not name one.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	private function registerIdFromQuery(array $query): ?int {
		$register = ($query['register'] ?? null);

		if (is_int($register) === true) {
			return $register;
		}

		if (is_string($register) === true && ctype_digit($register) === true) {
			return (int)$register;
		}

		return null;
	}//end registerIdFromQuery()

	/**
	 * Add the organisation boundary, widened by a cross-organisation branch when there is one.
	 *
	 * @param IQueryBuilder        $qb       The query being built.
	 * @param OrganisationBoundary $boundary The scope table, the org-less admission and the cross-organisation branch.
	 *
	 * @return void
	 */
	private function applyOrganisationBoundary(IQueryBuilder $qb, OrganisationBoundary $boundary): void {
		if ($boundary->crossBranch === null) {
			$this->access->organizationHandler->applyOrganizationFilter(qb: $qb, boundary: $boundary);
			return;
		}

		(new OrganisationScopeCondition())->apply(
			qb: $qb,
			scope: $this->organisationScopeFor(boundary: $boundary),
			orAlso: $boundary->crossBranch
		);
	}//end applyOrganisationBoundary()

	/**
	 * The organisation scope of one table, widened by the org-less rows when asked.
	 *
	 * @param OrganisationBoundary $boundary The register, schema and org-less admission of the table.
	 *
	 * @return array{mode: string, uuids: array<int, string>} The scope.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) admitOrganisationless() is a pure transform of the decided scope.
	 */
	private function organisationScopeFor(OrganisationBoundary $boundary): array {
		$scope = $this->access->organizationHandler->resolveOrganizationScope(
			adminBypassEnabled: $this->access->organizationHandler->isAdminOverrideEnabled(),
			registerId: $boundary->registerId,
			schemaId: $boundary->schemaId
		);
		if ($boundary->withOrgless === true) {
			$scope = MagicOrganizationHandler::admitOrganisationless(scope: $scope);
		}

		return $scope;
	}//end organisationScopeFor()

	/**
	 * The rows the caller's conditional `crossOrganisation` rules admit, to OR
	 * into the organisation filter, or null when the filter takes no such branch.
	 *
	 * @param TableFilterRun $run     The filter pass: query builder and the table read.
	 * @param ReadPosture    $posture The posture; an explicit multitenancy request keeps the branch out.
	 *
	 * @return mixed The branch, or null.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the request posture, mirrored.
	 */
	private function crossOrganisationBranch(TableFilterRun $run, ReadPosture $posture): mixed {
		$schema = $run->schema();
		if ($posture->multitenancyExplicit === true || $this->access->rbacHandler->hasCrossOrganisationBranch(schema: $schema) === false) {
			return null;
		}

		return $this->access->rbacHandler->getCrossOrganisationBranch(qb: $run->qb, schema: $schema);
	}//end crossOrganisationBranch()

	/**
	 * Apply access control filters (multitenancy and RBAC) to the query
	 *
	 * Handles the interaction between RBAC and _multitenancy:
	 * - When user has NO RBAC access: Apply multitenancy as normal (AND restriction)
	 * - When user HAS RBAC access AND _multi=true: Apply multitenancy AFTER RBAC
	 * - When user HAS RBAC access AND _multi=false: Skip multitenancy (RBAC handles access)
	 *
	 * @param TableFilterRun $run     The filter pass: query builder and the table read.
	 * @param ReadPosture    $posture The resolved RBAC and multitenancy posture.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function applyAccessControlFilters(TableFilterRun $run, ReadPosture $posture): void {
		$qb     = $run->qb;
		$table  = $run->table;
		$schema = $table->schema;
		$this->applyOrganisationBoundaryWhenDue(run: $run, posture: $posture);

		$filter = (new RbacFilterCall(qb: $qb, schema: $schema))->onTable(tableName: $table->tableName);
		$this->applyRbacOrClassification(call: $filter, posture: $posture);
	}//end applyAccessControlFilters()

	/**
	 * Apply RBAC filtering when the read asks for it.
	 *
	 * A read that skips RBAC (an administrator's) still honours a classification scale that binds administrators.
	 *
	 * @param RbacFilterCall $call    The filter call on the table.
	 * @param ReadPosture    $posture The read posture of the query.
	 *
	 * @return void
	 */
	private function applyRbacOrClassification(RbacFilterCall $call, ReadPosture $posture): void {
		if ($posture->rbac === true) {
			$this->access->rbacHandler->applyRbacFilters(call: $call);
			return;
		}

		$this->access->rbacHandler->applyAdministratorClassification(call: $call);
	}//end applyRbacOrClassification()

	/**
	 * Restrict the read to the caller's organisations when the organisation boundary applies.
	 *
	 * @param TableFilterRun $run     The filter pass: query builder, request query and table.
	 * @param ReadPosture    $posture The read posture.
	 *
	 * @return void
	 */
	private function applyOrganisationBoundaryWhenDue(TableFilterRun $run, ReadPosture $posture): void {
		$schema = $run->table->schema;

		// Whether the organisation boundary applies is decided in ONE place
		// (multitenancyApplies), because the string-SQL path renders the same
		// decision and the two silently disagreeing is what let the UNION path
		// return another organisation's rows. Forcing the existing filter on for
		// a grant holder is deliberate: an `_organisation` term inside the grant
		// branch would be a second definition of the tenant edge, and this
		// change exists because second definitions of a rule drift apart.
		// Cross-organisation sharing is group 7's decision to take, not a side
		// effect to inherit here.
		$applyMultitenancy = $this->multitenancyApplies(schema: $schema, posture: $posture);

		if ($applyMultitenancy === true) {
			// The register+schema pair is handed down so the organisation
			// handler can widen by a DECLARED shared master data holder
			// (REQ-SLE-001). Each magic table is exactly one such pair, so
			// the widening reaches this table and nothing else the holder
			// owns. A pair that cannot be resolved widens by nothing.
			$this->applyOrganisationBoundary(
				qb: $run->qb,
				boundary: $this->tableOrganisationBoundary(run: $run, posture: $posture)
			);
		}
	}//end applyOrganisationBoundaryWhenDue()

	/**
	 * The organisation boundary of this table: its register and schema, whether organisation-less
	 * rows are admitted and the cross-organisation branch of the read.
	 *
	 * @param TableFilterRun $run     The filter pass: query builder, request query and table.
	 * @param ReadPosture    $posture The read posture.
	 *
	 * @return OrganisationBoundary The boundary to apply.
	 */
	private function tableOrganisationBoundary(TableFilterRun $run, ReadPosture $posture): OrganisationBoundary {
		$table  = $run->table;
		$schema = $table->schema;

		return new OrganisationBoundary(
			registerId: $table->registerId,
			schemaId: $schema->getId(),
			withOrgless: $this->organisationlessRowsAdmitted(schema: $schema, posture: $posture),
			crossBranch: $this->crossOrganisationBranch(run: $run, posture: $posture)
		);
	}//end tableOrganisationBoundary()

	/**
	 * Check if fuzzy search should be enabled based on the _fuzzy parameter
	 *
	 * Fuzzy matching is only enabled when explicitly requested AND the pg_trgm
	 * extension is available.
	 *
	 * @param mixed $fuzzyParam The raw _fuzzy parameter value
	 *
	 * @return bool True if fuzzy search should be enabled
	 */
	private function isFuzzySearchEnabled(mixed $fuzzyParam): bool {
		if ($this->isExplicitlyTrue(value: $fuzzyParam) === true) {
			return $this->hasPgTrgmExtension();
		}

		return false;
	}//end isFuzzySearchEnabled()

	/**
	 * Apply metadata filters to the query
	 *
	 * Metadata lives in the magic table's underscore-prefixed columns (`_created`,
	 * `_uuid`, …), so a `@self` filter is resolved against a column rather than
	 * against the JSON document.
	 *
	 * The comparison vocabulary is deliberately IDENTICAL to the one
	 * applyObjectFilters() accepts — bare `gte|lte|gt|lt|in|notIn|ne` keys, never
	 * `$`-prefixed. `@self.created` and a schema property must not need different
	 * syntax to express the same comparison; that asymmetry is what made
	 * "created before X" inexpressible.
	 *
	 * A bare list with no operator key keeps its historical meaning (`IN (…)`),
	 * so `{"@self":{"register":[1,2]}}` is unaffected.
	 *
	 * @param IQueryBuilder $qb Query builder to modify
	 * @param array $filters Metadata filters to apply
	 *
	 * @return void
	 *
	 * @throws UnknownMetadataFieldException When a `@self` key names no metadata column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-self-filter-can-name-a-field-inside-the-archival-metadata
	 */
	private function applyMetadataFilters(IQueryBuilder $qb, array $filters): void {
		[$filters, $paths] = $this->nestedPaths->split(filters: $filters, properties: self::METADATA_PATH_ROOTS);
		$bind = static fn (string $text): string => (string)$qb->createNamedParameter($text);
		// The platform is read only when a path filter needs it: a plain `@self` filter never asks.
		$isPostgres = $paths !== [] && $this->isPostgresPlatform();
		foreach ($paths as $path) {
			$column = "t._{$path['root']}";
			$target = new NestedPathTarget(expression: $column, bind: $bind, isPostgres: $isPostgres);
			$this->andWhereEach(qb: $qb, conditions: $this->metadataPathConditions(path: $path, root: $target));
		}

		foreach ($filters as $field => $value) {
			$this->applyMetadataFilter(column: new BoundQueryColumn(qb: $qb, ref: 't.' . $this->resolveMetadataColumn(field: (string)$field)), value: $value);
		}
	}//end applyMetadataFilters()

	/**
	 * Apply one `@self` filter on its metadata column: a null check, operators, or equality.
	 *
	 * @param BoundQueryColumn $column The aliased metadata column and the query builder to modify.
	 * @param mixed            $value  The filter value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
	 */
	private function applyMetadataFilter(BoundQueryColumn $column, mixed $value): void {
		// A null check is terminal: without the early return the sentinel string
		// ALSO reached the equality below, so `IS NOT NULL` emitted
		// `_owner IS NOT NULL AND _owner = 'IS NOT NULL'` — zero rows on a text
		// column and a cast error on a timestamp one.
		if ($value === 'IS NOT NULL') {
			$column->qb->andWhere($column->qb->expr()->isNotNull($column->ref));
			return;
		}

		if ($value === 'IS NULL') {
			$column->qb->andWhere($column->qb->expr()->isNull($column->ref));
			return;
		}

		if (is_array($value) === true) {
			$this->applyMetadataOperators(column: $column, value: $value);
			return;
		}

		$column->qb->andWhere($column->qb->expr()->eq($column->ref, $column->qb->createNamedParameter($value)));
	}//end applyMetadataFilter()

	/**
	 * Apply an operator bag (or a bare IN list) to one metadata column
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator criterion.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::conditionsFor() is the one reader of `orNull`, shared by every filter path.
	 */
	private function applyMetadataOperators(BoundQueryColumn $column, array $value): void {
		$conditions = NullFilter::conditionsFor(
			criterion: $value,
			column: $column->ref,
			postgres: fn (): bool => $this->isPostgresPlatform(),
			build: fn (array $bag): array => $this->metadataOperatorPredicates(column: $column, value: $bag)
		);
		foreach ($conditions as $condition) {
			$column->qb->andWhere($condition);
		}
	}//end applyMetadataOperators()

	/**
	 * The predicates of one metadata operator bag (or bare IN list), to be ANDed
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return list<string|\Stringable> The predicates
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function metadataOperatorPredicates(BoundQueryColumn $column, array $value): array {
		$predicates = [];
		if (array_key_exists(LikeOperator::KEY, $value) === true) {
			$predicates = $this->metadataLikePredicates(column: $column, value: $value[LikeOperator::KEY]);
			unset($value[LikeOperator::KEY]);
			if ($value === []) {
				return $predicates;
			}
		}

		// No operator key at all: a bare list keeps its historical IN(...) meaning.
		if (empty(array_intersect(array_keys($value), self::COMPARISON_OPERATORS)) === true) {
			$predicates[] = $this->metadataInPredicate(column: $column, values: $value);
			return $predicates;
		}

		return array_merge($predicates, $this->metadataComparisonPredicates(column: $column, value: $value));
	}//end metadataOperatorPredicates()

	/**
	 * The `like` predicate of a metadata operator bag, when a term is left
	 *
	 * @param BoundQueryColumn $column The column and the query builder that binds values.
	 * @param mixed            $value  The `like` operand.
	 *
	 * @return list<string> The predicate, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function metadataLikePredicates(BoundQueryColumn $column, mixed $value): array {
		$likeCondition = $this->likeCondition(column: $column, value: $value);
		if ($likeCondition === null) {
			return [];
		}

		return [$likeCondition];
	}//end metadataLikePredicates()

	/**
	 * The comparison, `in`, `notIn` and `isnull` predicates of a metadata operator bag
	 *
	 * Multiple operators AND together, so {"gte":a,"lte":b} is a range.
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return list<string|\Stringable> The predicates, in binding order
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function metadataComparisonPredicates(BoundQueryColumn $column, array $value): array {
		return array_merge(
			$this->metadataPlainComparisonPredicates(column: $column, value: $value),
			$this->metadataInPredicates(column: $column, value: $value),
			$this->metadataNotInPredicates(column: $column, value: $value),
			$this->metadataIsNullPredicates(column: $column, value: $value)
		);
	}//end metadataComparisonPredicates()

	/**
	 * The predicates of the plain comparison operators (eq, gt, lt, ...) a metadata filter carries.
	 *
	 * @param BoundQueryColumn $column The column with its query builder.
	 * @param array            $value  The operator bag of the filter.
	 *
	 * @return array<int, mixed> One predicate per operator present.
	 */
	private function metadataPlainComparisonPredicates(BoundQueryColumn $column, array $value): array {
		$qb         = $column->qb;
		$predicates = [];
		foreach (self::METADATA_COMPARISON_METHODS as $operator => $method) {
			if (isset($value[$operator]) === true) {
				$predicates[] = $qb->expr()->$method($column->ref, $qb->createNamedParameter($value[$operator]));
			}
		}

		return $predicates;
	}//end metadataPlainComparisonPredicates()

	/**
	 * The `in` predicate of a metadata operator bag, when it carries one
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return list<string|\Stringable> The predicate, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function metadataInPredicates(BoundQueryColumn $column, array $value): array {
		if (isset($value['in']) === false) {
			return [];
		}

		return [$this->metadataInPredicate(column: $column, values: $this->operandList(value: $value['in']))];
	}//end metadataInPredicates()

	/**
	 * The `notIn` predicate of a metadata operator bag, when it excludes anything
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return list<string|\Stringable> The predicate, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function metadataNotInPredicates(BoundQueryColumn $column, array $value): array {
		if (isset($value['notIn']) === false) {
			return [];
		}

		$notInValues = $this->operandList(value: $value['notIn']);
		// An empty NOT IN () is a SQL syntax error and means "exclude nothing".
		if (empty($notInValues) === true) {
			return [];
		}

		$qb = $column->qb;
		return [$qb->expr()->notIn($column->ref, $qb->createNamedParameter($notInValues, IQueryBuilder::PARAM_STR_ARRAY))];
	}//end metadataNotInPredicates()

	/**
	 * The `isnull` predicate of a metadata operator bag, when it carries one
	 *
	 * @param BoundQueryColumn     $column The column and the query builder that binds values.
	 * @param array<string, mixed> $value  The operator bag.
	 *
	 * @return list<string|\Stringable> The predicate, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function metadataIsNullPredicates(BoundQueryColumn $column, array $value): array {
		if (isset($value['isnull']) === false) {
			return [];
		}

		$expr = $column->qb->expr();
		if ($this->isNullOperatorAsksForNull(value: $value['isnull']) === true) {
			return [$expr->isNull($column->ref)];
		}

		return [$expr->isNotNull($column->ref)];
	}//end metadataIsNullPredicates()

	/**
	 * An IN predicate on a metadata column, binding the values as a string list
	 *
	 * @param BoundQueryColumn $column The column and the query builder that binds values.
	 * @param array            $values The values.
	 *
	 * @return string The predicate
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function metadataInPredicate(BoundQueryColumn $column, array $values): string {
		$qb = $column->qb;
		return $qb->expr()->in($column->ref, $qb->createNamedParameter($values, IQueryBuilder::PARAM_STR_ARRAY));
	}//end metadataInPredicate()

	/**
	 * An operator operand as a list: a list stays, a single value is wrapped
	 *
	 * @param mixed $value The operand.
	 *
	 * @return array The operand as a list
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function operandList(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end operandList()

	/**
	 * The conditions of a `@self` filter on a field inside an archival metadata column
	 *
	 * The same operator vocabulary as a filter inside an object property
	 * (NestedPathFilter), on either query path: the binder decides whether a
	 * value becomes a named parameter or a quoted literal. A path that is not a
	 * plain name matches nothing.
	 *
	 * @param array<string, mixed> $path The path filter: `root`, `path` and `value`.
	 * @param NestedPathTarget     $root The metadata column as the query writes it (qualified or quoted),
	 *                                   its value binder and the platform.
	 *
	 * @return list<string|\Stringable> The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-self-filter-can-name-a-field-inside-the-archival-metadata
	 */
	private function metadataPathConditions(array $path, NestedPathTarget $root): array {
		$expression = $this->nestedPaths->expression(column: $root, path: $path['path']);
		if ($expression === null) {
			return ['1 = 0'];
		}

		return $this->nestedPathCriterionConditions(
			target: new NestedPathTarget(expression: $expression, bind: $root->bind(...), isPostgres: $root->isPostgres),
			value: $path['value']
		);
	}//end metadataPathConditions()

	/**
	 * Resolve a `@self` field name to its magic-table metadata column
	 *
	 * Two things went wrong without this. The name was concatenated raw, so the
	 * camelCase `schemaVersion` addressed a `_schemaVersion` column that does not
	 * exist (the real one is `_schema_version`) and the request died as an opaque
	 * HTTP 500. And any typo was interpolated straight into SQL rather than being
	 * named back to the caller.
	 *
	 * @param string $field Metadata field name as written in `@self`
	 *
	 * @return string The underscore-prefixed column name
	 *
	 * @throws UnknownMetadataFieldException When the field names no metadata column.
	 */
	private function resolveMetadataColumn(string $field): string {
		$columnName = '_' . $this->sanitizeColumnName(name: $field);

		if (in_array($columnName, self::METADATA_COLUMNS, true) === false) {
			throw new UnknownMetadataFieldException(
				field: $field,
				known: self::METADATA_COLUMNS
			);
		}

		return $columnName;
	}//end resolveMetadataColumn()

	/**
	 * Apply object field filters based on schema properties
	 *
	 * @param TableFilterRun       $run     The filter pass: query builder and the table whose schema types the columns.
	 * @param array<string, mixed> $filters The object-field filters.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When a filter targets a property flagged
	 *                                       `x-openregister-encrypted: true`.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function applyObjectFilters(TableFilterRun $run, array $filters): void {
		$properties = $run->schema()->getProperties();
		$this->refuseEncryptedFieldFilters(filters: $filters, properties: $properties);
		$fields = new ObjectFilterRun(table: $run, properties: $properties, isPostgres: $this->isPostgresPlatform());

		[$filters, $nestedFilters] = $this->nestedPaths->split(filters: $filters, properties: $properties);
		$this->applyNestedPathFilters(run: $run, nestedFilters: $nestedFilters);
		$this->applyFieldFilters(fields: $fields, filters: $filters);
	}//end applyObjectFilters()

	/**
	 * Refuse a filter on an encrypted property, before any query work
	 *
	 * Fail loud rather than silently returning zero rows: an encrypted
	 * property's value is ciphertext (its column, see
	 * MagicMapper::buildTableColumnsFromSchema(), is an unindexed TEXT column
	 * holding the envelope), so a plaintext filter against it can never mean
	 * what the caller intended. Checked up-front, ahead of platform detection
	 * and SQL building, so the rejection is unconditional and cheap.
	 *
	 * @param array<string, mixed>      $filters    The object-field filters.
	 * @param array<string, mixed>|null $properties The schema's declared properties.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When a filter targets a property flagged
	 *                                       `x-openregister-encrypted: true`.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 */
	private function refuseEncryptedFieldFilters(array $filters, ?array $properties): void {
		foreach (array_keys($filters) as $field) {
			if (is_string($field) === true
				&& ($properties[$field]['x-openregister-encrypted'] ?? false) === true
			) {
				throw new EncryptedFieldFilterException(property: $field);
			}
		}
	}//end refuseEncryptedFieldFilters()

	/**
	 * Apply every plain object-field filter on the QueryBuilder path
	 *
	 * @param ObjectFilterRun      $fields  The object-filter pass: filter pass, declared properties, platform.
	 * @param array<string, mixed> $filters The object-field filters without their nested paths.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applyFieldFilters(ObjectFilterRun $fields, array $filters): void {
		$qb = $fields->table->qb;
		foreach ($filters as $field => $value) {
			$filter = $fields->fieldFilter(field: $field);
			if ($filter === null) {
				$this->ignoreUndeclaredFieldFilter(qb: $qb, field: $field);
				continue;
			}

			$this->andWhereEach(qb: $qb, conditions: $this->objectFieldFilterConditions(filter: $filter, value: $value));
		}
	}//end applyFieldFilters()

	/**
	 * Make a filter on a property the schema does not declare match nothing
	 *
	 * The ignored filter is tracked for client feedback, and a condition that
	 * always evaluates to false keeps multi-schema searches from returning
	 * unfiltered results from schemas that lack the filtered property.
	 *
	 * @param IQueryBuilder $qb    The query builder.
	 * @param int|string    $field The filtered property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function ignoreUndeclaredFieldFilter(IQueryBuilder $qb, int|string $field): void {
		$this->ignoredFilters[] = $field;
		$qb->andWhere('1 = 0');
	}//end ignoreUndeclaredFieldFilter()

	/**
	 * The conditions one object-field filter puts on the query, honouring `orNull`
	 *
	 * @param ObjectFieldFilter $filter The field being filtered.
	 * @param mixed             $value  The filter criterion.
	 *
	 * @return list<string|\Stringable> The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter::conditionsFor() is the one reader of `orNull`, shared by every filter path.
	 */
	private function objectFieldFilterConditions(ObjectFieldFilter $filter, mixed $value): array {
		return NullFilter::conditionsFor(
			criterion: $value,
			column: $filter->columnRef(),
			postgres: fn (): bool => $this->isPostgresPlatform(),
			build: fn (mixed $criterion): array => $this->objectFieldPredicates(field: $filter, value: $criterion)
		);
	}//end objectFieldFilterConditions()

	/**
	 * AND each condition onto the query, in order
	 *
	 * @param IQueryBuilder                   $qb         The query builder.
	 * @param array<int, string|\Stringable> $conditions The conditions.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function andWhereEach(IQueryBuilder $qb, array $conditions): void {
		foreach ($conditions as $condition) {
			$qb->andWhere($condition);
		}
	}//end andWhereEach()

	/**
	 * The predicates one object-field filter contributes on the QueryBuilder path
	 *
	 * `like` matches the column's text, whatever the column type, so it is
	 * applied ahead of the type-specific predicates and then taken out of the bag.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The filter value, without its `orNull` modifier
	 *
	 * @return list<string|\Stringable> The field's predicates, to be ANDed
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function objectFieldPredicates(ObjectFieldFilter $field, mixed $value): array {
		$sentinel = $this->nullSentinelPredicates(field: $field, value: $value);
		if ($sentinel !== null) {
			return $sentinel;
		}

		$predicates = [];
		if (is_array($value) === true && array_key_exists(LikeOperator::KEY, $value) === true) {
			$predicates = $this->likePredicates(field: $field, value: $value[LikeOperator::KEY]);
			unset($value[LikeOperator::KEY]);
			if ($value === []) {
				return $predicates;
			}
		}

		return array_merge($predicates, $this->typedFieldPredicates(field: $field, value: $value));
	}//end objectFieldPredicates()

	/**
	 * The predicate of the `IS NULL` / `IS NOT NULL` sentinel values, or null for any other value
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The filter value
	 *
	 * @return list<string>|null The predicate, or null when the value is no sentinel
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function nullSentinelPredicates(ObjectFieldFilter $field, mixed $value): ?array {
		if ($value === 'IS NOT NULL') {
			return [$field->qb->expr()->isNotNull($field->columnRef())];
		}

		if ($value === 'IS NULL') {
			return [$field->qb->expr()->isNull($field->columnRef())];
		}

		return null;
	}//end nullSentinelPredicates()

	/**
	 * The `like` predicate of a field, when a term is left.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The value under the `like` key
	 *
	 * @return list<string> The predicate, or none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
	 */
	private function likePredicates(ObjectFieldFilter $field, mixed $value): array {
		$likeCondition = $this->likeCondition(column: new BoundQueryColumn(qb: $field->qb, ref: $field->columnRef()), value: $value);
		if ($likeCondition === null) {
			return [];
		}

		return [$likeCondition];
	}//end likePredicates()

	/**
	 * The predicates of a field by its type: JSON array, JSON object, list, operators or one value.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The filter value, without `like`
	 *
	 * @return list<string|\Stringable> The field's predicates.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilterParams is the configured pure-reader exception.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function typedFieldPredicates(ObjectFieldFilter $field, mixed $value): array {
		if ($field->propertyType === 'array') {
			return [$this->jsonArrayCondition(field: $field, value: $value)];
		}

		if ($field->propertyType === 'object') {
			return [$this->jsonObjectCondition(field: $field, value: $value)];
		}

		return $this->comparableFieldPredicates(field: $field, value: $value);
	}//end typedFieldPredicates()

	/**
	 * The predicates of a field that is not JSON: one value, a list of values or operators.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The filter value, without `like`
	 *
	 * @return list<string|\Stringable> The field's predicates.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function comparableFieldPredicates(ObjectFieldFilter $field, mixed $value): array {
		// A PHP boolean compares in its string form (boolean-filter-values).
		$value = (new ComparableFilterValue())->of(value: $value, propertyType: $field->propertyType);
		if (is_array($value) === false) {
			return [$this->equalityPredicate(field: $field, value: $value)];
		}

		if (empty(array_intersect(array_keys($value), self::COMPARISON_OPERATORS)) === true) {
			return [$this->listPredicate(field: $field, comparison: new FieldComparison(operator: 'in', operand: $value))];
		}

		return $this->objectOperatorPredicates(field: $field, value: $value);
	}//end comparableFieldPredicates()

	/**
	 * The equality of a field and one value; on a translatable property also a stored language map holding it.
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param mixed             $value The value compared with.
	 *
	 * @return string The predicate.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-search-must-support-cross-language-and-language-specific-queries
	 */
	private function equalityPredicate(ObjectFieldFilter $field, mixed $value): string {
		$equality = $this->comparisonPredicate(field: $field, comparison: new FieldComparison(operator: 'eq', operand: $value));
		if ($field->translatable === false || is_string($value) === false) {
			return $equality;
		}

		$match       = new TranslatableValueMatch(databasePlatform: $this->core->db->getDatabasePlatform());
		$patternSqls = [];
		foreach ($match->patterns(value: $value) as $pattern) {
			$patternSqls[] = $field->qb->createNamedParameter($pattern);
		}

		return $match->conditionSql(column: $field->columnRef(), equalitySql: $equality, patternSqls: $patternSqls);
	}//end equalityPredicate()

	/**
	 * One comparison of a field against a bound value.
	 *
	 * Numeric columns are cast to text when compared with a non-numeric (e.g.
	 * UUID) value, so PostgreSQL does not abort the query with SQLSTATE[22P02];
	 * numeric values keep the indexed numeric path.
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param FieldComparison   $comparison The operator and the value compared with.
	 *
	 * @return string The predicate.
	 */
	private function comparisonPredicate(ObjectFieldFilter $field, FieldComparison $comparison): string {
		$operator = $comparison->operator;
		$value    = $comparison->operand;
		return $field->qb->expr()->$operator($this->filterColumnRef(field: $field, value: $value), $field->qb->createNamedParameter($value));
	}//end comparisonPredicate()

	/**
	 * One `in` or `notIn` of a field against a bound list.
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param FieldComparison   $comparison The operator (`in` or `notIn`) and the list compared with.
	 *
	 * @return string The predicate.
	 */
	private function listPredicate(ObjectFieldFilter $field, FieldComparison $comparison): string {
		$operator = $comparison->operator;
		$values   = $comparison->operand;
		return $field->qb->expr()->$operator(
			$this->filterColumnRef(field: $field, value: $values),
			$field->qb->createNamedParameter($values, IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end listPredicate()

	/**
	 * The column reference a field is compared through, cast where the value needs it.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $value The value it is compared with
	 *
	 * @return string The column reference.
	 */
	private function filterColumnRef(ObjectFieldFilter $field, mixed $value): string {
		return $this->buildFilterColumnRef(
			column: new TypedColumnRef(ref: $field->columnRef(), propertyType: $field->propertyType, isPostgres: $field->isPostgres),
			value: $value
		);
	}//end filterColumnRef()

	/**
	 * The predicates of an operator bag; multiple operators AND together, so {"gte":a,"lte":b} is a range.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param array             $value The operator bag
	 *
	 * @return list<string> The predicates.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function objectOperatorPredicates(ObjectFieldFilter $field, array $value): array {
		$predicates = [];
		foreach (['gte', 'lte', 'gt', 'lt'] as $operator) {
			if (isset($value[$operator]) === true) {
				$predicates[] = $this->comparisonPredicate(field: $field, comparison: new FieldComparison(operator: $operator, operand: $value[$operator]));
			}
		}

		if (isset($value['in']) === true) {
			$predicates[] = $this->listPredicate(field: $field, comparison: new FieldComparison(operator: 'in', operand: $this->asList(value: $value['in'])));
		}

		return array_merge($predicates, $this->exclusionPredicates(field: $field, value: $value));
	}//end objectOperatorPredicates()

	/**
	 * The `notIn`, `ne` and `isnull` predicates of an operator bag.
	 *
	 * An empty exclusion list excludes nothing, so it adds no clause: `NOT IN ()`
	 * is a SQL error on some engines. The null check reads the bare column,
	 * because a cast would only obscure whether the column has a value at all.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param array             $value The operator bag
	 *
	 * @return list<string> The predicates.
	 */
	private function exclusionPredicates(ObjectFieldFilter $field, array $value): array {
		$predicates = $this->notInPredicates(field: $field, value: $value);
		if (isset($value['ne']) === true) {
			$predicates[] = $this->comparisonPredicate(field: $field, comparison: new FieldComparison(operator: 'neq', operand: $value['ne']));
		}

		if (isset($value['isnull']) === true) {
			$predicates[] = $this->nullCheckPredicate(field: $field, flag: $value['isnull']);
		}

		return $predicates;
	}//end exclusionPredicates()

	/**
	 * The `notIn` predicate of an object field's operator bag, as a list of zero or one predicate.
	 *
	 * @param ObjectFieldFilter $field The field filter.
	 * @param array             $value The operator bag.
	 *
	 * @return array The predicate, or none when the list is empty.
	 */
	private function notInPredicates(ObjectFieldFilter $field, array $value): array {
		$notIn = $this->asList(value: $value['notIn'] ?? []);
		if ($notIn === []) {
			return [];
		}

		return [$this->listPredicate(field: $field, comparison: new FieldComparison(operator: 'notIn', operand: $notIn))];
	}//end notInPredicates()

	/**
	 * The `isnull` predicate: IS NULL when the flag asks for null, IS NOT NULL otherwise.
	 *
	 * @param ObjectFieldFilter $field The field being filtered
	 * @param mixed             $flag  The value under the `isnull` key
	 *
	 * @return string The predicate.
	 */
	private function nullCheckPredicate(ObjectFieldFilter $field, mixed $flag): string {
		if ($this->isNullOperatorAsksForNull(value: $flag) === true) {
			return $field->qb->expr()->isNull($field->columnRef());
		}

		return $field->qb->expr()->isNotNull($field->columnRef());
	}//end nullCheckPredicate()

	/**
	 * A scalar as a one-element list; a list as it is.
	 *
	 * @param mixed $value The value
	 *
	 * @return array The list.
	 */
	private function asList(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end asList()

	/**
	 * Apply filter for JSON array columns using PostgreSQL jsonb operators
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param mixed             $value The filter value (single value or array of values).
	 *
	 * @return string|ICompositeExpression The condition
	 */
	private function jsonArrayCondition(ObjectFieldFilter $field, mixed $value): string|ICompositeExpression {
		// `contains`: one entry holding every given key and value.
		if (JsonArrayContainment::applies(value: $value) === true) {
			return $this->jsonArrayContainment(field: $field, value: $value);
		}

		return $this->jsonArrayAnyOf(field: $field, value: $value);
	}//end jsonArrayCondition()

	/**
	 * One value: the array contains it; several: it contains ANY of them (OR logic).
	 *
	 * The inner check uses COALESCE to handle NULL values and avoid type cast issues with QueryBuilder.
	 *
	 * @param ObjectFieldFilter $field The field filter.
	 * @param mixed             $value One value or a list of them.
	 *
	 * @return string|ICompositeExpression The condition.
	 */
	private function jsonArrayAnyOf(ObjectFieldFilter $field, mixed $value): string|ICompositeExpression {
		return self::anyOf(
			qb: $field->qb,
			conditions: self::perValue(
				values: $this->asList(value: $value),
				condition: fn (mixed $one): string => $this->jsonArrayContains(field: $field, json: (string) json_encode([$one]))
			)
		);
	}//end jsonArrayAnyOf()

	/**
	 * The `contains` condition: one array entry holding every given key and value.
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param mixed             $value The containment value.
	 *
	 * @return string The condition, or the never-matching condition when the value cannot be encoded
	 */
	private function jsonArrayContainment(ObjectFieldFilter $field, mixed $value): string {
		$json = JsonArrayContainment::json(value: $value);
		if ($json === null) {
			return JsonArrayContainment::NO_MATCH;
		}

		$param = (string) $field->qb->createNamedParameter($json);
		return JsonArrayContainment::condition(column: $field->columnRef(), json: $param, isPostgres: $field->isPostgres);
	}//end jsonArrayContainment()

	/**
	 * One condition per filter value; a single value gives the condition of the list's first entry.
	 *
	 * @param array    $values    The filter values.
	 * @param callable $condition Builds the condition for one value.
	 *
	 * @return list<string> The conditions, in value order.
	 *
	 * @phpstan-param array<mixed> $values
	 * @phpstan-param callable(mixed): string $condition
	 *
	 * @psalm-param array<mixed> $values
	 * @psalm-param callable(mixed): string $condition
	 */
	private static function perValue(array $values, callable $condition): array {
		if (count($values) === 1) {
			return [$condition($values[0] ?? null)];
		}

		return array_map($condition, array_values($values));
	}//end perValue()

	/**
	 * The one condition, or an OR of the conditions.
	 *
	 * @param IQueryBuilder $qb         The query builder, for the OR expression.
	 * @param list<string>  $conditions The conditions.
	 *
	 * @return string|ICompositeExpression The condition
	 */
	private static function anyOf(IQueryBuilder $qb, array $conditions): string|ICompositeExpression {
		if (count($conditions) === 1) {
			return $conditions[0];
		}

		$orConditions = $qb->expr()->orX();
		foreach ($conditions as $one) {
			$orConditions->add($one);
		}

		return $orConditions;
	}//end anyOf()

	/**
	 * Whether the field's JSON array contains the one-entry JSON array: PostgreSQL's
	 * JSONB containment, JSON_CONTAINS on MySQL and MariaDB.
	 *
	 * @param ObjectFieldFilter $field The field being filtered.
	 * @param string            $json  The one-entry JSON array to look for.
	 *
	 * @return string The condition
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function jsonArrayContains(ObjectFieldFilter $field, string $json): string {
		$param = (string) $field->qb->createNamedParameter($json);
		if ($field->isPostgres === true) {
			return "COALESCE(t.{$field->columnName}, '[]')::jsonb @> " . $param;
		}

		return $this->arrayContainsSql(column: "t.{$field->columnName}", json: $param, isPostgres: false);
	}//end jsonArrayContains()

	/**
	 * The containment condition of a JSON array column, in the platform's dialect.
	 *
	 * @param string $column     The column reference.
	 * @param string $json       The JSON, as a parameter placeholder or a quoted literal.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string The condition
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function arrayContainsSql(string $column, string $json, bool $isPostgres): string {
		if ($isPostgres === true) {
			return "COALESCE({$column}, '[]')::jsonb @> {$json}::jsonb";
		}

		return "JSON_CONTAINS(COALESCE({$column}, '[]'), {$json})";
	}//end arrayContainsSql()

	/**
	 * Filter on fields inside object properties (`dunning.currentStage=2`), on the QueryBuilder path.
	 *
	 * A path the JSON column cannot be read at (a segment that is not a plain
	 * name) matches nothing and is reported as an ignored filter, the way an
	 * unknown property is.
	 *
	 * @param TableFilterRun $run           The filter pass: query builder and the table read.
	 * @param array<int, array{root: string, path: list<string>, value: mixed}> $nestedFilters The dotted-path filters.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When the object property is encrypted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 */
	private function applyNestedPathFilters(TableFilterRun $run, array $nestedFilters): void {
		$isPostgres = $this->isPostgresPlatform();
		$paths      = new ObjectFilterRun(table: $run, properties: $run->schema()->getProperties(), isPostgres: $isPostgres);
		foreach ($nestedFilters as $filter) {
			$this->applyNestedPathFilter(paths: $paths, filter: $filter);
		}
	}//end applyNestedPathFilters()

	/**
	 * Apply one filter on a path inside an object property, or make it match nothing
	 *
	 * @param ObjectFilterRun      $paths  The object-filter pass: filter pass, declared properties, platform.
	 * @param array<string, mixed> $filter The nested filter: `root`, `path` and `value`.
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldFilterException When the object property is encrypted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 */
	private function applyNestedPathFilter(ObjectFilterRun $paths, array $filter): void {
		if (($paths->properties[$filter['root']]['x-openregister-encrypted'] ?? false) === true) {
			throw new EncryptedFieldFilterException(property: $filter['root']);
		}

		$qb     = $paths->table->qb;
		$target = $this->readableNestedPathTarget(paths: $paths, filter: $filter);
		if ($target === null) {
			$this->ignoredFilters[] = $filter['root'] . '.' . implode('.', $filter['path']);
			$qb->andWhere('1 = 0');
			return;
		}

		$this->andWhereEach(qb: $qb, conditions: $this->nestedPathCriterionConditions(target: $target, value: $filter['value']));
	}//end applyNestedPathFilter()

	/**
	 * The bound expression a nested filter's path resolves to, or null when the
	 * caller may not read the object property or the path resolves to none
	 *
	 * A filter on a path inside an object property is an oracle on that
	 * property: one the caller may not read matches nothing.
	 *
	 * @param ObjectFilterRun      $paths  The object-filter pass: filter pass, declared properties, platform.
	 * @param array<string, mixed> $filter The nested filter: `root`, `path` and `value`.
	 *
	 * @return NestedPathTarget|null The target, or null when the filter matches nothing
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-name-a-field-inside-an-object-property
	 */
	private function readableNestedPathTarget(ObjectFilterRun $paths, array $filter): ?NestedPathTarget {
		if ($this->access->relatedRows->mayReadProperty(schema: $paths->table->schema(), property: $filter['root']) === false) {
			return null;
		}

		$qb         = $paths->table->qb;
		$bind       = static fn (string $value): string => (string)$qb->createNamedParameter($value);
		$column     = new NestedPathTarget(expression: $paths->rootColumn(root: $filter['root']), bind: $bind, isPostgres: $paths->isPostgres);
		$expression = $this->nestedPaths->expression(column: $column, path: $filter['path']);
		if ($expression === null) {
			return null;
		}

		return new NestedPathTarget(expression: $expression, bind: $bind, isPostgres: $paths->isPostgres);
	}//end readableNestedPathTarget()

	/**
	 * Apply filter for object columns (related objects)
	 *
	 * Handles two storage formats:
	 * 1. JSON object (jsonb column): {"value": "uuid"} - extracts value key
	 * 2. Plain string (varchar column): "uuid" - direct comparison
	 *
	 * Uses text-based matching to work with both column types safely.
	 *
	 * @param ObjectFieldFilter $field The field: query builder, column, type and platform.
	 * @param mixed             $value The filter value (single value or array of values).
	 *
	 * @return string|ICompositeExpression The condition
	 */
	private function jsonObjectCondition(ObjectFieldFilter $field, mixed $value): string|ICompositeExpression {
		$qb      = $field->qb;
		$colCast = self::columnAsText(field: $field);

		// One value: a direct match; several: a match on ANY of them (OR logic).
		return self::anyOf(
			qb: $qb,
			conditions: self::perValue(
				values: $this->asList(value: $value),
				condition: static fn (mixed $one): string => self::objectValueMatch(qb: $qb, match: [$colCast, $one])
			)
		);
	}//end jsonObjectCondition()

	/**
	 * The field's column read as text, in the platform's cast syntax.
	 *
	 * @param ObjectFieldFilter $field The field: column and platform.
	 *
	 * @return string The cast column expression
	 */
	private static function columnAsText(ObjectFieldFilter $field): string {
		if ($field->isPostgres === true) {
			return "t.{$field->columnName}::text";
		}

		return "CAST(t.{$field->columnName} AS CHAR)";
	}//end columnAsText()

	/**
	 * Match one value as a plain uuid or inside a JSON object, by text comparison.
	 *
	 * Plain format: the column contains exactly "uuid". JSON format: the
	 * column contains the `"value": "uuid"` pattern.
	 *
	 * @param IQueryBuilder       $qb    The query builder the parameters bind to.
	 * @param array{string, mixed} $match The text-cast column and the value.
	 *
	 * @return string The condition.
	 */
	private static function objectValueMatch(IQueryBuilder $qb, array $match): string {
		[$colCast, $value] = $match;
		$param       = $qb->createNamedParameter($value);
		$jsonPattern = $qb->createNamedParameter('%"value": "' . $value . '"%');

		return "({$colCast} = {$param} OR {$colCast} LIKE {$jsonPattern})";
	}//end objectValueMatch()

	/**
	 * Narrow a query to the objects one user has NOT seen since they last changed.
	 *
	 * Unread is the ABSENCE of a read-state row: a substantive write deletes
	 * every row for the object except its author's, so "no row" and "something
	 * has changed since you looked" are the same fact. That is what lets this be
	 * one correlated `NOT EXISTS` rather than a timestamp comparison against a
	 * column the per-schema object table does not carry.
	 *
	 * The subquery is built on a SECOND query builder but its parameter is
	 * created on the OUTER one, because only the outer builder's parameters are
	 * bound at execution. Creating it on the inner builder produces SQL with a
	 * placeholder nothing fills, which is a silent empty page, not an error.
	 *
	 * The lens is off unless `_unreadFor` named a reader, so the guard lives
	 * here rather than at the call site: `buildFilteredQuery()` already carries
	 * every other filter's branch, and one more is what pushed it over its
	 * complexity budget.
	 *
	 * @param IQueryBuilder $qb Query builder to modify.
	 * @param mixed $userId The reader whose read state is checked, or null when
	 *                      no unread lens was asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function applyUnreadFilter(IQueryBuilder $qb, mixed $userId): void {
		if (is_string($userId) === false || $userId === '') {
			return;
		}

		$reader = $qb->createNamedParameter($userId);

		$sub = $this->core->db->getQueryBuilder();
		$sub->select('rs.object_uuid')
			->from(ObjectReadStateMapper::TABLE, 'rs')
			->where($sub->expr()->eq('rs.user_id', $reader))
			->andWhere($sub->expr()->eq('rs.object_uuid', 't._uuid'));

		$qb->andWhere($qb->createFunction('NOT EXISTS (' . $sub->getSQL() . ')'));
	}//end applyUnreadFilter()

	/**
	 * Narrow a query by the registry subscription lenses, when it carries them.
	 *
	 * The values are bound on the OUTER query builder, for the reason
	 * applyPersonalLensFilter() gives. A lens that cannot be read is refused.
	 *
	 * @param IQueryBuilder        $qb    The query builder.
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\RegistryLensException When the lens names an unknown key, state or an unreadable moment.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
	 */
	private function applyRegistryLens(IQueryBuilder $qb, array $query): void {
		$lensFilter = new RegistryLens();
		$lens       = $lensFilter->parse(query: $query);
		if ($lens === null) {
			return;
		}

		$qb->andWhere($qb->createFunction($lensFilter->condition(lens: $lens, outerUuid: 't._uuid', bind: self::lensBinder(qb: $qb))));
	}//end applyRegistryLens()

	/**
	 * The binder that turns a lens value, or a list of values, into a named parameter of the query.
	 *
	 * @param IQueryBuilder $qb The query builder.
	 *
	 * @return \Closure The binder, taking a value and whether it is a list.
	 */
	private static function lensBinder(IQueryBuilder $qb): \Closure {
		return static function (mixed $value, bool $isList) use ($qb): string {
			if ($isList === true) {
				return (string)$qb->createNamedParameter($value, IQueryBuilder::PARAM_STR_ARRAY);
			}

			return (string)$qb->createNamedParameter($value);
		};
	}//end lensBinder()

	/**
	 * Narrow a query to the objects one user has starred.
	 *
	 * The table is a parameter because the shape of the question, "which
	 * (user, object) rows exist", is not specific to stars. The recent lens
	 * used to share it; it now arrives as `_ids` from the audit trail's read
	 * history (`read-history-on-audit-trail`).
	 *
	 * The subquery is built on a SECOND query builder but its parameter is
	 * created on the OUTER one, because only the outer builder's parameters are
	 * bound at execution. Creating it on the inner builder produces SQL with a
	 * placeholder nothing fills, which is a silent empty page, not an error.
	 *
	 * The lens is off unless a uid was named, so the guard lives here rather
	 * than at the call site: `buildFilteredQuery()` already carries every other
	 * filter's branch.
	 *
	 * @param IQueryBuilder $qb     The query builder.
	 * @param mixed         $userId The user whose follows narrow the list; anything but a non-empty string leaves it alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-favourites-and-recent-are-lenses-on-the-object-query
	 */
	private function applyPersonalLensFilter(IQueryBuilder $qb, mixed $userId): void {
		$table = FollowTableInterface::TABLE;
		if (is_string($userId) === false || $userId === '') {
			return;
		}

		$sub = $this->core->db->getQueryBuilder();
		$sub->select('pl.object_uuid')
			->from($table, 'pl')
			->where($sub->expr()->eq('pl.user_id', $qb->createNamedParameter($userId)))
			->andWhere($sub->expr()->eq('pl.object_uuid', 't._uuid'));

		$qb->andWhere($qb->createFunction('EXISTS ('.$sub->getSQL().')'));
	}//end applyPersonalLensFilter()

	/**
	 * Order a `_recent=true` page by when this user last opened each object.
	 *
	 * The read history arrives already ordered, newest first, so the order is
	 * its position: a `CASE` over the page's uuids. That keeps the audit trail
	 * out of this query entirely, so no table name is concatenated into SQL
	 * and the table prefix cannot be forgotten (openregister#4507).
	 *
	 * Every parameter is created on the OUTER builder, because only its
	 * parameters are bound at execution.
	 *
	 * This never overrides an explicit `_order`: the caller asking for
	 * "recently opened, alphabetically" means it. It only replaces the default
	 * `t._id ASC`, which for this lens would be arbitrary and, worse, look
	 * deliberate.
	 *
	 * @param IQueryBuilder $qb          Query builder to modify.
	 * @param mixed         $recentViews Object uuid => last read, newest first, or null.
	 *
	 * @return boolean True when the recency order was applied.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-recently-opened-is-read-from-the-audit-trail
	 */
	private function applyRecencyOrder(IQueryBuilder $qb, mixed $recentViews): bool {
		if (is_array($recentViews) === false || $recentViews === []) {
			return false;
		}

		$qb->addOrderBy($qb->createFunction('CASE t._uuid '.$this->rankBranches(qb: $qb, values: array_keys($recentViews))), 'ASC');

		// A stable tie-break for anything the history did not place.
		$qb->addOrderBy('t._id', 'ASC');

		return true;

	}//end applyRecencyOrder()

	/**
	 * Attach `@self.viewedAt` to the objects of a `_recent` page.
	 *
	 * @param array<int, ObjectEntity> $objects     The page.
	 * @param mixed                    $recentViews Object uuid => ISO 8601 last read, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-recently-opened-is-read-from-the-audit-trail
	 */
	private function applyViewedAt(array $objects, mixed $recentViews): void {
		if (is_array($recentViews) === false || $recentViews === []) {
			return;
		}

		foreach ($objects as $object) {
			$moment = ($recentViews[(string)$object->getUuid()] ?? null);
			if (is_string($moment) === true) {
				$object->setViewedAt($moment);
			}
		}

	}//end applyViewedAt()

	/**
	 * Decide and apply the result order for one search.
	 *
	 * Three cases, in priority order: an explicit `_order` wins; then the
	 * `_recent` lens's own recency order; then the stable default on the primary
	 * key. They live in one method rather than a chain in `searchObjects()`
	 * because that method is already at its complexity budget, and because the
	 * priority is the interesting part and belongs in one place.
	 *
	 * @param IQueryBuilder $qb   Query builder to modify.
	 * @param SortRequest   $sort The requested order and what ordering it needs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-favourites-and-recent-are-lenses-on-the-object-query
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function applyResultOrder(IQueryBuilder $qb, SortRequest $sort): void {
		if (empty($sort->order) === false) {
			$this->applySorting(qb: $qb, sort: $sort);
			return;
		}

		if ($this->applyRecencyOrder(qb: $qb, recentViews: $sort->recentViews) === true) {
			return;
		}

		// BUG-DB-4: without an explicit order, LIMIT/OFFSET pagination is non-deterministic and
		// causes duplicates/gaps across pages. Add a stable default order on the primary key.
		$qb->addOrderBy('t._id', 'ASC');
	}//end applyResultOrder()

	/**
	 * Apply ID-based filtering (UUID, slug, etc.)
	 *
	 * @param IQueryBuilder $qb Query builder to modify
	 * @param array $ids Array of IDs to filter by
	 *
	 * @return void
	 */
	private function applyIdFilters(IQueryBuilder $qb, array $ids): void {
		$orX = $qb->expr()->orX();
		$orX->add($qb->expr()->in('t._uuid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_STR_ARRAY)));
		$orX->add($qb->expr()->in('t._slug', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_STR_ARRAY)));
		$qb->andWhere($orX);
	}//end applyIdFilters()

	/**
	 * Keep the objects that reference every `_relations_contains` value.
	 *
	 * @param IQueryBuilder $qb    Query builder to modify
	 * @param array         $query The search query
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function applyRelationsContains(IQueryBuilder $qb, array $query): void {
		foreach ((array)($query['_relations_contains'] ?? []) as $uuid) {
			if (empty($uuid) === false) {
				$this->applyRelationsContainsFilter(qb: $qb, uuid: $uuid);
			}
		}
	}//end applyRelationsContains()

	/**
	 * Apply relations contains filter to find objects referencing a specific UUID.
	 *
	 * Relations can be stored as either an array (`["uuid1", "uuid2", ...]`, the
	 * legacy/common format) or an object (`{"fieldName": "uuid", ...}`, the newer
	 * format). Both dialects are handled below via a platform-conditional branch;
	 * PostgreSQL uses jsonb_typeof + `@>`, MariaDB/MySQL use JSON_SEARCH which
	 * walks both structures natively.
	 *
	 * A relation is matched by its bare uuid and by a reference that ends in
	 * `/<uuid>`: a property of format `uri` (an object URL such as
	 * `.../objects/<register>/<schema>/<uuid>`) is stored in `_relations` as that
	 * URL, and an exact match alone never found its referencing record.
	 *
	 * Consumed by OpenCatalogi's public search (WOO-536 Stap 5a) — see WOO-548.
	 *
	 * @param IQueryBuilder $qb Query builder to modify
	 * @param string $uuid UUID to search for in relations
	 *
	 * @return void
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
	 */
	private function applyRelationsContainsFilter(IQueryBuilder $qb, string $uuid): void {
		$param  = $qb->createNamedParameter($uuid);
		$suffix = $qb->createNamedParameter(self::uriSuffixPattern(uuid: $uuid));
		if ($this->isPostgresPlatform() === true) {
			$qb->andWhere(self::postgresRelationsContain(param: $param, suffix: $suffix));
			return;
		}

		// MariaDB / MySQL: JSON_SEARCH walks both array and object structures and
		// returns the path (or NULL) for the first match of the value at any
		// depth — semantic parallel to the PostgreSQL branch above. Available on
		// MariaDB 10.2+ / MySQL 5.7+ (both mandated by the NC platform baseline).
		$qb->andWhere(
			"(JSON_SEARCH(t._relations, 'one', {$param}) IS NOT NULL OR JSON_SEARCH(t._relations, 'one', {$suffix}) IS NOT NULL)"
		);
	}//end applyRelationsContainsFilter()

	/**
	 * The PostgreSQL condition for `_relations` holding the uuid, or a reference ending in it,
	 * whether the column is a JSON array or a JSON object.
	 *
	 * @param string $param  The named parameter for the uuid.
	 * @param string $suffix The named parameter for the `%/<uuid>` pattern.
	 *
	 * @return string The WHERE condition.
	 */
	private static function postgresRelationsContain(string $param, string $suffix): string {
		return "(
                (jsonb_typeof(t._relations) = 'array' AND (
                    t._relations @> to_jsonb({$param}::text)
                    OR EXISTS (SELECT 1 FROM jsonb_array_elements_text(t._relations) AS rel(v) WHERE rel.v LIKE {$suffix})
                ))
                OR
                (jsonb_typeof(t._relations) = 'object' AND EXISTS (
                    SELECT 1 FROM jsonb_each_text(t._relations) AS kv WHERE kv.value = {$param} OR kv.value LIKE {$suffix}
                ))
            )";
	}//end postgresRelationsContain()

	/**
	 * The LIKE pattern for a reference that ends in `/<uuid>`, the uuid's own wildcards escaped.
	 *
	 * @param string $uuid The referenced uuid.
	 *
	 * @return string The pattern, `%/<uuid>`.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
	 */
	private static function uriSuffixPattern(string $uuid): string {
		return '%/'.addcslashes($uuid, '\\%_');
	}//end uriSuffixPattern()

	/**
	 * Extract dotted relation-field filters (`_relations.<field>` => <id>) from a query.
	 *
	 * Filters of the form `_relations.<field>` are NOT object-column filters
	 * (they are stripped by the leading-underscore guard everywhere else); they
	 * target the `_relations` JSONB index and must match only objects whose
	 * relation under `<field>` references the supplied id VALUE. Returns a map
	 * of `<field>` => <id> for every such pair with a non-empty value.
	 *
	 * @param array<string,mixed> $query The full search query.
	 *
	 * @return array<string,string> Map of relation field name to referenced id.
	 */
	private function extractRelationFieldFilters(array $query): array {
		$filters = [];
		foreach ($query as $key => $value) {
			$field       = $this->relationFilterField(key: $key);
			$stringValue = $this->relationFilterValueFor(field: $field, value: $value);
			if ($stringValue !== null) {
				$filters[$field] = $stringValue;
			}
		}

		return $filters;
	}//end extractRelationFieldFilters()

	/**
	 * The string value of a relation filter, or null when the key names no relation field.
	 *
	 * @param string $field The relation field the key names, empty for none.
	 * @param mixed  $value The filter value.
	 *
	 * @return string|null The value as a string, or null when it is not usable.
	 */
	private function relationFilterValueFor(string $field, mixed $value): ?string {
		if ($field === '') {
			return null;
		}

		return $this->relationFilterValue(value: $value);
	}//end relationFilterValueFor()

	/**
	 * The relation field a `_relations.<field>` key names, or '' for any other key
	 *
	 * @param int|string $key The query key.
	 *
	 * @return string The relation field name, or ''
	 */
	private function relationFilterField(int|string $key): string {
		if (str_starts_with($key, '_relations.') === false) {
			return '';
		}

		return substr($key, strlen('_relations.'));
	}//end relationFilterField()

	/**
	 * The referenced id of a relation-field filter, or null when the value names none
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return string|null The id, or null for a list, null or empty value
	 */
	private function relationFilterValue(mixed $value): ?string {
		if (is_array($value) === true || $value === null) {
			return null;
		}

		$stringValue = (string)$value;
		if ($stringValue === '') {
			return null;
		}

		return $stringValue;
	}//end relationFilterValue()

	/**
	 * Apply a dotted relation-field filter to a QueryBuilder.
	 *
	 * Matches objects whose `_relations` JSONB references `$value` under the
	 * named `$field`. Honours both the object format (`{"<field>": "<id>", ...}`
	 * — including array-indexed keys such as `<field>.0`) and the legacy array
	 * format (`["<id>", ...]`), so the filter is never silently dropped.
	 *
	 * @param IQueryBuilder      $qb    Query builder to modify.
	 * @param RelationFieldMatch $match The relation field and the referenced object id.
	 *
	 * @return void
	 */
	private function applyRelationFieldFilter(IQueryBuilder $qb, RelationFieldMatch $match): void {
		$field = $match->field;
		// Array-indexed relation keys are stored as `<field>.<n>` (e.g. `keywords.1`).
		$operands = [
			'column' => 't._relations',
			'value' => (string)$qb->createNamedParameter($match->value),
			'exact' => (string)$qb->createNamedParameter($field),
			'prefix' => (string)$qb->createNamedParameter($field . '.%'),
		];
		$qb->andWhere(self::relationMatchSql(operands: $operands, isPostgres: $this->isPostgresPlatform()));
	}//end applyRelationFieldFilter()

	/**
	 * The condition matching a relation field: Postgres, or the MariaDB / MySQL fallback.
	 *
	 * @param array{column: string, value: string, exact: string, prefix: string} $operands   The column and rendered operands.
	 * @param bool                                                                $isPostgres Whether the platform is Postgres.
	 *
	 * @return string The condition.
	 */
	private static function relationMatchSql(array $operands, bool $isPostgres): string {
		if ($isPostgres === true) {
			return self::relationMatchPostgres(operands: $operands);
		}

		return self::relationMatchMysql(operands: $operands);
	}//end relationMatchSql()

	/**
	 * The Postgres relation-field condition: a matching key of an object, or a member of a legacy array.
	 *
	 * @param array{column: string, value: string, exact: string, prefix: string} $operands The operands.
	 *
	 * @return string The condition.
	 */
	private static function relationMatchPostgres(array $operands): string {
		return "(
                (jsonb_typeof({$operands['column']}) = 'object' AND EXISTS (
                    SELECT 1 FROM jsonb_each_text({$operands['column']}) AS kv
                    WHERE kv.value = {$operands['value']}
                      AND (kv.key = {$operands['exact']} OR kv.key LIKE {$operands['prefix']})
                ))
                OR
                (jsonb_typeof({$operands['column']}) = 'array' AND {$operands['column']} @> to_jsonb({$operands['value']}::text))
            )";
	}//end relationMatchPostgres()

	/**
	 * The MariaDB / MySQL relation-field condition (WOO-548).
	 *
	 * @param array{column: string, value: string, exact: string, prefix: string} $operands The operands.
	 *
	 * @return string The condition.
	 */
	private static function relationMatchMysql(array $operands): string {
		// MariaDB / MySQL fallback (WOO-548).
		//   1. Object with exact field key:  JSON_EXTRACT($.<field>) equals the value
		//   2. Object with array-indexed key: JSON_SEARCH restricted to path $.<field>.%
		//   3. Legacy array shape:            JSON_CONTAINS on the whole array
		// JSON path arg composed via CONCAT so the field-name parameter binds through.
		//
		// Divergence with the Postgres branch: PG matches a flat top-level key
		// literally named `<field>.<n>` via `kv.key LIKE '<field>.%'` (SQL LIKE
		// on the flat key string). MariaDB's `$.<field>.%` here is a JSON path
		// *navigator* — it descends into the member named `<field>` and
		// wildcard-matches its children. No writer in this repo currently
		// persists the flat dot-in-key shape (grep -rn '\\.[0-9]' lib/ against
		// _relations writers — empty), so the two branches are semantically
		// equivalent for every shape produced in practice. If a writer for the
		// flat-dot-in-key shape is ever added, this branch has to grow a
		// `JSON_SEARCH(JSON_KEYS(t._relations), 'one', {$prefixParam})`-based
		// key-scan too (or, cleaner, the writer switches to the nested-object
		// shape both branches already handle).
		return "(
                JSON_UNQUOTE(JSON_EXTRACT({$operands['column']}, CONCAT('$.', {$operands['exact']}))) = {$operands['value']}
                OR JSON_SEARCH({$operands['column']}, 'one', {$operands['value']}, NULL, CONCAT('$.', {$operands['prefix']})) IS NOT NULL
                OR JSON_CONTAINS({$operands['column']}, JSON_QUOTE({$operands['value']}))
            )";
	}//end relationMatchMysql()

	/**
	 * Build raw-SQL conditions for dotted relation-field filters (UNION path).
	 *
	 * Mirrors {@see applyRelationFieldFilter()} for the inline-quoted UNION
	 * query path used by multi-schema searches and facets.
	 *
	 * @param array<string,mixed> $query The full search query.
	 * @param object $connection Database connection for value quoting.
	 *
	 * @return string[] Array of SQL conditions (without leading AND/WHERE).
	 */
	private function buildRelationFilterConditionsSql(array $query, object $connection): array {
		$isPostgres = $this->isPostgresPlatform();
		$conditions = [];
		foreach ($this->extractRelationFieldFilters(query: $query) as $field => $value) {
			$operands     = [
				'column' => '_relations',
				'value' => (string)$connection->quote($value),
				'exact' => (string)$connection->quote($field),
				'prefix' => (string)$connection->quote($field . '.%'),
			];
			$conditions[] = self::relationMatchSql(operands: $operands, isPostgres: $isPostgres);
		}

		return $conditions;
	}//end buildRelationFilterConditionsSql()

	/**
	 * Apply full-text search across relevant columns
	 *
	 * Supports both substring matching (ILIKE) and optional fuzzy matching (pg_trgm similarity).
	 * Fuzzy matching is only applied when explicitly requested via _fuzzy=true parameter.
	 * When fuzzy is enabled, results are ordered by relevance (similarity score).
	 *
	 * @param TableFilterRun $run          The filter pass; its query carries the non-empty `_search` term.
	 * @param bool           $fuzzyEnabled Whether fuzzy matching is enabled.
	 *
	 * @return void
	 */
	private function applyFullTextSearch(TableFilterRun $run, bool $fuzzyEnabled = false): void {
		$search = trim($run->query['_search']);
		$scope  = new SearchLeafScope(schema: $run->schema(), isPostgres: $this->isPostgresPlatform());
		$scope->fuzzyEnabled = $fuzzyEnabled;
		$scope->folding      = $this->searchFolding(query: $run->query);
		$scope->stemming     = $this->stemmingConfiguration(isPostgres: $scope->isPostgres, query: $run->query);
		$searchRun           = new SearchTermRun(filter: $run, scope: $scope);

		// A term carrying AND/OR/NOT, brackets, a quoted phrase or a wildcard is
		// parsed and compiled. Anything else keeps the substring match below,
		// unchanged, which is what makes an operator-free term mean exactly what
		// it meant before this change.
		if ($this->termParser->needsParsing(term: $search) === true) {
			$this->applyParsedSearch(run: $searchRun);
			return;
		}

		$this->applySubstringSearch(run: $searchRun);
	}//end applyFullTextSearch()

	/**
	 * Narrow the query by a parsed boolean search term
	 *
	 * @param SearchTermRun $run The search: filter pass and leaf scope.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applyParsedSearch(SearchTermRun $run): void {
		$qb    = $run->qb();
		$scope = $run->scope;
		$qb->andWhere(
			$this->termCompiler->compile(
				node: $this->termParser->parse(term: $run->term()),
				leafBuilder: fn (string $pattern, string $literal): string => $this->buildSearchLeafQbSql(
					qb: $qb,
					leaf: $scope->term(pattern: $pattern, literal: $literal)
				)
			)
		);
	}//end applyParsedSearch()

	/**
	 * Narrow the query by an operator-free term: a case-insensitive substring
	 * match on the text properties and the name, description and summary, plus
	 * a similarity match on the name when fuzzy matching is asked
	 *
	 * @param SearchTermRun $run The search: filter pass and leaf scope.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applySubstringSearch(SearchTermRun $run): void {
		$qb = $run->qb();
		$searchConditions = $qb->expr()->orX();
		foreach ($this->substringSearchPredicates(run: $run) as $predicate) {
			$searchConditions->add($predicate);
		}

		$qb->andWhere($searchConditions);
	}//end applySubstringSearch()

	/**
	 * The predicates of an operator-free term: substring on the text properties and the metadata,
	 * similarity on the name when fuzzy matching is asked, and the stemmed match.
	 *
	 * @param SearchTermRun $run The search: filter pass and leaf scope.
	 *
	 * @return array The predicates, any of which admits a row.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function substringSearchPredicates(SearchTermRun $run): array {
		$qb = $run->qb();

		// Lowercase the term the way SQL LOWER() lowercases the column: Unicode-aware, not ASCII-only (#4164).
		$searchPattern   = $qb->createNamedParameter('%' . mb_strtolower($run->term()) . '%');
		$searchTermParam = $qb->createNamedParameter($run->term());

		return array_merge(
			$this->propertySearchPredicates(search: new PatternedTermRun(run: $run, pattern: $searchPattern)),
			$this->metadataSearchPredicates(qb: $qb, pattern: $searchPattern, folding: $run->scope->folding),
			$this->fuzzyNamePredicates(run: $run, termParam: $searchTermParam),
			$this->stemmedSearchPredicates(run: $run, termParam: $searchTermParam)
		);
	}//end substringSearchPredicates()

	/**
	 * The substring predicates on the schema's text properties
	 *
	 * Each property compares with the pattern its declared match type asks for:
	 * `exact` the whole value, `prefix` the start, anything else the `%term%`
	 * substring this search has always used. The parsed-term path and the
	 * UNION path already read the declaration; without it here an identifier
	 * declaring `exact` answered to half an identifier on a plain term.
	 *
	 * @param PatternedTermRun $search The search with its bound `%term%` parameter.
	 *
	 * @return list<string|\Stringable> The predicates, in property order
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function propertySearchPredicates(PatternedTermRun $search): array {
		$predicates = [];
		foreach ($search->run->scope->schema->getProperties() as $field => $propertyConfig) {
			$property  = new SearchedProperty(field: (string)$field, config: $propertyConfig);
			$predicate = $this->propertySearchPredicate(search: $search, property: $property);
			if ($predicate !== null) {
				$predicates[] = $predicate;
			}
		}

		return $predicates;
	}//end propertySearchPredicates()

	/**
	 * The search predicate of one property, or null when the property is not searched.
	 *
	 * @param PatternedTermRun $search   The search with its bound `%term%` parameter.
	 * @param SearchedProperty $property The property and its schema declaration.
	 *
	 * @return string|\Stringable|null The predicate
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function propertySearchPredicate(PatternedTermRun $search, SearchedProperty $property): string|\Stringable|null {
		$run    = $search->run;
		$field  = $property->field;
		$config = self::withPartyAddressMatch(schema: $run->scope->schema, field: $field, property: $property->config);
		if (is_array($config) === true && $this->isListSearchable(property: $config) === true) {
			return $run->qb()->createFunction($this->listSearchPredicate(search: $search, property: new SearchedProperty(field: $field, config: $config)));
		}

		return $this->substringSearchPredicate(search: $search, property: new SearchedProperty(field: $field, config: $config));
	}//end propertySearchPredicate()

	/**
	 * The substring (or declared match type) predicate of one property, or null when it is not substring-searchable.
	 *
	 * @param PatternedTermRun $search   The search with its bound `%term%` parameter.
	 * @param SearchedProperty $property The property and its schema declaration.
	 *
	 * @return string|\Stringable|null The predicate
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function substringSearchPredicate(PatternedTermRun $search, SearchedProperty $property): string|\Stringable|null {
		if ($this->isSubstringSearchable(propertyConfig: $property->config) === false) {
			return null;
		}

		$run           = $search->run;
		$columnPattern = $this->substringColumnPattern(run: $run, propertyConfig: $property->config, pattern: $search->pattern);

		// Quote the column to handle reserved words (e.g., 'case', 'status').
		// Without quoting, LOWER(t.case) raises a PostgreSQL syntax error.
		$quotedCol = $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $property->field), isPostgres: $run->scope->isPostgres);

		return $this->columnMatches(search: new PatternedTermRun(run: $run, pattern: $columnPattern), quotedColumn: "t.{$quotedCol}");
	}//end substringSearchPredicate()

	/**
	 * A column compared with the search's pattern: accent-folded where the platform folds, else lowercased LIKE.
	 *
	 * @param PatternedTermRun $search       The search with the column's pattern.
	 * @param string           $quotedColumn The quoted, table-qualified column.
	 *
	 * @return string|\Stringable The predicate.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function columnMatches(PatternedTermRun $search, string $quotedColumn): string|\Stringable {
		$qb      = $search->run->qb();
		$folding = $search->run->scope->folding;
		if ($folding !== null) {
			return $qb->createFunction($folding->match(quotedColumn: $quotedColumn, quotedPattern: (string)$search->pattern, nullSafe: false));
		}

		return $qb->expr()->like($qb->createFunction("LOWER({$quotedColumn})"), $search->pattern);
	}//end columnMatches()

	/**
	 * A party schema's address list, read as a declared full-text list when it declares no
	 * match type itself: inbound mail resolves a party by searching its addresses, so the
	 * party declaration already says that list is searched. Every other property as given.
	 *
	 * @param Schema $schema   The schema searched.
	 * @param string $field    The property name.
	 * @param mixed  $property The property definition.
	 *
	 * @return mixed The definition the free-text scan reads.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	private static function withPartyAddressMatch(Schema $schema, string $field, mixed $property): mixed {
		if (is_array($property) === false
			|| self::isListProperty(property: $property) === false
			|| array_key_exists('matchType', $property) === true
			|| ($schema->getPartyAnnotation()['addressesProperty'] ?? null) !== $field
		) {
			return $property;
		}

		return $property + ['matchType' => PropertySearchProfileInterface::MATCH_FULLTEXT];
	}//end withPartyAddressMatch()

	/**
	 * Whether the plain free-text scan reads a list property: only when it declares an
	 * exact, prefix or fulltext match type. A list that declares nothing stays out, as
	 * it always has, and a fuzzy one keeps its similarity arm.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when the list's JSON text is scanned.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function isListSearchable(array $property): bool {
		if (self::isListProperty(property: $property) === false
			|| $this->columns->searchProfile === null
			|| self::declaresMatchType(property: $property) === false
			|| $this->columns->searchProfile->participatesInFreeText(property: $property) === false
		) {
			return false;
		}

		return in_array(
			$this->columns->searchProfile->matchTypeFor(property: $property),
			[PropertySearchProfileInterface::MATCH_EXACT, PropertySearchProfileInterface::MATCH_PREFIX, PropertySearchProfileInterface::MATCH_FULLTEXT],
			true
		);
	}//end isListSearchable()

	/**
	 * Whether a property declares a non-blank `matchType`
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when `matchType` is a non-blank string
	 *
	 * @phpstan-param array<string, mixed> $property
	 *
	 * @psalm-param array<string, mixed> $property
	 */
	private static function declaresMatchType(array $property): bool {
		$declared = ($property['matchType'] ?? null);

		return is_string($declared) === true && trim($declared) !== '';
	}//end declaresMatchType()

	/**
	 * One list property's predicate on the plain substring path, over its JSON text.
	 *
	 * @param PatternedTermRun $search   The term run with its bound `%term%` parameter, kept for fulltext.
	 * @param SearchedProperty $property The property name and its (array) definition.
	 *
	 * @return string The predicate.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function listSearchPredicate(PatternedTermRun $search, SearchedProperty $property): string {
		$run       = $search->run;
		$pattern   = $this->listPattern(search: $search, property: $property);
		$quotedCol = $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $property->field), isPostgres: $run->scope->isPostgres);
		if ($run->scope->folding !== null) {
			return $run->scope->folding->match(quotedColumn: "t.{$quotedCol}", quotedPattern: (string)$pattern, nullSafe: false);
		}

		if ($run->scope->isPostgres === true) {
			return "LOWER(t.{$quotedCol}::text) LIKE {$pattern}";
		}

		return "LOWER(CAST(t.{$quotedCol} AS CHAR)) LIKE {$pattern}";
	}//end listSearchPredicate()

	/**
	 * The bound pattern a list property is matched with: an element pattern for its match type, else the run's `%term%`.
	 *
	 * @param PatternedTermRun $search   The term run with its bound `%term%` parameter.
	 * @param SearchedProperty $property The property name and its (array) definition.
	 *
	 * @return IParameter|string The bound pattern.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function listPattern(PatternedTermRun $search, SearchedProperty $property): IParameter|string {
		$matchType   = $this->columns->searchProfile?->matchTypeFor(property: $property->config) ?? PropertySearchProfileInterface::MATCH_FULLTEXT;
		$listPattern = self::listElementPattern(matchType: $matchType, literal: mb_strtolower($search->run->term()));
		if ($listPattern !== null) {
			return $search->run->qb()->createNamedParameter($listPattern);
		}

		return $search->pattern;
	}//end listPattern()

	/**
	 * The bound pattern one property compares with on the substring path: the
	 * shared `%term%` for a full-text or fuzzy property, else a pattern shaped
	 * by its `exact` or `prefix` match type, escaped as a parsed term is.
	 *
	 * A handler built without a search profile keeps the shared pattern, as
	 * this path did before it read match types.
	 *
	 * @param SearchTermRun     $run            The search: filter pass and leaf scope.
	 * @param array             $propertyConfig The property definition.
	 * @param IParameter|string $pattern        The bound `%term%` parameter.
	 *
	 * @return IParameter|string The bound pattern for this column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function substringColumnPattern(SearchTermRun $run, array $propertyConfig, IParameter|string $pattern): IParameter|string {
		if ($this->columns->searchProfile === null) {
			return $pattern;
		}

		$matchType = $this->columns->searchProfile->matchTypeFor(property: $propertyConfig);
		if (in_array($matchType, [PropertySearchProfileInterface::MATCH_EXACT, PropertySearchProfileInterface::MATCH_PREFIX], true) === false) {
			return $pattern;
		}

		$leaf = $run->scope->term(pattern: (string)$pattern, literal: $run->term());

		return $run->qb()->createNamedParameter($this->patternForMatchType(matchType: $matchType, leaf: $leaf));
	}//end substringColumnPattern()

	/**
	 * Whether the substring search scans a property: a text property that is
	 * neither encrypted nor date/time formatted
	 *
	 * An encrypted property's column holds ciphertext (see
	 * MagicMapper::buildTableColumnsFromSchema()); including it in a LIKE
	 * full-text scan would scan envelopes that can never match a plaintext
	 * search term. Date/time formatted fields are skipped because PostgreSQL
	 * LOWER() only works on text columns (LIKE only, for performance).
	 *
	 * @param mixed $propertyConfig The property definition.
	 *
	 * @return bool True when the property is scanned
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 */
	private function isSubstringSearchable(mixed $propertyConfig): bool {
		if (($propertyConfig['x-openregister-encrypted'] ?? false) === true) {
			return false;
		}

		return ($propertyConfig['type'] ?? '') === 'string'
			&& in_array($propertyConfig['format'] ?? '', ['date', 'date-time', 'time'], true) === false;
	}//end isSubstringSearchable()

	/**
	 * The substring predicates on the name, description and summary columns
	 *
	 * @param IQueryBuilder     $qb      The query builder.
	 * @param IParameter|string $pattern The bound `%term%` parameter.
	 * @param SearchFolding|null $folding The accent folding, or null for the historical comparison.
	 *
	 * @return list<string|\Stringable> The predicates
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md
	 */
	private function metadataSearchPredicates(IQueryBuilder $qb, IParameter|string $pattern, ?SearchFolding $folding = null): array {
		$predicates = [];
		foreach (['_name', '_description', '_summary'] as $metadataColumn) {
			if ($folding !== null) {
				$predicates[] = $qb->createFunction($folding->match(quotedColumn: "t.{$metadataColumn}", quotedPattern: (string)$pattern, nullSafe: false));
				continue;
			}

			$predicates[] = $qb->expr()->like($qb->createFunction("LOWER(t.{$metadataColumn})"), $pattern);
		}

		return $predicates;
	}//end metadataSearchPredicates()

	/**
	 * The similarity predicate on the name, only when fuzzy matching is asked via `_fuzzy=true`
	 *
	 * This uses pg_trgm similarity() for typo tolerance at ~13% performance cost.
	 *
	 * @param SearchTermRun     $run       The search: filter pass and leaf scope.
	 * @param IParameter|string $termParam The bound term parameter.
	 *
	 * @return list<string|\Stringable> The predicate, or none
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function fuzzyNamePredicates(SearchTermRun $run, IParameter|string $termParam): array {
		if ($run->scope->fuzzyEnabled === false) {
			return [];
		}

		if ($run->scope->folding !== null) {
			return [$run->qb()->createFunction($run->scope->folding->similarity(textExpression: 't._name::text', quotedLiteral: (string)$termParam))];
		}

		return [$run->qb()->createFunction("similarity(t._name::text, {$termParam}) > 0.1")];
	}//end fuzzyNamePredicates()

	/**
	 * The stemmed matches of an operator-free term on the QueryBuilder path:
	 * name, description and summary in one expression (the one the GIN index
	 * holds), then each substring-searchable property.
	 *
	 * @param SearchTermRun     $run       The search: filter pass and leaf scope.
	 * @param IParameter|string $termParam The bound term parameter.
	 *
	 * @return list<string|\Stringable> The predicates; none when the scope does not stem.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function stemmedSearchPredicates(SearchTermRun $run, IParameter|string $termParam): array {
		$config = $run->scope->stemming;
		if ($config === null) {
			return [];
		}

		$query    = TextSearchSql::query(config: $config, quotedTerm: (string)$termParam);
		$metadata = $run->qb()->createFunction(TextSearchSql::metadataVector(config: $config, prefix: 't.') . ' @@ ' . $query);
		return [$metadata, ...$this->stemmedPropertyPredicates(run: $run, query: $query)];
	}//end stemmedSearchPredicates()

	/**
	 * The stemmed match of each substring-searchable property of the run's schema.
	 *
	 * @param SearchTermRun $run   The search: filter pass and leaf scope, whose scope stems.
	 * @param string        $query The stemmed query of the term.
	 *
	 * @return list<string|\Stringable> One predicate per searchable property.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function stemmedPropertyPredicates(SearchTermRun $run, string $query): array {
		$config     = (string)$run->scope->stemming;
		$predicates = [];
		foreach ($run->scope->schema->getProperties() as $field => $propertyConfig) {
			if ($this->isSubstringSearchable(propertyConfig: $propertyConfig) === false) {
				continue;
			}

			$quotedCol    = $this->quoteIdentifier(name: $this->sanitizeColumnName(name: $field), isPostgres: true);
			$predicates[] = $run->qb()->createFunction(TextSearchSql::vector(config: $config, column: "t.{$quotedCol}") . ' @@ ' . $query);
		}

		return $predicates;
	}//end stemmedPropertyPredicates()

	/**
	 * Build the SQL for one literal term on the QueryBuilder path.
	 *
	 * Mirrors the column rules of the UNION path, with the `t.` alias, and
	 * emits raw SQL so the boolean compiler can wrap it in AND, OR and NOT.
	 * Values still travel as bound parameters.
	 *
	 * Every column is wrapped in COALESCE. LIKE against a NULL column is NULL,
	 * and NOT NULL is NULL rather than TRUE, so without this a record with no
	 * text at all would silently fall out of `NOT geweigerd`.
	 *
	 * @param IQueryBuilder $qb   The query builder, for parameter binding.
	 * @param SearchLeaf    $leaf The term in its scope.
	 *
	 * @return string The SQL condition, already parenthesised.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Same pure reader as buildSearchLeafSql(), and it has
	 *                                      to be the same one or the two paths could disagree.
	 */
	private function buildSearchLeafQbSql(IQueryBuilder $qb, SearchLeaf $leaf): string {
		$run        = new SearchLeafRun(qb: $qb, leaf: $leaf);
		$conditions = array_merge(
			$this->leafPropertyConditionsQbSql(run: $run),
			$this->leafMetadataConditionsQbSql(run: $run)
		);

		return '(' . implode(' OR ', $conditions) . ')';
	}//end buildSearchLeafQbSql()

	/**
	 * The conditions of one literal term on the searchable schema properties
	 *
	 * @param SearchLeafRun $run The leaf: query builder, term and its bound pattern.
	 *
	 * @return string[] The conditions, in property order
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) Same pure reader as buildSearchLeafSql(), and it has
	 *                                      to be the same one or the two paths could disagree.
	 */
	private function leafPropertyConditionsQbSql(SearchLeafRun $run): array {
		$conditions = [];
		foreach ($this->searchableProperties(scope: $run->leaf->scope) as $field => $propertyConfig) {
			$conditions[] = $this->leafPropertyConditionQbSql(run: $run, field: $field, propertyConfig: $propertyConfig);
		}

		return $conditions;
	}//end leafPropertyConditionsQbSql()

	/**
	 * The condition of one literal term on one searchable property.
	 *
	 * @param SearchLeafRun $run            The leaf: query builder, term and its bound pattern.
	 * @param int|string    $field          The property name.
	 * @param mixed         $propertyConfig The property's schema definition.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) Same pure reader as buildSearchLeafSql().
	 */
	private function leafPropertyConditionQbSql(SearchLeafRun $run, int|string $field, mixed $propertyConfig): string {
		$quotedCol = $this->searchColumn(scope: $run->leaf->scope, propName: $field);
		$matchType = $this->searchProfile()->matchTypeFor(property: $propertyConfig);
		// The similarity() function is pg_trgm's: without the extension a fuzzy property keeps the substring match.
		if ($matchType === PropertySearchProfileInterface::MATCH_FUZZY && $this->canMatchFuzzily(isPostgres: $run->leaf->scope->isPostgres) === true) {
			return $this->leafFuzzyConditionQbSql(run: $run, quotedCol: $quotedCol);
		}

		$columnPattern = $this->leafColumnPatternQbSql(run: $run, matchType: $matchType, property: $propertyConfig);
		$column        = "t.{$quotedCol}";
		// A json column has no '' value for COALESCE, so PostgreSQL compares its text.
		if ($run->leaf->scope->isPostgres === true && self::isJsonProperty(property: $propertyConfig) === true) {
			$column .= '::text';
		}

		return $this->leafMatchQbSql(run: $run, column: $column, pattern: $columnPattern);
	}//end leafPropertyConditionQbSql()

	/**
	 * Whether the database can match fuzzily: PostgreSQL with pg_trgm.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return bool True when similarity() is available.
	 */
	private function canMatchFuzzily(bool $isPostgres): bool {
		return $isPostgres === true && $this->hasPgTrgmExtension() === true;
	}//end canMatchFuzzily()

	/**
	 * The similarity condition of a fuzzy property on PostgreSQL
	 *
	 * @param SearchLeafRun $run       The leaf: query builder, term and its bound pattern.
	 * @param string        $quotedCol The quoted column.
	 *
	 * @return string The condition
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function leafFuzzyConditionQbSql(SearchLeafRun $run, string $quotedCol): string {
		$fuzzyParam = $run->qb->createNamedParameter($run->leaf->literal);
		if ($run->leaf->scope->folding !== null) {
			return $run->leaf->scope->folding->similarity(textExpression: "COALESCE(t.{$quotedCol}::text, '')", quotedLiteral: (string)$fuzzyParam);
		}

		return "similarity(COALESCE(t.{$quotedCol}::text, ''), {$fuzzyParam}) > 0.1";
	}//end leafFuzzyConditionQbSql()

	/**
	 * One null-safe match of a column against a bound pattern on the QueryBuilder
	 * leaf path: folded when the scope folds, else the historical lowered LIKE.
	 *
	 * @param SearchLeafRun $run     The leaf: query builder, term and its bound pattern.
	 * @param string        $column  The column reference, with its `t.` alias.
	 * @param string        $pattern The bound pattern.
	 *
	 * @return string The condition
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md
	 */
	private function leafMatchQbSql(SearchLeafRun $run, string $column, string $pattern): string {
		if ($run->leaf->scope->folding !== null) {
			return $run->leaf->scope->folding->match(quotedColumn: $column, quotedPattern: $pattern, nullSafe: true);
		}

		return "LOWER(COALESCE({$column}, '')) LIKE {$pattern}";
	}//end leafMatchQbSql()

	/**
	 * The bound pattern a property compares with: the term's own for a
	 * full-text property, else one shaped for its match type
	 *
	 * @param SearchLeafRun $run       The leaf: query builder, term and its bound pattern.
	 * @param string        $matchType The property's match type.
	 * @param array         $property  The property definition; a list matches per element.
	 *
	 * @return string The bound parameter
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function leafColumnPatternQbSql(SearchLeafRun $run, string $matchType, array $property = []): string {
		if ($matchType === PropertySearchProfileInterface::MATCH_FULLTEXT) {
			return $run->patternParam;
		}

		$pattern = $this->patternForMatchType(matchType: $matchType, leaf: $run->leaf, property: $property);
		if (self::isListProperty(property: $property) === true) {
			$pattern = mb_strtolower($pattern);
		}

		return (string)$run->qb->createNamedParameter($pattern);
	}//end leafColumnPatternQbSql()

	/**
	 * The conditions of one literal term on the name, description and summary,
	 * plus a similarity match on the name when fuzzy matching is on
	 *
	 * @param SearchLeafRun $run The leaf: query builder, term and its bound pattern.
	 *
	 * @return string[] The conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function leafMetadataConditionsQbSql(SearchLeafRun $run): array {
		$conditions = [];
		foreach (['_name', '_description', '_summary'] as $metadataColumn) {
			$conditions[] = $this->leafMatchQbSql(run: $run, column: "t.{$metadataColumn}", pattern: $run->patternParam);
		}

		if ($run->leaf->scope->fuzzyEnabled === true) {
			$conditions[] = $this->leafFuzzyConditionQbSql(run: $run, quotedCol: '_name');
		}

		return $conditions;
	}//end leafMetadataConditionsQbSql()

	/**
	 * Apply sorting to the query
	 *
	 * @param IQueryBuilder $qb   Query builder to modify
	 * @param SortRequest   $sort The requested order, its schema, search term, date columns and language chain
	 *
	 * @return void
	 *
	 * @throws EncryptedFieldSortException When the order names an encrypted property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/register-i18n/spec.md#requirement-ordering-by-a-text-property-must-ignore-case
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 */
	private function applySorting(IQueryBuilder $qb, SortRequest $sort): void {
		(new EncryptedOrderRefusal(order: $sort->order))->check(schemas: [$sort->schema]);

		$orderApplied = false;
		foreach ($sort->order as $field => $direction) {
			$term = new FieldOrder(qb: $qb, field: (string) $field, direction: $direction);
			if ($this->applyFieldOrder(sort: $sort, term: $term) === true) {
				$orderApplied = true;
			}
		}

		// The primary key closes every explicit order, so two rows that compare
		// equal on the requested fields still page in one stable order
		// (REQ-CIO-001; BUG-DB-4 for the no-order case).
		if ($orderApplied === true) {
			$qb->addOrderBy('t._id', 'ASC');
		}
	}//end applySorting()

	/**
	 * Order by one requested field: relevance, a metadata column, a schema property or a reference.
	 *
	 * @param SortRequest $sort The requested order.
	 * @param FieldOrder  $term The field and its direction.
	 *
	 * @return bool Whether an order term was added that the primary key must close
	 */
	private function applyFieldOrder(SortRequest $sort, FieldOrder $term): bool {
		// Relevance sorting needs a search term and the pg_trgm extension;
		// without them the field is skipped, as ordering by relevance
		// without a search makes no sense.
		if ($term->field === '_relevance') {
			$this->applyRelevanceOrder(sort: $sort, term: $term);
			return false;
		}

		$metadataColumn = $this->metadataSortColumn(field: $term->field);
		if ($metadataColumn !== null) {
			$this->addMetadataOrder(term: $term, column: $metadataColumn);
			return true;
		}

		if ($this->applyPropertyOrder(sort: $sort, term: $term) === true) {
			return true;
		}

		return $this->applyReferenceOrder(sort: $sort, term: $term);
	}//end applyFieldOrder()

	/**
	 * Order by relevance when the search can score it; otherwise add nothing.
	 *
	 * @param SortRequest $sort The requested order.
	 * @param FieldOrder  $term The `_relevance` field and its direction.
	 *
	 * @return void
	 */
	private function applyRelevanceOrder(SortRequest $sort, FieldOrder $term): void {
		$relevance = $this->relevanceSortExpression(qb: $term->qb, sort: $sort);
		if ($relevance !== null) {
			$term->qb->addOrderBy($relevance, $term->direction);
		}
	}//end applyRelevanceOrder()

	/**
	 * The metadata column an order field names, or null when it names none.
	 *
	 * `@self.<field>` names `_<field>` (e.g. `@self.created` → _created,
	 * `@self.lastUserActivity` → _last_user_activity); a sortable metadata
	 * column may also be named directly (e.g. _created).
	 *
	 * @param string $field The field as requested.
	 *
	 * @return string|null The column, without table alias
	 */
	private function metadataSortColumn(string $field): ?string {
		if (str_starts_with($field, '@self.') === true) {
			return '_' . $this->sanitizeColumnName(name: str_replace('@self.', '', $field));
		}

		if (in_array($field, self::SORTABLE_METADATA_COLUMNS, true) === true) {
			return $field;
		}

		return null;
	}//end metadataSortColumn()

	/**
	 * Order by a schema property, when the field names one.
	 *
	 * A text property is ordered lower-cased, so its raw value breaks ties
	 * for a total, stable order (REQ-CIO-001). A non-string property keeps
	 * its single native order term.
	 *
	 * @param SortRequest $sort The requested order and its schema.
	 * @param FieldOrder  $term The field and its direction.
	 *
	 * @return bool Whether the field names a property of the schema
	 */
	private function applyPropertyOrder(SortRequest $sort, FieldOrder $term): bool {
		$propertyConfig = ($sort->schema->getProperties()[$term->field] ?? null);
		if ($propertyConfig === null) {
			return false;
		}

		if (is_array($propertyConfig) === true && ($propertyConfig['translatable'] ?? false) === true) {
			$this->applyTranslatableOrder(sort: $sort, term: $term);
			return true;
		}

		if ($this->applyRankedEnumOrder(term: $term, propertyConfig: $propertyConfig) === true) {
			return true;
		}

		$this->applyColumnOrder(sort: $sort, term: $term);

		return true;
	}//end applyPropertyOrder()

	/**
	 * Order by the property's own column; a text property lower-cased, with its raw value breaking ties.
	 *
	 * @param SortRequest $sort The requested order and its schema.
	 * @param FieldOrder  $term The field, which names a property of the schema, and its direction.
	 *
	 * @return void
	 */
	private function applyColumnOrder(SortRequest $sort, FieldOrder $term): void {
		$propertyConfig = $sort->schema->getProperties()[$term->field];
		$qb         = $term->qb;
		$columnName = $this->sanitizeColumnName(name: $term->field);
		$qb->addOrderBy($this->buildPropertySortExpression(sort: $sort, term: $term), $term->direction);
		if ($this->isTextProperty(propertyConfig: $propertyConfig) === true) {
			$qb->addOrderBy('t.'.$columnName, $term->direction);
		}
	}//end applyColumnOrder()

	/**
	 * Order by an enum's declared position, when the property asks for it.
	 *
	 * A property with `x-enum-ranked: true` ranks its values in the order its
	 * `enum` lists them, lowest first (low, normal, high, urgent), so a sort
	 * on it follows that rank instead of the alphabet. A value the enum does
	 * not list (or no value) ranks after every listed one. Without the flag
	 * nothing changes: enums keep their text order.
	 *
	 * @param FieldOrder $term           The property and its direction.
	 * @param mixed      $propertyConfig The property's schema definition.
	 *
	 * @return bool Whether a ranked order term was added
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function applyRankedEnumOrder(FieldOrder $term, mixed $propertyConfig): bool {
		$enum = self::rankedEnumOf(propertyConfig: $propertyConfig);
		if ($enum === null) {
			return false;
		}

		$qb = $term->qb;
		$column = $qb->getColumnName($this->sanitizeColumnName(name: $term->field), 't');
		$qb->addOrderBy($qb->createFunction('CASE '.$column.' '.$this->rankBranches(qb: $qb, values: $enum)), $term->direction);

		return true;
	}//end applyRankedEnumOrder()

	/**
	 * The branches of a rank CASE: each value its position in the list, anything else after the last.
	 *
	 * The values are bound as named parameters, never written into the SQL.
	 *
	 * @param IQueryBuilder     $qb     The query the parameters are bound on.
	 * @param array<int, mixed> $values The values in rank order.
	 *
	 * @return string `WHEN :a THEN 0 WHEN :b THEN 1 ELSE 2 END`.
	 */
	private function rankBranches(IQueryBuilder $qb, array $values): string {
		$whens = [];
		foreach (array_values($values) as $position => $value) {
			$whens[] = 'WHEN '.(string) $qb->createNamedParameter((string) $value).' THEN '.$position;
		}

		return implode(' ', $whens).' ELSE '.count($whens).' END';
	}//end rankBranches()

	/**
	 * The ranked enum of a property, in rank order, or null when it is not a non-empty ranked enum
	 *
	 * @param mixed $propertyConfig The property definition.
	 *
	 * @return list<mixed>|null The enum values
	 */
	private static function rankedEnumOf(mixed $propertyConfig): ?array {
		if (self::isRankedEnumConfig(propertyConfig: $propertyConfig) === false) {
			return null;
		}

		$enum = ($propertyConfig['enum'] ?? null);
		if (is_array($enum) === false || $enum === []) {
			return null;
		}

		return array_values($enum);
	}//end rankedEnumOf()

	/**
	 * Whether a property definition is marked `x-enum-ranked`
	 *
	 * @param mixed $propertyConfig The property definition.
	 *
	 * @return bool True when it is an array with `x-enum-ranked` set to true
	 */
	private static function isRankedEnumConfig(mixed $propertyConfig): bool {
		return is_array($propertyConfig) === true && ($propertyConfig['x-enum-ranked'] ?? false) === true;
	}//end isRankedEnumConfig()

	/**
	 * Order by the value a person sees of a translatable property.
	 *
	 * A translatable property holds a language map on rows saved since
	 * translations arrived and a plain string on older rows. Ordering on the
	 * raw column text put every plain row before every map row: two sorted
	 * runs (dossiq case types, cloud check 8 October 2026). Lower-cased, like
	 * every text order (see buildPropertySortExpression()); the raw column
	 * breaks ties between two values that lower-case alike, so the order is
	 * total and paging stable (REQ-CIO-001).
	 *
	 * @param SortRequest $sort The requested order and its language chain.
	 * @param FieldOrder  $term The translatable property and its direction.
	 *
	 * @return void
	 */
	private function applyTranslatableOrder(SortRequest $sort, FieldOrder $term): void {
		$qb = $term->qb;
		$column = $qb->getColumnName($this->sanitizeColumnName(name: $term->field), 't');
		$qb->addOrderBy(
			$qb->createFunction(
				$this->lowerSql(
					expression: $this->buildTranslatableSortSql(column: $column, languages: $sort->sortLanguages)
				)
			),
			$term->direction
		);
		$qb->addOrderBy($qb->createFunction($column), $term->direction);
	}//end applyTranslatableOrder()

	/**
	 * The join a dotted `_order[<property>.<field>]` key orders through, bound to one search.
	 *
	 * @param IQueryBuilder $qb   The search's query.
	 * @param TableQuery    $read The request query, for the related organisation scope, and the register and
	 *                            schema searched.
	 *
	 * @return \Closure(string, string, string): string Joins the referenced row and names its field.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	private function referenceOrderJoin(IQueryBuilder $qb, TableQuery $read): \Closure {
		$target = $this->relatedRowTargetFor(qb: $qb, read: $read);

		return fn (string $property, string $field, string $alias): string => $this->access->relatedRows->joinReferenceForOrder(
			target: $target,
			reference: new ReferencedField(schema: $read->tableSearch->table->schema, property: $property, field: $field),
			alias: $alias
		);
	}//end referenceOrderJoin()

	/**
	 * The related-row target a reference sort joins through, with the related schema's own organisation scope.
	 *
	 * @param IQueryBuilder $qb   The query builder.
	 * @param TableQuery    $read The search query and the table being searched.
	 *
	 * @return RelatedRowFilterTarget The target.
	 */
	private function relatedRowTargetFor(IQueryBuilder $qb, TableQuery $read): RelatedRowFilterTarget {
		return new RelatedRowFilterTarget(
			qb: $qb,
			register: $read->tableSearch->table->register,
			organisationScopeFor: fn (Schema $related, ?int $relatedRegisterId): array => $this->organisationScopeForRelated(
				query: $read->query,
				related: new MagicReadTable(schema: $related, registerId: $relatedRegisterId)
			)
		);
	}//end relatedRowTargetFor()

	/**
	 * Order by a field of the object a reference property points to: `_order[<property>.<field>]`.
	 *
	 * Only a dotted key whose first part is a property of the schema is
	 * followed; any other key is left to the branches before it, as before.
	 * The joined row comes from the related-row applier, which refuses (HTTP
	 * 400) a key it cannot follow rather than letting the order do nothing
	 * (#3676).
	 *
	 * @param SortRequest $sort The requested order and its schema.
	 * @param FieldOrder  $term The query, the order key and its direction (ASC or DESC).
	 *
	 * @return bool True when the key was a reference path and its order was added.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the path cannot be ordered on.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	private function applyReferenceOrder(SortRequest $sort, FieldOrder $term): bool {
		$path = $this->referencePath(sort: $sort, field: $term->field);
		if ($path === null) {
			return false;
		}

		$referenceOrder = $this->requireReferenceOrder(sort: $sort, field: $term->field);
		$sort->referenceAliases++;
		$expression = $referenceOrder($path[0], $path[1], 'ro'.$sort->referenceAliases);
		$term->qb->addOrderBy($term->qb->createFunction($expression), $term->direction);

		return true;
	}//end applyReferenceOrder()

	/**
	 * The property and the referenced field of an order key such as `owner.name`, when the
	 * property is one of the schema's; null for a plain key or an `@self` key.
	 *
	 * @param SortRequest $sort  The schema being ordered.
	 * @param string      $field The order key.
	 *
	 * @return array{0: string, 1: string}|null The property and the referenced field.
	 */
	private function referencePath(SortRequest $sort, string $field): ?array {
		if (str_contains($field, '.') === false || str_starts_with($field, '@') === true) {
			return null;
		}

		$path = explode('.', $field, 2);
		if (array_key_exists($path[0], $sort->schema->getProperties()) === false) {
			return null;
		}

		return [$path[0], $path[1]];
	}//end referencePath()

	/**
	 * The reference order of the search; a search that names no register cannot order on a reference.
	 *
	 * @param SortRequest $sort  The sort request.
	 * @param string      $field The order key, for the refusal.
	 *
	 * @return \Closure The reference order expression builder.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the search names no register.
	 */
	private function requireReferenceOrder(SortRequest $sort, string $field): \Closure {
		if ($sort->referenceOrder === null) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('_order[%s] cannot be ordered on here: this search does not name a register.', $field)
			);
		}

		return $sort->referenceOrder;
	}//end requireReferenceOrder()

	/**
	 * The relevance order of a search: similarity of the name to the search term.
	 *
	 * @param IQueryBuilder $qb   Query builder the expression binds its parameter on.
	 * @param SortRequest   $sort The requested order, carrying the search term.
	 *
	 * @return IQueryFunction|null The expression, or null without a search term or pg_trgm.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-multi-field-sorting-with-metadata-and-relevance-support
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	private function relevanceSortExpression(IQueryBuilder $qb, SortRequest $sort): ?IQueryFunction {
		if ($sort->searchTerm === null || $this->hasPgTrgmExtension() === false) {
			return null;
		}

		// Nextcloud's QueryBuilder.addOrderBy() accepts expressions through createFunction().
		$paramName = $qb->createNamedParameter($sort->searchTerm);
		if ($sort->folding !== null) {
			return $qb->createFunction($sort->folding->score(textExpression: 't._name::text', quotedLiteral: (string)$paramName));
		}

		return $qb->createFunction("similarity(t._name::text, {$paramName})");
	}//end relevanceSortExpression()

	/**
	 * The languages a translatable property sorts by, in the order rendering
	 * picks them.
	 *
	 * Mirrors TranslationHandler::resolveTranslationsForRender(): the request's
	 * accepted languages that the register offers (or the preferred language
	 * when the register lists none), then the register's languages, then its
	 * default. It reads the language service without calling
	 * resolveLanguageForRegister(), which would flag a fallback on the
	 * response for a page that may hold no translatable value at all.
	 *
	 * @param Register $register The register being searched.
	 *
	 * @return array<int, string> Language codes, first wins.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function sortLanguageChain(Register $register): array {
		$registerLanguages = array_values(
			array_filter(($register->getLanguages() ?? []), 'is_string')
		);

		$chain = $this->requestLanguageChain(registerLanguages: $registerLanguages);
		$chain = array_merge($chain, $registerLanguages, [$register->getDefaultLanguage()]);

		return array_values(array_unique($chain));
	}//end sortLanguageChain()

	/**
	 * The request's languages that lead the sort chain: the preferred language
	 * when the register lists none, then each accepted language (in full, then
	 * by its base) that the register offers.
	 *
	 * @param array<int, string> $registerLanguages The register's languages.
	 *
	 * @return array<int, string> Language codes, first wins; none without a language service.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function requestLanguageChain(array $registerLanguages): array {
		$service = $this->columns->languageService;
		if ($service === null) {
			return [];
		}

		$chain = [];
		if ($registerLanguages === []) {
			$chain[] = $service->getPreferredLanguage();
		}

		return array_merge($chain, $this->acceptedLanguageChain(service: $service, offered: $registerLanguages));
	}//end requestLanguageChain()

	/**
	 * The candidates of every language the request accepts, in the order accepted.
	 *
	 * @param RequestLanguagesInterface $service The request's languages.
	 * @param array                     $offered The languages the register offers.
	 *
	 * @return array The candidate languages.
	 */
	private function acceptedLanguageChain(RequestLanguagesInterface $service, array $offered): array {
		$chain = [];
		foreach ($service->getAcceptedLanguages() as $accepted) {
			array_push($chain, ...$this->offeredCandidates(accepted: $accepted, offered: $offered));
		}

		return $chain;
	}//end acceptedLanguageChain()

	/**
	 * An accepted language in full and by its base, kept where the register offers it.
	 *
	 * @param mixed              $accepted The accepted language, e.g. `en-GB`.
	 * @param array<int, string> $offered  The register's languages.
	 *
	 * @return array<int, string> The offered candidates, in full first.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function offeredCandidates(mixed $accepted, array $offered): array {
		$base       = strtolower(explode('-', (string) $accepted)[0]);
		$candidates = [];
		foreach ([(string) $accepted, $base] as $candidate) {
			if (in_array($candidate, $offered, true) === true) {
				$candidates[] = $candidate;
			}
		}

		return $candidates;
	}//end offeredCandidates()

	/**
	 * Build the ORDER BY expression for a translatable property column.
	 *
	 * A row holding a language map (`{"nl": "Woo-verzoek"}`) sorts by its value
	 * in the first language of the chain that it has, else by its first value.
	 * A row holding a plain string sorts by that string. PostgreSQL extracts
	 * with a regular expression rather than a jsonb cast, because a plain value
	 * that happens to start with a brace would make a cast fail the whole query.
	 * MySQL and MariaDB guard their JSON functions with JSON_VALID. SQLite uses
	 * its built-in JSON functions the same way.
	 *
	 * Language codes are reduced to `[a-z0-9-]` before they enter the SQL, so
	 * the expression carries no user input.
	 *
	 * @param string $column The quoted column reference.
	 * @param array<int, string> $languages Language chain, first wins.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function buildTranslatableSortSql(string $column, array $languages): string {
		$codes    = $this->sortLanguageCodes(languages: $languages);
		$platform = $this->core->db->getDatabasePlatform()::class;
		foreach (self::TRANSLATABLE_SORT_BUILDERS as $platformName => $builder) {
			if (stripos($platform, $platformName) !== false) {
				return $this->$builder(column: $column, codes: $codes);
			}
		}

		return $column;
	}//end buildTranslatableSortSql()

	/**
	 * The language chain reduced to distinct `[a-z0-9-]` codes, safe to put in SQL
	 *
	 * @param array<int, string> $languages Language chain, first wins.
	 *
	 * @return list<string> The codes, first wins.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 */
	private function sortLanguageCodes(array $languages): array {
		$codes = [];
		foreach ($languages as $language) {
			$code = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $language));
			if (is_string($code) === true && $code !== '' && in_array($code, $codes, true) === false) {
				$codes[] = $code;
			}
		}

		return $codes;
	}//end sortLanguageCodes()

	/**
	 * The translatable ORDER BY expression on PostgreSQL
	 *
	 * Extracts with a regular expression rather than a jsonb cast, because a
	 * plain value that happens to start with a brace would make a cast fail.
	 *
	 * @param string       $column The quoted column reference.
	 * @param list<string> $codes  Cleaned language codes, first wins.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Dispatched by name from the dialect map.
	 */
	private function postgresTranslatableSortSql(string $column, array $codes): string {
		// One JSON string value: quotes around anything but an unescaped quote.
		$valuePattern = '\s*:\s*"((?:[^"\\\\]|\\\\.)*)"';
		$text = "CAST({$column} AS TEXT)";
		$picks = [];
		foreach ($codes as $code) {
			$picks[] = "substring({$text} from '\"{$code}\"{$valuePattern}')";
		}

		$picks[] = "substring({$text} from '^\\{\\s*\"[^\"]*\"{$valuePattern}')";
		$picks[] = $text;

		return "CASE WHEN {$text} LIKE '{%' THEN COALESCE(".implode(', ', $picks).") ELSE {$text} END";
	}//end postgresTranslatableSortSql()

	/**
	 * The translatable ORDER BY expression on MySQL and MariaDB
	 *
	 * @param string       $column The quoted column reference.
	 * @param list<string> $codes  Cleaned language codes, first wins.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Dispatched by name from the dialect map.
	 */
	private function mysqlTranslatableSortSql(string $column, array $codes): string {
		$picks = [];
		foreach ($codes as $code) {
			$picks[] = "JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.\"{$code}\"'))";
		}

		$picks[] = "JSON_UNQUOTE(JSON_EXTRACT(JSON_EXTRACT({$column}, '$.*'), '$[0]'))";
		$picks[] = $column;

		// Nested rather than AND: JSON_TYPE() raises an error on a value that
		// is not JSON, and only CASE promises not to evaluate it then.
		return "CASE WHEN JSON_VALID({$column}) THEN CASE WHEN JSON_TYPE({$column}) = 'OBJECT'"
			." THEN COALESCE(".implode(', ', $picks).") ELSE {$column} END ELSE {$column} END";
	}//end mysqlTranslatableSortSql()

	/**
	 * The translatable ORDER BY expression on SQLite
	 *
	 * @param string       $column The quoted column reference.
	 * @param list<string> $codes  Cleaned language codes, first wins.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-ordering-by-a-translatable-property-must-follow-the-value-a-person-sees
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Dispatched by name from the dialect map.
	 */
	private function sqliteTranslatableSortSql(string $column, array $codes): string {
		$picks = [];
		foreach ($codes as $code) {
			$picks[] = "json_extract({$column}, '$.\"{$code}\"')";
		}

		$picks[] = "(SELECT value FROM json_each({$column}) LIMIT 1)";
		$picks[] = $column;

		return "CASE WHEN json_valid({$column}) THEN CASE WHEN json_type({$column}) = 'object'"
			." THEN COALESCE(".implode(', ', $picks).") ELSE {$column} END ELSE {$column} END";
	}//end sqliteTranslatableSortSql()

	/**
	 * The ORDER BY expression for a metadata column.
	 *
	 * The text columns a person reads (name, description, summary) sort by
	 * their lower-cased value; dates, ids and owners keep the bare column.
	 *
	 * @param IQueryBuilder $qb     Query builder, used for identifier quoting.
	 * @param string        $column The metadata column, with its leading underscore.
	 *
	 * @return string|IQueryFunction The column reference or LOWER() expression.
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/register-i18n/spec.md#requirement-ordering-by-a-text-property-must-ignore-case
	 */
	private function metadataSortExpression(IQueryBuilder $qb, string $column): string|IQueryFunction {
		if (in_array($column, self::STRING_METADATA_SORT_COLUMNS, true) === true) {
			return $qb->createFunction($this->lowerSql(expression: $qb->getColumnName($column, 't')));
		}

		return "t.{$column}";
	}//end metadataSortExpression()

	/**
	 * Add the ORDER BY term(s) for a metadata column, in the given direction.
	 *
	 * A text metadata column (name, description, summary) orders by its
	 * lower-cased value and then by its raw value, so the order is total and
	 * paging stable; every other metadata column keeps its single native term
	 * (REQ-CIO-001).
	 *
	 * @param FieldOrder $term   The query to add the order to, and the sort direction (ASC or DESC).
	 * @param string     $column The metadata column, with its leading underscore.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 */
	private function addMetadataOrder(FieldOrder $term, string $column): void {
		$term->qb->addOrderBy($this->metadataSortExpression(qb: $term->qb, column: $column), $term->direction);
		if (in_array($column, self::STRING_METADATA_SORT_COLUMNS, true) === true) {
			$term->qb->addOrderBy('t.'.$column, $term->direction);
		}
	}//end addMetadataOrder()

	/**
	 * Whether a property is a text property: a `string` that is not a date.
	 *
	 * Mirrors the `$isText` test in {@see self::buildPropertySortExpression()}
	 * so the raw-value tie-break is added for exactly the properties that order
	 * lower-cased.
	 *
	 * @param mixed $propertyConfig The property's schema definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 */
	private function isTextProperty(mixed $propertyConfig): bool {
		return is_array($propertyConfig) === true
			&& ($propertyConfig['type'] ?? 'string') === 'string'
			&& in_array($propertyConfig['format'] ?? null, ['date', 'date-time'], true) === false;
	}//end isTextProperty()

	/**
	 * Lower-case an SQL expression for ordering, on every supported database.
	 *
	 * PostgreSQL has no LOWER() for a json, timestamp or numeric column, and a
	 * table keeps its column type when a property later changes type, so the
	 * value is cast to text first there. MySQL/MariaDB and SQLite convert to a
	 * string themselves.
	 *
	 * @param string $expression A quoted column reference or SQL expression.
	 *
	 * @return string The lower-casing SQL expression.
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/register-i18n/spec.md#requirement-ordering-by-a-text-property-must-ignore-case
	 */
	private function lowerSql(string $expression): string {
		$platform = $this->core->db->getDatabasePlatform();
		if (is_object($platform) === true && stripos($platform::class, 'PostgreSQL') !== false) {
			return "LOWER(CAST({$expression} AS TEXT))";
		}

		return "LOWER({$expression})";
	}//end lowerSql()

	/**
	 * Build the ORDER BY expression for one schema property column.
	 *
	 * A `date` or `date-time` property sorts as if an empty value held the
	 * object's own creation date (`_created`, which every magic table row
	 * carries). Without that fallback an empty date sorts above the newest
	 * dated object on PostgreSQL (NULLs are largest there) and below the
	 * oldest on MySQL/MariaDB (NULLs are smallest), so the same list read
	 * differently per database. A text property (a string that is not a
	 * date) sorts by its lower-cased value. Every other
	 * property keeps its bare column.
	 *
	 * The fallback is only applied when the column is known to be a real date
	 * or timestamp column ($dateTimeColumns). A property that gained its date
	 * format after its table was created keeps a text column (the table sync
	 * never retypes), and PostgreSQL rejects COALESCE(text, timestamp). When
	 * the column types are unknown (null) the bare column is used.
	 *
	 * The column name passed in is already sanitised to [a-z0-9_]; it is
	 * quoted again through the query builder so a reserved word stays valid.
	 *
	 * @param SortRequest $sort The requested order: its schema and the columns whose real type is a
	 *                          date or timestamp (null when unknown).
	 * @param FieldOrder  $term The field, which names a property of the schema, and its query builder
	 *                          (used for identifier quoting).
	 *
	 * @return string|IQueryFunction The column reference or COALESCE expression.
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/register-i18n/spec.md#requirement-ordering-by-a-text-property-must-ignore-case
	 */
	private function buildPropertySortExpression(SortRequest $sort, FieldOrder $term): string|IQueryFunction {
		$qb             = $term->qb;
		$columnName     = $this->sanitizeColumnName(name: $term->field);
		$propertyConfig = $sort->schema->getProperties()[$term->field];
		if ($this->isTextProperty(propertyConfig: $propertyConfig) === true) {
			// Text orders without regard to case, as OpenRegister's own lists
			// do: "Leverancier accreditatie" before "Leverancier IBAN-wijziging"
			// (cloud check, 9 October 2026). LOWER() exists on PostgreSQL,
			// MySQL/MariaDB and SQLite alike.
			return $qb->createFunction($this->lowerSql(expression: $qb->getColumnName($columnName, 't')));
		}

		if (self::isDateFormattedString(propertyConfig: $propertyConfig) === false
			|| self::isDateTimeColumn(columnName: $columnName, dateTimeColumns: $sort->dateTimeColumns) === false
		) {
			return "t.{$columnName}";
		}

		return $this->nullsAsCreated(qb: $qb, columnName: $columnName);
	}//end buildPropertySortExpression()

	/**
	 * A date column's sort expression that orders a missing date as the object's creation.
	 *
	 * @param IQueryBuilder $qb         The query (used for identifier quoting).
	 * @param string        $columnName The sanitised column name.
	 *
	 * @return IQueryFunction `COALESCE(t.<column>, t._created)`.
	 */
	private function nullsAsCreated(IQueryBuilder $qb, string $columnName): IQueryFunction {
		$propertyColumn = $qb->getColumnName($columnName, 't');
		$createdColumn  = $qb->getColumnName('_created', 't');

		return $qb->createFunction("COALESCE({$propertyColumn}, {$createdColumn})");
	}//end nullsAsCreated()

	/**
	 * Whether a sort column's real type is a date or timestamp, so it may fall back to `_created` for nulls.
	 *
	 * @param string                  $columnName      The sanitised property column name.
	 * @param array<int, string>|null $dateTimeColumns Columns whose real type is a date or timestamp; null when unknown.
	 *
	 * @return bool True when the column type is known and is a date or timestamp.
	 */
	private static function isDateTimeColumn(string $columnName, ?array $dateTimeColumns): bool {
		return $dateTimeColumns !== null
			&& in_array(strtolower($columnName), $dateTimeColumns, true) === true;
	}//end isDateTimeColumn()

	/**
	 * Whether a property definition is a string formatted as a date or date-time.
	 *
	 * @param mixed $propertyConfig The property's schema definition.
	 *
	 * @return bool True for a date or date-time string.
	 */
	private static function isDateFormattedString(mixed $propertyConfig): bool {
		return is_array($propertyConfig) === true
			&& ($propertyConfig['type'] ?? 'string') === 'string'
			&& in_array($propertyConfig['format'] ?? null, ['date', 'date-time'], true) === true;
	}//end isDateFormattedString()

	/**
	 * Execute search query and convert results to ObjectEntity objects
	 *
	 * @param IQueryBuilder $qb     The query builder to execute.
	 * @param TableSearch   $search The register, schema and table searched.
	 *
	 * @return ObjectEntity[]
	 *
	 * @throws \OCP\DB\Exception If query execution fails
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	private function executeSearchQuery(IQueryBuilder $qb, TableSearch $search): array {
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$objects = [];

		foreach ($rows as $row) {
			$objectEntity = $this->convertRowToObjectEntity(row: $row, search: $search);
			if ($objectEntity !== null) {
				$objects[] = $objectEntity;
			}
		}

		return $objects;
	}//end executeSearchQuery()

	/**
	 * Build (and memoise) the property-type and column-to-property maps for a schema.
	 *
	 * PERF-4: computing these maps ran sanitizeColumnName() for every property on
	 * every row. Memoising per schema id makes it once-per-schema-per-request.
	 *
	 * @param Schema $schema The schema to build maps for.
	 *
	 * @return array{types: array<string, string>, columns: array<string, string>}
	 */
	private function getSchemaColumnMaps(Schema $schema): array {
		$schemaId = $schema->getId();
		if ($schemaId !== null && isset($this->schemaColumnMapCache[$schemaId]) === true) {
			return $this->schemaColumnMapCache[$schemaId];
		}

		$maps = $this->schemaColumnMaps(properties: $schema->getProperties());
		if ($schemaId !== null) {
			$this->schemaColumnMapCache[$schemaId] = $maps;
		}

		return $maps;
	}//end getSchemaColumnMaps()

	/**
	 * The property-type, property-format and column-to-property maps of a schema's properties.
	 *
	 * @param mixed $properties The schema's properties; anything but an array yields empty maps.
	 *
	 * @return array{types: array<string, string>, formats: array<string, string>, columns: array<string, string>}
	 */
	private function schemaColumnMaps(mixed $properties): array {
		$maps = ['types' => [], 'formats' => [], 'columns' => []];
		if (is_array($properties) === false) {
			return $maps;
		}

		foreach ($properties as $propName => $propDef) {
			$maps['types'][$propName] = $this->propertyReadType(definition: $propDef);
			if (isset($propDef['format']) === true) {
				$maps['formats'][$propName] = $propDef['format'];
			}

			$maps['columns'][$this->sanitizeColumnName(name: $propName)] = $propName;
		}

		return $maps;
	}//end schemaColumnMaps()

	/**
	 * Convert database row from dynamic table to ObjectEntity
	 *
	 * @param array       $row    The database row.
	 * @param TableSearch $search The register, schema and table the row came from.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function convertRowToObjectEntity(array $row, TableSearch $search): ?ObjectEntity {
		try {
			return $this->rowEntity(row: $row, search: $search);
		} catch (\Exception $e) {
			$this->logUnconvertedRow(e: $e, context: ['tableName' => $search->tableName, 'columns' => array_keys($row)]);

			return null;
		}
	}//end convertRowToObjectEntity()

	/**
	 * Build the ObjectEntity of one magic-table row: its metadata, its register and schema, its values.
	 *
	 * @param array       $row    The database row.
	 * @param TableSearch $search The register, schema and table the row came from.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function rowEntity(array $row, TableSearch $search): ObjectEntity {
		$objectEntity = new ObjectEntity();
		$columns      = $this->splitRowColumns(row: $row, schema: $search->table->schema);

		$this->applyRowMetadata(entity: $objectEntity, metadata: $columns['metadata']);
		$objectEntity->setRegister((string)$search->table->register->getId());
		$objectEntity->setSchema((string)$search->table->schema->getId());
		$objectEntity->setObject($columns['object']);

		return $objectEntity;
	}//end rowEntity()

	/**
	 * Log a row that could not be turned into an ObjectEntity.
	 *
	 * @param \Exception                                         $e       Why.
	 * @param array{tableName: string, columns: array<int, mixed>} $context The table and the row's columns.
	 *
	 * @return void
	 */
	private function logUnconvertedRow(\Exception $e, array $context): void {
		$this->core->logger->error(
			message: '[MagicSearchHandler] Failed to convert row to ObjectEntity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $e->getMessage(),
				'tableName' => $context['tableName'],
				'columns' => $context['columns'],
			]
		);
	}//end logUnconvertedRow()

	/**
	 * Split a magic-table row into its metadata columns and its typed property values.
	 *
	 * A column maps back to its original property name through the schema (`e_mailadres`
	 * is `e-mailadres`), or to its camelCase form when the schema does not declare it.
	 *
	 * @param array  $row    Database row data
	 * @param Schema $schema Schema context
	 *
	 * @return array{metadata: array<string, mixed>, object: array<string, mixed>}
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function splitRowColumns(array $row, Schema $schema): array {
		$schemaMaps          = $this->getSchemaColumnMaps(schema: $schema);
		$columnToPropertyMap = $schemaMaps['columns'];
		$split = ['metadata' => [], 'object' => []];

		foreach ($row as $column => $value) {
			$metadataField = $this->columnRoles->field(column: $column, columnToPropertyMap: $columnToPropertyMap);
			if ($metadataField !== null) {
				$split['metadata'][$metadataField] = $value;
				continue;
			}

			$propertyName          = $columnToPropertyMap[$column] ?? $this->columnNameToPropertyName(columnName: $column);
			$split['object'][$propertyName] = $this->convertRowValue(value: $value, property: $this->readShape(name: $propertyName, maps: $schemaMaps));
		}

		return $split;
	}//end splitRowColumns()

	/**
	 * The type and format a property's column value is read as; an undeclared property reads as text.
	 *
	 * @param string               $name The property name.
	 * @param array<string, mixed> $maps The schema's column maps (`types`, `formats`).
	 *
	 * @return array{type: mixed, format: mixed} The read shape.
	 */
	private function readShape(string $name, array $maps): array {
		return [
			'type'   => ($maps['types'][$name] ?? $this->propertyReadType(definition: null)),
			'format' => ($maps['formats'][$name] ?? null),
		];
	}//end readShape()

	/**
	 * A column value as its schema property type and format read it.
	 *
	 * A `date` or `date-time` property lives in a DATETIME column, so the driver returns
	 * 'Y-m-d H:i:s'. That fails the schema's own format when the object is written back,
	 * so the value is normalised here, as MagicStatisticsHandler does. A `date-time` column
	 * carries no offset and is read back in UTC, the timezone the write path stored it in.
	 *
	 * @param mixed                                     $value    The column value
	 * @param array{type: string, format: string|null} $property The schema property type and format
	 *
	 * @return mixed
	 */
	private function convertRowValue(mixed $value, array $property): mixed {
		$format = $property['format'];
		$value  = $this->core->schemaTypeConverter->convertValue(value: $value, schemaType: $property['type']);
		if ($value === null || is_string($value) === false || $format === null) {
			return $value;
		}

		return $this->formattedRowValue(value: $value, format: $format);
	}//end convertRowValue()

	/**
	 * A text column value as its `date` or `date-time` format reads it; any other format keeps it.
	 *
	 * @param string $value  The column value, after its type conversion
	 * @param mixed  $format The schema property format, as the schema stores it
	 *
	 * @return string|null The value, or null for a date that does not parse
	 */
	private function formattedRowValue(string $value, mixed $format): ?string {
		if ($format === 'date') {
			return $this->dateRowValue(value: $value);
		}

		if ($format === 'date-time') {
			return $this->core->dateTimeNormalizer->formatDatabaseValueForIso8601($value);
		}

		return $value;
	}//end formattedRowValue()

	/**
	 * A `date` column value as `Y-m-d`, or null when it does not parse.
	 *
	 * @param string $value The column value
	 *
	 * @return string|null The date
	 */
	private function dateRowValue(string $value): ?string {
		$normalised = $this->core->dateTimeNormalizer->normalize($value);
		if ($normalised === null) {
			return null;
		}

		return $normalised->format('Y-m-d');
	}//end dateRowValue()

	/**
	 * Set every metadata column the row holds a value for, in the order of {@see self::ROW_METADATA_KINDS}.
	 *
	 * @param ObjectEntity         $entity   The entity being hydrated
	 * @param array<string, mixed> $metadata The row's metadata columns, keyed without their prefix
	 *
	 * @return void
	 */
	private function applyRowMetadata(ObjectEntity $entity, array $metadata): void {
		foreach (self::ROW_METADATA_KINDS as $field => $kind) {
			if (($metadata[$field] ?? null) === null) {
				continue;
			}

			$setter = 'set'.str_replace('_', '', ucwords($field, '_'));
			foreach ($this->rowMetadataValues(kind: $kind, value: $metadata[$field]) as $setterValue) {
				$entity->$setter($setterValue);
			}
		}
	}//end applyRowMetadata()

	/**
	 * The values one metadata column sets on the entity, in the order they are set.
	 *
	 * A JSON column sets its fallback first, then the decoded array when it is one.
	 *
	 * @param string $kind  The field's kind in {@see self::ROW_METADATA_KINDS}
	 * @param mixed  $value The column value, not null
	 *
	 * @return list<mixed>
	 */
	private function rowMetadataValues(string $kind, mixed $value): array {
		return match ($kind) {
			'datetime' => [new DateTime($value)],
			'deleted' => [$this->deletedMarker(raw: $value)],
			'float' => [(float)$value],
			'json' => $this->rowJsonValues(value: $value, fallback: []),
			'json-or-null' => $this->rowJsonValues(value: $value, fallback: null),
			default => [$value],
		};
	}//end rowMetadataValues()

	/**
	 * The values a JSON metadata column sets: the fallback, then the decoded array when it is one.
	 *
	 * @param mixed      $value    The column value, a JSON string or already decoded
	 * @param array|null $fallback The value set when the column holds no array
	 *
	 * @return list<array|null>
	 */
	private function rowJsonValues(mixed $value, ?array $fallback): array {
		$decoded = $value;
		if (is_string($value) === true) {
			$decoded = json_decode($value, true);
		}

		if (is_array($decoded) === true) {
			return [$fallback, $decoded];
		}

		return [$fallback];
	}//end rowJsonValues()

	/**
	 * The `_deleted` column as the marker `ObjectEntity::setDeleted()` takes.
	 *
	 * The column is JSON (deletedAt, deletedBy, purgeDate, the window); a row
	 * written before it was JSON holds a bare timestamp. Reading the JSON as a
	 * timestamp threw, and the row was dropped from every list that asked for
	 * deleted rows.
	 *
	 * @param mixed $raw The column value.
	 *
	 * @return array<string, mixed> The marker.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function deletedMarker(mixed $raw): array {
		if (is_array($raw) === true) {
			return $raw;
		}

		$decoded = json_decode((string)$raw, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return ['deleted' => (new DateTime((string)$raw))->format('c')];
	}//end deletedMarker()

	/**
	 * Whether the active database platform is PostgreSQL.
	 *
	 * Mirrors the idiom used in MagicMapper, MagicFacetHandler, SettingsService
	 * and AggregationRunner so that all platform-detection sites in the codebase
	 * agree on a single check.
	 *
	 * @return bool True when the connection's platform class name contains 'PostgreSQL'.
	 */
	private function isPostgresPlatform(): bool {
		return stripos($this->core->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
	}//end isPostgresPlatform()

	/**
	 * Whether a JSON-Schema property type maps onto a numeric SQL column.
	 *
	 * MagicMapper::mapSchemaPropertyToColumn() materialises `integer` as
	 * smallint/integer/bigint and `number` as decimal. Filtering such a column
	 * with a non-numeric value (e.g. a UUID — common when a relational key was
	 * mistakenly declared `type: integer` in the schema) makes PostgreSQL reject
	 * the whole query with `SQLSTATE[22P02] invalid input syntax for type
	 * integer`, taking down the endpoint rather than returning zero rows.
	 *
	 * @param string $propertyType The declared JSON-Schema property type.
	 *
	 * @return bool True when the backing column is numeric-typed.
	 */
	private function isNumericColumnType(string $propertyType): bool {
		return $propertyType === 'integer' || $propertyType === 'number';
	}//end isNumericColumnType()

	/**
	 * Whether a filter value is a non-numeric scalar that would break a numeric
	 * column comparison.
	 *
	 * A UUID, slug or any other non-numeric string bound against an integer /
	 * decimal column triggers a database type-coercion error. When this returns
	 * true the caller must cast the column to text so the comparison degrades to
	 * a safe (always-false) string match instead of crashing the query.
	 *
	 * @param mixed $value The raw filter value.
	 *
	 * @return bool True when $value is a scalar that is not numeric.
	 */
	private function isNonNumericScalar(mixed $value): bool {
		return is_scalar($value) === true && is_numeric($value) === false;
	}//end isNonNumericScalar()

	/**
	 * Build the left-hand column reference for an object-field comparison,
	 * casting numeric columns to text when the supplied value(s) cannot be
	 * compared numerically.
	 *
	 * This is the core guard against `SQLSTATE[22P02]`: a UUID-valued filter on
	 * a column the schema declared `integer`/`number` must compare as text, not
	 * be coerced into the column's numeric type. Numeric values on numeric
	 * columns are left untouched so ordinary integer filters keep using the
	 * indexed numeric comparison.
	 *
	 * @param TypedColumnRef $column The column reference, its declared type and the platform.
	 * @param mixed          $value  The filter value (or list of values).
	 *
	 * @return string The (optionally text-cast) column reference.
	 */
	private function buildFilterColumnRef(TypedColumnRef $column, mixed $value): string {
		$columnRef = $column->ref;
		if ($this->isNumericColumnType(propertyType: $column->propertyType) === false || $this->needsTextCast(value: $value) === false) {
			return $columnRef;
		}

		if ($column->isPostgres === true) {
			return $columnRef . '::text';
		}

		return 'CAST(' . $columnRef . ' AS CHAR)';
	}//end buildFilterColumnRef()

	/**
	 * Whether any value in play is a non-numeric scalar, so a numeric column must compare as text.
	 *
	 * @param mixed $value The value, or list of values, the column is compared with.
	 *
	 * @return bool True when the column needs a text cast.
	 */
	private function needsTextCast(mixed $value): bool {
		if (is_array($value) === false) {
			return $this->isNonNumericScalar(value: $value);
		}

		foreach ($value as $candidate) {
			if ($this->isNonNumericScalar(value: $candidate) === true) {
				return true;
			}
		}

		return false;
	}//end needsTextCast()

	/**
	 * Quote a column or identifier name for the current database platform.
	 *
	 * Mirrors MagicMapper::quoteIdentifier(). Kept as a private helper here
	 * because MagicSearchHandler is a collaborator of MagicMapper, not a
	 * subclass, and the helper there is private.
	 *
	 * @param string $name The unquoted identifier name.
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string The quoted identifier.
	 */
	private function quoteIdentifier(string $name, bool $isPostgres): string {
		if ($isPostgres === true) {
			return '"' . $name . '"';
		}

		return '`' . $name . '`';
	}//end quoteIdentifier()

	/**
	 * Convert snake_case column name to camelCase property name
	 *
	 * @param string $columnName Column name in snake_case
	 *
	 * @return string Property name in camelCase
	 */
	private function columnNameToPropertyName(string $columnName): string {
		// Convert snake_case to camelCase.
		return lcfirst(str_replace('_', '', ucwords($columnName, '_')));
	}//end columnNameToPropertyName()
}//end class

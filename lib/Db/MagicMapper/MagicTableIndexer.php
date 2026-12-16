<?php

/**
 * MagicTableIndexer: the indexes of a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\ObjectHandling;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Search\TextSearchSql;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Create the base, platform and property indexes of a magic table.
 *
 * A failed index never fails table creation.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableIndexer {
	use MagicColumnNameTrait;

	/**
	 * Metadata fields indexed on every magic table besides UUID, register/schema,
	 * organisation and owner. `slug` and `uri` are here because the single-object
	 * lookup ORs `_id OR _uuid OR _slug OR _uri`, and Postgres only uses an index
	 * for a disjunction when every branch has one (measured: 2.5ms Seq Scan
	 * against 0.107ms by `_uuid` alone on a 2,962-row register).
	 */
	private const INDEXED_METADATA_FIELDS = ['created', 'updated', 'name', 'slug', 'uri', 'last_user_activity'];

	/**
	 * The suffix of the btree index a property asks for with `indexed`.
	 */
	public const SORT_SUFFIX = 'sort_idx';

	/**
	 * The per-property index kinds a sync may drop again: the ones that follow
	 * the `indexed`, `facetable` and relation flags. Array GIN and trigram
	 * indexes follow the column type and `searchable`, and are left alone.
	 */
	private const DROPPABLE_SUFFIXES = ['sort_idx', 'facet_idx', 'rel_idx', 'lower_idx', 'eq_idx'];

	/**
	 * The suffix of the equality index a required scalar property gets by default.
	 */
	public const EQUALITY_SUFFIX = 'eq_idx';

	/**
	 * The property types a required property gets an equality index for.
	 */
	private const EQUALITY_TYPES = ['string', 'integer', 'number', 'boolean'];

	/**
	 * How many leading characters of a text column MySQL and MariaDB index.
	 */
	private const TEXT_PREFIX_LENGTH = 191;

	/**
	 * The suffix of a trigram index on the folded text of a column.
	 */
	public const FOLDED_TRIGRAM_SUFFIX = 'foldgin_idx';

	/**
	 * Says whether `openregister_fold()` exists; built on first use.
	 *
	 * @var MagicUnaccentProbe|null
	 */
	private ?MagicUnaccentProbe $unaccent = null;

	/**
	 * Build the indexer.
	 *
	 * @param IDBConnection    $db     The connection.
	 * @param LoggerInterface  $logger Receives the outcome.
	 * @param MagicPgTrgmProbe $trgm   Says whether trigram indexes can be made.
	 * @param MagicUnaccentProbe|null $unaccent Says whether the folded expression exists; asked of the connection when null.
	 * @param string|null      $textSearchConfig The text search configuration `_search` stems with on
	 *                                           PostgreSQL, or null for no stemmed-match index.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly MagicPgTrgmProbe $trgm,
		?MagicUnaccentProbe $unaccent = null,
		private readonly ?string $textSearchConfig = null,
	) {
		$this->unaccent = $unaccent;
	}//end __construct()

	/**
	 * Create the indexes of a table; a failure is logged and stops the pass.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass.
	 * @param Schema             $schema The schema whose properties ask for indexes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function create(MagicTableIndexRun $run, Schema $schema): void {
		try {
			$this->createBaseIndexes(run: $run);
			$this->createPlatformIndexes(run: $run);
			$this->createSchemaIndexes(run: $run, schema: $schema);
			$run->identityIndex = (new MagicTableIdentityIndex(db: $this->db, logger: $this->logger))->create(run: $run, schema: $schema);
			$this->createCompositeIndexes(run: $run, schema: $schema);
			$this->logCreated(run: $run);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to create some table indexes',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end create()

	/**
	 * Report what the pass created.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function logCreated(MagicTableIndexRun $run): void {
		$context = [
			'tableName' => $run->tableName,
			'baseIndexCount' => 5 + count(self::INDEXED_METADATA_FIELDS),
			'relationIndexes' => $run->relationIndexes,
			'facetIndexes' => $run->facetIndexes,
			'searchableIndexes' => $run->searchableIndexes,
		];
		if ($run->identityIndex !== null) {
			$context['identityIndex'] = $run->identityIndex;
		}

		$this->logger->debug(message: '[MagicMapper] Created table indexes', context: $context);
	}//end logCreated()

	/**
	 * Create the indexes every magic table carries: the unique UUID index, the
	 * multitenancy and RBAC indexes and the frequently filtered metadata fields.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createBaseIndexes(MagicTableIndexRun $run): void {
		$indexes = self::baseIndexes(table: $run->tableName);

		// Each index statement is a DDL transaction of its own on MariaDB: ten of
		// them took 0.4 s a table, 206 of the 270 s it took to install an app with
		// 538 schemas, where one statement adding all ten takes 0.04 s (#9945).
		// Only for a table created just now: on an older one a missing column
		// would refuse the whole statement instead of the one index.
		if ($run->indexesAtOnce === true) {
			$additions = array_map(
				static fn (string $index, string $columns): string => "ADD {$index} ({$columns})",
				array_keys($indexes),
				array_values($indexes)
			);
			$this->db->executeStatement("ALTER TABLE {$run->fullTableName} " . implode(', ', $additions));
			return;
		}

		foreach ($indexes as $index => $columns) {
			$this->db->executeStatement("CREATE {$index} ON {$run->fullTableName} ({$columns})");
		}
	}//end createBaseIndexes()

	/**
	 * The base indexes of a table, each index clause with its columns: the unique
	 * UUID, register and schema, organisation for multitenancy, owner for RBAC,
	 * then the frequently filtered fields.
	 *
	 * @param string $table The table name, without prefix.
	 *
	 * @return array<string, string> Columns by index clause.
	 */
	private static function baseIndexes(string $table): array {
		$indexes = ["UNIQUE INDEX IF NOT EXISTS {$table}_uuid_idx" => '_uuid', "INDEX IF NOT EXISTS {$table}_register_schema_idx" => '_register, _schema'];
		foreach (array_merge(['organisation', 'owner'], self::INDEXED_METADATA_FIELDS) as $field) {
			$indexes["INDEX IF NOT EXISTS {$table}_{$field}_idx"] = "_{$field}";
		}

		return $indexes;
	}//end baseIndexes()

	/**
	 * Create the indexes that differ per platform.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createPlatformIndexes(MagicTableIndexRun $run): void {
		$platform = $this->db->getDatabasePlatform();
		$run->isPostgres = stripos($platform::class, 'PostgreSQL') !== false;
		if ($run->isPostgres === true) {
			$this->createPostgresIndexes(run: $run);
			return;
		}

		$this->createMySqlDeletedOwnerIndex(run: $run);
	}//end createPlatformIndexes()

	/**
	 * Create the indexes each schema property asks for; an entry that is not
	 * a property definition has no column, so it gets no index.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass.
	 * @param Schema             $schema The schema.
	 *
	 * @return void
	 */
	private function createSchemaIndexes(MagicTableIndexRun $run, Schema $schema): void {
		$sql = new MagicColumnSql(isPostgres: $run->isPostgres);
		foreach (self::definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$run->quotedColumn = $sql->quote(name: $run->column);
			$this->createPropertyIndexes(run: $run, propertyConfig: $propertyConfig);
			if (self::wantsEqualityIndex(schema: $schema, propertyName: (string)$propertyName, propertyConfig: $propertyConfig) === true) {
				$this->createEqualityIndex(run: $run, propertyConfig: $propertyConfig);
			}
		}
	}//end createSchemaIndexes()

	/**
	 * A schema's property definitions; an entry that is not a definition has no column and is left out.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<array-key, array> The definitions by property name.
	 */
	private static function definedProperties(Schema $schema): array {
		return array_filter($schema->getProperties(), static fn (mixed $config): bool => is_array($config) === true);
	}//end definedProperties()

	/**
	 * Whether a property gets the default equality index: it is required, scalar,
	 * and no other index on its column serves an equality filter already.
	 *
	 * Required properties are what a client looks an object up by (`?name=...`),
	 * and without an index each such filter reads the whole table. A property
	 * opts out with `indexed: false`.
	 *
	 * @param Schema $schema         The schema.
	 * @param string $propertyName   The property.
	 * @param array  $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function wantsEqualityIndex(Schema $schema, string $propertyName, array $propertyConfig): bool {
		if (in_array($propertyName, $schema->getRequired(), true) === false
			&& ($propertyConfig['required'] ?? false) !== true
		) {
			return false;
		}

		if (in_array(($propertyConfig['type'] ?? 'string'), self::EQUALITY_TYPES, true) === false) {
			return false;
		}

		return array_key_exists('indexed', $propertyConfig) === false
			&& ($propertyConfig['facetable'] ?? false) !== true;
	}//end wantsEqualityIndex()

	/**
	 * Create the equality index of a required property's column.
	 *
	 * On PostgreSQL a text column gets a hash index: it serves `=` at any value
	 * length, where a btree refuses a row past about 2.7 kB. MySQL and MariaDB
	 * index a text column by its leading characters, which serves `=` too. Every
	 * other column gets a btree. A failing statement is logged; the pass goes on.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function createEqualityIndex(MagicTableIndexRun $run, array $propertyConfig): void {
		$sql = $this->equalityIndexSql(run: $run, isText: $this->isTextProperty(propertyConfig: $propertyConfig));

		try {
			$this->db->executeStatement($sql);
		} catch (Exception $e) {
			// An index that already exists (MySQL has no IF NOT EXISTS) or a column it cannot serve.
			$this->logger->debug(
				message: '[MagicMapper] Skipped the equality index of a required property',
				context: ['tableName' => $run->tableName, 'column' => $run->column, 'error' => $e->getMessage()]
			);
		}
	}//end createEqualityIndex()

	/**
	 * The statement that creates a column's equality index on this platform.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass, positioned on the column.
	 * @param bool               $isText Whether the column holds text.
	 *
	 * @return string
	 */
	private function equalityIndexSql(MagicTableIndexRun $run, bool $isText): string {
		$name = $run->columnIndexName(suffix: self::EQUALITY_SUFFIX);
		if ($run->isPostgres === true) {
			$using = '';
			if ($isText === true) {
				$using = 'USING HASH ';
			}

			return "CREATE INDEX IF NOT EXISTS {$name} ON {$run->fullTableName} {$using}({$run->quotedColumn})";
		}

		if ($this->isSqlite() === true) {
			return "CREATE INDEX IF NOT EXISTS {$name} ON {$run->fullTableName} ({$run->quotedColumn})";
		}

		// MySQL and MariaDB have no IF NOT EXISTS and index a text column by its leading characters.
		$prefix = '';
		if ($isText === true) {
			$prefix = '('.self::TEXT_PREFIX_LENGTH.')';
		}

		return "CREATE INDEX {$name} ON {$run->fullTableName} ({$run->quotedColumn}{$prefix})";
	}//end equalityIndexSql()

	/**
	 * Whether the connection is SQLite.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function isSqlite(): bool {
		return stripos($this->db->getDatabasePlatform()::class, 'Sqlite') !== false;
	}//end isSqlite()

	/**
	 * Create the composite indexes a schema declares in `x-openregister-indexes`.
	 *
	 * Each entry is a list of property names, such as `["postcode", "huisnummer"]`,
	 * indexed together in that order. An entry naming a property the schema
	 * does not define, or fewer than two, is skipped: it has no columns to
	 * index together. A failing statement (an index that already exists on
	 * MySQL, a column type the index does not support) is logged and the next
	 * entry is still made.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass.
	 * @param Schema             $schema The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	private function createCompositeIndexes(MagicTableIndexRun $run, Schema $schema): void {
		foreach (self::compositeIndexColumns(schema: $schema) as $properties) {
			$columns = array_map(fn (string $name): string => $this->sanitizeColumnName(name: $name), $properties);
			$this->createCompositeIndex(run: $run, columns: $columns);
		}
	}//end createCompositeIndexes()

	/**
	 * Create one composite index; a failing statement is logged and the pass goes on.
	 *
	 * @param MagicTableIndexRun $run     The index-creation pass.
	 * @param list<string>       $columns The column names, in index order.
	 *
	 * @return void
	 */
	private function createCompositeIndex(MagicTableIndexRun $run, array $columns): void {
		try {
			$this->db->executeStatement(self::compositeIndexSql(run: $run, columns: $columns));
			$run->compositeIndexes[] = implode('+', $columns);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped composite index (already present or incompatible column)',
				context: ['tableName' => $run->tableName, 'columns' => $columns, 'error' => $e->getMessage()]
			);
		}
	}//end createCompositeIndex()

	/**
	 * The statement that creates a composite index, named after a hash of its columns.
	 *
	 * @param MagicTableIndexRun $run     The index-creation pass.
	 * @param list<string>       $columns The column names, in index order.
	 *
	 * @return string The CREATE INDEX statement.
	 */
	private static function compositeIndexSql(MagicTableIndexRun $run, array $columns): string {
		$sql    = new MagicColumnSql(isPostgres: $run->isPostgres);
		$name   = $run->tableName . '_' . substr(md5(implode(',', $columns)), 0, 12) . '_cmp_idx';
		$quoted = implode(', ', array_map(static fn (string $column): string => $sql->quote(name: $column), $columns));
		$exists = 'IF NOT EXISTS ';
		if ($run->isPostgres === false) {
			$exists = '';
		}

		return "CREATE INDEX {$exists}{$name} ON {$run->fullTableName} ({$quoted})";
	}//end compositeIndexSql()

	/**
	 * The property lists of the composite indexes a schema declares, each naming at least two defined properties.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<list<string>> The property names of each index, in order.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public static function compositeIndexColumns(Schema $schema): array {
		$declared   = (($schema->getConfiguration() ?? [])[Schema::INDEXES_ANNOTATION] ?? []);
		$properties = $schema->getProperties();
		if (is_array($declared) === false) {
			return [];
		}

		$indexes = [];
		foreach ($declared as $entry) {
			$names = self::compositeEntryNames(entry: $entry, properties: $properties);
			if ($names !== null) {
				$indexes[] = $names;
			}
		}

		return $indexes;
	}//end compositeIndexColumns()

	/**
	 * The property names of one declared composite index; null unless it names at least two
	 * properties, each defined and none twice.
	 *
	 * @param mixed                $entry      One entry of `x-openregister-indexes`.
	 * @param array<array-key, mixed> $properties The schema's properties.
	 *
	 * @return list<string>|null The names, in order.
	 */
	private static function compositeEntryNames(mixed $entry, array $properties): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$defined = static fn (mixed $name): bool => self::isDefinedProperty(name: $name, properties: $properties);
		$names   = array_values(array_unique(array_filter($entry, $defined)));
		if (count($names) < 2 || count($names) !== count($entry)) {
			return null;
		}

		return $names;
	}//end compositeEntryNames()

	/**
	 * Whether a composite index entry names a property the schema defines.
	 *
	 * @param mixed                   $name       One name in the entry.
	 * @param array<array-key, mixed> $properties The schema's properties.
	 *
	 * @return bool
	 */
	private static function isDefinedProperty(mixed $name, array $properties): bool {
		return is_string($name) === true && is_array($properties[$name] ?? null) === true;
	}//end isDefinedProperty()

	/**
	 * Create the PostgreSQL-only indexes: the GIN index on `_relations` for
	 * containment lookups, the partial live-owner index and the `_name` trigram index.
	 *
	 * Every list and search query filters `_deleted IS NULL`, so a partial index
	 * on `_owner` restricted to live rows serves "WHERE _owner = ? AND _deleted IS NULL".
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createPostgresIndexes(MagicTableIndexRun $run): void {
		$table = $run->tableName;
		$full = $run->fullTableName;

		$this->db->executeStatement("CREATE INDEX IF NOT EXISTS {$table}_relations_gin_idx ON {$full} USING GIN (_relations)");
		$this->db->executeStatement("CREATE INDEX IF NOT EXISTS {$table}_live_owner_idx ON {$full} (_owner) WHERE _deleted IS NULL");

		// The name column orders case-insensitively (MagicSearchHandler::addMetadataOrder),
		// so a lower() expression index keeps that order indexable (REQ-CIO-001).
		$this->db->executeStatement(
			"CREATE INDEX IF NOT EXISTS {$table}_name_lower_idx ON {$full} (LOWER(CAST(_name AS TEXT)))"
		);

		$this->createNameTrigramIndexes(run: $run);
		$this->createStemmedMetadataIndex(run: $run);
	}//end createPostgresIndexes()

	/**
	 * Create the trigram indexes on `_name`: the plain one where pg_trgm is
	 * available, and the accent-folded one where it can be built.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createNameTrigramIndexes(MagicTableIndexRun $run): void {
		if ($this->trgm->available() === true) {
			$this->createNameTrigramIndex(run: $run);
		}

		if ($this->foldedIndexesPossible() === true) {
			$this->createFoldedTrigramIndex(
				run: $run,
				name: "{$run->tableName}_name_" . self::FOLDED_TRIGRAM_SUFFIX,
				quotedColumn: '_name'
			);
		}
	}//end createNameTrigramIndexes()

	/**
	 * Create the functional GIN index the stemmed `_search` arm reads on name, description and summary.
	 *
	 * Same expression as MagicSearchHandler writes, so the planner can use it.
	 * A failure (an older table without one of the columns) never fails table creation.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function createStemmedMetadataIndex(MagicTableIndexRun $run): void {
		if ($this->textSearchConfig === null) {
			return;
		}

		try {
			$this->db->executeStatement($this->stemmedMetadataSql(run: $run));
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped the stemmed metadata index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createStemmedMetadataIndex()

	/**
	 * The statement that creates the stemmed `_search` index of a table.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return string The CREATE INDEX statement.
	 */
	private function stemmedMetadataSql(MagicTableIndexRun $run): string {
		return TextSearchSql::metadataIndexSql(
			config: (string)$this->textSearchConfig,
			tableName: $run->tableName,
			fullTableName: $run->fullTableName
		);
	}//end stemmedMetadataSql()

	/**
	 * Whether trigram indexes on folded text can be made: PostgreSQL with
	 * pg_trgm and the `openregister_fold()` wrapper. A failed check counts as no.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	private function foldedIndexesPossible(): bool {
		if ($this->trgm->available() === false) {
			return false;
		}

		try {
			$this->unaccent ??= new MagicUnaccentProbe(db: $this->db, logger: $this->logger);
			return $this->unaccent->available();
		} catch (\Throwable $e) {
			return false;
		}
	}//end foldedIndexesPossible()

	/**
	 * Create a pg_trgm GIN index on the folded text of a column.
	 *
	 * The expression is the one a folded search compares
	 * ({@see SearchFolding::column()}), so the search keeps an index path. A
	 * failure is logged and the pass goes on.
	 *
	 * @param MagicTableIndexRun $run          The index-creation pass.
	 * @param string             $name         The index name.
	 * @param string             $quotedColumn The quoted column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	private function createFoldedTrigramIndex(MagicTableIndexRun $run, string $name, string $quotedColumn): void {
		$expression = (new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true))
			->column(quotedColumn: $quotedColumn, nullSafe: false);

		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$name} ON {$run->fullTableName} USING GIN (({$expression}) gin_trgm_ops)"
			);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Skipped folded trigram index',
				context: ['tableName' => $run->tableName, 'index' => $name, 'error' => $e->getMessage()]
			);
		}
	}//end createFoldedTrigramIndex()

	/**
	 * Create the baseline pg_trgm GIN index on the `_name` metadata column.
	 *
	 * `_name` is searched for every schema by
	 * MagicSearchHandler::buildSearchConditionSql() (the ILIKE path and the
	 * `_fuzzy=true` similarity() path), so a rare-term search without this
	 * index is a sequential scan (measured 268ms; ~1.5ms once GIN-backed on an
	 * 81,950-row table). The index is on an existing varchar/text column, so it
	 * stays invisible to Doctrine's introspectSchema(). A missing extension or
	 * incompatible column never fails table creation.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createNameTrigramIndex(MagicTableIndexRun $run): void {
		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$run->tableName}_name_trgm_idx ON {$run->fullTableName} USING GIN (_name gin_trgm_ops)"
			);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped baseline _name trgm index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createNameTrigramIndex()

	/**
	 * Create the composite (_deleted, _owner) index on MySQL/MariaDB.
	 *
	 * MySQL/MariaDB have no partial indexes, so the "WHERE _owner = ? AND
	 * _deleted IS NULL" access pattern gets the closest composite index.
	 * `CREATE INDEX IF NOT EXISTS` is not portable across older MySQL, so a
	 * duplicate-index error is treated as a no-op.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createMySqlDeletedOwnerIndex(MagicTableIndexRun $run): void {
		try {
			$this->db->executeStatement(
				"CREATE INDEX {$run->tableName}_deleted_owner_idx ON {$run->fullTableName} (_deleted, _owner)"
			);
		} catch (\Exception $e) {
			// Index already exists (no IF NOT EXISTS on MySQL): ignore.
			$this->logger->debug(
				message: '[MagicMapper] Skipped _deleted/_owner index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createMySqlDeletedOwnerIndex()

	/**
	 * Create the indexes one property asks for: relation, array GIN, facet and searchable.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 */
	private function createPropertyIndexes(MagicTableIndexRun $run, array $propertyConfig): void {
		if ($this->isSingleRelation(propertyConfig: $propertyConfig) === true
			&& $this->tryCreateColumnIndex(run: $run, suffix: 'rel_idx') === true
		) {
			$run->relationIndexes[] = $run->column;
		}

		if ($this->wantsArrayGinIndex(run: $run, propertyConfig: $propertyConfig) === true
			&& $this->tryCreateColumnIndex(run: $run, suffix: 'arr_gin_idx') === true
		) {
			$run->relationIndexes[] = $run->column . ' (GIN)';
		}

		$this->createOptInIndexes(run: $run, propertyConfig: $propertyConfig);
	}//end createPropertyIndexes()

	/**
	 * Create the indexes a property opts into with `facetable` and `searchable`.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 */
	private function createOptInIndexes(MagicTableIndexRun $run, array $propertyConfig): void {
		$this->createBtreeOptInIndexes(run: $run, propertyConfig: $propertyConfig);

		if (($propertyConfig['searchable'] ?? false) === true) {
			$this->createSearchIndexes(run: $run);
		}

		$this->createLowerOrderingIndex(run: $run, propertyConfig: $propertyConfig);
	}//end createOptInIndexes()

	/**
	 * Create the btree indexes a property opts into with `facetable` and `indexed`.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 */
	private function createBtreeOptInIndexes(MagicTableIndexRun $run, array $propertyConfig): void {
		if (($propertyConfig['facetable'] ?? false) === true
			&& $this->tryCreateColumnIndex(run: $run, suffix: 'facet_idx') === true
		) {
			$run->facetIndexes[] = $run->column;
		}

		// `indexed` asks for the same btree index without the facet; a facet's
		// index already serves it, so a property that is both gets one index
		// (modelling-property-index-switch D-1).
		if ($this->wantsSortIndex(propertyConfig: $propertyConfig) === true
			&& $this->tryCreateColumnIndex(run: $run, suffix: self::SORT_SUFFIX) === true
		) {
			$run->sortIndexes[] = $run->column;
		}
	}//end createBtreeOptInIndexes()

	/**
	 * Create a searchable property's indexes: the trigram index where pg_trgm is available, and on
	 * PostgreSQL the accent-folded trigram index where it can be built.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass, positioned on the property's column.
	 *
	 * @return void
	 */
	private function createSearchIndexes(MagicTableIndexRun $run): void {
		if ($this->trgm->available() === true) {
			$this->createSearchableIndex(run: $run);
		}

		if ($run->isPostgres === true && $this->foldedIndexesPossible() === true) {
			$this->createFoldedTrigramIndex(
				run: $run,
				name: $run->columnIndexName(suffix: self::FOLDED_TRIGRAM_SUFFIX),
				quotedColumn: $run->quotedColumn
			);
		}
	}//end createSearchIndexes()

	/**
	 * Create a `lower()` expression index for an indexed text column on PostgreSQL.
	 *
	 * A text property orders case-insensitively
	 * (MagicSearchHandler::buildPropertySortExpression), so a string column that
	 * already carries an index (because it is facetable or searchable) gets a
	 * matching `lower()` btree index, keeping that order indexable. MySQL/MariaDB
	 * get none: the task scopes the expression index to PostgreSQL (REQ-CIO-001).
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
	 */
	private function createLowerOrderingIndex(MagicTableIndexRun $run, array $propertyConfig): void {
		if ($this->wantsLowerIndex(run: $run, propertyConfig: $propertyConfig) === false) {
			return;
		}

		$index = $run->columnIndexName(suffix: 'lower_idx');
		try {
			$this->db->executeStatement("CREATE INDEX IF NOT EXISTS {$index} ON {$run->fullTableName} (LOWER(CAST({$run->quotedColumn} AS TEXT)))");
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped lower() ordering index',
				context: ['tableName' => $run->tableName, 'column' => $run->column, 'error' => $e->getMessage()]
			);
		}
	}//end createLowerOrderingIndex()

	/**
	 * Whether a property is a text property: a `string` that is not a date.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private function isTextProperty(array $propertyConfig): bool {
		return ($propertyConfig['type'] ?? 'string') === 'string'
			&& in_array($propertyConfig['format'] ?? null, ['date', 'date-time'], true) === false;
	}//end isTextProperty()

	/**
	 * Whether a property is a single object reference that relates objects.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectHandling::relates() is a pure enum-style helper
	 */
	private function isSingleRelation(array $propertyConfig): bool {
		$handling = ($propertyConfig['objectConfiguration'] ?? [])['handling'] ?? null;

		return ($propertyConfig['type'] ?? 'string') === 'object'
			&& isset($propertyConfig['$ref']) === true
			&& ObjectHandling::relates($handling) === true;
	}//end isSingleRelation()

	/**
	 * Whether a property is an array of references (or an inversedBy relation)
	 * on PostgreSQL, which gets a GIN index.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private function wantsArrayGinIndex(MagicTableIndexRun $run, array $propertyConfig): bool {
		if (($propertyConfig['type'] ?? 'string') !== 'array' || $run->isPostgres === false) {
			return false;
		}

		$items = $propertyConfig['items'] ?? [];

		return ($items['$ref'] ?? null) !== null
			|| ($items['inversedBy'] ?? ($propertyConfig['inversedBy'] ?? null)) !== null;
	}//end wantsArrayGinIndex()

	/**
	 * Create an index on the current property column, tolerating an index that
	 * already exists or a column type the index does not support.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass, positioned on the column.
	 * @param string             $suffix The index kind; a `gin` kind is created with USING GIN.
	 *
	 * @return bool Whether the index statement succeeded.
	 */
	private function tryCreateColumnIndex(MagicTableIndexRun $run, string $suffix): bool {
		$using = '';
		if (str_contains($suffix, 'gin') === true) {
			$using = 'USING GIN ';
		}

		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$run->columnIndexName(suffix: $suffix)} ON {$run->fullTableName} {$using}({$run->quotedColumn})"
			);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}//end tryCreateColumnIndex()

	/**
	 * Whether a property asks for the `indexed` btree index of its own: it is
	 * indexed and not a facet, whose index already serves it.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 */
	private function wantsSortIndex(array $propertyConfig): bool {
		return ($propertyConfig['indexed'] ?? false) === true && ($propertyConfig['facetable'] ?? false) !== true;
	}//end wantsSortIndex()

	/**
	 * Whether a text column on PostgreSQL carries an index whose order the
	 * `lower()` index keeps: facetable, indexed, or searchable with pg_trgm.
	 *
	 * @param MagicTableIndexRun $run            The pass, which knows the platform.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private function wantsLowerIndex(MagicTableIndexRun $run, array $propertyConfig): bool {
		if ($run->isPostgres === false || $this->isTextProperty(propertyConfig: $propertyConfig) === false) {
			return false;
		}

		return $this->hasLowerIndexFlag(propertyConfig: $propertyConfig);
	}//end wantsLowerIndex()

	/**
	 * Whether a property is facetable, indexed, or searchable with pg_trgm available.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private function hasLowerIndexFlag(array $propertyConfig): bool {
		return ($propertyConfig['facetable'] ?? false) === true
			|| ($propertyConfig['indexed'] ?? false) === true
			|| (($propertyConfig['searchable'] ?? false) === true && $this->trgm->available() === true);
	}//end hasLowerIndexFlag()

	/**
	 * Drop the convention-named property indexes no property flag asks for
	 * any more (modelling-property-index-switch D-2). Only an index named
	 * `{table}_{column}_{kind}` for a column of this schema and a droppable
	 * kind is touched; a hand-made index, a base index and an index on a
	 * column the schema no longer has all stay. A failed drop is logged and
	 * the pass goes on. An identity index the schema's identity no longer
	 * asks for is dropped the same way (modelling-composite-identity).
	 *
	 * @param MagicTableIndexRun $run      The pass, on the table.
	 * @param Schema             $schema   The schema whose properties ask for indexes.
	 * @param array<int, string> $existing The index names on the table.
	 *
	 * @return array<int, string> The names dropped.
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 */
	public function dropUnasked(MagicTableIndexRun $run, Schema $schema, array $existing): array {
		$run->isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		$identity = new MagicTableIdentityIndex(db: $this->db, logger: $this->logger);
		$names = array_merge(
			array_values(array_intersect($existing, $this->unasked(run: $run, schema: $schema))),
			$identity->stale(tableName: $run->tableName, schema: $schema, existing: $existing)
		);

		return array_values(array_filter($names, fn (string $name): bool => $this->dropIndex(run: $run, name: $name)));
	}//end dropUnasked()

	/**
	 * Drop one index; a failed drop is logged.
	 *
	 * @param MagicTableIndexRun $run  The pass, on the table.
	 * @param string             $name The index name.
	 *
	 * @return bool Whether it was dropped.
	 */
	private function dropIndex(MagicTableIndexRun $run, string $name): bool {
		try {
			$this->db->executeStatement(self::dropSql(run: $run, name: $name));
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Could not drop an index no property asks for',
				context: ['tableName' => $run->tableName, 'index' => $name, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end dropIndex()

	/**
	 * The statement that drops an index on the run's platform.
	 *
	 * @param MagicTableIndexRun $run  The pass, which knows the platform and the table.
	 * @param string             $name The index name.
	 *
	 * @return string The DROP INDEX statement.
	 */
	private static function dropSql(MagicTableIndexRun $run, string $name): string {
		if ($run->isPostgres === true) {
			return "DROP INDEX IF EXISTS {$name}";
		}

		return "DROP INDEX {$name} ON {$run->fullTableName}";
	}//end dropSql()

	/**
	 * The property flag each convention-named index kind serves, and its kind.
	 *
	 * @var array<string, array{kind: string, flag: string|null}>
	 */
	private const DESCRIBED_SUFFIXES = [
		'rel_idx' => ['kind' => 'btree', 'flag' => 'relation'],
		'arr_gin_idx' => ['kind' => 'gin', 'flag' => 'relation'],
		'facet_idx' => ['kind' => 'btree', 'flag' => 'facetable'],
		self::SORT_SUFFIX => ['kind' => 'btree', 'flag' => 'indexed'],
		'lower_idx' => ['kind' => 'btree', 'flag' => null],
		'trgm_idx' => ['kind' => 'trigram', 'flag' => 'searchable'],
		self::FOLDED_TRIGRAM_SUFFIX => ['kind' => 'trigram', 'flag' => 'searchable'],
		self::EQUALITY_SUFFIX => ['kind' => 'equality', 'flag' => 'required'],
	];

	/**
	 * Every index on the table, with the property and flag that asked for it
	 * (modelling-property-index-switch D-4).
	 *
	 * A convention-named index on a column of this schema names its property,
	 * column, kind and flag. Any other index (a base index, a hand-made one, or
	 * one on a column the schema no longer has) is listed with kind `other`
	 * and no property or flag, so the list shows everything the table carries.
	 *
	 * @param MagicTableIndexRun $run      The pass, on the table.
	 * @param Schema             $schema   The schema whose properties ask for indexes.
	 * @param array<int, string> $existing The index names on the table.
	 *
	 * @return array<int, array{name: string, property: string|null, column: string|null, kind: string, flag: string|null}> By name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-property-can-ask-for-an-index-without-being-a-facet
	 */
	public function describe(MagicTableIndexRun $run, Schema $schema, array $existing): array {
		$known   = $this->knownIndexes(run: $run, schema: $schema);
		$indexes = [];
		foreach (array_values(array_unique($existing)) as $name) {
			$indexes[] = ['name' => $name] + ($known[$name] ?? ['property' => null, 'column' => null, 'kind' => 'other', 'flag' => null]);
		}

		usort($indexes, static fn (array $one, array $two): int => strcmp($one['name'], $two['name']));

		return $indexes;
	}//end describe()

	/**
	 * Every convention-named index the schema's properties could carry, described by name.
	 *
	 * @param MagicTableIndexRun $run    The pass, on the table.
	 * @param Schema             $schema The schema.
	 *
	 * @return array<string, array{property: string, column: string, kind: string, flag: string|null}>
	 */
	private function knownIndexes(MagicTableIndexRun $run, Schema $schema): array {
		$known = [];
		foreach (self::definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$lowerFlag   = self::lowerIndexFlag(propertyConfig: $propertyConfig);
			$owner       = ['property' => (string)$propertyName, 'column' => $run->column, 'lowerFlag' => $lowerFlag];
			foreach (self::DESCRIBED_SUFFIXES as $suffix => $described) {
				$known[$run->columnIndexName(suffix: $suffix)] = self::describedIndex(owner: $owner, described: $described);
			}
		}

		return $known;
	}//end knownIndexes()

	/**
	 * The description of one convention-named index of a property.
	 *
	 * @param array{property: string, column: string, lowerFlag: string|null} $owner     The property and its column.
	 * @param array{kind: string, flag: string|null}                          $described The index kind and the flag it serves.
	 *
	 * @return array{property: string, column: string, kind: string, flag: string|null}
	 */
	private static function describedIndex(array $owner, array $described): array {
		return [
			'property' => $owner['property'],
			'column' => $owner['column'],
			'kind' => $described['kind'],
			'flag' => ($described['flag'] ?? $owner['lowerFlag']),
		];
	}//end describedIndex()

	/**
	 * The flag a `lower()` index serves: the first of facetable, indexed and searchable the property sets.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return string|null The flag, or null when none is set any more.
	 */
	private static function lowerIndexFlag(array $propertyConfig): ?string {
		foreach (['facetable', 'indexed', 'searchable'] as $flag) {
			if (($propertyConfig[$flag] ?? false) === true) {
				return $flag;
			}
		}

		return null;
	}//end lowerIndexFlag()

	/**
	 * The convention-named property index names no property asks for; the caller keeps those that exist.
	 *
	 * @param MagicTableIndexRun $run    The pass, on the table.
	 * @param Schema             $schema The schema.
	 *
	 * @return array<int, string> The names that may be dropped.
	 */
	private function unasked(MagicTableIndexRun $run, Schema $schema): array {
		$candidates = [];
		// `{table}_name_lower_idx` is a base index of every PostgreSQL table, so it is always kept.
		$kept = ["{$run->tableName}_name_lower_idx"];
		foreach (self::definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$candidates  = array_merge($candidates, self::droppableNames(run: $run));
			$kept        = array_merge($kept, $this->askedFor(run: $run, propertyConfig: $propertyConfig));
			if (self::wantsEqualityIndex(schema: $schema, propertyName: (string)$propertyName, propertyConfig: $propertyConfig) === true) {
				$kept[] = $run->columnIndexName(suffix: self::EQUALITY_SUFFIX);
			}
		}

		return array_values(array_diff($candidates, $kept));
	}//end unasked()

	/**
	 * The names of the droppable convention-named indexes of the run's current column.
	 *
	 * @param MagicTableIndexRun $run The pass, positioned on the property's column.
	 *
	 * @return array<int, string> The index names.
	 */
	private static function droppableNames(MagicTableIndexRun $run): array {
		return array_map(static fn (string $suffix): string => $run->columnIndexName(suffix: $suffix), self::DROPPABLE_SUFFIXES);
	}//end droppableNames()

	/**
	 * The convention-named indexes one property asks for, by its flags.
	 *
	 * @param MagicTableIndexRun $run            The pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return array<int, string> The index names.
	 */
	private function askedFor(MagicTableIndexRun $run, array $propertyConfig): array {
		$asks = [
			'rel_idx' => $this->isSingleRelation(propertyConfig: $propertyConfig),
			'facet_idx' => ($propertyConfig['facetable'] ?? false) === true,
			self::SORT_SUFFIX => $this->wantsSortIndex(propertyConfig: $propertyConfig),
			'lower_idx' => $this->wantsLowerIndex(run: $run, propertyConfig: $propertyConfig),
		];

		return array_map(
			static fn (string $suffix): string => $run->columnIndexName(suffix: $suffix),
			array_keys(array_filter($asks, static fn (bool $asked): bool => $asked === true))
		);
	}//end askedFor()

	/**
	 * Create the pg_trgm GIN index of a `searchable` property column.
	 *
	 * A column type gin_trgm_ops does not support (a non-string property marked
	 * searchable) or an existing index is logged as a warning; table creation
	 * and sync continue.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass, positioned on the column.
	 *
	 * @return void
	 */
	private function createSearchableIndex(MagicTableIndexRun $run): void {
		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$run->columnIndexName(suffix: 'trgm_idx')} ON {$run->fullTableName} USING GIN ({$run->quotedColumn} gin_trgm_ops)"
			);
			$run->searchableIndexes[] = $run->column;
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Skipped searchable trgm index (incompatible column or already present)',
				context: ['tableName' => $run->tableName, 'column' => $run->column, 'error' => $e->getMessage()]
			);
		}
	}//end createSearchableIndex()
}//end class

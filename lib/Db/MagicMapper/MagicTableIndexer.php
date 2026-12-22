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
use OCA\OpenRegister\Db\Schema;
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
	 * The suffix of the equality index a required scalar property gets by default.
	 */
	public const EQUALITY_SUFFIX = 'eq_idx';

	/**
	 * The suffix of a trigram index on the folded text of a column.
	 */
	public const FOLDED_TRIGRAM_SUFFIX = 'foldgin_idx';

	/**
	 * Creates the PostgreSQL-only indexes.
	 *
	 * @var MagicPostgresIndexes
	 */
	private readonly MagicPostgresIndexes $postgres;

	/**
	 * Creates the equality, composite and MySQL owner indexes.
	 *
	 * @var MagicPlainIndexes
	 */
	private readonly MagicPlainIndexes $plain;

	/**
	 * Drops the property indexes nothing asks for.
	 *
	 * @var MagicIndexDropper
	 */
	private readonly MagicIndexDropper $dropper;

	/**
	 * Reads which indexes a schema and its property definitions ask for.
	 *
	 * @var MagicIndexDeclarations
	 */
	private readonly MagicIndexDeclarations $declarations;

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
		?string $textSearchConfig = null,
	) {
		$this->postgres = new MagicPostgresIndexes(
			db: $db,
			logger: $logger,
			trgm: $trgm,
			unaccent: $unaccent,
			textSearchConfig: $textSearchConfig
		);
		$this->plain        = new MagicPlainIndexes(db: $db, logger: $logger);
		$this->dropper      = new MagicIndexDropper(db: $db, logger: $logger, trgm: $trgm);
		$this->declarations = new MagicIndexDeclarations();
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
			$run->identityIndex = $this->plain->createIdentityIndex(run: $run, schema: $schema);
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
			$this->postgres->create(run: $run);
			return;
		}

		$this->plain->createMySqlDeletedOwnerIndex(run: $run);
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
		foreach ($this->declarations->definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$run->quotedColumn = $this->plain->quotedColumn(run: $run);
			$this->createPropertyIndexes(run: $run, propertyConfig: $propertyConfig);
			if ($this->declarations->wantsEqualityIndex(schema: $schema, propertyName: (string)$propertyName, propertyConfig: $propertyConfig) === true) {
				$this->plain->createEqualityIndex(run: $run, isText: $this->declarations->isTextProperty(propertyConfig: $propertyConfig));
			}
		}
	}//end createSchemaIndexes()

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
		foreach ($this->declarations->compositeIndexColumns(schema: $schema) as $properties) {
			$columns = array_map(fn (string $name): string => $this->sanitizeColumnName(name: $name), $properties);
			$this->plain->createCompositeIndex(run: $run, columns: $columns);
		}
	}//end createCompositeIndexes()

	/**
	 * Create the indexes one property asks for: relation, array GIN, facet and searchable.
	 *
	 * @param MagicTableIndexRun $run            The index-creation pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return void
	 */
	private function createPropertyIndexes(MagicTableIndexRun $run, array $propertyConfig): void {
		if ($this->declarations->isSingleRelation(propertyConfig: $propertyConfig) === true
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
		if ($this->declarations->wantsSortIndex(propertyConfig: $propertyConfig) === true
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

		if ($run->isPostgres === true && $this->postgres->foldedIndexesPossible() === true) {
			$this->postgres->createFoldedTrigramIndex(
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
	 * (the search handler's property sort expression), so a string column that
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
		if ($this->dropper->wantsLowerIndex(run: $run, propertyConfig: $propertyConfig) === false) {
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
	 * Drop the convention-named property indexes no property flag asks for any more
	 * (modelling-property-index-switch D-2); see {@see MagicIndexDropper}.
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
		return $this->dropper->dropUnasked(run: $run, schema: $schema, existing: $existing);
	}//end dropUnasked()

	/**
	 * Every index on the table, with the property and flag that asked for it
	 * (modelling-property-index-switch D-4); see {@see MagicIndexDescriber}.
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
		return (new MagicIndexDescriber())->describe(run: $run, schema: $schema, existing: $existing);
	}//end describe()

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

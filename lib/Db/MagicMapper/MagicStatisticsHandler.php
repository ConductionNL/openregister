<?php

/**
 * MagicMapper Statistics Handler
 *
 * This handler provides statistics and chart data capabilities for dynamic
 * schema-based tables. It implements aggregation functionality including
 * object counts, register/schema chart data, and grouped statistics
 * optimized for schema-specific table structures.
 *
 * KEY RESPONSIBILITIES:
 * - Object statistics across all magic tables (total, size, deleted, locked)
 * - Per-schema grouped statistics for batch operations
 * - Register chart data aggregation (labels + series)
 * - Schema chart data aggregation (labels + series)
 * - Register/schema pair discovery from database table names
 * - Row-to-ObjectEntity conversion for magic table rows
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
 * @since 2.0.0 Initial implementation for MagicMapper statistics capabilities
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\DateTimeNormalizerInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaTypeConverterInterface;
use OCP\DB\IPreparedStatement;

/**
 * Statistics and chart data handler for MagicMapper dynamic tables
 *
 * This class provides statistics aggregation and chart data generation
 * for schema-specific dynamic tables, offering register/schema-level
 * counting and visualization data.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * Statistics methods from MagicMapper retain inherent query complexity.
 */
class MagicStatisticsHandler {
	use MagicColumnNameTrait;

	/**
	 * Per-request memo of the magic-table list from information_schema.
	 *
	 * `getStatistics()` is called once per register on a registers-list page and
	 * each call re-ran the information_schema catalog scan; caching it for the
	 * request collapses O(registers) scans to one (consolidate-request-scoped-cache).
	 * Null until first populated; only successful scans are cached.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $magicTablesCache = null;

	/**
	 * The register/schema pairs parsed from magicTablesCache, and the same pairs by register id.
	 *
	 * Derived from the table list and cleared with it. A dashboard asks for the
	 * pairs once per register and once per schema; on an instance with hundreds
	 * of tables, parsing every table name again for each ask and then testing
	 * every pair against a one-register filter cost ~110 ms of a single
	 * GET /api/dashboard.
	 *
	 * @var array{tables: array, pairs: array, byRegister: array<int, array>}|null
	 */
	private ?array $pairIndex = null;

	/**
	 * Object counts per register/schema pair, kept only inside rememberPairCounts().
	 *
	 * Null outside that window, so a count after a write in the same request is never stale.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $pairCountMemo = null;

	/**
	 * Finds the walk's tables without rows (one probe per table inside a window).
	 *
	 * @var EmptyTables
	 */
	private EmptyTables $emptyTables;

	/**
	 * Registers already fetched this request, keyed by id.
	 *
	 * @var array<int, Register>
	 */
	private array $registerCache = [];

	/**
	 * Schemas already fetched this request, keyed by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $schemaCache = [];

	/**
	 * Metadata column prefix used in magic mapper tables
	 *
	 * @var string
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * Metadata fields already noted as skipped in this process, by field.
	 *
	 * @var array<string, true>
	 */
	private static array $skippedFields = [];

	/**
	 * Tells metadata columns from underscore-named property columns.
	 *
	 * @var MagicMetadataColumn
	 */
	private MagicMetadataColumn $columnRoles;

	/**
	 * Callable for counting objects in a register-schema table.
	 *
	 * Set via setCountCallback() after construction to avoid circular dependency.
	 *
	 * @var callable|null
	 */
	private $countCallback = null;

	/**
	 * Callable counting many register-schema tables at once (see MagicMapper::countManyIn()).
	 *
	 * @var callable|null
	 */
	private $batchCountCallback = null;

	/**
	 * Constructor for MagicStatisticsHandler
	 *
	 * @param MagicTableSql                $sql                 The connection used for table discovery, the table prefix and the logger
	 * @param SchemaCatalogInterface       $catalog             The register and schema mappers for lookups
	 * @param DateTimeNormalizerInterface  $dateTimeNormalizer  Normaliser for user-supplied datetime values
	 * @param SchemaTypeConverterInterface $schemaTypeConverter Schema-driven type converter for row values
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly SchemaCatalogInterface $catalog,
		private readonly DateTimeNormalizerInterface $dateTimeNormalizer,
		private readonly SchemaTypeConverterInterface $schemaTypeConverter,
	) {
		$this->columnRoles = new MagicMetadataColumn();
		$this->emptyTables = new EmptyTables(db: $sql->db);
	}//end __construct()

	/**
	 * Set the callback for counting objects in a register-schema table.
	 *
	 * This uses setter injection to avoid circular constructor dependency
	 * (MagicMapper → handler → MagicMapper).
	 *
	 * @param callable $callback Callback accepting (array $query, Register $register, Schema $schema): int
	 *
	 * @return void
	 */
	public function setCountCallback(callable $callback): void {
		$this->countCallback = $callback;
	}//end setCountCallback()

	/**
	 * Set the callback that counts many register-schema tables in one go.
	 *
	 * @param callable $callback Callback accepting (array<string, RegisterSchema> $tables): array<string, int>;
	 *                           a key it leaves out is counted on its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	public function setBatchCountCallback(callable $callback): void {
		$this->batchCountCallback = $callback;
	}//end setBatchCountCallback()

	/**
	 * Count the pairs a walk is about to count, together, before the walk.
	 *
	 * Pairs whose count the window already holds under the key, or whose
	 * register or schema cannot be read, are left out; so is every pair when
	 * fewer than two remain or no batch callback is set. A pair missing from
	 * the answer is counted on its own by the walk, as before.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs  Register and schema ids.
	 * @param string                            $prefix Memo key prefix of the walk ('' totals, 'chart:' charts).
	 *
	 * @return array<string, int> Counts by "<prefix><register>:<schema>".
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	private function prefetchCounts(array $pairs, string $prefix): array {
		if ($this->batchCountCallback === null) {
			return [];
		}

		$tables = $this->prefetchTables(pairs: $pairs, prefix: $prefix);
		if (count($tables) < 2) {
			return [];
		}

		try {
			return ($this->batchCountCallback)($tables);
		} catch (Exception $e) {
			return [];
		}
	}//end prefetchCounts()

	/**
	 * The tables of the pairs a walk still has to count, keyed as prefetchCounts() answers.
	 *
	 * A pair the window already holds under its key, or whose register or schema
	 * cannot be read, is left out.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs  Register and schema ids.
	 * @param string                            $prefix Memo key prefix of the walk.
	 *
	 * @return array<string, RegisterSchema> The tables by "<prefix><register>:<schema>".
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	private function prefetchTables(array $pairs, string $prefix): array {
		$tables = [];
		foreach ($pairs as $ids) {
			$key = $prefix.$ids[0].':'.$ids[1];
			if (isset($tables[$key]) === true || isset($this->pairCountMemo[$key]) === true) {
				continue;
			}

			$table = $this->pairTable(ids: $ids);
			if ($table !== null) {
				$tables[$key] = $table;
			}
		}

		return $tables;
	}//end prefetchTables()

	/**
	 * One pair's register and schema through the request cache, or null when either cannot be read.
	 *
	 * @param array{0: int, 1: int} $ids The register id and the schema id.
	 *
	 * @return RegisterSchema|null
	 */
	private function pairTable(array $ids): ?RegisterSchema {
		try {
			return new RegisterSchema(register: $this->findRegisterCached(registerId: $ids[0]), schema: $this->findSchemaCached(schemaId: $ids[1]));
		} catch (Exception $e) {
			return null;
		}
	}//end pairTable()

	/**
	 * Run read-only statistics work that counts each register/schema pair at most once.
	 *
	 * A dashboard asks getStatistics() for the totals, for every register and for
	 * every schema, and each of those walks the same pairs, so every table was
	 * counted two or three times per call. Inside this window a pair's count is
	 * kept and reused; the window ends with $work, so counts never outlive it.
	 * Nested calls share the outer window.
	 *
	 * @param callable(): T $work Read-only work; it must not write objects.
	 *
	 * @return T What $work returns.
	 *
	 * @template T
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function rememberPairCounts(callable $work): mixed {
		if ($this->pairCountMemo !== null) {
			return $work();
		}

		$this->pairCountMemo = [];
		$this->emptyTables->remember();
		try {
			return $work();
		} finally {
			$this->pairCountMemo = null;
			$this->emptyTables->forget();
		}
	}//end rememberPairCounts()

	/**
	 * Forget the memoised magic-table list.
	 *
	 * The magicTablesCache memo answers "which magic tables exist" and nothing used to
	 * clear it. MagicMapper invalidates its own two table memos the moment it
	 * creates a table; this third memo of the same fact was left behind, so a
	 * register whose table was created after the first statistics call in the
	 * same request counted zero objects while its table sat there holding them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function forgetMagicTableList(): void {
		$this->magicTablesCache = null;
		$this->pairIndex = null;
	}//end forgetMagicTableList()

	/**
	 * Find a Register, reusing the entity within this request.
	 *
	 * Statistics walk every register/schema pair, and a caller that wants stats for N
	 * registers calls getStatistics() N times — so the SAME register and schema rows were
	 * re-fetched from the database over and over. On a dev instance with 76 registers and
	 * 1,231 schemas that was ~2,500 redundant SELECTs to render one list.
	 *
	 * Registers and schemas do not change mid-request, so hold on to them.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return Register The register entity.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	private function findRegisterCached(int $registerId): Register {
		if (isset($this->registerCache[$registerId]) === false) {
			$this->registerCache[$registerId] = $this->catalog->registers()->find(
				$registerId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->registerCache[$registerId];
	}//end findRegisterCached()

	/**
	 * Load the registers of the given pairs that are not cached yet, in one query.
	 *
	 * Before, findRegisterCached() read them one by one (one query per register
	 * of a pair walk). The rows are those find() returns with RBAC and multi-tenancy
	 * off; a register the bulk read misses is still read on its own later.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function preloadRegisters(array $pairs): void {
		$missing = $this->uncachedRegisterIds(pairs: $pairs);
		if (count($missing) < 2) {
			return;
		}

		try {
			foreach ($this->catalog->registers()->findMultipleOptimized(array_values($missing)) as $id => $register) {
				$this->registerCache[(int) $id] = $register;
			}
		} catch (Exception $e) {
			// Each register is then read on its own, as before.
			return;
		}
	}//end preloadRegisters()

	/**
	 * The register ids of the pairs that are not in the request cache yet.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return array<int, int> The ids, keyed by themselves.
	 */
	private function uncachedRegisterIds(array $pairs): array {
		$missing = [];
		foreach ($pairs as $pair) {
			$registerId = (int) $pair['registerId'];
			if (isset($this->registerCache[$registerId]) === false) {
				$missing[$registerId] = $registerId;
			}
		}

		return $missing;
	}//end uncachedRegisterIds()

	/**
	 * Read the schemas of the given pairs in one query.
	 *
	 * A walk over every pair otherwise reads each schema on its own (43 single
	 * reads on the bundled registers, ~12 ms of GET /api/dashboard). A schema the
	 * bulk read misses is read on its own, and a failed bulk read leaves every
	 * schema to its own read.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register-schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function preloadSchemas(array $pairs): void {
		try {
			$this->catalog->schemas()->preloadUnfiltered(ids: array_values(array_unique(array_map('intval', array_column($pairs, 'schemaId')))));
		} catch (Exception $e) {
			$this->sql->logger->debug(message: '[MagicStatisticsHandler] Schema bulk read failed: '.$e->getMessage());
		}
	}//end preloadSchemas()

	/**
	 * Find a Schema, reusing the entity within this request.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return Schema The schema entity.
	 *
	 * @see self::findRegisterCached() for why this cache exists.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	private function findSchemaCached(int $schemaId): Schema {
		if (isset($this->schemaCache[$schemaId]) === false) {
			$this->schemaCache[$schemaId] = $this->catalog->schemas()->find(
				$schemaId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->schemaCache[$schemaId];
	}//end findSchemaCached()

	/**
	 * Count all objects in a register-schema table via the injected callback.
	 *
	 * The callback is always asked with an empty query.
	 *
	 * @param Register $register Register context
	 * @param Schema   $schema   Schema context
	 *
	 * @return int Object count
	 */
	private function countObjectsInRegisterSchemaTable(Register $register, Schema $schema): int {
		if ($this->countCallback === null) {
			$this->sql->logger->warning(
				message: '[MagicStatisticsHandler] Count callback not set, returning 0',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return 0;
		}

		return ($this->countCallback)([], $register, $schema);
	}//end countObjectsInRegisterSchemaTable()

	/**
	 * The magic tables this request already listed from the database catalogue,
	 * without listing them (an empty list before the first pair walk).
	 *
	 * Each name exists: the list is what information_schema answered. The count
	 * callback hands it to the mapper, so counting a listed table does not ask
	 * information_schema again whether it exists.
	 *
	 * @return array<int, string> Table names without the prefix.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function listedMagicTables(): array {
		return ($this->magicTablesCache ?? []);
	}//end listedMagicTables()

	/**
	 * Get all magic mapper table names from the database.
	 *
	 * Queries information_schema to discover all tables matching the
	 * openregister_table_* naming pattern.
	 *
	 * @return string[] Array of table names (without oc_ prefix)
	 *
	 * @psalm-return list<string>
	 */
	private function getAllMagicMapperTables(): array {
		if ($this->magicTablesCache !== null) {
			return $this->magicTablesCache;
		}

		try {
			$this->magicTablesCache = $this->scanMagicMapperTables();
		} catch (Exception $e) {
			$this->sql->logger->error(
				message: '[MagicStatisticsHandler] Failed to get magic mapper tables',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return [];
		}

		return $this->magicTablesCache;
	}//end getAllMagicMapperTables()

	/**
	 * Read the magic mapper table names from information_schema.
	 *
	 * @return string[] Table names without the table prefix
	 *
	 * @psalm-return list<string>
	 *
	 * @throws Exception When the catalog cannot be read.
	 */
	private function scanMagicMapperTables(): array {
		$stmt = $this->sql->db->prepare($this->magicTablesSql());
		$stmt->execute();
		$tables = [];

		while (($row = $stmt->fetch()) !== false) {
			// The query builder adds the table prefix itself.
			$tables[] = (string)strstr($row['table_name'], 'openregister_table_');
		}

		return $tables;
	}//end scanMagicMapperTables()

	/**
	 * The information_schema query listing magic mapper tables on this platform.
	 *
	 * @param int|null $schemaId Only the tables of this schema (an integer, so safe to inline), or every magic table.
	 *
	 * @return string The SQL.
	 */
	private function magicTablesSql(?int $schemaId=null): string {
		$pattern  = self::tablePattern(schemaId: $schemaId);
		$platform = $this->sql->db->getDatabasePlatform()::class;
		if (stripos($platform, 'Sqlite') !== false) {
			// SQLite has no information_schema; it lists its tables in sqlite_master and
			// needs the escape character named. Without this branch every caller on SQLite
			// (the scheduled-notification sweep among them) saw no magic table at all.
			return "SELECT name AS table_name FROM sqlite_master
                        WHERE type = 'table'
                        AND name LIKE '" . $pattern . "' ESCAPE '\\'";
		}

		return self::catalogTablesSql(platform: $platform, pattern: $pattern);
	}//end magicTablesSql()

	/**
	 * The LIKE pattern for magic table names, of one schema or of all.
	 *
	 * `\_` is a literal underscore in LIKE on PostgreSQL and MySQL/MariaDB (SQLite: with ESCAPE).
	 *
	 * @param int|null $schemaId Only the tables of this schema, or every magic table.
	 *
	 * @return string
	 */
	private static function tablePattern(?int $schemaId): string {
		$pattern = '*PREFIX*openregister_table_%';
		if ($schemaId !== null) {
			$pattern .= '\\_' . $schemaId;
		}

		return $pattern;
	}//end tablePattern()

	/**
	 * The information_schema query for PostgreSQL or MySQL/MariaDB.
	 *
	 * @param string $platform The database platform class.
	 * @param string $pattern  The LIKE pattern.
	 *
	 * @return string The SQL.
	 */
	private static function catalogTablesSql(string $platform, string $pattern): string {
		if (stripos($platform, 'PostgreSQL') !== false) {
			return "SELECT table_name FROM information_schema.tables
                        WHERE table_schema = current_schema()
                        AND table_name LIKE '" . $pattern . "'";
		}

		return "SELECT table_name FROM information_schema.tables
                    WHERE table_schema = DATABASE()
                    AND table_name LIKE '" . $pattern . "'";
	}//end catalogTablesSql()

	/**
	 * The register/schema pairs whose magic table holds one schema.
	 *
	 * The catalog query asks only for the tables named after that schema
	 * (`openregister_table_<register>_<schemaId>`), so the database does the
	 * filtering; the name check here only drops LIKE look-alikes. A table list
	 * this request already read is reused instead of asking again.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}> The pairs, by register.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public function getRegisterSchemaPairsForSchema(int $schemaId): array {
		if ($this->magicTablesCache !== null) {
			return $this->cachedPairsOf(schemaId: $schemaId);
		}

		$stmt = $this->schemaTablesStatement(schemaId: $schemaId);
		if ($stmt === null) {
			return [];
		}

		return $this->schemaPairsOfRows(stmt: $stmt, schemaId: $schemaId);
	}//end getRegisterSchemaPairsForSchema()

	/**
	 * The pairs of one schema in the table list this request already read.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}>
	 */
	private function cachedPairsOf(int $schemaId): array {
		return array_values(
			array_filter(
				$this->pairIndex()['pairs'],
				static fn (array $pair): bool => $pair['schemaId'] === $schemaId
			)
		);
	}//end cachedPairsOf()

	/**
	 * The executed catalog query for one schema's tables, or null (logged) when it failed.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return IPreparedStatement|null
	 */
	private function schemaTablesStatement(int $schemaId): ?IPreparedStatement {
		try {
			$stmt = $this->sql->db->prepare($this->magicTablesSql(schemaId: $schemaId));
			$stmt->execute();
			return $stmt;
		} catch (Exception $e) {
			$this->sql->logger->error(
				message: '[MagicStatisticsHandler] Failed to get the magic tables of a schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaTablesStatement()

	/**
	 * The pairs of one schema in the table names a catalog query returned; LIKE look-alikes are dropped.
	 *
	 * @param IPreparedStatement $stmt     The executed catalog query, one `table_name` per row.
	 * @param int                $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}> The pairs, in row order.
	 */
	private function schemaPairsOfRows(IPreparedStatement $stmt, int $schemaId): array {
		$pairs = [];
		while (($row = $stmt->fetch()) !== false) {
			$name = (string)strstr((string)$row['table_name'], 'openregister_table_');
			if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $name, $matches) === 1 && (int)$matches[2] === $schemaId) {
				$pairs[] = ['registerId' => (int)$matches[1], 'schemaId' => $schemaId];
			}
		}

		return $pairs;
	}//end schemaPairsOfRows()

	/**
	 * Get all register/schema pairs that have magic tables in the database.
	 *
	 * Discovers magic tables from information_schema and extracts register/schema IDs
	 * from table names (oc_openregister_table_{registerId}_{schemaId}).
	 *
	 * @return array<array{registerId: int, schemaId: int}> Array of register/schema ID pairs
	 */
	public function getAllRegisterSchemaPairs(): array {
		return $this->pairIndex()['pairs'];
	}//end getAllRegisterSchemaPairs()

	/**
	 * The pairs of the current table list, parsed once per table list, with an index by register id.
	 *
	 * @return array{tables: array, pairs: array<array{registerId: int, schemaId: int}>, byRegister: array<int, array>} The table list,
	 *     its pairs, and the pairs by register id.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function pairIndex(): array {
		$tables = $this->getAllMagicMapperTables();
		if ($this->pairIndex !== null && $this->pairIndex['tables'] === $tables) {
			return $this->pairIndex;
		}

		$this->pairIndex = self::indexOf(tables: $tables);
		return $this->pairIndex;
	}//end pairIndex()

	/**
	 * A table list's register/schema pairs, and the same pairs by register id.
	 *
	 * @param array<int, string> $tables The magic table names, prefix stripped.
	 *
	 * @return array{tables: array, pairs: array<array{registerId: int, schemaId: int}>, byRegister: array<int, array>}
	 */
	private static function indexOf(array $tables): array {
		$pairs      = [];
		$byRegister = [];
		foreach ($tables as $tableName) {
			$pair = self::pairOf(tableName: $tableName);
			if ($pair !== null) {
				$pairs[] = $pair;
				$byRegister[$pair['registerId']][] = $pair;
			}
		}

		return ['tables' => $tables, 'pairs' => $pairs, 'byRegister' => $byRegister];
	}//end indexOf()

	/**
	 * The register and schema ids a magic table is named after, or null for another name.
	 *
	 * Table names are like "openregister_table_{registerId}_{schemaId}" (prefix already stripped).
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array{registerId: int, schemaId: int}|null
	 */
	private static function pairOf(string $tableName): ?array {
		if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName, $matches) !== 1) {
			return null;
		}

		return ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2]];
	}//end pairOf()

	/**
	 * Get statistics for objects across all magic tables.
	 *
	 * @param StatisticsScope $scope The registers and schemas to cover and the pairs to leave out; every table when omitted.
	 *
	 * @return int[] Statistics data
	 *
	 * @psalm-return array{total: int, size: int, invalid: int, deleted: int, locked: int}
	 *
	 */
	public function getStatistics(StatisticsScope $scope=new StatisticsScope()): array {
		$wanted = ['register' => $scope->registerId, 'schema' => $scope->schemaId];
		return $this->pairStatistics(filter: new StatisticsPairFilter(wanted: $wanted, exclude: $scope->exclude));
	}//end getStatistics()

	/**
	 * The object count over every register-schema pair the filter keeps.
	 *
	 * The registers and the schemas of every pair are read in one query each.
	 *
	 * @param StatisticsPairFilter $filter Which pairs count.
	 *
	 * @return array Statistics array with keys: total, size, invalid, deleted, locked.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	private function pairStatistics(StatisticsPairFilter $filter): array {
		$pairs = $this->candidatePairs(filter: $filter);
		$matching = $this->matchingIds(pairs: $pairs, filter: $filter);
		$total = ($this->rememberedTotal(pairs: $matching) ?? $this->countedTotal(pairs: $pairs, matching: $matching));

		return ['total' => $total, 'size' => 0, 'invalid' => 0, 'deleted' => 0, 'locked' => 0];
	}//end pairStatistics()

	/**
	 * The object count over the matching pairs, read from their tables.
	 *
	 * A table without rows counts 0 for every reader: no filtered count is built or run for it.
	 *
	 * @param array $pairs    The candidate pairs, for preloading their registers and schemas.
	 * @param array $matching The register and schema ids of the pairs that count.
	 *
	 * @return int
	 */
	private function countedTotal(array $pairs, array $matching): int {
		$this->preloadRegisters(pairs: $pairs);
		$this->preloadSchemas(pairs: $pairs);
		$prefetched = $this->walkPrefetch(matching: $matching, prefix: '');
		$total      = 0;
		foreach ($matching as $ids) {
			$total += $this->cachedPairCount(ids: $ids, prefetched: ($prefetched[$ids[0].':'.$ids[1]] ?? null));
		}

		return $total;
	}//end countedTotal()

	/**
	 * The ids of the pairs a filter keeps, in pair order.
	 *
	 * @param array<array{registerId: int|string, schemaId: int|string}> $pairs  The register/schema pairs.
	 * @param StatisticsPairFilter|RegisterSchemaFilter                 $filter Which pairs count.
	 *
	 * @return array<int, array{0: int, 1: int}> Register and schema ids.
	 */
	private function matchingIds(array $pairs, StatisticsPairFilter|RegisterSchemaFilter $filter): array {
		$matching = [];
		foreach ($pairs as $pair) {
			$ids = [(int)$pair['registerId'], (int)$pair['schemaId']];
			if ($filter->matches(ids: $ids) === true) {
				$matching[] = $ids;
			}
		}

		return $matching;
	}//end matchingIds()

	/**
	 * The counts a walk starts with: the tables with rows counted together, and 0 for every empty table.
	 *
	 * @param array<int, array{0: int, 1: int}> $matching The register and schema ids the walk counts.
	 * @param string                            $prefix   Memo key prefix of the walk ('' totals, 'chart:' charts).
	 *
	 * @return array<string, int> Counts by "<prefix><register>:<schema>".
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	private function walkPrefetch(array $matching, string $prefix): array {
		$empty = $this->emptyTables->ofPairs(pairs: $matching);
		$prefetched = $this->prefetchCounts(pairs: $this->emptyTables->idsWithRows(ids: $matching, empty: $empty), prefix: $prefix);
		foreach ($matching as $ids) {
			$key = $ids[0].':'.$ids[1];
			if (isset($empty[$key]) === true) {
				$prefetched[$prefix.$key] = 0;
			}
		}

		return $prefetched;
	}//end walkPrefetch()

	/**
	 * The total of pairs whose counts the rememberPairCounts() window already
	 * holds, or null when one of them is not held (or there is no window).
	 *
	 * The dashboard asks the totals, then every register and every schema: after
	 * the totals walk every later walk is answered here, without reading its
	 * registers and schemas again.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs The register and schema ids.
	 *
	 * @return int|null The sum of their remembered counts.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	private function rememberedTotal(array $pairs): ?int {
		if ($this->pairCountMemo === null) {
			return null;
		}

		$total = 0;
		foreach ($pairs as $ids) {
			$key = $ids[0].':'.$ids[1];
			if (array_key_exists($key, $this->pairCountMemo) === false) {
				return null;
			}

			$total += $this->pairCountMemo[$key];
		}

		return $total;
	}//end rememberedTotal()

	/**
	 * The pairs a filter can match: only its registers' pairs when it names registers, every pair otherwise.
	 *
	 * The filter still decides each pair; this only skips the pairs of other registers.
	 *
	 * @param StatisticsPairFilter $filter Which pairs count.
	 *
	 * @return array<array{registerId: int, schemaId: int}> The candidate pairs, in table-list order per register.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function candidatePairs(StatisticsPairFilter $filter): array {
		$index = $this->pairIndex();
		$registerIds = $filter->registerIds();
		if ($registerIds === null) {
			return $index['pairs'];
		}

		$pairs = [];
		foreach (array_unique($registerIds) as $registerId) {
			foreach (($index['byRegister'][$registerId] ?? []) as $pair) {
				$pairs[] = $pair;
			}
		}

		return $pairs;
	}//end candidatePairs()

	/**
	 * Count one pair's objects, reading its register and schema through the request cache.
	 *
	 * @param array{0: int, 1: int} $ids        The register id and the schema id.
	 * @param int|null              $prefetched The count made together with the walk's other pairs, if any.
	 *
	 * @return int The count; 0 when a read or the count fails (the table is skipped).
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	private function cachedPairCount(array $ids, ?int $prefetched = null): int {
		$key = $ids[0].':'.$ids[1];
		$count = ($this->pairCountMemo[$key] ?? $prefetched ?? $this->freshPairCount(ids: $ids));
		if ($this->pairCountMemo !== null) {
			$this->pairCountMemo[$key] = $count;
		}

		return $count;
	}//end cachedPairCount()

	/**
	 * Count one pair's objects now, reading its register and schema through the request cache.
	 *
	 * @param array{0: int, 1: int} $ids The register id and the schema id.
	 *
	 * @return int The count; 0 when a read or the count fails (the table is skipped).
	 */
	private function freshPairCount(array $ids): int {
		try {
			$register = $this->findRegisterCached(registerId: $ids[0]);
			$schema = $this->findSchemaCached(schemaId: $ids[1]);

			return $this->countObjectsInRegisterSchemaTable(register: $register, schema: $schema);
		} catch (Exception $e) {
			// Skip tables that can't be queried.
			return 0;
		}
	}//end freshPairCount()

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
	public function getStatisticsGroupedBySchema(array $schemaIds): array {
		if (empty($schemaIds) === true) {
			return [];
		}

		$statsMap = $this->emptySchemaStats(schemaIds: $schemaIds);

		// Iterate all register-schema pairs and accumulate counts per schema.
		foreach ($this->getAllRegisterSchemaPairs() as $pair) {
			$entry = $this->schemaPairCount(pair: $pair, schemaIds: $schemaIds);
			if ($entry !== null) {
				$statsMap[$entry['schemaId']]['total'] += $entry['count'];
			}
		}

		return $statsMap;
	}//end getStatisticsGroupedBySchema()

	/**
	 * Every requested schema with empty stats.
	 *
	 * @param int[] $schemaIds The requested schema ids.
	 *
	 * @return array<int, array{total: int, size: int}> Map of schemaId => zero statistics.
	 */
	private function emptySchemaStats(array $schemaIds): array {
		$statsMap = [];
		foreach ($schemaIds as $schemaId) {
			$statsMap[$schemaId] = ['total' => 0, 'size' => 0];
		}

		return $statsMap;
	}//end emptySchemaStats()

	/**
	 * Count a pair whose schema is one of the requested ones.
	 *
	 * @param array{registerId: int, schemaId: int} $pair      The register/schema pair.
	 * @param int[]                                 $schemaIds The requested schema ids, compared strictly.
	 *
	 * @return array{registerId: int, schemaId: int, register: Register, schema: Schema, count: int}|null Null for
	 *     another schema, or when a read or the count fails.
	 */
	private function schemaPairCount(array $pair, array $schemaIds): ?array {
		$ids = [(int)$pair['registerId'], (int)$pair['schemaId']];
		if (in_array($ids[1], $schemaIds, true) === false) {
			return null;
		}

		return $this->countedPair(ids: $ids);
	}//end schemaPairCount()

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
	public function getRegisterChartData(?int $registerId = null, ?int $schemaId = null): array {
		$counts = [];
		foreach ($this->countedPairs(filter: new RegisterSchemaFilter(registerId: $registerId, schemaId: $schemaId)) as $pair) {
			$name = $pair['register']->getTitle() ?? 'Register ' . $pair['registerId'];
			$counts[$name] = ($counts[$name] ?? 0) + $pair['count'];
		}

		return $this->chartOf(counts: $counts);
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
	public function getSchemaChartData(?int $registerId = null, ?int $schemaId = null): array {
		$counts = [];
		foreach ($this->countedPairs(filter: new RegisterSchemaFilter(registerId: $registerId, schemaId: $schemaId)) as $pair) {
			$name = $pair['schema']->getTitle() ?? 'Schema ' . $pair['schemaId'];
			$counts[$name] = ($counts[$name] ?? 0) + $pair['count'];
		}

		return $this->chartOf(counts: $counts);
	}//end getSchemaChartData()

	/**
	 * The register-schema pairs that pass the filters, each with its object count.
	 *
	 * A pair whose register or schema cannot be read, or whose count fails, is left out.
	 * The registers of all pairs are loaded in one query first (RegisterMapper
	 * keeps them for the find() of each pair).
	 *
	 * @param RegisterSchemaFilter $filter The pairs to cover.
	 *
	 * @return array<int, array{registerId: int, schemaId: int, register: Register, schema: Schema, count: int}>
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	private function countedPairs(RegisterSchemaFilter $filter): array {
		$counted = [];
		$pairs = $this->getAllRegisterSchemaPairs();
		$this->preloadRegisters(pairs: $pairs);
		$this->preloadSchemas(pairs: $pairs);

		// A chart still names an empty table's register and schema; it only skips the filtered count.
		$matching = $this->matchingIds(pairs: $pairs, filter: $filter);
		$prefetched = $this->walkPrefetch(matching: $matching, prefix: 'chart:');
		foreach ($matching as $ids) {
			$entry = $this->countedPair(ids: $ids, prefetched: ($prefetched['chart:'.$ids[0].':'.$ids[1]] ?? null));
			if ($entry !== null) {
				$counted[] = $entry;
			}
		}

		return $counted;
	}//end countedPairs()

	/**
	 * Read one pair's register and schema, bypassing RBAC and multitenancy, and count its objects.
	 *
	 * @param array{0: int, 1: int} $ids        The register id and the schema id.
	 * @param int|null              $prefetched The count made together with the walk's other pairs, if any.
	 *
	 * @return array{registerId: int, schemaId: int, register: Register, schema: Schema, count: int}|null Null when a read or the count fails.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
	 */
	private function countedPair(array $ids, ?int $prefetched = null): ?array {
		try {
			$register = $this->catalog->registers()->find($ids[0], _multitenancy: false, _rbac: false);
			$schema = $this->catalog->schemas()->find($ids[1], _multitenancy: false, _rbac: false);
			// Reused inside a rememberPairCounts() window: the objects-by-register
			// and objects-by-schema charts count the same pairs, and read together
			// (GET /api/dashboard/panels) each table was counted twice. Only a
			// count that succeeded is kept, under its own key, so a pair whose
			// count fails stays out of every chart (cachedPairCount() keeps such
			// a pair as 0 for the totals).
			$key   = 'chart:'.$ids[0].':'.$ids[1];
			$count = ($this->pairCountMemo[$key] ?? $prefetched ?? $this->countObjectsInRegisterSchemaTable(register: $register, schema: $schema));
		} catch (Exception $e) {
			return null;
		}

		if ($this->pairCountMemo !== null) {
			$this->pairCountMemo[$key] = $count;
		}

		return ['registerId' => $ids[0], 'schemaId' => $ids[1], 'register' => $register, 'schema' => $schema, 'count' => $count];
	}//end countedPair()

	/**
	 * Chart data from counts by label, in label order of first appearance.
	 *
	 * @param array<string, int> $counts Count per label.
	 *
	 * @return array{labels: array<int, int|string>, series: array<int, int>}
	 */
	private function chartOf(array $counts): array {
		return ['labels' => array_keys($counts), 'series' => array_values($counts)];
	}//end chartOf()

	/**
	 * Convert a row of a magic table to an ObjectEntity; a row that fails is logged and skipped.
	 *
	 * Public so the mapper can convert rows for its readers and for event dispatching.
	 *
	 * @param array          $row   Database row data.
	 * @param RegisterSchema $table The register and schema the table belongs to.
	 *
	 * @return ObjectEntity|null ObjectEntity or null if conversion fails.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	public function toObjectEntity(array $row, RegisterSchema $table): ?ObjectEntity {
		try {
			$objectEntity = $this->entityInContext(register: $table->register, schema: $table->schema);

			[$metadata, $objectData] = $this->splitRow(row: $row, propertyMap: $this->propertyColumnMap(schema: $table->schema));
			[$metadata, $objectData] = (new MagicNotSuppliedColumn())->intoBody(metadata: $metadata, objectData: $objectData);

			$this->applyMetadata(objectEntity: $objectEntity, metadata: $metadata);
			$objectEntity->setObject($objectData);
			$this->applyIdentity(objectEntity: $objectEntity, metadata: $metadata);

			return $objectEntity;
		} catch (Exception $e) {
			$this->logConversionFailure(exception: $e, row: $row);
			return null;
		}
	}//end toObjectEntity()

	/**
	 * Log a row that could not be converted to an ObjectEntity.
	 *
	 * @param Exception $exception Why the conversion failed
	 * @param array     $row       The database row
	 *
	 * @return void
	 */
	private function logConversionFailure(Exception $exception, array $row): void {
		$this->sql->logger->error(
			message: '[MagicStatisticsHandler] Failed to convert row to ObjectEntity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $exception->getMessage(),
				'uuid' => $row[self::METADATA_PREFIX . 'uuid'] ?? 'unknown',
			]
		);
	}//end logConversionFailure()

	/**
	 * A new entity in the register and schema context the row was read in.
	 *
	 * @param Register $register Register context
	 * @param Schema   $schema   Schema context
	 *
	 * @return ObjectEntity The entity with its register and schema set.
	 */
	private function entityInContext(Register $register, Schema $schema): ObjectEntity {
		$objectEntity = new ObjectEntity();
		$objectEntity->setRegister((string)$register->getId());
		$objectEntity->setSchema((string)$schema->getId());

		return $objectEntity;
	}//end entityInContext()

	/**
	 * Explicitly set ID and UUID so they are never null.
	 *
	 * Audit trails, rendering and API responses depend on them.
	 *
	 * @param ObjectEntity $objectEntity The entity being built
	 * @param array        $metadata     The metadata, keyed by field without prefix
	 *
	 * @return void
	 */
	private function applyIdentity(ObjectEntity $objectEntity, array $metadata): void {
		if (isset($metadata['id']) === true && is_numeric($metadata['id']) === true) {
			$objectEntity->setId((int)$metadata['id']);
		}

		if (isset($metadata['uuid']) === true) {
			$objectEntity->setUuid($metadata['uuid']);
		}
	}//end applyIdentity()

	/**
	 * The column-to-property mapping and the property types and formats of a schema.
	 *
	 * The mapping restores original property names (e.g. 'e-mailadres') from
	 * their sanitized column names (e.g. 'e_mailadres').
	 *
	 * @param Schema $schema The schema of the table.
	 *
	 * @return array{columns: array<string, string>, types: array<string, string>, formats: array<string, string>} The maps.
	 */
	private function propertyColumnMap(Schema $schema): array {
		$map = ['columns' => [], 'types' => [], 'formats' => []];
		foreach ($schema->getProperties() as $propertyName => $propertyDef) {
			$map['columns'][$this->sanitizeColumnName(name: $propertyName)] = $propertyName;
			$map['types'][$propertyName] = $propertyDef['type'] ?? 'string';
			if (isset($propertyDef['format']) === true) {
				$map['formats'][$propertyName] = $propertyDef['format'];
			}
		}

		return $map;
	}//end propertyColumnMap()

	/**
	 * Split a row into its metadata fields and its property values.
	 *
	 * @param array $row         Database row
	 * @param array $propertyMap The maps from propertyColumnMap()
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The metadata, keyed by field without prefix, and the object data.
	 */
	private function splitRow(array $row, array $propertyMap): array {
		[$metadata, $objectData] = [[], []];
		foreach ($row as $columnName => $value) {
			$metadataField = $this->columnRoles->field(column: $columnName, columnToPropertyMap: $propertyMap['columns']);
			if ($metadataField !== null) {
				$metadata[$metadataField] = $this->metadataValue(field: $metadataField, value: $value);
				continue;
			}

			$property = $this->propertyEntry(cell: [$columnName, $value], propertyMap: $propertyMap);
			if ($property !== null) {
				$objectData[$property[0]] = $property[1];
			}
		}

		return [$metadata, $objectData];
	}//end splitRow()

	/**
	 * The property name and value a non-metadata column holds.
	 *
	 * @param array{0: string, 1: mixed} $cell        The column name and its value.
	 * @param array                      $propertyMap The maps from propertyColumnMap()
	 *
	 * @return array{0: string, 1: mixed}|null The property name and value; null for a UNION placeholder.
	 */
	private function propertyEntry(array $cell, array $propertyMap): ?array {
		[$columnName, $value] = $cell;
		// In UNION queries, NULL placeholders exist for other schemas' columns.
		if ($value === null && isset($propertyMap['columns'][$columnName]) === false) {
			return null;
		}

		// Falls back to camelCase conversion when the schema does not map the column.
		$propertyName = $propertyMap['columns'][$columnName] ?? $this->columnNameToPropertyName(columnName: $columnName);
		$definition = [
			'type' => $propertyMap['types'][$propertyName] ?? 'string',
			'format' => $propertyMap['formats'][$propertyName] ?? null,
		];

		return [$propertyName, $this->propertyValue(value: $value, definition: $definition)];
	}//end propertyEntry()

	/**
	 * A metadata column value as its ObjectEntity attribute takes it.
	 *
	 * @param string $field The metadata field without its prefix
	 * @param mixed  $value The column value
	 *
	 * @return mixed A DateTime for date fields, decoded JSON for JSON fields, else the value.
	 *
	 * @throws Exception When a date field does not parse.
	 */
	private function metadataValue(string $field, mixed $value): mixed {
		if ($value === null) {
			return null;
		}

		if (in_array($field, ['created', 'updated', 'last_user_activity', 'expires'], true) === true) {
			return new DateTime($value);
		}

		$jsonFields = ['files', 'relations', 'locked', 'authorization', 'validation', 'deleted', 'archived', 'frozen', 'geo', 'retention', 'groups'];
		if (in_array($field, $jsonFields, true) === true) {
			return json_decode($value, true);
		}

		return $value;
	}//end metadataValue()

	/**
	 * A property column value as its JSON-Schema type and format read it.
	 *
	 * Type coercion runs first (see SchemaTypeConverter and
	 * openspec/specs/schema-driven-read-coercion/spec.md); format
	 * normalisation follows, since the converter does not handle formats.
	 * An empty or whitespace-only date normalises to null rather than to
	 * the current timestamp.
	 *
	 * @param mixed $value      The column value
	 * @param array $definition The property's 'type' and 'format' (null when it has none)
	 *
	 * @return mixed The value.
	 */
	private function propertyValue(mixed $value, array $definition): mixed {
		$value = $this->schemaTypeConverter->convertValue(value: $value, schemaType: $definition['type']);
		if ($value === null || is_string($value) === false) {
			return $value;
		}

		if ($definition['format'] === 'date') {
			$normalised = $this->dateTimeNormalizer->normalize($value);
			return $normalised?->format('Y-m-d');
		}

		if ($definition['format'] === 'date-time') {
			// Offset-less DATETIME column value: interpret it in the
			// timezone the write path stored it in (WOO-567).
			return $this->dateTimeNormalizer->formatDatabaseValueForIso8601($value);
		}

		return $value;
	}//end propertyValue()

	/**
	 * Set the metadata fields on an entity.
	 *
	 * Entity setters are magic (__call), so is_callable() is true for any
	 * name; ObjectEntity is asked whether it has the attribute instead.
	 *
	 * @param ObjectEntity $objectEntity The entity being built
	 * @param array        $metadata     The metadata, keyed by field without prefix
	 *
	 * @return void
	 */
	private function applyMetadata(ObjectEntity $objectEntity, array $metadata): void {
		foreach ($metadata as $field => $value) {
			if ($value === null) {
				$this->warnIfIdentityNull(field: $field);
				continue;
			}

			$method = $this->metadataSetter(field: $field);
			if ($method !== null) {
				$objectEntity->$method($value);
			}
		}
	}//end applyMetadata()

	/**
	 * Warn when an identity field is null.
	 *
	 * Owner can be null for public objects; id and uuid never should be.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return void
	 */
	private function warnIfIdentityNull(string $field): void {
		if ($field === 'uuid' || $field === 'id') {
			$this->sql->logger->warning(
				message: '[MagicStatisticsHandler] Critical metadata field is null',
				context: ['file' => __FILE__, 'line' => __LINE__, 'field' => $field]
			);
		}
	}//end warnIfIdentityNull()

	/**
	 * The ObjectEntity setter for a metadata field.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return string|null The setter name; null (noted once) when ObjectEntity has no such attribute.
	 */
	private function metadataSetter(string $field): ?string {
		$attribute = $this->columnRoles->attribute(field: $field);
		if ($attribute === null) {
			$this->skipUnknownMetadataField(field: $field);
			return null;
		}

		return 'set' . ucfirst($attribute);
	}//end metadataSetter()

	/**
	 * Note, once per field and process, a metadata column ObjectEntity has no attribute for.
	 *
	 * Such a column is skipped, not an error: the row is still read.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function skipUnknownMetadataField(string $field): void {
		if (isset(self::$skippedFields[$field]) === true) {
			return;
		}

		self::$skippedFields[$field] = true;
		$this->sql->logger->debug(
			message: '[MagicStatisticsHandler] Skipped a metadata column ObjectEntity has no attribute for',
			context: ['file' => __FILE__, 'line' => __LINE__, 'field' => $field]
		);
	}//end skipUnknownMetadataField()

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
	 * @param string $columnName The snake_case column name
	 *
	 * @return string The camelCase property name
	 */
	private function columnNameToPropertyName(string $columnName): string {
		// Convert snake_case to camelCase.
		return lcfirst(str_replace('_', '', ucwords($columnName, '_')));
	}//end columnNameToPropertyName()
}//end class

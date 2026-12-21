<?php

/**
 * MagicMapper Table Management Handler
 *
 * This handler provides table lifecycle management for dynamic schema-based tables.
 * It implements table creation, existence checking, synchronization, caching,
 * and configuration checking specifically designed for register+schema table combinations.
 *
 * KEY RESPONSIBILITIES:
 * - Table existence checking with intelligent caching
 * - Table creation and recreation (force mode)
 * - Table synchronization when schemas change
 * - Cache management for table metadata
 * - Discovery of existing register+schema tables
 * - Magic mapping configuration checking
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
 * @since 2.0.0 Initial implementation for MagicMapper table management
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Table management handler for MagicMapper dynamic tables
 *
 * This class provides table lifecycle operations specifically optimized
 * for register+schema dynamic tables, including creation, synchronization,
 * existence checking, and cache management.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Table lifecycle requires IDBConnection, IAppConfig,
 *   LoggerInterface, MagicMapper, Register, and Schema — each used for a distinct concern (DDL, feature
 *   flags, audit, column building, and schema metadata).
 * @SuppressWarnings(PHPMD.StaticAccess)           MagicTableCache is the shared per-process table memo
 *   are process-scoped static caches with no injectable alternative in the current design.
 */
class MagicTableHandler implements MagicTableHandlerInterface {

	/**
	 * Whether a table's columns match its schema, and the remembered answer.
	 *
	 * @var MagicColumnVerification
	 */
	private readonly MagicColumnVerification $columns;

	/**
	 * Creates a missing table or alters an existing one, and marks it synced.
	 *
	 * @var MagicTableSync
	 */
	private readonly MagicTableSync $sync;

	/**
	 * The "table exists" freshness and the MagicMapper cache clearing.
	 *
	 * @var MagicTableCacheState
	 */
	private readonly MagicTableCacheState $cacheState;

	/**
	 * The existing register+schema tables, read from the catalogue.
	 *
	 * @var MagicRegisterSchemaTables
	 */
	private readonly MagicRegisterSchemaTables $tables;

	/**
	 * Constructor for MagicTableHandler
	 *
	 * @param MagicTableSql                  $sql             The connection, the table prefix and the logger
	 * @param IAppConfig                     $appConfig       App configuration for feature flags
	 * @param MagicMapperInterface           $magicMapper     Parent MagicMapper for callback access to helpers
	 * @param MagicMetadataColumnHealer|null $metadataColumns Adds missing metadata columns on first use of a table
	 * @param MagicCatalogueCache|null       $catalogue       Keeps the "columns verified" answer across requests
	 * @param Closure|null                   $buildLocks      Gives the shared memory cache the build lock lives in, or null for the database lock
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly IAppConfig $appConfig,
		private readonly MagicMapperInterface $magicMapper,
		private readonly ?MagicMetadataColumnHealer $metadataColumns = null,
		private readonly ?MagicCatalogueCache $catalogue = null,
		private readonly ?Closure $buildLocks = null,
	) {
		$this->columns    = new MagicColumnVerification(sql: $sql, magicMapper: $magicMapper, catalogue: $catalogue);
		$this->sync       = new MagicTableSync(sql: $sql, magicMapper: $magicMapper, columns: $this->columns, catalogue: $catalogue);
		$this->cacheState = new MagicTableCacheState(sql: $sql, magicMapper: $magicMapper);
		$this->tables     = new MagicRegisterSchemaTables(sql: $sql, magicMapper: $magicMapper);
	}//end __construct()


	/**
	 * Ensure the table of one register+schema target exists and is current.
	 *
	 * Creates the table if it doesn't exist, updates it if schema changed,
	 * and optionally recreates it if force flag is set.
	 *
	 * @param MagicTableTarget $target The register and schema of the table.
	 * @param bool             $force  Force table recreation even if exists.
	 *
	 * @return bool True if table exists/was created successfully
	 *
	 * @throws Exception If table creation/update fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Force flag allows table recreation
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function ensureTargetTable(MagicTableTarget $target, bool $force=false): bool {
		$target->cacheKey = $this->magicMapper->getCacheKey(registerId: $target->register->getId(), schemaId: $target->schema->getId());

		// Verified once per process, checked FIRST.
		//
		// Every insert, update and find path in MagicMapper calls this method, so
		// it runs once per object operation rather than once per register+schema.
		// Importing OpenCatalogi's configuration produced 1,137 calls for 225
		// object saves — and each one built a table name, resolved two slugs, and
		// wrote an info log before reaching the identical fast path inside
		// handleExistingTable() and returning true.
		//
		// This is that exact predicate, hoisted: same two conditions, same
		// meaning, evaluated before the work rather than after it. It does not
		// reduce how often callers CALL this method; it makes the redundant calls
		// cost two comparisons instead of a log write and an existence check.
		//
		// Both conditions are load-bearing and neither may be dropped.
		// hasRegisterSchemaChanged() compares the stored schema VERSION, so a
		// schema updated mid-process (an import bumping a version, then saving
		// objects against it) still falls through and re-syncs its columns.
		// isTableColumnsVerified() is process-scoped, so a fresh request always
		// re-verifies at least once. `force` bypasses both, as before.
		if ($force === false && $this->columns->isVerifiedAndCurrent(target: $target) === true) {
			return true;
		}

		$target->tableName = $this->getTableNameForRegisterSchema(register: $target->register, schema: $target->schema);
		$this->logEnsure(target: $target, force: $force);

		try {
			return $this->ensureTable(target: $target, force: $force);
		} catch (Exception $e) {
			throw $this->ensureFailure(target: $target, error: $e);
		}
	}//end ensureTargetTable()

	/**
	 * Log that a table is being created or updated.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param bool             $force  Whether the table is recreated.
	 *
	 * @return void
	 */
	private function logEnsure(MagicTableTarget $target, bool $force): void {
		$this->sql->logger->info(
			message: '[MagicTableHandler] Creating/updating table for register+schema',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $target->register->getId(),
				'schemaId' => $target->schema->getId(),
				'registerSlug' => $target->register->getSlug(),
				'schemaSlug' => $target->schema->getSlug(),
				'tableName' => $target->tableName,
				'force' => $force,
			]
		);
	}//end logEnsure()

	/**
	 * Use an existing table, recreate it when forced, or create it.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param bool             $force  Whether an existing table is dropped and recreated.
	 *
	 * @return bool True when the table is ready to use.
	 *
	 * @throws Exception If table creation/update fails
	 */
	private function ensureTable(MagicTableTarget $target, bool $force): bool {
		if ($force === false && $this->isUsable(target: $target) === true) {
			return true;
		}

		// Creating or syncing: one request at a time per table, and whoever
		// waited decides again from the database, not from what it saw before.
		return (new MagicTableBuildLock(sql: $this->sql, locks: $this->buildLocks?->__invoke()))->hold(
			table: $target->tableName,
			work: function () use ($target, $force): bool {
				$this->forgetTableState(target: $target);
				return $this->buildTable(target: $target, force: $force);
			}
		);
	}//end ensureTable()

	/**
	 * Whether the table exists with its current schema version and verified columns, so it needs no DDL.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return bool True when the table can be used as it is.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	private function isUsable(MagicTableTarget $target): bool {
		if ($this->tableExistsForRegisterSchema(register: $target->register, schema: $target->schema) === false) {
			return false;
		}

		if ($this->magicMapper->hasRegisterSchemaChanged(register: $target->register, schema: $target->schema) === true) {
			return false;
		}

		return (new MagicTableCache())->columnsVerified(key: $target->cacheKey) === true || $this->columns->verifyColumns(target: $target) === true;
	}//end isUsable()

	/**
	 * Use an existing table, recreate it when forced, or create it; called under the build lock.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param bool             $force  Whether an existing table is dropped and recreated.
	 *
	 * @return bool True when the table is ready to use.
	 *
	 * @throws Exception If table creation/update fails
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	private function buildTable(MagicTableTarget $target, bool $force): bool {
		if ($this->tableExistsForRegisterSchema(register: $target->register, schema: $target->schema) === true) {
			if ($force === false) {
				return $this->handleExistingTable(target: $target);
			}

			// Recreate if forced.
			$this->magicMapper->dropTable(tableName: $target->tableName);
			$this->magicMapper->invalidateTableCache(cacheKey: $target->cacheKey);
		}

		return $this->createTable(target: $target);
	}//end buildTable()

	/**
	 * Create the table, or use it when another process created it first.
	 *
	 * @param MagicTableTarget $target The table.
	 *
	 * @return bool True when the table is ready to use.
	 *
	 * @throws Exception If table creation fails for another reason
	 */
	private function createTable(MagicTableTarget $target): bool {
		try {
			return $this->magicMapper->createTableForRegisterSchema(register: $target->register, schema: $target->schema);
		} catch (Exception $e) {
			// Another process created it without the lock (an older node, or a
			// platform without one): use the table it made.
			if (MagicTableAlreadyExists::isCause(failure: $e) === false) {
				throw $e;
			}

			$this->forgetTableState(target: $target);
			return $this->handleExistingTable(target: $target);
		}//end try
	}//end createTable()

	/**
	 * Drop what this process remembers about the table, so the next check reads the database.
	 *
	 * @param MagicTableTarget $target The table, with its cache key.
	 *
	 * @return void
	 */
	private function forgetTableState(MagicTableTarget $target): void {
		$this->magicMapper->invalidateTableCache(cacheKey: $target->cacheKey);
		$this->magicMapper->invalidateTableMemos();
		// The stored schema version lives in app config, which this process
		// may have read before the request that built the table stored it.
		$this->appConfig->clearCache();
	}//end forgetTableState()

	/**
	 * Log a failed ensure and wrap the cause in an exception naming the register and schema.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param Exception        $error  The cause.
	 *
	 * @return Exception The exception to throw.
	 */
	private function ensureFailure(MagicTableTarget $target, Exception $error): Exception {
		$context = $target->logContext(file: __FILE__, line: __LINE__) + ['error' => $error->getMessage()];
		$this->sql->logger->error(message: '[MagicTableHandler] Failed to ensure table for register+schema', context: $context);

		$regTitle = $target->register->getTitle();
		$schTitle = $target->schema->getTitle();
		$msg = "Failed to create/update table for register '{$regTitle}' ";
		$msg .= "+ schema '{$schTitle}': " . $error->getMessage();
		return new Exception($msg, 0, $error);
	}//end ensureFailure()

	/**
	 * Handle an existing table: verify columns or sync if schema has changed.
	 *
	 * Called only when the table exists and force=false. Returns true when the
	 * table is already up to date; triggers a sync and returns its result when
	 * columns are missing or need retyping.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return bool True when the table is ready to use.
	 */
	private function handleExistingTable(MagicTableTarget $target): bool {
		// Fast path: schema unchanged and columns already verified this process.
		if ($this->magicMapper->hasRegisterSchemaChanged(register: $target->register, schema: $target->schema) === false) {
			if ($this->columns->isColumnsVerified(cacheKey: $target->cacheKey) === true) {
				return true;
			}

			if ($this->columns->verifyColumns(target: $target) === true) {
				return true;
			}
		}

		// Schema changed or columns missing/wrong type: sync.
		$result = $this->syncTableForRegisterSchema(register: $target->register, schema: $target->schema);
		return $result['success'] ?? true;
	}//end handleExistingTable()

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
		$registerId = $register->getId();
		$schemaId = $schema->getId();

		// Use numeric IDs for consistent, shorter table names.
		$tableName = MagicMapper::TABLE_PREFIX . $registerId . '_' . $schemaId;

		// Ensure table name doesn't exceed maximum length (should be fine with numeric IDs).
		if (strlen($tableName) > MagicMapper::MAX_TABLE_NAME_LENGTH) {
			// This should rarely happen with numeric IDs, but handle it safely.
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
			$hash = substr(md5($registerId . '_' . $schemaId), 0, 8);
			$tableName = MagicMapper::TABLE_PREFIX . $hash;
		}

		// Cache the table name for this register+schema combination.
		$cacheKey = $this->magicMapper->getCacheKey(registerId: $registerId, schemaId: $schemaId);
		(new MagicTableCache())->rememberTableName(key: $cacheKey, value: $tableName);

		return $tableName;
	}//end getTableNameForRegisterSchema()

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
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	#[\Override]
	public function existsTableForRegisterSchema(Register $register, Schema $schema): bool {
		$cacheKey = $this->magicMapper->getCacheKey(registerId: $register->getId(), schemaId: $schema->getId());

		// Check cache first (with timeout).
		if ($this->cacheState->hasFreshExistsCache(cacheKey: $cacheKey) === true) {
			$this->ensureMetadataColumns(register: $register, schema: $schema);
			return true;
		}

		// Check database for table existence.
		$tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$exists = $this->magicMapper->checkTableExistsInDatabase(tableName: $tableName);

		if ($exists === true) {
			// Cache positive result.
			(new MagicTableCache())->markExists(key: $cacheKey, value: time());
			$this->ensureMetadataColumns(register: $register, schema: $schema);
		}

		return $exists;
	}//end existsTableForRegisterSchema()

	/**
	 * Give an existing table any metadata column it lacks, before it is queried.
	 *
	 * Every list, count, facet and cross-table search asks
	 * existsTableForRegisterSchema() before it queries a table, and every one
	 * of those queries carries `_archived IS NULL`. Checking here means a table
	 * that never got the column (an upgrade step that did not run, a restore
	 * from an old backup) heals on its first use instead of failing every
	 * request. The healer answers from a memo after the first call, so this
	 * costs an array lookup per call in the normal case.
	 *
	 * @param Register $register The register context.
	 * @param Schema   $schema   The schema context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	private function ensureMetadataColumns(Register $register, Schema $schema): void {
		if ($this->metadataColumns === null) {
			return;
		}

		$this->metadataColumns->ensure(
			tableName: $this->getTableNameForRegisterSchema(register: $register, schema: $schema)
		);
	}//end ensureMetadataColumns()

	/**
	 * Check if register+schema table exists (with caching)
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return bool True if table exists
	 */
	public function tableExistsForRegisterSchema(Register $register, Schema $schema): bool {
		return $this->existsTableForRegisterSchema(register: $register, schema: $schema);
	}//end tableExistsForRegisterSchema()

	/**
	 * Sync table structure for register+schema combination
	 *
	 * Creates the table if it doesn't exist, or updates its structure
	 * if the schema has changed. Returns statistics about the changes made.
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return array Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function syncTableForRegisterSchema(Register $register, Schema $schema): array {
		$target = new MagicTableTarget(register: $register, schema: $schema);
		$target->tableName = $this->getTableNameForRegisterSchema(register: $register, schema: $schema);
		$target->cacheKey = $this->magicMapper->getCacheKey(registerId: $register->getId(), schemaId: $schema->getId());

		$this->sql->logger->info(
			message: '[MagicTableHandler] Syncing register+schema table',
			context: $target->logContext(file: __FILE__, line: __LINE__)
		);

		try {
			return $this->syncTable(target: $target);
		} catch (Exception $e) {
			throw $this->loggedSyncFailure(target: $target, error: $e);
		}
	}//end syncTableForRegisterSchema()

	/**
	 * Log a failed sync and hand the exception back to be rethrown unchanged.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param Exception        $error  The failure.
	 *
	 * @return Exception The same exception.
	 */
	private function loggedSyncFailure(MagicTableTarget $target, Exception $error): Exception {
		$this->sql->logger->error(
			message: '[MagicTableHandler] Failed to update register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $target->tableName,
				'error' => $error->getMessage(),
			]
		);

		return $error;
	}//end loggedSyncFailure()

	/**
	 * Create the table when it does not exist, else bring its structure and indexes in line.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return array Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 */
	private function syncTable(MagicTableTarget $target): array {
		if ($this->tableExistsForRegisterSchema(register: $target->register, schema: $target->schema) === false) {
			return $this->sync->createMissingTable(target: $target);
		}

		return $this->sync->updateExistingTable(target: $target);
	}//end syncTable()

	/**
	 * Clear all caches for MagicMapper
	 *
	 * @param int|null $registerId Optional register ID to clear cache for specific register
	 * @param int|null $schemaId Optional schema ID to clear cache for specific schema
	 *
	 * @return void
	 */
	public function clearCache(?int $registerId = null, ?int $schemaId = null): void {
		if ($registerId === null || $schemaId === null) {
			$this->clearAllCaches();
			return;
		}

		$this->cacheState->clearOneCache(registerId: $registerId, schemaId: $schemaId);
	}//end clearCache()

	/**
	 * Clear every MagicMapper cache.
	 *
	 * @return void
	 */
	private function clearAllCaches(): void {
		MagicMapper::clearAllStaticCaches();
		$this->catalogue?->bump();

		$this->sql->logger->debug(message: '[MagicTableHandler] Cleared all MagicMapper caches', context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end clearAllCaches()

	/**
	 * Get all existing register+schema tables
	 *
	 * This method scans the database for all tables matching our naming pattern
	 * and returns them as an array of register+schema combinations.
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 */
	public function getExistingRegisterSchemaTables(): array {
		return $this->tables->listAll();
	}//end getExistingRegisterSchemaTables()

	/**
	 * Check if MagicMapper is enabled for a register+schema combination
	 *
	 * Answers what the read and write paths use: the register's magic-mapping
	 * configuration for this schema (by id or slug), or the global app flag.
	 *
	 * @param Register $register The register to check
	 * @param Schema   $schema   The schema to check
	 *
	 * @return bool True if MagicMapper should be used for this register+schema
	 */
	public function isMagicMappingEnabled(Register $register, Schema $schema): bool {
		$schemaId = $schema->getId();
		if ($schemaId !== null
			&& $register->isMagicMappingEnabledForSchema(schemaId: (int) $schemaId, schemaSlug: $schema->getSlug()) === true
		) {
			return true;
		}

		return $this->globalMagicMapping();
	}//end isMagicMappingEnabled()

	/**
	 * BACKWARD COMPATIBILITY: Check if MagicMapper is enabled for a schema only
	 *
	 * Magic mapping is configured per register, so without a register only the
	 * global app flag can answer. A schema's own configuration never holds the
	 * switch (Schema::setConfiguration does not keep a `magicMapping` key).
	 *
	 * @param Schema $schema The schema to check
	 *
	 * @deprecated Use isMagicMappingEnabled(Register, Schema) instead
	 * @return bool True if MagicMapper should be used for this schema
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) kept for the deprecated signature
	 */
	public function isMagicMappingEnabledForSchema(Schema $schema): bool {
		return $this->globalMagicMapping();
	}//end isMagicMappingEnabledForSchema()

	/**
	 * Whether magic mapping is enabled globally (app config `magic_mapping_enabled`).
	 *
	 * @return bool True when the global flag is 'true'
	 */
	private function globalMagicMapping(): bool {
		return $this->appConfig->getValueString('openregister', 'magic_mapping_enabled', 'false') === 'true';
	}//end globalMagicMapping()
}//end class

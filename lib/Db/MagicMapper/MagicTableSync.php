<?php

/**
 * MagicTableSync: create a register+schema table, or bring its structure in line.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;

/**
 * The sync step of MagicTableHandler::syncTableForRegisterSchema().
 *
 * Split out of MagicTableHandler. Given whether the table exists, it creates
 * the table, or alters its columns and indexes to match the schema, stores the
 * schema version and refreshes the table memos. It also owns the "columns
 * verified" record the handler's ensure path reads.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
class MagicTableSync {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql            $sql         The connection and the logger.
	 * @param MagicMapperInterface     $magicMapper Column building, DDL, indexes and the schema version.
	 * @param MagicCatalogueCache|null $catalogue   The cross-request catalogue answers a sync makes stale.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
		private readonly ?MagicCatalogueCache $catalogue = null,
	) {
	}//end __construct()

	/**
	 * Record that a table's columns match its schema, for this process and later requests.
	 *
	 * @param string $cacheKey The register+schema cache key.
	 *
	 * @return void
	 *
	 * @spec exclude performance cache over information_schema; the answer verifyColumns() gave
	 */
	public function markColumnsVerified(string $cacheKey): void {
		(new MagicTableCache())->markColumnsVerified(key: $cacheKey);
		$this->catalogue?->set(kind: 'verified', table: $cacheKey, value: true);
	}//end markColumnsVerified()

	/**
	 * Whether the table's columns were verified this process and its schema version is unchanged.
	 *
	 * @param MagicTableTarget $target The table, with its cache key.
	 *
	 * @return bool True when the table needs no work.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function isVerifiedAndCurrent(MagicTableTarget $target): bool {
		return $this->isColumnsVerified(cacheKey: $target->cacheKey) === true
			&& $this->magicMapper->hasRegisterSchemaChanged(register: $target->register, schema: $target->schema) === false;
	}//end isVerifiedAndCurrent()

	/**
	 * Whether a table's columns were verified, in this process or by an earlier request.
	 *
	 * The cross-request answer is dropped by every structure change
	 * (MagicCatalogueCache::bump()), and the callers still compare the schema
	 * version, so a changed schema re-syncs as before.
	 *
	 * @param string $cacheKey The register+schema cache key.
	 *
	 * @return bool True when the columns are known to match the schema.
	 *
	 * @spec exclude performance cache over information_schema; the answer verifyColumns() gave
	 */
	public function isColumnsVerified(string $cacheKey): bool {
		if ((new MagicTableCache())->columnsVerified(key: $cacheKey) === true) {
			return true;
		}

		if ($this->catalogue?->get(kind: 'verified', table: $cacheKey) === true) {
			(new MagicTableCache())->markColumnsVerified(key: $cacheKey);
			return true;
		}

		return false;
	}//end isColumnsVerified()

	/**
	 * Sanity check: verify all schema columns exist and that object-typed
	 * columns aren't still on the legacy JSONB storage type (issue #1720).
	 *
	 * Marks the table verified when nothing is missing or mistyped; otherwise
	 * logs why a sync is forced.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return bool True when the table's columns match its schema.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function verifyColumns(MagicTableTarget $target): bool {
		$columns = [
			'required' => $this->magicMapper->buildTableColumnsFromSchema(schema: $target->schema),
			'current' => $this->magicMapper->getExistingTableColumns(tableName: $target->tableName),
		];
		// Compare on PHYSICAL column names: required columns are keyed by
		// property name (camelCase) while the live table reports snake_case,
		// so a raw array_diff_key() flags every camelCase property as missing
		// and the forced sync below re-fires on every request forever.
		$missingColumns = $this->magicMapper->findMissingColumns(currentColumns: $columns['current'], requiredColumns: $columns['required']);
		$retypeColumns = $this->retypeColumns(tableName: $target->tableName, columns: $columns);
		if (empty($missingColumns) === true && empty($retypeColumns) === true) {
			$this->markColumnsVerified(cacheKey: $target->cacheKey);
			return true;
		}

		$this->logForcedSync(tableName: $target->tableName, drift: ['missingColumns' => array_keys($missingColumns), 'retypeColumns' => $retypeColumns]);
		return false;
	}//end verifyColumns()

	/**
	 * The columns that need retyping, migrating relation columns to VARCHAR first.
	 *
	 * A property that BECOMES a relation stops holding a document and starts
	 * holding a bare UUID, so its column must go from json to VARCHAR. Without
	 * this the table stays broken forever after such an edit — every save is
	 * rejected with "invalid input syntax for type json".
	 *
	 * @param string                                  $tableName Physical table name.
	 * @param array{required: array, current: array} $columns   The schema's and the live table's columns.
	 *
	 * @return array The columns needing a retype.
	 */
	private function retypeColumns(string $tableName, array $columns): array {
		$current = $columns['current'];
		$required = $columns['required'];
		$retypeColumns = $this->magicMapper->findJsonbColumnsNeedingRetype(currentColumns: $current, requiredColumns: $required);
		$relationRetype = $this->magicMapper->findRelationColumnsNeedingRetype(currentColumns: $current, requiredColumns: $required);
		if (empty($relationRetype) === false) {
			$this->magicMapper->migrateRelationColumnsToVarchar(tableName: $tableName, columns: new MagicColumnDrift(current: $current, required: $required));
			$retypeColumns = array_merge($retypeColumns, $relationRetype);
		}

		return $retypeColumns;
	}//end retypeColumns()

	/**
	 * Warn that an unchanged schema version still has missing or mistyped columns.
	 *
	 * @param string $tableName Physical table name.
	 * @param array  $drift     missingColumns and retypeColumns.
	 *
	 * @return void
	 */
	private function logForcedSync(string $tableName, array $drift): void {
		$warnMsg = '[MagicTableHandler] Schema version unchanged';
		$warnMsg .= ' but columns missing or need retype, forcing sync';
		$this->sql->logger->warning(
			message: $warnMsg,
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName] + $drift
		);
	}//end logForcedSync()

	/**
	 * Log a failed sync and hand the exception back to be rethrown unchanged.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param Exception        $error  The failure.
	 *
	 * @return Exception The same exception.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function loggedFailure(MagicTableTarget $target, Exception $error): Exception {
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
	}//end loggedFailure()

	/**
	 * Create the table when it does not exist, else bring its structure and indexes in line.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 * @param bool             $exists Whether the table exists now.
	 *
	 * @return array Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function sync(MagicTableTarget $target, bool $exists): array {
		if ($exists === false) {
			return $this->createMissingTable(target: $target);
		}

		$this->sql->logger->info(
			message: '[MagicTableHandler] Table exists, updating structure',
			context: $target->logContext(file: __FILE__, line: __LINE__)
		);

		$result = $this->alterTable(tableName: $target->tableName, schema: $target->schema);
		$this->magicMapper->updateTableIndexes(tableName: $target->tableName, schema: $target->schema);
		$this->markSynced(target: $target);
		$this->logSynced(target: $target, stats: $result);

		return $result;
	}//end sync()

	/**
	 * Log a successful structure update.
	 *
	 * @param MagicTableTarget $target The table, with its cache key.
	 * @param array            $stats  Statistics about what was changed.
	 *
	 * @return void
	 */
	private function logSynced(MagicTableTarget $target, array $stats): void {
		$this->sql->logger->info(
			message: '[MagicTableHandler] Successfully updated register+schema table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableName' => $target->tableName,
				'cacheKey' => $target->cacheKey,
				'stats' => $stats,
			]
		);
	}//end logSynced()

	/**
	 * Create a table that does not exist yet.
	 *
	 * @param MagicTableTarget $target The table.
	 *
	 * @return array Statistics: every column was added.
	 */
	private function createMissingTable(MagicTableTarget $target): array {
		$this->sql->logger->info(
			message: '[MagicTableHandler] Table does not exist, creating it',
			context: $target->logContext(file: __FILE__, line: __LINE__)
		);

		$this->magicMapper->createTableForRegisterSchema(register: $target->register, schema: $target->schema);
		$columns = new TableSyncColumns(required: $this->magicMapper->buildTableColumnsFromSchema(schema: $target->schema));
		return $columns->createdStatistics();
	}//end createMissingTable()

	/**
	 * Store the updated schema version and refresh the caches after a sync.
	 *
	 * @param MagicTableTarget $target The table, with its cache key.
	 *
	 * @return void
	 */
	private function markSynced(MagicTableTarget $target): void {
		$this->magicMapper->storeRegisterSchemaVersion(register: $target->register, schema: $target->schema);
		(new MagicTableCache())->markExists(key: $target->cacheKey, value: time());

		// The sync may have altered the table: drop every cross-request catalogue answer first.
		$this->catalogue?->bump();
		$this->markColumnsVerified(cacheKey: $target->cacheKey);
	}//end markSynced()


	/**
	 * Bring an existing table's columns in line with its schema.
	 *
	 * @param string $tableName The magic table name
	 * @param Schema $schema    The schema the table stores
	 *
	 * @return array Statistics about what was changed
	 */
	private function alterTable(string $tableName, Schema $schema): array {
		$currentColumns = $this->magicMapper->getExistingTableColumns(tableName: $tableName);
		$requiredColumns = $this->magicMapper->buildTableColumnsFromSchema(schema: $schema);
		$changes = $this->magicMapper->updateTableStructure(
			tableName: $tableName,
			currentColumns: $currentColumns,
			requiredColumns: $requiredColumns
		);

		$columns = new TableSyncColumns(required: $requiredColumns, changes: $changes);
		return $columns->updatedStatistics(current: $currentColumns);
	}//end alterTable()
}//end class

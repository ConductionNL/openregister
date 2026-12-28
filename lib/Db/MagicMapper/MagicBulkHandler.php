<?php

/**
 * MagicMapper Bulk Operations Handler
 *
 * This handler provides high-performance bulk operations for dynamic schema-based tables.
 * It implements optimized bulk save, update, delete, publish, and depublish operations
 * specifically designed for dynamically created tables.
 *
 * KEY RESPONSIBILITIES:
 * - High-performance bulk save operations for dynamic tables
 * - Optimized bulk update operations with schema-aware field mapping
 * - Bulk delete operations (soft and hard delete support)
 * - Bulk publish/depublish operations
 * - Memory-efficient processing for large datasets
 * - Transaction management for data consistency
 *
 * PERFORMANCE OPTIMIZATIONS:
 * - Schema-specific column mapping for faster operations
 * - Prepared statement reuse for bulk operations
 * - Memory-efficient chunking strategies
 * - Optimized INSERT...ON DUPLICATE KEY UPDATE queries
 * - Reduced SQL overhead compared to generic table operations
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
 * @since 2.0.0 Initial implementation for MagicMapper bulk operations
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTime;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Bulk operations handler for MagicMapper dynamic tables
 *
 * This class provides high-performance bulk operations specifically optimized
 * for schema-specific dynamic tables, offering better performance than generic
 * table operations due to schema-aware optimizations.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class MagicBulkHandler {
	/** @var array<string, bool> Tables whose schema has managed slugs (#4037): the upsert keeps a stored `_slug`. */
	private array $managedSlugTables = [];

	/**
	 * Turns object payloads into magic-table rows.
	 *
	 * @var MagicBulkRowPreparer
	 */
	private MagicBulkRowPreparer $rows;

	/**
	 * Sizes upsert chunks from the database's packet limit.
	 *
	 * @var MagicPacketSizing
	 */
	private MagicPacketSizing $packets;

	/**
	 * Reads which columns a magic table has.
	 *
	 * @var MagicBulkTableColumns
	 */
	private MagicBulkTableColumns $columns;

	/**
	 * Builds the upsert statement.
	 *
	 * @var MagicUpsertStatement
	 */
	private MagicUpsertStatement $statement;

	/**
	 * Logs the upsert steps.
	 *
	 * @var MagicUpsertLog
	 */
	private MagicUpsertLog $log;

	/**
	 * Sweeps expired raw rows.
	 *
	 * @var MagicExpiredRowPurge
	 */
	private MagicExpiredRowPurge $expiredRows;

	/**
	 * Constructor for MagicBulkHandler
	 *
	 * @param MagicTableSql               $sql                The connection, the table prefix and the logger
	 * @param DateTimeNormalizerInterface $dateTimeNormalizer Normaliser for user-supplied datetime input
	 * @param ObjectIndexMapper|null      $objectIndex        The object index the upserted and purged rows are kept current in
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		DateTimeNormalizerInterface $dateTimeNormalizer,
		private readonly ?ObjectIndexMapper $objectIndex=null,
	) {
		// The packet size is read on the first bulk write (packetSizeBuffer()), not here:
		// every OpenRegister request builds this handler and almost none writes in bulk.
		$this->rows    = new MagicBulkRowPreparer(dateTimeNormalizer: $dateTimeNormalizer);
		$this->packets = new MagicPacketSizing(sql: $sql);
		$this->columns = new MagicBulkTableColumns(sql: $sql);
		$this->statement = new MagicUpsertStatement();
		$this->log = new MagicUpsertLog(sql: $sql);
		$this->expiredRows = new MagicExpiredRowPurge(sql: $sql, columns: $this->columns, objectIndex: $objectIndex);
	}//end __construct()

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
		return ((string)$this->sql->config->getSystemValue('dbtableprefix', 'oc_')) . $tableName;
	}//end getFullTableName()

	/**
	 * Prepare objects for dynamic table structure (see MagicBulkRowPreparer).
	 *
	 * @param array    $objects  Array of object data
	 * @param Register $register Register context
	 * @param Schema   $schema   Schema context
	 *
	 * @return array<int, array<string, mixed>> The prepared rows.
	 */
	private function prepareObjectsForDynamicTable(array $objects, Register $register, Schema $schema): array {
		return $this->rows->prepareObjectsForDynamicTable(objects: $objects, register: $register, schema: $schema);
	}//end prepareObjectsForDynamicTable()

	/**
	 * The chunk size for a batch (see MagicPacketSizing).
	 *
	 * @param array $objects The rows to write.
	 *
	 * @return int The chunk size.
	 *
	 * @psalm-return int<5, 500>
	 */
	private function calculateOptimalChunkSize(array $objects): int {
		return $this->packets->chunkSize(objects: $objects);
	}//end calculateOptimalChunkSize()

	/**
	 * Run one bulk upsert, chunk by chunk, each chunk in its own transaction.
	 *
	 * INSERT...ON CONFLICT DO UPDATE (PostgreSQL) or INSERT...ON DUPLICATE KEY UPDATE
	 * (MySQL/MariaDB), returning complete objects with their database-computed
	 * classification (created/updated/unchanged).
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function upsert(BulkUpsertCommand $command): array {
		$tableName = $command->tableName;
		$preparedObjects = $this->preparedRows(command: $command);
		if ($preparedObjects === []) {
			return [];
		}

		$this->assertRowsFit(tableName: $tableName, rows: $preparedObjects);

		// Determine optimal chunk size.
		$chunkSize = $this->calculateOptimalChunkSize(objects: $preparedObjects);
		$this->managedSlugTables[$tableName] = MagicBulkUpsertSql::hasManagedSlugs(schema: $command->table->schema);

		// PERFORMANCE: Event dispatching disabled by default.
		// Dispatching events for 20k+ objects causes 10x slowdown (5000 obj/s -> 500 obj/s).
		// Enable via $dispatchEvents parameter when business logic hooks are needed.
		// $this->dispatchBulkEvents(results: $allResults, register: $register, schema: $schema).
		$chunks = [];
		foreach (self::rowsByShape(rows: $preparedObjects) as $sameShape) {
			array_push($chunks, ...array_chunk($sameShape, $chunkSize));
		}

		return $this->upsertChunks(command: $command, chunks: $chunks);
	}//end upsert()

	/**
	 * The rows grouped by the set of columns they carry, each group in input order.
	 *
	 * One upsert statement writes the union of its rows' columns, binding NULL
	 * where a row lacks one, so an updated row would lose a stored value merely
	 * because another row in the same chunk carried that column. Writing each
	 * shape on its own makes an update deterministic: a row writes the columns
	 * it carries and keeps the rest.
	 *
	 * @param array<int, array<string, mixed>> $rows The prepared rows.
	 *
	 * @return array<string, list<array<string, mixed>>> The rows by column signature.
	 *
	 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md#requirement-a-bulk-update-writes-what-a-row-carries-and-keeps-what-it-omits
	 */
	public static function rowsByShape(array $rows): array {
		$groups = [];
		foreach ($rows as $row) {
			$columns = array_keys($row);
			sort($columns, SORT_STRING);
			$groups[implode(',', $columns)][] = $row;
		}

		return $groups;
	}//end rowsByShape()

	/**
	 * The command's objects prepared for the dynamic table structure.
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return array The prepared rows; empty for a command without objects.
	 */
	private function preparedRows(BulkUpsertCommand $command): array {
		if ($command->objects === []) {
			return [];
		}

		return $this->prepareObjectsForDynamicTable(
			objects: $command->objects,
			register: $command->table->register,
			schema: $command->table->schema
		);
	}//end preparedRows()

	/**
	 * Refuse the batch when a row holds a number its column cannot store.
	 *
	 * @param string                           $tableName The bare table name.
	 * @param array<int, array<string, mixed>> $rows      The prepared rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function assertRowsFit(string $tableName, array $rows): void {
		$sizes = new MagicNumberColumnSizes(db: $this->sql->db, tablePrefix: $this->getFullTableName(tableName: ''));
		$numberColumnSizes = $sizes->sizes(tableName: $tableName);
		foreach ($rows as $row) {
			(new MagicNumberColumn())->assertRowFits(row: $row, columnSizes: $numberColumnSizes);
		}
	}//end assertRowsFit()

	/**
	 * Upsert the chunks one by one, each in its own transaction.
	 *
	 * BUG-DB-5: a mid-chunk failure (e.g. a constraint violation on one row)
	 * rolls back the whole chunk instead of leaving a partial, inconsistent set
	 * of rows persisted.
	 *
	 * @param BulkUpsertCommand                             $command The upsert.
	 * @param array<int, array<int, array<string, mixed>>> $chunks  The prepared rows, chunked.
	 *
	 * @return array<int, array<string, mixed>> The classified rows of every chunk.
	 *
	 * @throws \Throwable When a chunk fails; it is rolled back first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function upsertChunks(BulkUpsertCommand $command, array $chunks): array {
		$allResults = [];
		foreach ($chunks as $chunkIndex => $chunk) {
			$run        = $command->chunkRun(chunkNumber: ($chunkIndex + 1));
			$allResults = array_merge($allResults, $this->upsertChunkInTransaction(run: $run, chunk: $chunk));
		}

		return $allResults;
	}//end upsertChunks()

	/**
	 * Upsert one chunk in its own transaction, rolling it back on any failure.
	 *
	 * @param MagicUpsertChunkRun $run   The chunk run.
	 * @param array               $chunk The prepared rows of the chunk.
	 *
	 * @return array The chunk's complete objects with object_status field.
	 *
	 * @throws \Throwable The failure, after the rollback.
	 */
	private function upsertChunkInTransaction(MagicUpsertChunkRun $run, array $chunk): array {
		$this->sql->db->beginTransaction();
		try {
			$chunkResults = $this->executeUpsertChunk(run: $run, chunk: $chunk);
			// The read-back rows carry the slug as stored (a managed slug may be frozen).
			$this->objectIndex?->recordMany(tableName: $run->tableName, rows: $chunkResults);

			$this->sql->db->commit();
		} catch (\Throwable $e) {
			$this->rollBackChunk(error: $e, where: ['chunk' => $run->chunkNumber, 'table' => $run->tableName]);
			throw $e;
		}

		return $chunkResults;
	}//end upsertChunkInTransaction()

	/**
	 * Roll back the failed chunk's transaction and log why.
	 *
	 * @param \Throwable           $error The failure.
	 * @param array<string, mixed> $where The chunk number and table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function rollBackChunk(\Throwable $error, array $where): void {
		$this->sql->db->rollBack();
		$this->sql->logger->error(
			message: '[MagicBulkHandler] Rolled back bulk upsert chunk after failure',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $where, ['error' => $error->getMessage()])
		);
	}//end rollBackChunk()

	/**
	 * Execute upsert operation for a single chunk
	 *
	 * @param MagicUpsertChunkRun $run   The chunk run, carrying the table, chunk number and pre-update flag
	 * @param array               $chunk Chunk of prepared objects
	 *
	 * @return array Array of complete objects with object_status
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function executeUpsertChunk(MagicUpsertChunkRun $run, array $chunk): array {
		if ($chunk === []) {
			return [];
		}

		$run->objectCount = count($chunk);
		// Record operation start time for precise created/updated detection.
		$run->operationStartTime = (new DateTime())->format('Y-m-d H:i:s');
		if ($this->collectRows(run: $run, chunk: $chunk) === false) {
			return [];
		}

		$this->upsertCollectedRows(run: $run);
		if (empty($run->uuids) === true) {
			return [];
		}

		return $this->readBackClassified(run: $run);
	}//end executeUpsertChunk()

	/**
	 * Put the chunk's rows on the run: only the table's columns, one row per uuid.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $chunk The prepared rows.
	 *
	 * @return bool False when no row is left to write.
	 */
	private function collectRows(MagicUpsertChunkRun $run, array $chunk): bool {
		$filteredChunk = $this->filterToTableColumns(chunk: $chunk, tableName: $run->tableName);
		if (empty($filteredChunk) === true) {
			return false;
		}

		$run->rows = $this->deduplicateByUuid(rows: $filteredChunk);
		return empty($run->rows) === false;
	}//end collectRows()

	/**
	 * Write the run's rows in one upsert, after reading which of them already exist.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 *
	 * @return void
	 */
	private function upsertCollectedRows(MagicUpsertChunkRun $run): void {
		$run->collectColumnsAndUuids();
		$platform        = $this->sql->db->getDatabasePlatform();
		$run->isPostgres = $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform;
		$run->isSqlite   = stripos($platform::class, 'Sqlite') !== false;
		$run->fullTableName = $this->getFullTableName(tableName: $run->tableName);

		if (empty($run->uuids) === false) {
			$this->loadExistingRows(run: $run);
		}

		$this->executeUpsertStatement(run: $run);
	}//end upsertCollectedRows()

	/**
	 * Keep only the columns the table has, dropping objects left without any.
	 *
	 * @param array  $chunk     Chunk of prepared objects.
	 * @param string $tableName Target table name.
	 *
	 * @return array<int, array<string, mixed>> The filtered objects.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function filterToTableColumns(array $chunk, string $tableName): array {
		$tableColumns = $this->columns->of(tableName: $tableName);

		$filteredChunk = [];
		foreach ($chunk as $objectData) {
			$filteredObject = self::filterRowToColumns(row: $objectData, tableColumns: $tableColumns);
			$this->logDroppedColumns(tableName: $tableName, columns: array_keys(array_diff_key($objectData, $filteredObject)));
			if (empty($filteredObject) === false) {
				$filteredChunk[] = $filteredObject;
			}
		}

		return $filteredChunk;
	}//end filterToTableColumns()

	/**
	 * One row cut to the table's columns.
	 *
	 * @param array $row          The prepared row.
	 * @param array $tableColumns The columns the table has.
	 *
	 * @return array The row's fields the table has a column for.
	 */
	private static function filterRowToColumns(array $row, array $tableColumns): array {
		$filteredObject = [];
		foreach ($row as $columnName => $value) {
			if (in_array($columnName, $tableColumns, true) === true) {
				$filteredObject[$columnName] = $value;
			}
		}

		return $filteredObject;
	}//end filterRowToColumns()

	/**
	 * Log each column a row carried that the table does not have.
	 *
	 * @param string            $tableName The table name.
	 * @param array<int|string> $columns   The dropped columns, in row order.
	 *
	 * @return void
	 */
	private function logDroppedColumns(string $tableName, array $columns): void {
		foreach ($columns as $columnName) {
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Dropping column not in table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'column' => $columnName, 'table' => $tableName]
			);
		}
	}//end logDroppedColumns()

	/**
	 * Deduplicate rows by `_uuid`, keeping the last occurrence in the place of
	 * the first, and give a row without a uuid a new one.
	 *
	 * Duplicates would make PostgreSQL refuse the upsert ("cannot affect row a
	 * second time"). BUG-DB-6: a row without a `_uuid` is persisted under a
	 * generated uuid instead of being dropped.
	 *
	 * @param array<int, array<string, mixed>> $rows The filtered rows.
	 *
	 * @return array<int, array<string, mixed>> The deduplicated rows, re-indexed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function deduplicateByUuid(array $rows): array {
		$deduplicated = [];
		$seenUuids = [];
		foreach ($rows as $objectData) {
			$objectData = $this->withUuid(row: $objectData);
			$uuid = $objectData['_uuid'];
			if (isset($seenUuids[$uuid]) === true) {
				$deduplicated[$seenUuids[$uuid]] = $objectData;
				continue;
			}

			$seenUuids[$uuid] = count($deduplicated);
			$deduplicated[] = $objectData;
		}

		return array_values($deduplicated);
	}//end deduplicateByUuid()

	/**
	 * The row with a `_uuid`: a missing or empty one is generated, and logged.
	 *
	 * @param array $row The row.
	 *
	 * @return array The row with a non-empty `_uuid`.
	 */
	private function withUuid(array $row): array {
		$uuid = $row['_uuid'] ?? null;
		if ($uuid === null || $uuid === '') {
			$uuid = Uuid::v4()->toRfc4122();
			$row['_uuid'] = $uuid;
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Generated missing _uuid for bulk object',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
			);
		}

		return $row;
	}//end withUuid()

	/**
	 * Find which uuids exist before the upsert, so created and updated rows are
	 * told apart whatever their timestamps (CSV imports keep historical
	 * `_created` dates), and keep the full pre-update rows when the caller
	 * records an old-vs-new changeset.
	 *
	 * Only `_uuid` is selected when nothing reads the pre-update state: that
	 * read is answered from the `_uuid` index alone (Index Only Scan, measured
	 * 0.537 ms against 1.574 ms per 100 rows for `SELECT *` on 2.3 KB rows).
	 * A failed check is logged and leaves classification to the timestamps.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function loadExistingRows(MagicUpsertChunkRun $run): void {
		try {
			$existsStmt = $this->sql->db->prepare($run->selectByUuidSql(columns: self::existsColumns(run: $run)));
			$existsStmt->execute(array_values($run->uuids));
			$this->recordExistingRows(run: $run, rows: $existsStmt->fetchAll());
			$this->log->logExistingRows(run: $run);
		} catch (\Exception $e) {
			$this->sql->logger->warning(
				message: '[MagicBulkHandler] Failed to check existing UUIDs, will use timestamp-based classification',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}//end try
	}//end loadExistingRows()

	/**
	 * The columns the existence check reads: every column when the run needs the pre-update state, else only the quoted `_uuid`.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 *
	 * @return string The column list.
	 */
	private static function existsColumns(MagicUpsertChunkRun $run): string {
		$needsPreUpdateState = $run->needsPreUpdateState;
		$existsColumns = '*';
		if ($needsPreUpdateState === false) {
			$existsColumns = ['`_uuid`', '"_uuid"'][(int)$run->isPostgres];
		}

		return $existsColumns;
	}//end existsColumns()

	/**
	 * Mark the rows read back as existing, and keep them as the pre-update state when the run needs it.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $rows The existing rows read back.
	 *
	 * @return void
	 */
	private function recordExistingRows(MagicUpsertChunkRun $run, array $rows): void {
		$needsPreUpdateState = $run->needsPreUpdateState;
		foreach ($rows as $row) {
			$run->existingUuids[$row['_uuid']] = true;
			if ($needsPreUpdateState === true) {
				// Left empty on the narrow path: a changeset built from
				// uuid-only rows would read as "every field became null".
				$run->preUpdateRows[$row['_uuid']] = $row;
			}
		}
	}//end recordExistingRows()


	/**
	 * Build and run the INSERT ... ON DUPLICATE KEY UPDATE (MySQL/MariaDB) or
	 * INSERT ... ON CONFLICT DO UPDATE (PostgreSQL) statement of the chunk.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @throws \Exception When the statement fails; the failure is logged first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function executeUpsertStatement(MagicUpsertChunkRun $run): void {
		[$valuesClause, $parameters] = $run->valuesAndParameters();
		$sql = $this->statement->sql(run: $run, valuesClause: $valuesClause, freezeSlug: ($this->managedSlugTables[$run->tableName] ?? false));

		try {
			$stmt = $this->sql->db->prepare($sql);
			$stmt->execute($parameters);
			$this->log->logUpsertDone(run: $run, sql: $sql);
		} catch (\Exception $e) {
			$this->log->logUpsertFailure(run: $run, error: $e);
			throw $e;
		}
	}//end executeUpsertStatement()









	/**
	 * Read the written rows back and classify each one.
	 *
	 * A uuid that did not exist before is `created`; one that did is `updated`
	 * when its `_updated` is at or after the operation start, else `unchanged`.
	 * An updated row carries its pre-update row for the audit changeset.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return array<int, array<string, mixed>> The classified rows.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function readBackClassified(MagicUpsertChunkRun $run): array {
		$stmt = $this->sql->db->prepare($run->selectByUuidSql(columns: '*'));
		$stmt->execute(array_values($run->uuids));

		$completeObjects = [];
		foreach ($stmt->fetchAll() as $obj) {
			$completeObjects[] = $run->classify(obj: $obj);
		}

		$this->log->logClassification(run: $run, completeObjects: $completeObjects);
		return $completeObjects;
	}//end readBackClassified()



	/**
	 * Hard-delete every row of a register+schema table whose `_expires` has passed.
	 *
	 * The counterpart of a raw append: rows written through `bulkUpsert()` with an
	 * expiry carry no audit trail, so there is nothing to tombstone and nothing to
	 * soft-delete. They are simply removed. Rows with a NULL `_expires` are never
	 * touched, and the comparison is done by the database clock (`NOW()`), the
	 * same clock that `SearchTrailMapper::clearLogs()` sweeps by, so a PHP/DB
	 * timezone mismatch cannot widen the window.
	 *
	 * @param Register $register  The register context.
	 * @param Schema   $schema    The schema context.
	 * @param string   $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \OCP\DB\Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function purgeExpired(Register $register, Schema $schema, string $tableName): int {
		return $this->purgeExpiredRows(table: new RegisterSchema(register: $register, schema: $schema), tableName: $tableName);
	}//end purgeExpired()

	/**
	 * Hard-delete every row of a register+schema table whose `_expires` has passed.
	 *
	 * See purgeExpired() for why the rows are removed rather than soft-deleted
	 * and why the database clock decides. A row with any value in one of the
	 * PURGE_KEEPING_COLUMNS the table has is kept; when the table's columns cannot
	 * be read, nothing is purged.
	 *
	 * @param RegisterSchema $table     The register and schema whose rows are swept.
	 * @param string         $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \OCP\DB\Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function purgeExpiredRows(RegisterSchema $table, string $tableName): int {
		return $this->expiredRows->purge(table: $table, tableName: $tableName);
	}//end purgeExpiredRows()




}//end class

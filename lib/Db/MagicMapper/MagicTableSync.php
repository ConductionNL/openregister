<?php

/**
 * The write side of syncing a magic table: create it, or alter it to its schema, and mark it synced.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;

/**
 * Create a missing magic table, or bring an existing one in line with its schema.
 *
 * Split from MagicTableHandler, which still decides which of the two applies;
 * its log lines keep the [MagicTableHandler] prefix.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableSync {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql            $sql         The connection, the table prefix and the logger.
	 * @param MagicMapperInterface     $magicMapper The mapper that creates and alters tables.
	 * @param MagicColumnVerification  $columns     Remembers that a synced table's columns match.
	 * @param MagicCatalogueCache|null $catalogue   The cross-request catalogue answers a sync invalidates.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
		private readonly MagicColumnVerification $columns,
		private readonly ?MagicCatalogueCache $catalogue = null,
	) {
	}//end __construct()

	/**
	 * Create a table that does not exist yet.
	 *
	 * @param MagicTableTarget $target The table.
	 *
	 * @return array Statistics: every column was added.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function createMissingTable(MagicTableTarget $target): array {
		$this->sql->logger->info(
			message: '[MagicTableHandler] Table does not exist, creating it',
			context: $target->logContext(file: __FILE__, line: __LINE__)
		);

		$this->magicMapper->createTableForRegisterSchema(register: $target->register, schema: $target->schema);
		$columns = new TableSyncColumns(required: $this->magicMapper->buildTableColumnsFromSchema(schema: $target->schema));
		return $columns->createdStatistics();
	}//end createMissingTable()

	/**
	 * Bring an existing table's structure and indexes in line with its schema, and mark it synced.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return array Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function updateExistingTable(MagicTableTarget $target): array {
		$this->sql->logger->info(
			message: '[MagicTableHandler] Table exists, updating structure',
			context: $target->logContext(file: __FILE__, line: __LINE__)
		);

		$result = $this->alterTable(tableName: $target->tableName, schema: $target->schema);
		$this->magicMapper->updateTableIndexes(tableName: $target->tableName, schema: $target->schema);
		$this->markSynced(target: $target);
		$this->logSynced(target: $target, stats: $result);

		return $result;
	}//end updateExistingTable()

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
		$this->columns->markColumnsVerified(cacheKey: $target->cacheKey);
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

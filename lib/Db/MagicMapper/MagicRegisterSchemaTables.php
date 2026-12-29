<?php

/**
 * MagicRegisterSchemaTables: list the register+schema magic tables in the database.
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
 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\CatalogueScope;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Lists the magic tables named `{prefix}openregister_table_{registerId}_{schemaId}`.
 *
 * Split out of MagicTableHandler. Reads the database catalogue (information_schema,
 * or sqlite_master on SQLite), keeps the names that encode a register and schema
 * id, and marks each one as existing in the shared per-process table memo.
 *
 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
 */
class MagicRegisterSchemaTables {

	/**
	 * The database table prefix the table listing assumes (the Nextcloud default).
	 *
	 * @var string
	 */
	private const DEFAULT_DB_PREFIX = 'oc_';

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql        $sql         The connection and the logger.
	 * @param MagicMapperInterface $magicMapper Gives the table cache key of a register+schema.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
	) {
	}//end __construct()

	/**
	 * Every register+schema table in the database, an empty list when they cannot be listed.
	 *
	 * Pre-populates the table caches for each table found.
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
	 */
	public function all(): array {
		try {
			return $this->listRegisterSchemaTables();
		} catch (Exception $e) {
			$this->sql->logger->error(
				message: '[MagicRegisterSchemaTables] Failed to get existing register+schema tables',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'error' => $e->getMessage(),
				]
			);

			return [];
		}
	}//end all()

	/**
	 * List the register+schema tables and log how many were found.
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 *
	 * @throws Exception When the tables cannot be listed.
	 */
	private function listRegisterSchemaTables(): array {
		$registerSchemaTables = $this->registerSchemaTablesIn(rows: $this->fetchMagicTableRows());

		$this->sql->logger->info(
			message: '[MagicRegisterSchemaTables] Found existing register+schema tables',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'tableCount' => count($registerSchemaTables),
			]
		);

		return $registerSchemaTables;
	}//end listRegisterSchemaTables()

	/**
	 * List the database tables whose name starts with the magic table prefix.
	 *
	 * Reads `information_schema.tables`, scoped to the connection's own database
	 * (`DATABASE()` on MySQL/MariaDB, `current_schema()` on PostgreSQL). It used
	 * to read `pg_tables`, which exists on PostgreSQL only: on MySQL/MariaDB the
	 * query failed, the failure was logged and swallowed, and every caller (the
	 * reverse view of /referenced-by among them) saw no magic table at all.
	 *
	 * @return array The rows, each with a `tablename`.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	private function fetchMagicTableRows(): array {
		// NOTE: raw SQL, because the query builder would prefix the system catalogue.
		$searchPattern = self::DEFAULT_DB_PREFIX . MagicMapper::TABLE_PREFIX . '%';
		if (SqliteCatalogue::appliesTo(db: $this->sql->db) === true) {
			return array_map(
				static fn (array $row): array => ['tablename' => $row['table_name']],
				(new SqliteCatalogue(db: $this->sql->db))->tablesLike(pattern: $searchPattern)
			);
		}

		$sql = 'SELECT table_name AS tablename FROM information_schema.tables WHERE table_name LIKE ? AND '
			.(new CatalogueScope(db: $this->sql->db))->condition();
		$stmt = $this->sql->db->prepare($sql);
		$stmt->execute([$searchPattern]);
		return $stmt->fetchAll();
	}//end fetchMagicTableRows()

	/**
	 * The register+schema tables among the listed rows, pre-populating the caches for each.
	 *
	 * @param array $rows The rows from fetchMagicTableRows().
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 */
	private function registerSchemaTablesIn(array $rows): array {
		$registerSchemaTables = [];
		foreach ($rows as $row) {
			$entry = $this->registerSchemaEntry(tableName: (string)($row['tablename'] ?? $row['TABLENAME'] ?? ''));
			if ($entry === null) {
				continue;
			}

			$registerSchemaTables[] = $entry;

			// Pre-populate cache while we're at it.
			$cacheKey = $this->magicMapper->getCacheKey(registerId: $entry['registerId'], schemaId: $entry['schemaId']);
			(new MagicTableCache())->markExists(key: $cacheKey, value: time());
			(new MagicTableCache())->rememberTableName(key: $cacheKey, value: $entry['tableName']);
		}

		return $registerSchemaTables;
	}//end registerSchemaTablesIn()

	/**
	 * The register and schema IDs a table name encodes, or null for any other table.
	 *
	 * @param string $tableName The full table name.
	 *
	 * @return array{registerId: int, schemaId: int, tableName: string}|null The entry, or null.
	 */
	private function registerSchemaEntry(string $tableName): array|null {
		$fullPrefix = self::DEFAULT_DB_PREFIX . MagicMapper::TABLE_PREFIX;
		if (str_starts_with($tableName, $fullPrefix) === false) {
			return null;
		}

		// Extract register and schema IDs from table name. Expected format: {registerId}_{schemaId}.
		$suffix = substr($tableName, strlen($fullPrefix));
		if (preg_match('/^(\d+)_(\d+)$/', $suffix, $matches) !== 1) {
			return null;
		}

		return ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2], 'tableName' => $tableName];
	}//end registerSchemaEntry()
}//end class

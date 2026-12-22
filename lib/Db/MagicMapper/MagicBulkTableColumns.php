<?php

/**
 * Magic bulk table columns
 *
 * Reads the column names of a magic table from the database catalogue
 * (SHOW COLUMNS, information_schema or SQLite's catalogue), so a bulk upsert
 * writes only columns the table has. Split out of MagicBulkHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\IPreparedStatement;

/**
 * The columns a magic table has.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
class MagicBulkTableColumns {
	/**
	 * Constructor.
	 *
	 * @param MagicTableSql $sql The connection, the table prefix and the logger.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
	) {
	}//end __construct()

	/**
	 * Get list of columns that exist in a table
	 *
	 * @param string $tableName The table name
	 *
	 * @return array List of column names
	 *
	 * @psalm-return list<mixed>
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function of(string $tableName): array {
		try {
			$columns = $this->readTableColumns(tableName: $tableName);
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Retrieved columns',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'columns' => $columns]
			);

			return $columns;
		} catch (\Exception $e) {
			return $this->noTableColumns(tableName: $tableName, error: $e);
		}
	}//end of()

	/**
	 * Log a failed column read and answer no columns.
	 *
	 * @param string     $tableName The table name.
	 * @param \Exception $error     Why the read failed.
	 *
	 * @return array<int, mixed> An empty list.
	 */
	private function noTableColumns(string $tableName, \Exception $error): array {
		$this->sql->logger->error(
			message: '[MagicBulkHandler] Failed to get table columns',
			context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'error' => $error->getMessage()]
		);
		return [];
	}//end noTableColumns()

	/**
	 * Read the column names of a table from the database catalogue.
	 *
	 * @param string $tableName The bare table name.
	 *
	 * @return array<int, mixed> The column names.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SqliteCatalogue::appliesTo is a pure platform check.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	private function readTableColumns(string $tableName): array {
		$platform = $this->sql->db->getDatabasePlatform();
		$isPostgres = $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform;

		// Get full table name with the configured database prefix.
		$fullTableName = $this->getFullTableName(tableName: $tableName);
		if (SqliteCatalogue::appliesTo(db: $this->sql->db) === true) {
			return array_column((new SqliteCatalogue(db: $this->sql->db))->columns(fullTableName: $fullTableName), 'column_name');
		}

		[$sql, $stmtParams, $columnKey] = self::columnsQuery(isPostgres: $isPostgres, fullTableName: $fullTableName);
		$stmt = $this->sql->db->prepare($sql);
		$stmt->execute($stmtParams);

		return self::fetchColumn(stmt: $stmt, columnKey: $columnKey);
	}//end readTableColumns()

	/**
	 * The query that lists a table's columns.
	 *
	 * SHOW COLUMNS without parameters on MySQL/MariaDB, information_schema with the prefixed table name on PostgreSQL.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 * @param string $fullTableName The prefixed table name.
	 *
	 * @return array{0: string, 1: array<int, string>, 2: string} The SQL, its parameters and the key of the column name.
	 */
	private static function columnsQuery(bool $isPostgres, string $fullTableName): array {
		return match ($isPostgres) {
			false => ["SHOW COLUMNS FROM `$fullTableName`", [], 'Field'],
			true => [
				"SELECT column_name
                        FROM information_schema.columns
                        WHERE table_name = ? AND table_schema = 'public'",
				[$fullTableName],
				'column_name',
			],
		};
	}//end columnsQuery()

	/**
	 * One field of every row an executed statement returns.
	 *
	 * @param IPreparedStatement $stmt The executed statement.
	 * @param string $columnKey The key of the field.
	 *
	 * @return array<int, mixed> The fields, in row order.
	 */
	private static function fetchColumn(IPreparedStatement $stmt, string $columnKey): array {
		$columns = [];
		$row = $stmt->fetch();
		while ($row !== false) {
			$columns[] = $row[$columnKey];
			$row = $stmt->fetch();
		}

		return $columns;
	}//end fetchColumn()

	/**
	 * The table name with the configured database prefix.
	 *
	 * @param string $tableName The bare table name.
	 *
	 * @return string The prefixed table name.
	 */
	private function getFullTableName(string $tableName): string {
		return ((string)$this->sql->config->getSystemValue('dbtableprefix', 'oc_')) . $tableName;
	}//end getFullTableName()
}//end class

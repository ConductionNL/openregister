<?php

/**
 * MagicTableMappingInterface: Lists the magic tables and tells whether a schema is magic-mapped.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;

/**
 * Lists the magic tables and their register and schema pairs, and tells whether a register and schema are
 * magic-mapped.
 *
 * One role of MagicTableLocatorInterface: a caller that enumerates tables or checks the mapping types against it.
 */
interface MagicTableMappingInterface extends RegisterSchemaPairsInterface {
	/**
	 * Get all existing register+schema tables
	 *
	 * This method scans the database for all tables matching our naming pattern
	 * and returns them as an array of register+schema combinations.
	 *
	 * @return (int|string)[][] Array of ['registerId' => int, 'schemaId' => int, 'tableName' => string].
	 */
	public function getExistingRegisterSchemaTables(): array;

	/**
	 * Get all register/schema pairs that have magic tables in the database.
	 *
	 * Discovers magic tables from information_schema and extracts register/schema IDs
	 * from table names (oc_openregister_table_{registerId}_{schemaId}).
	 *
	 * @return array<array{registerId: int, schemaId: int}> Array of register/schema ID pairs
	 */
	#[\Override]
	public function getAllRegisterSchemaPairs(): array;

	/**
	 * Every physical magic table, as bare names, whether or not a register still lists its schema.
	 *
	 * The reconcile command and the repair step walk this rather than the
	 * register to schema links, because a table whose schema a register no
	 * longer lists can still be queried and still lack a column.
	 *
	 * @return list<string> Bare table names (`openregister_table_<register>_<schema>`).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	public function listMagicTableNames(): array;

	/**
	 * Whether a table exists, answered from SQLite's own catalogue; null elsewhere.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool|null The answer on SQLite, null on other databases.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function sqliteTableExists(string $fullTableName): ?bool;

	/**
	 * Check if MagicMapper is enabled for a register+schema combination
	 *
	 * @param Register $register The register to check
	 * @param Schema $schema The schema to check
	 *
	 * @return bool True if MagicMapper should be used for this register+schema
	 */
	public function isMagicMappingEnabled(Register $register, Schema $schema): bool;

	/**
	 * BACKWARD COMPATIBILITY: Check if MagicMapper is enabled for a schema only
	 *
	 * @param Schema $schema The schema to check
	 *
	 * @deprecated Use isMagicMappingEnabled(Register, Schema) instead
	 * @return bool True if MagicMapper should be used for this schema
	 */
	public function isMagicMappingEnabledForSchema(Schema $schema): bool;
}//end interface

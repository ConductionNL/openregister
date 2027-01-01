<?php

/**
 * MagicTablePresenceInterface: Names, checks and ensures the magic table of a register and schema.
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

/**
 * Names, checks and ensures the magic table of a register and schema.
 *
 * One role of MagicTableLocatorInterface: a caller that only needs a table's name or existence types against it.
 */
interface MagicTablePresenceInterface {
	/**
	 * Get table name for a specific register+schema combination
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return string The table name for the register+schema combination
	 */
	public function getTableNameForRegisterSchema(Register $register, Schema $schema): string;

	/**
	 * Check if register+schema table exists (with caching)
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema context
	 *
	 * @return bool True if table exists
	 */
	public function tableExistsForRegisterSchema(Register $register, Schema $schema): bool;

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
	 */
	public function existsTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Create or update table for a specific register+schema combination
	 *
	 * This method analyzes the JSON schema and creates/updates the corresponding
	 * database table with appropriate columns, indexes, and constraints.
	 *
	 * @param Register $register The register context for the table
	 * @param Schema $schema The schema to create/update table for
	 *
	 * @throws \Exception If table creation/update fails
	 *
	 * @return bool True if table was created/updated successfully
	 */
	public function ensureTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Create or update the table for a register+schema combination, also when the table already exists.
	 *
	 * @param Register $register The register context for the table
	 * @param Schema $schema The schema to create/update table for
	 *
	 * @throws \Exception If table creation/update fails
	 *
	 * @return bool True if table was created/updated successfully
	 */
	public function rebuildTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Get cache key for register+schema combination
	 *
	 * @param int $registerId The register ID
	 * @param int $schemaId The schema ID
	 *
	 * @return string Cache key for the combination
	 */
	public function getCacheKey(int $registerId, int $schemaId): string;

	/**
	 * Check if table exists in database (bypassing cache)
	 *
	 * Uses Nextcloud 32+ compatible API for checking table existence.
	 *
	 * @param string $tableName The table name to check
	 *
	 * @return bool True if table exists in database
	 */
	public function checkTableExistsInDatabase(string $tableName): bool;
}//end interface

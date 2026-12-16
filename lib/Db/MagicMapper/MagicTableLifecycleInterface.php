<?php

/**
 * MagicTableLifecycleInterface: Creates, syncs and drops the magic table of a register and schema.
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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Creates, syncs and drops the magic table of a register and schema.
 *
 * One role of MagicTableMaintenanceInterface: a caller that needs only this role types against it.
 */
interface MagicTableLifecycleInterface {
	/**
	 * Create table for specific register+schema combination
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema to create table for
	 *
	 * @throws Exception If table creation fails
	 *
	 * @return true True if table created successfully
	 */
	public function createTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Synchronize table structure with schema definition.
	 *
	 * This is a public method that can be called to update an existing magic table
	 * to match the current schema definition. It will:
	 * - Add missing columns
	 * - De-require columns that are no longer required in schema
	 * - Drop duplicate camelCase columns when snake_case exists
	 * - Make obsolete columns nullable
	 * - Update indexes for relations and facetable fields
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema definition
	 *
	 * @return array Statistics about what was changed
	 *
	 * @throws Exception If table sync fails
	 */
	public function syncTableForRegisterSchema(Register $register, Schema $schema): array;

	/**
	 * Build table columns from JSON schema properties
	 *
	 * This method analyzes the JSON schema and creates appropriate SQL column
	 * definitions for each property, plus all metadata columns from ObjectEntity.
	 *
	 * @param Schema $schema The schema to analyze
	 *
	 * @return (bool|int|mixed|null|string)[][] Column definitions.
	 */
	public function buildTableColumnsFromSchema(Schema $schema): array;

	/**
	 * Check if register+schema combination has changed since last table update
	 *
	 * @param Register $register The register to check
	 * @param Schema $schema The schema to check
	 *
	 * @return bool True if register+schema has changed
	 */
	public function hasRegisterSchemaChanged(Register $register, Schema $schema): bool;

	/**
	 * Store register+schema version for change detection
	 *
	 * @param Register $register The register context
	 * @param Schema $schema The schema to store version for
	 *
	 * @return void
	 */
	public function storeRegisterSchemaVersion(Register $register, Schema $schema): void;

	/**
	 * Drop table
	 *
	 * @param string $tableName The table name to drop
	 *
	 * @throws Exception If table drop fails
	 *
	 * @return void
	 *
	 * @psalm-suppress UndefinedInterfaceMethod quoteIdentifier exists via DBAL Connection
	 */
	public function dropTable(string $tableName): void;
}//end interface

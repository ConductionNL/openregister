<?php

/**
 * Core port: the register/schema tables objects are stored in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * What a caller outside Core needs of the object tables (core.md section 3.2).
 *
 * Implemented by Db/MagicMapper through Db/MagicMapperInterface, which extends
 * this port and so carries TABLE_PREFIX from here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectTablesInterface {

	/**
	 * The prefix of every object table name, before the register and schema ids.
	 */
	public const TABLE_PREFIX = 'openregister_table_';

	/**
	 * Create the indexes a register/schema table is missing; an index that exists is left alone.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool Whether the table exists (and so was indexed).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function createMissingIndexes(Register $register, Schema $schema): bool;

	/**
	 * Create or update the table of a register/schema pair.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool Whether the table exists afterwards.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function ensureTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Whether the table of a register/schema pair exists (cached).
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function existsTableForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * The table name of a register/schema pair.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getTableNameForRegisterSchema(Register $register, Schema $schema): string;

	/**
	 * The names of every object table in the database.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function listMagicTableNames(): array;

	/**
	 * Every register/schema pair that has a table.
	 *
	 * @return array<int, array<string, int>>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getAllRegisterSchemaPairs(): array;

	/**
	 * The columns a table has today.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getExistingTableColumns(string $tableName): array;

	/**
	 * The required columns a table lacks.
	 *
	 * @param array<string, mixed> $currentColumns  The columns the table has.
	 * @param array<string, mixed> $requiredColumns The columns the schema needs.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findMissingColumns(array $currentColumns, array $requiredColumns): array;

	/**
	 * Add the metadata columns a table lacks.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<string, mixed> What was added, and what failed with why.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function healMetadataColumns(string $tableName): array;

	/**
	 * Widen the number columns of a table to the default size.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<int, string> The columns widened.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function widenNumberColumnsToDefault(string $tableName): array;

	/**
	 * Bring the table of a register/schema pair in line with the schema.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function syncTableForRegisterSchema(Register $register, Schema $schema): array;

	/**
	 * Whether the table of a register/schema pair exists, read through the table cache without healing its columns.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function tableExistsForRegisterSchema(Register $register, Schema $schema): bool;

	/**
	 * Delete every object of one table.
	 *
	 * @param RegisterSchema $table      The table to empty.
	 * @param bool           $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return int The number of objects deleted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function deleteAllIn(RegisterSchema $table, bool $hardDelete=false): int;

	/**
	 * Drop a table.
	 *
	 * @param string $tableName The table name, without the database prefix.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function dropTable(string $tableName): void;

	/**
	 * The columns a schema's table should have: one per property plus the metadata columns.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function buildTableColumnsFromSchema(Schema $schema): array;
}//end interface

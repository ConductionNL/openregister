<?php

/**
 * ObjectTableLifecycleInterface: one role of ObjectTablesInterface.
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
 * Create, find, align, empty and drop the table of a register/schema pair.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface}, which extends it.
 */
interface ObjectTableLifecycleInterface {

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
	 * Forget the remembered column check of a register/schema pair, so the next ensure verifies the columns again.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function forgetVerifiedColumns(Register $register, Schema $schema): void;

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
	 * Mark every not yet deleted object of one register+schema table deleted.
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @return int The number of objects deleted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function softDeleteAllIn(RegisterSchema $table): int;

	/**
	 * Remove every row of one register+schema table.
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @return int The number of objects deleted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hardDeleteAllIn(RegisterSchema $table): int;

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
}//end interface

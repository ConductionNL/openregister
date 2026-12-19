<?php

/**
 * ObjectTableColumnsInterface: one role of ObjectTablesInterface.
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
use OCA\OpenRegister\Db\Schema;

/**
 * Read, compare, heal and index an object table's columns.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface}, which extends it.
 */
interface ObjectTableColumnsInterface {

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
	 * The columns a table has today.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<array-key, array<array-key, mixed>> Column definitions, keyed by column name.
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

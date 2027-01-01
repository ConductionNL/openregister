<?php

/**
 * ObjectTableCatalogueInterface: one role of ObjectTablesInterface.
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

/**
 * List the object tables and the register/schema pairs that have one.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface}, which extends it.
 */
interface ObjectTableCatalogueInterface {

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
	 * @return array<array{registerId: int, schemaId: int}> The register/schema id pairs.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getAllRegisterSchemaPairs(): array;

	/**
	 * Whether a table exists, answered from SQLite's own catalogue.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool|null The answer on SQLite, or null elsewhere, where the caller asks information_schema itself.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	public function sqliteTableExists(string $fullTableName): ?bool;
}//end interface

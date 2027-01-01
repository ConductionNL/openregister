<?php

/**
 * MagicMetadataColumnRepairInterface: Reports and heals the metadata columns a magic table lacks.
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

/**
 * Reports and heals the metadata columns a magic table lacks.
 *
 * One role of MagicTableMaintenanceInterface: a caller that needs only this role types against it.
 */
interface MagicMetadataColumnRepairInterface {
	/**
	 * The metadata column definitions every magic table carries.
	 *
	 * @return array<string, array> Column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function getMetadataColumnDefinitions(): array;

	/**
	 * Render the statement that adds one column to an existing magic table.
	 *
	 * The column is added nullable unless it has a default, because the table
	 * may already hold rows (see addMissingColumns()). On PostgreSQL it carries
	 * IF NOT EXISTS, so two requests adding the same column both succeed.
	 *
	 * @param string $tableName  Bare magic table name.
	 * @param array  $definition Column definition as getMetadataColumns() declares it.
	 *
	 * @return string The ALTER TABLE statement.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function buildAddColumnSql(string $tableName, array $definition): string;

	/**
	 * The metadata columns a magic table lacks, read fresh.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return array<string, array> Missing column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	public function inspectMetadataColumns(string $tableName): array;

	/**
	 * Add the metadata columns a magic table lacks.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return array{added: list<string>, failed: array<string, string>} What was added, and what failed with why.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	public function healMetadataColumns(string $tableName): array;

	/**
	 * The shared metadata-column healer.
	 *
	 * @return MagicMetadataColumnHealer The healer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function getMetadataColumnHealer(): MagicMetadataColumnHealer;
}//end interface

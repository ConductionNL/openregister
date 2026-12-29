<?php
/**
 * ObjectTableReconcileInterface: the object-table calls a reconcile run outside Core makes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;

/**
 * The object tables plus the metadata and number-column repairs a reconcile run needs.
 *
 * Core's Db/MagicMapperInterface extends this port, so it resolves to the same
 * MagicMapper; the `openregister:tables:reconcile` command and its schema pass
 * type against this one.
 */
interface ObjectTableReconcileInterface extends ObjectTablesInterface {

	/**
	 * The metadata column definitions every object table carries.
	 *
	 * @return array<string, array> Column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function getMetadataColumnDefinitions(): array;

	/**
	 * The metadata columns an object table lacks, read fresh.
	 *
	 * @param string $tableName Bare object table name.
	 *
	 * @return array<string, array> Missing column definitions keyed by column name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-reconcile-reports-and-repairs-missing-metadata-columns-req-mth-003
	 */
	public function inspectMetadataColumns(string $tableName): array;

	/**
	 * Find number columns narrower than their property now maps to.
	 *
	 * @param array $currentColumns  Live columns, keyed by physical column name.
	 * @param array $requiredColumns Desired columns, keyed by property name.
	 *
	 * @return array<string> Physical column names to widen.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	public function findDecimalColumnsNeedingWiden(array $currentColumns, array $requiredColumns): array;

	/**
	 * Widen number columns in place; never narrows, so no stored value changes.
	 *
	 * @param string           $tableName The object table (without prefix).
	 * @param MagicColumnDrift $columns   The live columns (keyed by physical column name) and the desired ones (keyed by property name).
	 *
	 * @return array<string> The column names widened.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	public function widenDecimalColumns(string $tableName, MagicColumnDrift $columns): array;
}//end interface

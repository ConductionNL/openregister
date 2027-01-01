<?php

/**
 * Core port role: how many objects of one table match a query.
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
 * How many objects of one table match a query.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderCountInterface {

	/**
	 * How many objects of one table match a query, 0 when the count fails.
	 *
	 * @param RegisterSchema       $table The table.
	 * @param array<string, mixed> $query The filters, without pagination.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function countIn(RegisterSchema $table, array $query): int;

	/**
	 * Count the objects of one register+schema table that match a query; a count that cannot be made throws instead of reading as 0.
	 *
	 * @param array<string, mixed> $query    Search parameters for filtering (excluding pagination).
	 * @param Register             $register The register context for table selection.
	 * @param Schema               $schema   The schema for table selection.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function countObjectsOrFail(array $query, Register $register, Schema $schema): int;
}//end interface

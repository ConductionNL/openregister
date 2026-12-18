<?php

/**
 * Core port: retiring the virtual schema of a deleted Tables table.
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
 * What a listener outside Core uses of the Tables schema reconciliation.
 *
 * Implemented by Service/ObjectSource/TablesSchemaSyncService and bound in
 * ObjectSourceWiring::BINDINGS.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface TablesSchemaRetirementInterface {

	/**
	 * Retire the managed schema of one deleted table.
	 *
	 * @param int $tableId The id of the deleted table.
	 *
	 * @return bool True when a schema was retired.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function retireByTableId(int $tableId): bool;
}//end interface

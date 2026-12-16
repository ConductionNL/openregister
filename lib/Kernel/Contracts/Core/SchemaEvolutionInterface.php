<?php

/**
 * Core port: classify, version and record a schema change, and migrate or roll back its objects.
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
 * What a caller outside Core asks of schema evolution (core.md section 3.2), as the union of four roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use.
 *
 * Implemented by Service/Schema/SchemaEvolution, which delegates to SchemaVersioningService
 * and SchemaMigrationService.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaEvolutionInterface extends
	SchemaChangeClassifierInterface, SchemaChangelogInterface,
	SchemaMigrationRunsInterface, SchemaApplicationMoveInterface
{
}//end interface

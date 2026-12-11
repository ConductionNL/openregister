<?php
/**
 * SchemaDeclarationChecksInterface: where an area outside Core adds its schema declaration checks.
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

use Closure;

/**
 * The collection a schema save hands its listeners, as a listener outside Core adds to it.
 *
 * Implemented by Core's Db/SchemaMapper/SchemaDeclarationChecksEvent, so a
 * listener checks `instanceof` this port instead of naming the event.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaDeclarationChecksInterface {

	/**
	 * Contribute one check, run in the given slot of SchemaDeclarationOrder.
	 *
	 * @param int     $position The slot (a SchemaDeclarationOrder constant).
	 * @param Closure $check    Called with the schema and the discarded-annotations collector; throws to refuse the save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function addAt(int $position, Closure $check): void;
}//end interface

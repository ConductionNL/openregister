<?php

/**
 * ObjectOwnerAssignInterface: assign a record to another owner, and ask first whether that is allowed.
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

use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;

/**
 * The owner-assignment role of the object ownership service.
 *
 * A caller outside Core, such as the flow object-write node, types against this
 * port instead of Core's ObjectOwnershipServiceInterface, which extends it.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
interface ObjectOwnerAssignInterface {
	/**
	 * Assign one record to a named owner.
	 *
	 * Administrators only. An ordinary caller may take a record
	 * (a claim) and may not give one away: handing a colleague a record
	 * they have not accepted makes them answerable for something they may never
	 * see, and it would let anybody park a record on somebody else's name.
	 *
	 * @param OwnedRecord       $record   The record, its register and schema.
	 * @param OwnershipHandover $handover The uid of the new owner and whether the change carries to the record's children.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is not an administrator.
	 * @throws \InvalidArgumentException When no such user exists.
	 *
	 * @return array The outcome of the change, as the ownership service reports it.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function assign(OwnedRecord $record, OwnershipHandover $handover): array;

	/**
	 * Whether the caller may assign this record to somebody else, by the rule assign() applies.
	 *
	 * Asked before a write that names an owner, so a caller that may not is
	 * refused before anything is written rather than after.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 *
	 * @return bool True for a system operation, an administrator, or a holder of `assign` on the record.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function mayAssign(OwnedRecord $record): bool;
}//end interface

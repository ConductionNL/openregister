<?php

/**
 * ObjectOwnerTransferInterface: Claims, assigns, releases and reassigns the owner of objects.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectOwnershipInterface;

/**
 * Claims, assigns, releases and reassigns the owner of objects.
 *
 * One role of ObjectOwnershipServiceInterface: a caller that needs only this role types against it.
 */
interface ObjectOwnerTransferInterface extends ObjectOwnershipInterface {
	/**
	 * Take ownership of one record, as the acting user.
	 *
	 * THE NEW OWNER IS THE ACTING USER AND NOTHING ELSE. There is no parameter
	 * for it, which is the point: a method that accepted one would be a way to
	 * hand a record to somebody who never asked for it, and a way for a caller to
	 * put its own name on a record it may not edit.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 * @param ClaimReach  $reach  The record alone, or the record and its owned children.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When nobody is signed in, or the rules refuse this caller the edit.
	 *
	 * @return array<string, mixed> The outcome, as {@see transfer()} describes it.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function claim(OwnedRecord $record, ClaimReach $reach = ClaimReach::Record): array;

	/**
	 * Assign one record to a named owner.
	 *
	 * Administrators only. An ordinary caller may take a record
	 * ({@see claim()}) and may not give one away: handing a colleague a record
	 * they have not accepted makes them answerable for something they may never
	 * see, and it would let anybody park a record on somebody else's name.
	 *
	 * @param OwnedRecord       $record   The record, its register and schema.
	 * @param OwnershipHandover $handover The uid of the new owner and whether the change carries to the record's children.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is not an administrator.
	 * @throws \InvalidArgumentException When no such user exists.
	 *
	 * @return array The outcome, as {@see transfer()} describes it.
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

	/**
	 * Hand a stored record to the system identity; only inside a system operation, audited.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When no system operation is running.
	 * @throws \InvalidArgumentException When the record carries no uuid.
	 *
	 * @return array{uuid: string, previousOwner: string|null, newOwner: string, changed: bool}
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function releaseToSystem(OwnedRecord $record): array;

	/**
	 * Reassign many records to one owner, in one action.
	 *
	 * ONE AUDIT ENTRY PER RECORD, never one for the batch. A single entry for
	 * fifty records cannot be found from any of them: an auditor reading one
	 * record's history would see it change hands with nothing saying so.
	 *
	 * ONE REFUSAL DOES NOT LOSE THE REST. A record that cannot be resolved, or
	 * whose write fails, is reported in `failed` and the remaining records are
	 * still moved — a bulk reassignment that stops halfway leaves an
	 * administrator with no way to know how far it got.
	 *
	 * @param string[]              $identifiers  The records, by uuid, id, slug or uri.
	 * @param OwnershipReassignment $reassignment The new owner and whether the change carries to each record's children.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is not an administrator.
	 * @throws \InvalidArgumentException When no such user exists, or no record was named.
	 *
	 * @return array{newOwner: string, transferred: array, failed: array, unchanged: array}
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function reassign(array $identifiers, OwnershipReassignment $reassignment): array;
}//end interface

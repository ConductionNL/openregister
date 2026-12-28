<?php

/**
 * ObjectOwnershipInterface: one role of ObjectGrantsInterface.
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

use OCA\OpenRegister\Service\Rbac\ClaimReach;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;

/**
 * Claim an object for its owner and reassign ownership of objects.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface}, which extends it.
 */
interface ObjectOwnershipInterface {

	/**
	 * Make the caller the owner of a record, and of its children when cascading.
	 *
	 * @param OwnedRecord $record The record.
	 * @param ClaimReach  $reach  The record alone, or the record and its owned children.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function claim(OwnedRecord $record, ClaimReach $reach=ClaimReach::Record): array;

	/**
	 * Hand the records over to another owner.
	 *
	 * @param array                 $identifiers  The record ids or uuids.
	 * @param OwnershipReassignment $reassignment The new owner and the scope.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function reassign(array $identifiers, OwnershipReassignment $reassignment): array;

	/**
	 * Hand the records to another owner, the records alone and not their children.
	 *
	 * The same audited change as reassign() without cascading, for a caller outside Core
	 * that has only the new owner's uid.
	 *
	 * @param array<int, int|string> $identifiers The record ids or uuids.
	 * @param string                 $newOwner    The uid of the new owner.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function handOver(array $identifiers, string $newOwner): array;
}//end interface

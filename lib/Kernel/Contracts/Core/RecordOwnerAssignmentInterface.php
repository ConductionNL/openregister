<?php

/**
 * RecordOwnerAssignmentInterface: what a flow step needs of object ownership.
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
 * Ask whether the current user may name an object's owner, and hand one object to a new owner.
 *
 * The port Core offers for owner assignment outside Core, such as the flow object-write step
 * (ADR-013 Rule 1). It speaks in {@see OwnerTarget} and {@see OwnerHandoff}, so a caller never
 * builds Core's own ownership value types.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
interface RecordOwnerAssignmentInterface {

	/**
	 * Whether the current user may assign an owner to this object.
	 *
	 * @param OwnerTarget $target The object, with its register and schema.
	 *
	 * @return bool True when the user may assign it.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function mayAssignOwner(OwnerTarget $target): bool;

	/**
	 * Hand the object, without its children, to a new owner, with its audit entry.
	 *
	 * @param OwnerTarget  $target  The stored object; its owner before the call is the previous owner.
	 * @param OwnerHandoff $handoff The new owner, and whether a caller who was the owner hears of it.
	 *
	 * @return bool True when the owner changed.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function assignOwner(OwnerTarget $target, OwnerHandoff $handoff): bool;
}//end interface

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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Ask whether the current user may name an object's owner, and hand one object to a new owner.
 *
 * The port Core offers for owner assignment outside Core, such as the flow object-write step
 * (ADR-013 Rule 1). It speaks in the register, schema and object, so a caller never builds
 * Core's own ownership value types.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
interface RecordOwnerAssignmentInterface {

	/**
	 * Whether the current user may assign an owner to this object.
	 *
	 * @param Register     $register The object's register.
	 * @param Schema       $schema   The object's schema.
	 * @param ObjectEntity $object   The stored object, or the object a create would write.
	 *
	 * @return bool True when the user may assign it.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function mayAssignOwner(Register $register, Schema $schema, ObjectEntity $object): bool;

	/**
	 * Hand the object, without its children, to a new owner, with its audit entry.
	 *
	 * @param Register     $register       The object's register.
	 * @param Schema       $schema         The object's schema.
	 * @param ObjectEntity $object         The stored object; its owner before the call is the previous owner.
	 * @param string       $newOwner       The user id of the new owner.
	 * @param bool         $quietForCaller True to send no notice when the previous owner is the caller.
	 *
	 * @return bool True when the owner changed.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function assignOwner(
		Register $register,
		Schema $schema,
		ObjectEntity $object,
		string $newOwner,
		bool $quietForCaller
	): bool;
}//end interface

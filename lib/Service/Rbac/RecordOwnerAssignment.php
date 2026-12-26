<?php

/**
 * OpenRegister RecordOwnerAssignment.
 *
 * Core's implementation of the owner-assignment port, over the ownership service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;

/**
 * Answers the owner-assignment port with the ownership service's own rule and transfer.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class RecordOwnerAssignment implements RecordOwnerAssignmentInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectOwnershipServiceInterface $ownership Decides who may assign, and moves the object.
	 */
	public function __construct(private readonly ObjectOwnershipServiceInterface $ownership) {
	}//end __construct()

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
	#[\Override]
	public function mayAssignOwner(Register $register, Schema $schema, ObjectEntity $object): bool {
		return $this->ownership->mayAssign(record: new OwnedRecord(register: $register, schema: $schema, object: $object));
	}//end mayAssignOwner()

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
	#[\Override]
	public function assignOwner(
		Register $register,
		Schema $schema,
		ObjectEntity $object,
		string $newOwner,
		bool $quietForCaller
	): bool {
		$handover = new OwnershipHandover(newOwner: $newOwner, cascade: false);
		$handover->quietForCaller = $quietForCaller;
		$outcome = $this->ownership->assign(
			record: new OwnedRecord(register: $register, schema: $schema, object: $object),
			handover: $handover
		);

		return (($outcome['changed'] ?? false) === true);
	}//end assignOwner()
}//end class

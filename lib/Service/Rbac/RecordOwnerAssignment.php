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

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget;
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
	 * @param OwnerTarget $target The object, with its register and schema.
	 *
	 * @return bool True when the user may assign it.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	#[\Override]
	public function mayAssignOwner(OwnerTarget $target): bool {
		return $this->ownership->mayAssign(record: self::record(target: $target));
	}//end mayAssignOwner()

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
	#[\Override]
	public function assignOwner(OwnerTarget $target, OwnerHandoff $handoff): bool {
		$handover = new OwnershipHandover(newOwner: $handoff->newOwner, cascade: false);
		$handover->quietForCaller = ($handoff->callerNotice === CallerNotice::Skip);
		$outcome = $this->ownership->assign(record: self::record(target: $target), handover: $handover);

		return (($outcome['changed'] ?? false) === true);
	}//end assignOwner()

	/**
	 * The target as the ownership service's record; its previous owner is the object's owner now.
	 *
	 * @param OwnerTarget $target The object, with its register and schema.
	 *
	 * @return OwnedRecord The record.
	 */
	private static function record(OwnerTarget $target): OwnedRecord {
		return new OwnedRecord(register: $target->scope->register, schema: $target->scope->schema, object: $target->object);
	}//end record()
}//end class

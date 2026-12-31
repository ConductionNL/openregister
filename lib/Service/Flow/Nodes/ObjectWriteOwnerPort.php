<?php

/**
 * The arguments the object-write step's owner option passes to the ownership port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget;

/**
 * Builds the target and the handoff that {@see ObjectWriteOwner} hands to the ownership port.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteOwnerPort {

	/**
	 * An object of the step's register and schema, as the ownership port takes it.
	 *
	 * @param ObjectWritePlan $plan   The step's resolved plan.
	 * @param ObjectEntity    $object The object.
	 *
	 * @return OwnerTarget The target.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function target(ObjectWritePlan $plan, ObjectEntity $object): OwnerTarget {
		return new OwnerTarget(scope: new RegisterSchema(register: $plan->register, schema: $plan->schema), object: $object);
	}//end target()

	/**
	 * The handover of one item's object to the owner it names; quiet when the run identity held it.
	 *
	 * @param ObjectWriteItem $item The item, its owner resolved.
	 *
	 * @return OwnerHandoff The handoff.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) toOwner() and quietlyTo() are the named constructors of the immutable handoff.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function handoff(ObjectWriteItem $item): OwnerHandoff {
		if ($item->ownership->fromRunIdentity === true) {
			return OwnerHandoff::quietlyTo(newOwner: (string)$item->ownership->uid);
		}

		return OwnerHandoff::toOwner(newOwner: (string)$item->ownership->uid);
	}//end handoff()
}//end class

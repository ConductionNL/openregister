<?php

/**
 * HandoffSourceUpdate — the declared onSuccess update of a handoff's source object.
 *
 * Writes the `onSuccess.set` fields onto the source through the normal lifecycle-aware
 * save path; a failure propagates so the run compensates.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Applies a handoff's onSuccess update to its source.
 */
final class HandoffSourceUpdate {
	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects The handoff object access (object service).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
	) {
	}//end __construct()

	/**
	 * Apply the declared `onSuccess.set` update to the source object through
	 * the normal lifecycle-aware write path (`ObjectService::saveObject`).
	 *
	 * Part of the all-or-nothing execution: a failure here triggers
	 * compensation (the created target is removed), because a source stuck
	 * without its handed-off status while the target exists — or vice versa —
	 * is partial state the contract forbids.
	 *
	 * @param HandoffPlan $plan The plan (declared entry, source and its register/schema references).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Successful request-to-case handoff)
	 */
	public function applyOnSuccess(HandoffPlan $plan): void {
		$set = (array)(($plan->entry['onSuccess'] ?? [])['set'] ?? []);
		if ($set === []) {
			return;
		}

		$data = array_merge($plan->source->getObject(), $set);
		$this->objects->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $plan->request->source->register, schema: $plan->request->source->schema),
				uuid: (string)$plan->source->getUuid()
			)
		);

	}//end applyOnSuccess()
}//end class

<?php

/**
 * OpenRegister ObjectWriteSimulatedValidation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use RuntimeException;

/**
 * Refuses a simulated write the real write would refuse on schema validation.
 *
 * A dry run reported would-create for writes the real run then refused (a
 * `user` format, a required field), because the simulation only resolved the
 * match. A would-create or would-update is now validated as the real save
 * validates it: only when the schema has hard validation, against the data the
 * save would store (the payload, merged over the matched object unless the
 * step replaces).
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-simulated-write-is-validated-like-the-real-write-req-fesr-022
 */
final class ObjectWriteSimulatedValidation {

	/**
	 * Constructor.
	 *
	 * @param ValidateObjectInterface|null $validator The object validator; null skips validation.
	 */
	public function __construct(
		private readonly ?ValidateObjectInterface $validator,
	) {
	}//end __construct()

	/**
	 * Throw when the item's would-be write fails the schema's hard validation.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, resolved; its outcome is set.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the real write would refuse the item.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-simulated-write-is-validated-like-the-real-write-req-fesr-022
	 */
	public function check(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		if ($this->validator === null || $this->writes(plan: $plan, item: $item) === false) {
			return;
		}

		$result = $this->validator->validateObject(object: $this->wouldSave(plan: $plan, item: $item), schema: $plan->schema);
		if ($result->isValid() === false) {
			throw new RuntimeException($this->validator->generateErrorMessage(result: $result));
		}
	}//end check()

	/**
	 * Whether the item would be written to a schema that validates.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item.
	 *
	 * @return boolean True for a would-create or would-update under hard validation.
	 */
	private function writes(ObjectWritePlan $plan, ObjectWriteItem $item): bool {
		$writing = in_array($item->outcome, [FlowWriteOutcomes::CREATED, FlowWriteOutcomes::UPDATED], true);

		return $writing === true && $plan->schema->getHardValidation() === true;
	}//end writes()

	/**
	 * The data the save would store.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item.
	 *
	 * @return array<string, mixed> The payload, merged over the match unless the step replaces.
	 */
	private function wouldSave(ObjectWritePlan $plan, ObjectWriteItem $item): array {
		if ($item->matched === null || $plan->replace === true) {
			return $item->payload;
		}

		return array_replace((array)$item->matched->getObject(), $item->payload);
	}//end wouldSave()
}//end class

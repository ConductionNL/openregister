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
		$this->checkStartState(plan: $plan, item: $item);
		if ($this->validator === null || $this->writes(plan: $plan, item: $item) === false) {
			return;
		}

		$result = $this->validator->validateObject(object: $this->wouldSave(plan: $plan, item: $item), schema: $plan->schema);
		if ($result->isValid() === false) {
			throw new RuntimeException($this->validator->generateErrorMessage(result: $result));
		}
	}//end check()

	/**
	 * Throw when a would-create sets a lifecycle state a new object may not start in.
	 *
	 * The real create refuses it (LifecycleInitialStateListener): a set state must be the
	 * declared `initial` or one of `createStates`. A step that imports lifecycle states
	 * creates inside the historic-import scope, which may start anywhere.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, resolved; its outcome is set.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the real create would refuse the state.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-simulated-write-is-validated-like-the-real-write-req-fesr-022
	 */
	private function checkStartState(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		$lifecycle = $this->startRules(plan: $plan, item: $item);
		$chosen    = ($item->payload[(string)($lifecycle['field'] ?? 'status')] ?? null);
		if ($lifecycle === null || $chosen === null || $chosen === '') {
			return;
		}

		if (in_array($chosen, [$lifecycle['initial'], ...$this->createStates(lifecycle: $lifecycle)], true) === false) {
			throw $this->startRefusal(initial: (string)$lifecycle['initial'], chosen: $chosen);
		}
	}//end checkStartState()

	/**
	 * The refusal the real create gives for a state a new object may not start in.
	 *
	 * @param string $initial The declared initial state.
	 * @param mixed  $chosen  The state the payload sets.
	 *
	 * @return RuntimeException
	 */
	private function startRefusal(string $initial, mixed $chosen): RuntimeException {
		$shown = 'a non-text value';
		if (is_scalar($chosen) === true) {
			$shown = (string)$chosen;
		}

		return new RuntimeException(sprintf('A new object starts in "%s"; "%s" cannot be set when it is created.', $initial, $shown));
	}//end startRefusal()

	/**
	 * The lifecycle that judges a would-create's start state: one with a static `initial`, on a step that does not import.
	 *
	 * A dynamic `initial` (`@ref.` or a reference) is resolved from a related object only
	 * at save time, so it is left to the real write.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item.
	 *
	 * @return array<string, mixed>|null The `x-openregister-lifecycle` block, or null when nothing is judged.
	 */
	private function startRules(ObjectWritePlan $plan, ObjectWriteItem $item): ?array {
		if ($item->outcome !== FlowWriteOutcomes::CREATED || $plan->sync->importsLifecycle() === true) {
			return null;
		}

		$lifecycle = (($plan->schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? []);
		if (is_array($lifecycle) === false) {
			return null;
		}

		$initial = ($lifecycle['initial'] ?? null);
		if (is_string($initial) === false || $initial === '' || str_starts_with($initial, '@ref.') === true) {
			return null;
		}

		return $lifecycle;
	}//end startRules()

	/**
	 * The states a create may start in besides the initial one: the string entries of `createStates`.
	 *
	 * @param array<string, mixed> $lifecycle The `x-openregister-lifecycle` block.
	 *
	 * @return list<string>
	 */
	private function createStates(array $lifecycle): array {
		$declared = ($lifecycle['createStates'] ?? []);
		if (is_array($declared) === false || array_is_list($declared) === false) {
			return [];
		}

		return array_values(array_filter($declared, static fn (mixed $state): bool => is_string($state) === true && $state !== ''));
	}//end createStates()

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

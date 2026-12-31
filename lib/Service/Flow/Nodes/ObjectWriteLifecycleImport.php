<?php

/**
 * The `lifecycle: import` mode of an object-write step.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Writes the lifecycle state a payload carries, as an import of history that already happened elsewhere.
 *
 * Creates and updates both run inside OpenRegister's historic-import scope. A
 * create keeps the state it carries instead of starting in the lifecycle's
 * initial state. An update that changes the state moves it first through the
 * off-edge move, which records the app and the flow run as the reason on the
 * audit trail; the rest of the payload is then written as a normal update. A
 * consuming app sees the scope on both, so an import never invents an approval. Permissions, guards and validation still apply.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
 */
final class ObjectWriteLifecycleImport {
	/**
	 * The app named on the audit row of an off-edge move.
	 */
	public const APP = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param ObjectWriteLifecycleServices $services Holds the historic-import scope and the off-edge move, when this OpenRegister has them.
	 * @param IL10N                        $l10n     Translations.
	 */
	public function __construct(
		private readonly ObjectWriteLifecycleServices $services,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Run a write inside the historic-import scope, so it keeps the state it carries and invents no approval.
	 *
	 * A create keeps the state its payload carries instead of starting in the
	 * initial state. An update runs in the same scope, so a consuming app that
	 * asks `isKeepingStates()` sees the import on the update too and does not
	 * stamp the edge it moves over as a decision made now.
	 *
	 * @param callable(): ObjectEntity $write The create or the update.
	 *
	 * @return ObjectEntity The written object.
	 *
	 * @throws RuntimeException When the import scope is not available.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
	 */
	public function keepingStates(callable $write): ObjectEntity {
		if ($this->services->keeper === null) {
			throw new RuntimeException($this->l10n->t('This object-write step imports lifecycle states, and this OpenRegister cannot.'));
		}

		return $this->services->keeper->keepingStates(operation: $write);
	}//end keepingStates()

	/**
	 * Run an update with the item's transient inputs held for the lifecycle actions of the transition it makes.
	 *
	 * @param ObjectWriteItem          $item  The item: its resolved inputs and the matched object.
	 * @param callable(): ObjectEntity $write The update.
	 *
	 * @return ObjectEntity The updated object.
	 *
	 * @throws RuntimeException When the item has inputs and this OpenRegister cannot carry them.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-passes-transient-transition-inputs-to-the-apps-lifecycle-actions-req-fesr-019
	 */
	public function withInputs(ObjectWriteItem $item, callable $write): ObjectEntity {
		if ($item->inputs === [] || $item->matched === null) {
			return $write();
		}

		$held = $this->inputCarrier();
		$uuid = (string)$item->matched->getUuid();
		$held->hold(uuid: $uuid, inputs: $item->inputs);
		try {
			return $write();
		} finally {
			$held->release(uuid: $uuid);
		}
	}//end withInputs()

	/**
	 * The service that carries transient inputs to the lifecycle actions.
	 *
	 * @return LifecycleTransientInputsInterface
	 *
	 * @throws RuntimeException When this OpenRegister cannot carry them.
	 */
	private function inputCarrier(): LifecycleTransientInputsInterface {
		if ($this->services->transientInputs === null) {
			throw new RuntimeException($this->l10n->t('This object-write step passes transition inputs, and this OpenRegister cannot.'));
		}

		return $this->services->transientInputs;
	}//end inputCarrier()

	/**
	 * Move the matched object to the state the payload carries, when the schema has a lifecycle and the state changes.
	 *
	 * @param ObjectWritePlan $plan The step's plan: its schema and run context.
	 * @param ObjectWriteItem $item The item: its payload and the matched object.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the off-edge move is not available.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
	 */
	public function beforeUpdate(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		$target = $this->targetState(plan: $plan, item: $item);
		if ($target === null || $item->matched === null) {
			return;
		}

		$this->offEdgeMove()->moveOffTheEdgesWith(
			objectId: (string)$item->matched->getUuid(),
			move: [
				'toState' => $target,
				'app' => self::APP,
				'reason' => $this->reason(context: $plan->context),
				'with' => $this->edgeFields(plan: $plan, item: $item),
			]
		);
	}//end beforeUpdate()

	/**
	 * The off-edge move, which a lifecycle import needs.
	 *
	 * @return LifecycleOffEdgeMoveInterface The move.
	 *
	 * @throws RuntimeException When this OpenRegister has no off-edge move.
	 */
	private function offEdgeMove(): LifecycleOffEdgeMoveInterface {
		if ($this->services->move === null) {
			throw new RuntimeException($this->l10n->t('This object-write step imports lifecycle states, and this OpenRegister cannot.'));
		}

		return $this->services->move;
	}//end offEdgeMove()

	/**
	 * The fields of the incoming payload that pick the object's lifecycle edges: the properties
	 * `edges.match` reads and the `edges.pin` property.
	 *
	 * An import that changes a case's type must have the new state judged by the new type's
	 * edges, so these fields move with the state.
	 *
	 * @param ObjectWritePlan $plan The write's plan: its schema's lifecycle.
	 * @param ObjectWriteItem $item The item: its incoming payload.
	 *
	 * @return array<string, mixed> The fields, as the payload carries them.
	 *
	 * @spec openspec/changes/lifecycle-import-moves-with-its-fields/specs/object-lifecycle/spec.md
	 */
	private function edgeFields(ObjectWritePlan $plan, ObjectWriteItem $item): array {
		$edges = (array)((($plan->schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? [])['edges'] ?? []);
		$names = array_merge(array_values((array)($edges['match'] ?? [])), [(string)($edges['pin'] ?? '')]);
		$names = array_filter(array_map('strval', $names), static fn (string $name): bool => $name !== '');

		return array_intersect_key($item->payload, array_flip($names));
	}//end edgeFields()

	/**
	 * The state the payload moves the matched object to, or null when the schema has no lifecycle or the state stays.
	 *
	 * @param ObjectWritePlan $plan The step's plan: its schema.
	 * @param ObjectWriteItem $item The item: its payload and the matched object.
	 *
	 * @return string|null
	 */
	private function targetState(ObjectWritePlan $plan, ObjectWriteItem $item): string|null {
		$annotation = (($plan->schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false || $item->matched === null) {
			return null;
		}

		$field = (string)($annotation['field'] ?? 'status');
		$target = ($item->payload[$field] ?? null);
		if (self::isNewState(target: $target, current: ($item->matched->getObject()[$field] ?? null)) === false) {
			return null;
		}

		return $target;
	}//end targetState()

	/**
	 * Whether the payload names a state, and one other than the object's current state.
	 *
	 * @param mixed $target  The state field's value in the payload.
	 * @param mixed $current The state field's value on the matched object.
	 *
	 * @return bool True when the target is a non-empty string that differs from the current state.
	 *
	 * @psalm-assert-if-true string $target
	 */
	private static function isNewState(mixed $target, mixed $current): bool {
		return is_string($target) === true && trim($target) !== '' && $target !== $current;
	}//end isNewState()

	/**
	 * The reason recorded on the audit row: the flow and the run that imported the state.
	 *
	 * @param array $context The run context.
	 *
	 * @return string
	 */
	private function reason(array $context): string {
		return sprintf(
			'Imported by flow %s, run %s.',
			(string)($context[FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY] ?? '?'),
			(string)($context['runUuid'] ?? '?')
		);
	}//end reason()
}//end class

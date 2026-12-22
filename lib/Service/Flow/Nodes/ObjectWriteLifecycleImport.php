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
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Writes the lifecycle state a payload carries, as an import of history that already happened elsewhere.
 *
 * A create keeps the state it carries instead of starting in the lifecycle's
 * initial state (OpenRegister's historic-import scope). An update that changes
 * the state moves it first through the off-edge move, which records the app and
 * the flow run as the reason on the audit trail; the rest of the payload is then
 * written as a normal update. Permissions, guards and validation still apply.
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
	 * @param ObjectWritePlatform $platform Holds the historic-import scope and the off-edge move, when this OpenRegister has them.
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(
		private readonly ObjectWritePlatform $platform,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Run a create so it keeps the state it carries.
	 *
	 * @param callable(): ObjectEntity $insert The create.
	 *
	 * @return ObjectEntity The created object.
	 *
	 * @throws RuntimeException When the import scope is not available.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
	 */
	public function create(callable $insert): ObjectEntity {
		if ($this->platform->lifecycleKeeper === null) {
			throw new RuntimeException($this->l10n->t('This object-write step imports lifecycle states, and this OpenRegister cannot.'));
		}

		return $this->platform->lifecycleKeeper->keepingStates(operation: $insert);
	}//end create()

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
		if ($this->platform->transientInputs === null) {
			throw new RuntimeException($this->l10n->t('This object-write step passes transition inputs, and this OpenRegister cannot.'));
		}

		return $this->platform->transientInputs;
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

		if ($this->platform->lifecycleMove === null) {
			throw new RuntimeException($this->l10n->t('This object-write step imports lifecycle states, and this OpenRegister cannot.'));
		}

		$this->platform->lifecycleMove->moveOffTheEdges(
			objectId: (string)$item->matched->getUuid(),
			toState: $target,
			app: self::APP,
			reason: $this->reason(context: $plan->context)
		);
	}//end beforeUpdate()

	/**
	 * The state the payload moves the matched object to, or null when the schema has no lifecycle or the state stays.
	 *
	 * @param ObjectWritePlan $plan The step's plan: its schema.
	 * @param ObjectWriteItem $item The item: its payload and the matched object.
	 *
	 * @return string|null
	 */
	private function targetState(ObjectWritePlan $plan, ObjectWriteItem $item): ?string {
		$annotation = (($plan->schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false || $item->matched === null) {
			return null;
		}

		$field = (string)($annotation['field'] ?? 'status');
		$target = ($item->payload[$field] ?? null);
		if (is_string($target) === false || trim($target) === '' || $target === ($item->matched->getObject()[$field] ?? null)) {
			return null;
		}

		return $target;
	}//end targetState()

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

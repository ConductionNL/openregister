<?php

/**
 * Runs the flow or steps body of a checked action through the one flow engine.
 *
 * The caller has resolved the action, checked the right and `when`, and
 * validated the inputs; this runs the body as the caller. A sync run that
 * suspends answers 202 `suspended`, never a false `completed`; `mode: async`
 * answers 202 `queued` with a link to the run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\FlowRunOptions;
use OCA\OpenRegister\Service\Flow\MacroActionBinding;

/**
 * Starts the flow behind an object action, holding the write-only inputs for the run's length.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
final class ObjectActionFlowStarter {
	/**
	 * Take the flow engines.
	 *
	 * @param ObjectActionFlowEngines $engines The step, macro and flow engines.
	 */
	public function __construct(
		private readonly ObjectActionFlowEngines $engines,
	) {
	}//end __construct()

	/**
	 * Hold the writeOnly inputs for the run.
	 *
	 * @param array<string, mixed> $secret The writeOnly inputs.
	 *
	 * @return string|null The holding reference, or null when there is nothing to hold.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function holdSecrets(array $secret): ?string {
		if ($secret === []) {
			return null;
		}

		return (new ObjectActionSecrets())->hold(values: $secret);
	}//end holdSecrets()

	/**
	 * Release held writeOnly inputs.
	 *
	 * @param string|null $ref The holding reference, or null when nothing was held.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function releaseSecrets(?string $ref): void {
		if ($ref !== null) {
			(new ObjectActionSecrets())->release(ref: $ref);
		}
	}//end releaseSecrets()

	/**
	 * The run context: the action, the storable inputs and, when held, the secret reference.
	 *
	 * @param FlowBodyRun $run The action and the inputs without writeOnly ones.
	 * @param string|null $ref The holding reference of the writeOnly inputs.
	 *
	 * @return array<string, mixed> The context.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function context(FlowBodyRun $run, ?string $ref): array {
		$context = ['action' => $run->definition->key, 'inputs' => $run->storable];
		if ($ref !== null) {
			$context[ObjectActionSecrets::CONTEXT_KEY] = $ref;
		}

		return $context;
	}//end context()

	/**
	 * The stored flow a flow or steps body runs.
	 *
	 * @param Schema                 $schema     The schema.
	 * @param ObjectActionDefinition $definition The action.
	 *
	 * @return string The flow's uuid.
	 */
	private function flowUuid(Schema $schema, ObjectActionDefinition $definition): string {
		if ($definition->kind === ObjectActionDefinition::KIND_STEPS) {
			return $this->engines->steps->flowFor(schema: $schema, definition: $definition);
		}

		$flow = (string)$definition->body;
		if (MacroActionBinding::namesUuid(flow: $flow) === true) {
			return $flow;
		}

		return ($this->engines->macros->declaredFlowUuid(schema: $schema, name: $flow) ?? $flow);
	}//end flowUuid()

	/**
	 * Queue the run, and advance it unless the action is `async`.
	 *
	 * A bound flow keeps its own run authorization (`FlowService::run()`); a
	 * steps flow is the system's and is authorised by the action's right alone.
	 *
	 * @param FlowBodyRun          $run     The target (its schema and `{uuid, register, schema}` subject) and the action.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return ObjectActionFlowStart The started run.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function start(FlowBodyRun $run, array $context): ObjectActionFlowStart {
		$definition = $run->definition;
		$subject    = $run->target->subject();
		$sync       = ($definition->mode !== 'async');
		$flowUuid   = $this->flowUuid(schema: $run->target->schema, definition: $definition);
		if ($definition->kind === ObjectActionDefinition::KIND_STEPS) {
			$flowRun = $this->engines->flows->runForAction(
				uuid: $flowUuid,
				options: new FlowRunOptions(subject: $subject, context: $context, sync: $sync, trigger: Flow::TRIGGER_MANUAL)
			);
			return new ObjectActionFlowStart(run: $flowRun, flowUuid: $flowUuid, sync: $sync);
		}

		$flowRun = $this->engines->flows->run(uuid: $flowUuid, subject: $subject, context: $context, sync: $sync);
		return new ObjectActionFlowStart(run: $flowRun, flowUuid: $flowUuid, sync: $sync);
	}//end start()
}//end class

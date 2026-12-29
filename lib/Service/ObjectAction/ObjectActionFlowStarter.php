<?php

/**
 * Starts the flow behind a flow or steps action body.
 *
 * Holds the writeOnly inputs aside while the run starts, finds the stored
 * flow the body names and queues it through the one flow engine. Answering
 * and recording the run stay with ObjectActionFlowRun.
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
 * Starts a flow or steps body, holding its writeOnly inputs only while it starts.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets and MacroActionBinding are the
 *   request-scoped secret holder and a stateless reader, as in the runner they came from.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
final class ObjectActionFlowStarter {

	/**
	 * Constructor.
	 *
	 * @param ObjectActionFlowEngines $engines The steps store, the flow engine and the macro resolver.
	 */
	public function __construct(
		private readonly ObjectActionFlowEngines $engines,
	) {
	}//end __construct()

	/**
	 * Start the run with the writeOnly inputs held aside, and release them afterwards.
	 *
	 * The held inputs are released whether the start succeeds or throws; a
	 * failure is rethrown for the caller to answer.
	 *
	 * @param FlowBodyRun          $run    The target, the action and the storable inputs.
	 * @param array<string, mixed> $secret The writeOnly inputs.
	 *
	 * @return ObjectActionFlowStart The started run.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function start(FlowBodyRun $run, array $secret): ObjectActionFlowStart {
		$ref = $this->holdSecrets(secret: $secret);

		try {
			return $this->queue(run: $run, context: $this->context(run: $run, ref: $ref));
		} finally {
			$this->releaseSecrets(ref: $ref);
		}
	}//end start()

	/**
	 * Hold the writeOnly inputs for the run.
	 *
	 * @param array<string, mixed> $secret The writeOnly inputs.
	 *
	 * @return string|null The holding reference, or null when there is nothing to hold.
	 */
	private function holdSecrets(array $secret): ?string {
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
	 */
	private function releaseSecrets(?string $ref): void {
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
	 */
	private function context(FlowBodyRun $run, ?string $ref): array {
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
	 */
	private function queue(FlowBodyRun $run, array $context): ObjectActionFlowStart {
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
	}//end queue()
}//end class

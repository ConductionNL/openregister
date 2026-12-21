<?php

/**
 * Starts the flow behind an action body: the named or declared flow, or the stored flow inline steps run as.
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
 * Starts the flow or steps body of an action through the one flow engine.
 *
 * Built by {@see ObjectActionFlowRun}.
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
}//end class

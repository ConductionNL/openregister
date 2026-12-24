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

use OCP\AppFramework\Http;

/**
 * The HTTP answer of an object action's flow run, and the record of its outcome.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
final class ObjectActionFlowAnswers {
	/**
	 * Take the engines and the recorder.
	 *
	 * @param ObjectActionFlowEngines  $engines  The step, macro and flow engines.
	 * @param ObjectActionRunRecorder $recorder Records the outcome of a run.
	 */
	public function __construct(
		private readonly ObjectActionFlowEngines $engines,
		private readonly ObjectActionRunRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * The answer for a started run, and its audit entry.
	 *
	 * @param FlowBodyRun           $run   The subject, the action and the storable inputs.
	 * @param ObjectActionFlowStart $start The started run.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function answerFor(FlowBodyRun $run, ObjectActionFlowStart $start): array {
		$definition = $run->definition;
		if ($start->isPending() === true) {
			$this->record(run: $run, outcome: $start->outcome(outcome: $start->pendingStatus(), changes: []));
			return $this->answer(status: Http::STATUS_ACCEPTED, body: $start->pendingBody(definition: $definition));
		}

		$changes = $this->engines->macros->changesOf(run: $start->run, flowUuid: $start->flowUuid);
		$this->record(run: $run, outcome: $start->outcome(outcome: $start->run->getOutcome(), changes: $changes));
		if ($start->isCompleted() === false) {
			return $this->answer(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: $start->endedBody(key: $definition->key));
		}

		$next = $this->engines->macros->nextForRun(flowUuid: $start->flowUuid, run: $start->run);
		return $this->answer(status: Http::STATUS_OK, body: $start->completedBody(definition: $definition, next: $next));
	}//end answerFor()

	/**
	 * Write the run's `action.run` entry.
	 *
	 * @param FlowBodyRun            $run     The subject, the action and the storable inputs.
	 * @param ObjectActionRunOutcome $outcome The outcome.
	 *
	 * @return void
	 */
	private function record(FlowBodyRun $run, ObjectActionRunOutcome $outcome): void {
		$this->recorder->record(object: $run->target->object, definition: $run->definition, inputs: $run->storable, outcome: $outcome);
	}//end record()

	/**
	 * An answer.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $body   The body.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function answer(int $status, array $body): array {
		return ['status' => $status, 'body' => $body];
	}//end answer()
}//end class

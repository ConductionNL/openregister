<?php

/**
 * Answers a started action body: records the outcome and says what the caller gets back.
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
use Throwable;

/**
 * The answer to a flow or steps body: 202 while it is pending, 422 when it
 * failed or ended otherwise than completed, 200 with the next step when it
 * completed; every outcome but a failure to start is recorded.
 *
 * Built by {@see ObjectActionFlowRun}.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
final class ObjectActionFlowAnswers {

	/**
	 * Constructor.
	 *
	 * @param ObjectActionFlowEngines $engines  The macro resolver, for a run's changes and next step.
	 * @param ObjectActionRunRecorder $recorder Records the run's outcome.
	 */
	public function __construct(
		private readonly ObjectActionFlowEngines $engines,
		private readonly ObjectActionRunRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * The answer to a body that could not be started.
	 *
	 * @param ObjectActionDefinition $definition The action.
	 * @param Throwable              $error      What went wrong.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function failed(ObjectActionDefinition $definition, Throwable $error): array {
		return $this->answer(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => $error->getMessage(), 'action' => $definition->key]);
	}//end failed()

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
	 */
	private function answer(int $status, array $body): array {
		return ['status' => $status, 'body' => $body];
	}//end answer()
}//end class

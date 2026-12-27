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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The flow and steps body of the action runner.
 *
 * Starting the flow (holding the writeOnly inputs, finding the stored flow)
 * is ObjectActionFlowStarter's; this answers the started run and records it.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
class ObjectActionFlowRun {

	/**
	 * Starts the flow behind the body.
	 *
	 * @var ObjectActionFlowStarter
	 */
	private readonly ObjectActionFlowStarter $starter;

	/**
	 * Constructor.
	 *
	 * @param ObjectActionFlowEngines $engines  The steps store, the flow engine and the macro resolver.
	 * @param ObjectActionInputs      $inputs   The writeOnly split.
	 * @param ObjectActionRunRecorder $recorder Writes the `action.run` entry.
	 * @param LoggerInterface         $logger   Diagnostics.
	 */
	public function __construct(
		private readonly ObjectActionFlowEngines $engines,
		private readonly ObjectActionInputs $inputs,
		private readonly ObjectActionRunRecorder $recorder,
		private readonly LoggerInterface $logger,
	) {
		$this->starter = new ObjectActionFlowStarter(engines: $engines);
	}//end __construct()

	/**
	 * Run a flow or steps body.
	 *
	 * A writeOnly input is held aside for the run's duration and never stored
	 * in the run's context.
	 *
	 * @param ObjectActionTarget     $target     The subject, its schema and its address as the caller named it.
	 * @param ObjectActionInvocation $invocation The checked action and its inputs, defaults resolved.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function run(ObjectActionTarget $target, ObjectActionInvocation $invocation): array {
		$definition          = $invocation->definition;
		[$storable, $secret] = $this->inputs->split(inputs: $invocation->inputs, writeOnly: $definition->writeOnlyInputs());
		$run = new FlowBodyRun(target: $target, definition: $definition, storable: $storable);

		try {
			$start = $this->starter->start(run: $run, secret: $secret);
		} catch (Throwable $e) {
			return $this->failed(definition: $definition, error: $e);
		}

		return $this->answerFor(run: $run, start: $start);
	}//end run()

	/**
	 * The answer when the flow could not be started, logged.
	 *
	 * @param ObjectActionDefinition $definition The action.
	 * @param Throwable              $error      What went wrong.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 */
	private function failed(ObjectActionDefinition $definition, Throwable $error): array {
		$this->logger->warning(
			'[ObjectActionRunner] Action "{action}" failed: {error}',
			['action' => $definition->key, 'error' => $error->getMessage(), 'exception' => $error]
		);

		return $this->answer(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => $error->getMessage(), 'action' => $definition->key]);
	}//end failed()

	/**
	 * The answer for a started run, and its audit entry.
	 *
	 * @param FlowBodyRun           $run   The subject, the action and the storable inputs.
	 * @param ObjectActionFlowStart $start The started run.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 */
	private function answerFor(FlowBodyRun $run, ObjectActionFlowStart $start): array {
		$definition = $run->definition;
		if ($start->isPending() === true) {
			$this->record(run: $run, start: $start, outcome: $start->pendingStatus(), changes: []);
			return $this->answer(status: Http::STATUS_ACCEPTED, body: $start->pendingBody(definition: $definition));
		}

		$changes = $this->engines->macros->changesOf(run: $start->run, flowUuid: $start->flowUuid);
		$this->record(run: $run, start: $start, outcome: $start->run->getOutcome(), changes: $changes);
		if ($start->isCompleted() === false) {
			return $this->answer(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: $start->endedBody(key: $definition->key));
		}

		$next = $this->engines->macros->nextForRun(flowUuid: $start->flowUuid, run: $start->run);
		return $this->answer(status: Http::STATUS_OK, body: $start->completedBody(definition: $definition, next: $next));
	}//end answerFor()

	/**
	 * Write the run's `action.run` entry.
	 *
	 * @param FlowBodyRun                                   $run     The subject, the action and the storable inputs.
	 * @param ObjectActionFlowStart                         $start   The started run.
	 * @param string                                        $outcome The run's outcome.
	 * @param array<int, array{step: string, kind: string}> $changes What the run changed.
	 *
	 * @return void
	 */
	private function record(FlowBodyRun $run, ObjectActionFlowStart $start, string $outcome, array $changes): void {
		$this->recorder->record(
			object: $run->target->object,
			definition: $run->definition,
			inputs: $run->storable,
			outcome: $start->outcome(outcome: $outcome, changes: $changes)
		);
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

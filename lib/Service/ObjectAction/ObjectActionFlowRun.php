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
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets and MacroActionBinding are the
 *   request-scoped secret holder and a stateless reader, as in the runner they came from.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
class ObjectActionFlowRun {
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
	}//end __construct()

	/**
	 * Starts the flow and holds the write-only inputs.
	 *
	 * @return ObjectActionFlowStarter
	 */
	private function starter(): ObjectActionFlowStarter {
		return new ObjectActionFlowStarter(engines: $this->engines);
	}//end starter()

	/**
	 * Answers the run and records its outcome.
	 *
	 * @return ObjectActionFlowAnswers
	 */
	private function answers(): ObjectActionFlowAnswers {
		return new ObjectActionFlowAnswers(engines: $this->engines, recorder: $this->recorder);
	}//end answers()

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
		$ref = $this->starter()->holdSecrets(secret: $secret);

		try {
			$start = $this->starter()->start(run: $run, context: $this->starter()->context(run: $run, ref: $ref));
		} catch (Throwable $e) {
			return $this->failed(definition: $definition, error: $e);
		} finally {
			$this->starter()->releaseSecrets(ref: $ref);
		}

		return $this->answers()->answerFor(run: $run, start: $start);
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

		return $this->answers()->answer(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => $error->getMessage(), 'action' => $definition->key]);
	}//end failed()
}//end class

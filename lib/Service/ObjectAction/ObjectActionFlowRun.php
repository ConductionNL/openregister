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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The flow and steps body of the action runner.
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
	 * Records the outcome and answers the caller.
	 *
	 * @var ObjectActionFlowAnswers
	 */
	private readonly ObjectActionFlowAnswers $answers;

	/**
	 * Constructor.
	 *
	 * @param ObjectActionFlowEngines $engines  The steps store, the flow engine and the macro resolver.
	 * @param ObjectActionInputs      $inputs   The writeOnly split.
	 * @param ObjectActionRunRecorder $recorder Writes the `action.run` entry.
	 * @param LoggerInterface         $logger   Diagnostics.
	 */
	public function __construct(
		ObjectActionFlowEngines $engines,
		private readonly ObjectActionInputs $inputs,
		ObjectActionRunRecorder $recorder,
		private readonly LoggerInterface $logger,
	) {
		$this->starter = new ObjectActionFlowStarter(engines: $engines);
		$this->answers = new ObjectActionFlowAnswers(engines: $engines, recorder: $recorder);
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
		$ref = $this->holdSecrets(secret: $secret);

		try {
			$start = $this->starter->start(run: $run, context: $this->context(run: $run, ref: $ref));
		} catch (Throwable $e) {
			return $this->failed(definition: $definition, error: $e);
		} finally {
			$this->releaseSecrets(ref: $ref);
		}

		return $this->answers->answerFor(run: $run, start: $start);
	}//end run()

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

		return $this->answers->failed(definition: $definition, error: $error);
	}//end failed()





}//end class

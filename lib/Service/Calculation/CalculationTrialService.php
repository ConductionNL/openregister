<?php

/**
 * OpenRegister CalculationTrialService
 *
 * Evaluates a calculation declaration that has not been saved, against a
 * sample payload or a named object, and returns the value or the error. No
 * schema is written and no object is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use DateTimeInterface;

/**
 * Try an expression before you save it.
 *
 * An expression that can only be tested by saving the schema and then saving
 * an object is an expression nobody experiments with. This runs the same
 * validator and the same evaluator the save path runs, against a payload the
 * author supplies or an object they name, and writes nothing either way.
 *
 * A named object is resolved by the caller, CalculationsController, with RBAC and tenancy
 * on. This service never looks an object up itself, so it cannot be handed an id that
 * skips the caller's read check.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class CalculationTrialService implements CalculationTrialServiceInterface {

	/**
	 * The synthetic name a trial declaration is validated under.
	 */
	private const TRIAL_NAME = '__trial';

	/**
	 * Declaration validator. Stateless, so this class builds it itself.
	 *
	 * @var CalculationAnnotationValidator
	 */
	private readonly CalculationAnnotationValidator $validator;

	/**
	 * Wire the validator, the evaluator and the payload builder.
	 *
	 * @param CalculationEvaluatorInterface $evaluator Pure expression evaluator.
	 * @param CalculationPayloadBuilder $payloadBuilder Shared @self/@ref/@aggregate payload prep.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CalculationEvaluatorInterface $evaluator,
		private readonly CalculationPayloadBuilder $payloadBuilder,
	) {
		$this->validator = new CalculationAnnotationValidator();
	}//end __construct()

	/**
	 * Evaluate an unsaved declaration against a sample payload.
	 *
	 * @param array<string, mixed> $declaration The `{type, expression}` declaration.
	 * @param array<string, mixed> $sample The sample object payload to evaluate against.
	 *
	 * @return array{ok: bool, value?: mixed, dependencies: array<int, string>, error?: array{code: string, message: string}} The trial result.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function trySample(array $declaration, array $sample): array {
		$errors = $this->validateAgainst(declaration: $declaration, availableProperties: array_keys($sample));
		if ($errors !== []) {
			return $this->failure(error: $errors[0], declaration: $declaration);
		}

		return $this->run(declaration: $declaration, payload: $sample);
	}//end trySample()

	/**
	 * Evaluate an unsaved declaration against an object that already exists.
	 *
	 * The object is read, never written: the value comes back in the response
	 * and nothing is persisted. The caller resolves the object with RBAC and
	 * tenancy on, so only an object the acting user may read arrives here.
	 *
	 * @param array<string, mixed> $declaration The `{type, expression}` declaration.
	 * @param TrialObject $target The object and its schema, already resolved for the acting user.
	 *
	 * @return array{ok: bool, value?: mixed, dependencies: array<int, string>, error?: array{code: string, message: string}} The trial result.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function tryObject(array $declaration, TrialObject $target): array {
		$properties = $target->schema->getProperties();
		$errors = $this->validateAgainst(declaration: $declaration, availableProperties: array_keys($properties));
		if ($errors !== []) {
			return $this->failure(error: $errors[0], declaration: $declaration);
		}

		$payload = $this->payloadBuilder->build(object: $target->object, schema: $target->schema);

		return $this->run(declaration: $declaration, payload: $payload);
	}//end tryObject()

	/**
	 * The refusal for a named object that is absent or that the caller may not read.
	 *
	 * Both cases answer the same way, so the trial cannot be used to learn
	 * whether an object the caller may not read exists.
	 *
	 * @param array<string, mixed> $declaration The declaration under trial.
	 * @param UnresolvedTrialObject $target The object id the caller named, and why the lookup failed.
	 *
	 * @return array{ok: bool, dependencies: array<int, string>, error: array{code: string, message: string}} The trial result.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function objectNotFound(array $declaration, UnresolvedTrialObject $target): array {
		return $this->failure(
			error: [
				'code' => 'calculation-trial-object-not-found',
				'message' => sprintf('Could not resolve object "%s": %s', $target->objectId, $target->reason),
			],
			declaration: $declaration
		);
	}//end objectNotFound()

	/**
	 * Validate the declaration the way a schema save validates it.
	 *
	 * @param array<string, mixed> $declaration The declaration under trial.
	 * @param array<int, string|int> $availableProperties The property names a `prop` node may read.
	 *
	 * @return array<int, array{code: string, message: string}> The validation errors, empty when valid.
	 */
	private function validateAgainst(array $declaration, array $availableProperties): array {
		$properties = [];
		foreach ($availableProperties as $name) {
			$properties[(string)$name] = ['type' => 'string'];
		}

		return $this->validator->validate(
			[
				'properties' => $properties,
				'x-openregister-calculations' => [self::TRIAL_NAME => $declaration],
			]
		);
	}//end validateAgainst()

	/**
	 * Evaluate the declaration and shape the answer.
	 *
	 * The evaluator runs with no sequence context, so a `sequence` node yields
	 * null in a trial rather than burning a running number on an experiment.
	 *
	 * @param array<string, mixed> $declaration The declaration under trial.
	 * @param array<string, mixed> $payload The payload to evaluate against.
	 *
	 * @return array{ok: bool, value?: mixed, dependencies: array<int, string>, error?: array{code: string, message: string}} The trial result.
	 */
	private function run(array $declaration, array $payload): array {
		$expression = ($declaration['expression'] ?? null);

		try {
			$value = $this->valueOf(payload: $payload, expression: $expression);
		} catch (EvaluationException $e) {
			return $this->failure(error: ['code' => 'calculation-trial-failed', 'message' => $e->getMessage()], declaration: $declaration);
		}

		return [
			'ok' => true,
			'value' => $value,
			'dependencies' => $this->evaluator->referencedProperties($expression),
		];
	}//end run()

	/**
	 * Evaluate the expression; a date comes back in ATOM form.
	 *
	 * @param array<string, mixed> $payload The payload to evaluate against.
	 * @param mixed $expression The expression under trial.
	 *
	 * @return mixed The value.
	 *
	 * @throws EvaluationException When the expression fails.
	 */
	private function valueOf(array $payload, mixed $expression): mixed {
		$value = $this->evaluator->evaluate($payload, $expression);
		if ($value instanceof DateTimeInterface) {
			$value = $value->format(DATE_ATOM);
		}

		return $value;
	}//end valueOf()

	/**
	 * Shape a refusal, carrying the derived dependency list so the author
	 * still sees what the expression reads.
	 *
	 * @param array{code: string, message: string} $error The error to report.
	 * @param array<string, mixed> $declaration The declaration under trial.
	 *
	 * @return array{ok: bool, dependencies: array<int, string>, error: array{code: string, message: string}} The trial result.
	 */
	private function failure(array $error, array $declaration): array {
		return [
			'ok' => false,
			'error' => $error,
			'dependencies' => $this->evaluator->referencedProperties(($declaration['expression'] ?? null)),
		];
	}//end failure()
}//end class

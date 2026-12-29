<?php

/**
 * The rules of a static-mode lifecycle annotation: its transitions and its initial, final and create states.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Checks every transition of a static-mode annotation (an object with a `from`
 * and a `to` that are both in the field's enum, plus its optional keys) and
 * that its `initial`, `final` and `createStates` name states of the enum.
 *
 * Split from LifecycleAnnotationValidator, which keeps the mode dispatch, the
 * field checks and the provider and graph modes, and asks this class about
 * the parts that are checked against the enum.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleStaticModeChecks {
	use LifecycleErrorBuilding;

	/**
	 * Constructor.
	 *
	 * @param LifecycleTransitionOptionsValidator $options The rules of a transition's optional keys.
	 * @param LifecycleDeclarationForms           $forms   The accepted forms of a declared state list.
	 */
	public function __construct(
		private readonly LifecycleTransitionOptionsValidator $options,
		private readonly LifecycleDeclarationForms $forms,
	) {
	}//end __construct()

	/**
	 * Validate every transition.
	 *
	 * @param array<mixed, mixed> $transitions The declared transitions.
	 * @param array<string, int>  $enumSet     The enum values as a set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validate(array $transitions, array $enumSet): array {
		$errors = [];
		foreach ($transitions as $action => $spec) {
			$context = ['action' => (string)$action, 'enumSet' => $enumSet];
			$errors = array_merge($errors, $this->validateTransition(spec: $spec, context: $context));
		}

		return $errors;
	}//end validate()

	/**
	 * Validate one static-mode transition.
	 *
	 * @param mixed                $spec    The transition declaration.
	 * @param array<string, mixed> $context The action name and the enum set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateTransition(mixed $spec, array $context): array {
		if (is_array($spec) === false) {
			$message = sprintf('Transition "%s" must be an object with `from` and `to`.', $context['action']);
			return [$this->error(code: 'lifecycle-transition-malformed', message: $message)];
		}

		return array_merge(
			$this->validateTransitionFrom(spec: $spec, context: $context),
			$this->validateTransitionTo(spec: $spec, context: $context),
			$this->options->validate(spec: $spec, action: $context['action'])
		);
	}//end validateTransition()

	/**
	 * Check a transition's `from`: a state or a non-empty list of states, all in the enum.
	 *
	 * @param array<string, mixed> $spec    The transition declaration.
	 * @param array<string, mixed> $context The action name and the enum set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateTransitionFrom(array $spec, array $context): array {
		$from = $this->fromStates(from: ($spec['from'] ?? null));
		if ($from === []) {
			$message = sprintf('Transition "%s" must declare a non-empty `from` array.', $context['action']);
			return [$this->error(code: 'lifecycle-from-missing', message: $message)];
		}

		$errors = [];
		foreach ($from as $fromState) {
			if (isset($context['enumSet'][(string)$fromState]) === false) {
				$template = 'Transition "%s" lists "from" state "%s" which is not in the field\'s enum.';
				$errors[] = $this->error(code: 'lifecycle-from-not-in-enum', message: sprintf($template, $context['action'], (string)$fromState));
			}
		}

		return $errors;
	}//end validateTransitionFrom()

	/**
	 * A transition's `from` as a list of states.
	 *
	 * @param mixed $from The declared value.
	 *
	 * @return array<mixed> The states; none when the value is not a state or a list.
	 */
	private function fromStates(mixed $from): array {
		if (is_string($from) === true && $from !== '') {
			return [$from];
		}

		if (is_array($from) === true) {
			return $from;
		}

		return [];
	}//end fromStates()

	/**
	 * Check a transition's `to`: a non-empty string in the enum.
	 *
	 * @param array<string, mixed> $spec    The transition declaration.
	 * @param array<string, mixed> $context The action name and the enum set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateTransitionTo(array $spec, array $context): array {
		$to = ($spec['to'] ?? null);
		if (is_string($to) === false || $to === '') {
			$message = sprintf('Transition "%s" must declare a string `to` value.', $context['action']);
			return [$this->error(code: 'lifecycle-to-missing', message: $message)];
		}

		if (isset($context['enumSet'][$to]) === false) {
			$message = sprintf('Transition "%s" `to` value "%s" is not in the field\'s enum.', $context['action'], $to);
			return [$this->error(code: 'lifecycle-to-not-in-enum', message: $message)];
		}

		return [];
	}//end validateTransitionTo()

	/**
	 * Check that `initial` and the `final` values are states of the enum.
	 *
	 * `final` in the reference form `{ from, field }` names rows in another
	 * schema, so it is shape-checked but not enum-checked.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 * @param array<string, int>   $enumSet    The enum values as a set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validateInitialAndFinal(array $annotation, array $enumSet): array {
		$errors = [];
		$initial = (string)$annotation['initial'];
		if (isset($enumSet[$initial]) === false) {
			$message = sprintf('x-openregister-lifecycle.initial "%s" is not in the field\'s enum.', $initial);
			$errors[] = $this->error(code: 'lifecycle-initial-not-in-enum', message: $message);
		}

		return array_merge($errors, $this->validateFinal(final: ($annotation['final'] ?? []), enumSet: $enumSet));
	}//end validateInitialAndFinal()

	/**
	 * Check `final`: its form, then, for a list of states, each state against the enum.
	 *
	 * @param mixed              $final   The declared value.
	 * @param array<string, int> $enumSet The enum values as a set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateFinal(mixed $final, array $enumSet): array {
		$finalError = $this->forms->validateForm(final: $final);
		if ($finalError !== null) {
			return [$finalError];
		}

		if ($this->forms->isReferenceForm(final: $final) === true || is_array($final) === false) {
			return [];
		}

		return $this->finalStateErrors(final: $final, enumSet: $enumSet);
	}//end validateFinal()

	/**
	 * Check each listed final state against the enum.
	 *
	 * @param array<mixed>       $final   The listed states.
	 * @param array<string, int> $enumSet The enum values as a set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function finalStateErrors(array $final, array $enumSet): array {
		$errors = [];
		foreach ($final as $finalState) {
			if (isset($enumSet[(string)$finalState]) === false) {
				$message = sprintf('x-openregister-lifecycle.final value "%s" is not in the field\'s enum.', $finalState);
				$errors[] = $this->error(code: 'lifecycle-final-not-in-enum', message: $message);
			}
		}

		return $errors;
	}//end finalStateErrors()

	/**
	 * Check that `createStates`, the states a create may start in besides `initial`, is a list of enum states.
	 *
	 * @param mixed              $createStates The declared value.
	 * @param array<string, int> $enumSet      The enum values as a set.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-a-create-starts-in-the-declared-initial-state
	 */
	public function validateCreateStates(mixed $createStates, array $enumSet): array {
		if (is_array($createStates) === false || array_is_list($createStates) === false) {
			return [$this->error(code: 'lifecycle-create-states-malformed', message: 'x-openregister-lifecycle.createStates must be a list of states.')];
		}

		$errors = [];
		foreach ($createStates as $state) {
			if ($this->isEnumState(state: $state, enumSet: $enumSet) === false) {
				$message = sprintf('x-openregister-lifecycle.createStates value "%s" is not in the field\'s enum.', json_encode($state));
				$errors[] = $this->error(code: 'lifecycle-create-state-not-in-enum', message: $message);
			}
		}

		return $errors;
	}//end validateCreateStates()

	/**
	 * Whether a value is a string state of the enum.
	 *
	 * @param mixed              $state   The value.
	 * @param array<string, int> $enumSet The enum values as a set.
	 *
	 * @return bool
	 */
	private function isEnumState(mixed $state, array $enumSet): bool {
		return is_string($state) === true && isset($enumSet[$state]) === true;
	}//end isEnumState()
}//end class

<?php

/**
 * The rules a static-mode transition map has to meet: each `from` and `to` in the enum.
 *
 * Split from LifecycleAnnotationValidator, which keeps the choice of mode and
 * the static-mode checks of the field, `initial`, `final` and `createStates`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Validates every transition of a static-mode annotation against the field's enum:
 * its shape, its `from` states, its `to` state and its optional keys.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleStaticTransitionsValidator {

	use LifecycleErrorBuilding;

	/**
	 * Owns the rules of a transition's optional keys.
	 *
	 * @var LifecycleTransitionOptionsValidator
	 */
	private readonly LifecycleTransitionOptionsValidator $options;

	/**
	 * Constructor: the options validator is a pure shape check, so this class builds it itself.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->options = new LifecycleTransitionOptionsValidator();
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
		$toState = ($spec['to'] ?? null);
		if (is_string($toState) === false || $toState === '') {
			$message = sprintf('Transition "%s" must declare a string `to` value.', $context['action']);
			return [$this->error(code: 'lifecycle-to-missing', message: $message)];
		}

		if (isset($context['enumSet'][$toState]) === false) {
			$message = sprintf('Transition "%s" `to` value "%s" is not in the field\'s enum.', $context['action'], $toState);
			return [$this->error(code: 'lifecycle-to-not-in-enum', message: $message)];
		}

		return [];
	}//end validateTransitionTo()
}//end class

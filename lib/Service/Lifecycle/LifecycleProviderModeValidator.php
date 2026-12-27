<?php

/**
 * The rules a provider-mode lifecycle annotation has to meet.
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
 * Validates a provider-mode annotation: a provider that can be resolved, a
 * declared field, well-formed endpoints and no second mode beside it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleProviderModeValidator {

	use LifecycleFieldCheck;
	use LifecycleErrorBuilding;

	/**
	 * Owns the shape rules for `initial` and `final`.
	 *
	 * @var LifecycleDeclarationForms
	 */
	private readonly LifecycleDeclarationForms $forms;

	/**
	 * Constructor: the forms check is a pure shape check, so this class builds it itself.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->forms = new LifecycleDeclarationForms();
	}//end __construct()

	/**
	 * Validate a provider-mode annotation.
	 *
	 * Provider mode delegates the whole state machine to an app service, so
	 * the schema cannot be asked what the states are: the enum requirement is
	 * relaxed exactly as it is for graph mode, where the field is a `$ref`.
	 * What IS checked is that the delegation can be performed at all, because
	 * a provider that resolves to nothing fails at render time, on a GET, in
	 * front of a user.
	 *
	 * Declaring `transitions` or `graph` beside `provider` is REFUSED rather
	 * than resolved by precedence. The engine does have a precedence order,
	 * but an author who wrote two modes on one field meant one of them, and
	 * the one the engine drops would silently never run. That is the same
	 * mistake the graph `condition` refusal already guards against: a rule
	 * that reads as enforced and is not.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 * @param array<string, mixed> $schema Full schema definition.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validate(array $annotation, array $schema): array {
		return array_merge(
			$this->validateProviderName(provider: ($annotation['provider'] ?? null)),
			$this->declaredFieldErrors(annotation: $annotation, schema: $schema),
			$this->forms->validateEndpoints(annotation: $annotation),
			$this->validateProviderModeConflicts(annotation: $annotation)
		);
	}//end validate()

	/**
	 * Check that `provider` can name something resolvable: a non-empty string, a DI tag or an FQCN.
	 *
	 * @param mixed $provider The declared value.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateProviderName(mixed $provider): array {
		if (is_string($provider) === true && trim($provider) !== '') {
			return [];
		}

		$message = 'x-openregister-lifecycle.provider must be a non-empty string naming a '
			. 'registered LifecycleActionProviderInterface service.';

		return [$this->error(code: 'lifecycle-provider-invalid', message: $message)];
	}//end validateProviderName()

	/**
	 * Refuse a second lifecycle mode declared beside `provider`.
	 *
	 * An empty `transitions: {}` or `graph: {}` declares no second mode, so it
	 * is not a conflict; anything else is. See {@see validate()}
	 * for why this refuses rather than leaning on the engine's precedence.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateProviderModeConflicts(array $annotation): array {
		$template = 'x-openregister-lifecycle declares both `provider` and `%s`. A field has one '
			. 'lifecycle mode: declare the transitions in the schema or in the provider, not both.';

		$errors = [];
		foreach (['transitions', 'graph'] as $rival) {
			if (isset($annotation[$rival]) === true && $annotation[$rival] !== []) {
				$errors[] = $this->error(code: 'lifecycle-provider-mode-conflict', message: sprintf($template, $rival));
			}
		}

		return $errors;
	}//end validateProviderModeConflicts()
}//end class

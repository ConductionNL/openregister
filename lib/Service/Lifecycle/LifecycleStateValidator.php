<?php

/**
 * OpenRegister LifecycleStateValidator
 *
 * Schema-save validation of `x-openregister-lifecycle.states`: the per-state
 * field rules, the state conditions, and the transition inputs they contradict.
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
 * The `states` half of the lifecycle annotation's validation.
 *
 * It lives in its own class rather than inside {@see LifecycleAnnotationValidator}
 * because that class already validated three annotation modes and was at 975
 * lines; adding the state rules to it pushed it past 1,500 and past the
 * excessive-class-length threshold. The split is along the seam the annotation
 * already has: `transitions` describe the edges, `states` describe the nodes.
 *
 * Every check here REFUSES rather than warns. A field rule naming a property
 * that does not exist matches nothing, which reads as enforced and is not, and
 * that is the failure mode the whole change exists to close.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) A shape validator's complexity IS
 *   its branch count: every accepted spelling and every refusal is one branch, and each
 *   one is a message a schema author reads. Collapsing them would trade a readable
 *   refusal for a lower number.
 */
final class LifecycleStateValidator {

	/**
	 * Validates one state's `fields` block.
	 *
	 * @var StateFieldsValidator
	 */
	private readonly StateFieldsValidator $fields;

	/**
	 * Constructor.
	 *
	 * @param StateConditionValidator $conditions Validates the state and field rule conditions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly StateConditionValidator $conditions = new StateConditionValidator(),
	) {
		$this->fields = new StateFieldsValidator(conditions: $this->conditions);
	}//end __construct()

	/**
	 * Validate `x-openregister-lifecycle.states`.
	 *
	 * The three refusals the change names are all here: a field the schema does
	 * not declare, a state the lifecycle does not declare, and a condition
	 * naming a property that does not exist. Each is refused at schema save
	 * rather than warned about, because a field rule that silently matches
	 * nothing reads as enforced and is not — the same reason a malformed
	 * transition `condition` is refused.
	 *
	 * @param array<string, mixed>  $annotation The normalised annotation block.
	 * @param StateDeclarationScope $scope      The schema's declared properties and the declared states.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validateStates(array $annotation, StateDeclarationScope $scope): array {
		$states = ($annotation['states'] ?? null);
		return (self::statesShapeErrors(states: $states, enumSet: $scope->enumSet) ?? $this->validateStateMap(states: $states, scope: $scope));
	}//end validateStates()

	/**
	 * What a `states` block is checked against: the schema's declared properties and the declared states.
	 *
	 * @param array<string, mixed>    $schema  Full schema definition.
	 * @param array<string, int>|null $enumSet The declared states, or null when the mode does not publish them.
	 *
	 * @return StateDeclarationScope The scope.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function scopeOf(array $schema, ?array $enumSet): StateDeclarationScope {
		return new StateDeclarationScope(properties: self::declaredProperties(schema: $schema), enumSet: $enumSet);
	}//end scopeOf()

	/**
	 * Validate every block of a well-shaped `states` map.
	 *
	 * @param array<string, mixed>  $states The declared `states` map.
	 * @param StateDeclarationScope $scope  The schema's properties and the lifecycle's declared states.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 */
	private function validateStateMap(array $states, StateDeclarationScope $scope): array {
		$errors = [];
		foreach ($states as $state => $block) {
			$site        = new StateConditionSite(state: (string)$state, label: '', properties: $scope->properties);
			$stateErrors = self::unknownStateErrors(state: $site->state, enumSet: $scope->enumSet);
			$errors      = array_merge($errors, ($stateErrors ?? $this->validateStateBlock(block: $block, site: $site)));
		}

		return $errors;
	}//end validateStateMap()

	/**
	 * No errors for an absent `states` block, the refusal for a malformed one, the unknown names of a
	 * list of state names, or null for a usable map.
	 *
	 * Shipped schemas (decidiq's register among them) declare `states` as the
	 * plain list of names the lifecycle knows, with no per-state block. Read as
	 * a map, its keys are the list positions 0, 1, 2 and every one of them is
	 * "not in the field's enum", which refuses the schema at import. A name
	 * carries no block, so only the name itself is checked against the enum.
	 *
	 * @param mixed                   $states  The declared `states` block.
	 * @param array<string, int>|null $enumSet The declared states, or null when the mode does not publish them.
	 *
	 * @return array<int, array{code: string, message: string}>|null The errors, or null to go on validating.
	 */
	private static function statesShapeErrors(mixed $states, array|null $enumSet): array|null {
		if ($states === null) {
			return [];
		}

		if (self::isMalformed(states: $states) === true) {
			$message = 'x-openregister-lifecycle.states must be a non-empty map of state names to blocks.';
			return [self::error(code: 'lifecycle-states-malformed', message: $message)];
		}

		$names = self::stateNames(states: $states);
		if ($names === null) {
			return null;
		}

		return self::unknownNamesErrors(names: $names, enumSet: $enumSet);
	}//end statesShapeErrors()

	/**
	 * Whether the `states` block is not a non-empty map.
	 *
	 * @param mixed $states The declared `states` block.
	 *
	 * @return bool True when it is malformed.
	 */
	private static function isMalformed(mixed $states): bool {
		return is_array($states) === false || $states === [];
	}//end isMalformed()

	/**
	 * The declared state names when `states` is a list of non-empty strings, else null.
	 *
	 * @param array $states The declared `states` block.
	 *
	 * @return array<int, string>|null The names, or null when the block is not such a list.
	 */
	private static function stateNames(array $states): ?array {
		$names = array_filter($states, static fn (mixed $state): bool => is_string($state) === true && $state !== '');
		if (array_is_list($states) === false || count($names) !== count($states)) {
			return null;
		}

		return $names;
	}//end stateNames()

	/**
	 * The errors for every state name the declared set does not know.
	 *
	 * @param array<int, string>      $names   The state names.
	 * @param array<string, int>|null $enumSet The declared states, or null when the mode does not publish them.
	 *
	 * @return array<int, array{code: string, message: string}> The errors.
	 */
	private static function unknownNamesErrors(array $names, ?array $enumSet): array {
		$errors = [];
		foreach ($names as $name) {
			$errors = array_merge($errors, (self::unknownStateErrors(state: $name, enumSet: $enumSet) ?? []));
		}

		return $errors;
	}//end unknownNamesErrors()

	/**
	 * The schema's declared properties, or an empty map when it declares none.
	 *
	 * @param array<string, mixed> $schema Full schema definition.
	 *
	 * @return array<string, mixed> The declared properties.
	 */
	private static function declaredProperties(array $schema): array {
		if (is_array(($schema['properties'] ?? null)) === true) {
			return $schema['properties'];
		}

		return [];
	}//end declaredProperties()

	/**
	 * The refusal for a state the field's enum does not declare, or null.
	 *
	 * @param string                  $state   The state name.
	 * @param array<string, int>|null $enumSet The declared states, or null when the mode does not publish them.
	 *
	 * @return array<int, array{code: string, message: string}>|null The refusal, or null when the state is known.
	 */
	private static function unknownStateErrors(string $state, ?array $enumSet): ?array {
		if ($enumSet === null || isset($enumSet[$state]) === true) {
			return null;
		}

		$message = sprintf(
			'x-openregister-lifecycle.states declares state "%s" which is not in the field\'s enum.',
			$state
		);
		return [self::error(code: 'lifecycle-state-unknown', message: $message)];
	}//end unknownStateErrors()

	/**
	 * Validate one declared state's block: its field rules, then its conditions.
	 *
	 * @param mixed              $block The state block.
	 * @param StateConditionSite $site  The state and properties the block sits in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateStateBlock(mixed $block, StateConditionSite $site): array {
		if (is_array($block) === false) {
			$message = sprintf('x-openregister-lifecycle.states."%s" must be an object.', $site->state);
			return [self::error(code: 'lifecycle-state-malformed', message: $message)];
		}

		return array_merge(
			self::freezesObjectErrors(block: $block, state: $site->state),
			self::refusesDeleteErrors(block: $block, state: $site->state),
			$this->fields->validate(block: $block, site: $site),
			$this->conditions->validateBlock(block: $block, site: $site)
		);
	}//end validateStateBlock()

	/**
	 * The refusal for a `freezesObject` that is present and not a boolean.
	 *
	 * A string `"true"` would read as a freeze to a person and as nothing to
	 * the listener, so it is refused instead of silently ignored.
	 *
	 * @param array<string, mixed> $block The state block.
	 * @param string               $state The state name.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	private static function freezesObjectErrors(array $block, string $state): array {
		if (array_key_exists('freezesObject', $block) === false || is_bool($block['freezesObject']) === true) {
			return [];
		}

		$message = sprintf('x-openregister-lifecycle.states."%s".freezesObject must be true or false.', $state);
		return [self::error(code: 'lifecycle-state-freezes-object-malformed', message: $message)];
	}//end freezesObjectErrors()

	/**
	 * The refusals for a `refusesDelete` that is not a boolean, or a message that is not text.
	 *
	 * A string `"true"` would read as a refusal to a person and as nothing to
	 * the delete guard, so it is refused instead of silently ignored.
	 *
	 * @param array<string, mixed> $block The state block.
	 * @param string               $state The state name.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
	 */
	private static function refusesDeleteErrors(array $block, string $state): array {
		$errors = [];
		if (array_key_exists('refusesDelete', $block) === true && is_bool($block['refusesDelete']) === false) {
			$message  = sprintf('x-openregister-lifecycle.states."%s".refusesDelete must be true or false.', $state);
			$errors[] = self::error(code: 'lifecycle-state-refuses-delete-malformed', message: $message);
		}

		if (array_key_exists('refusesDeleteMessage', $block) === true && is_string($block['refusesDeleteMessage']) === false) {
			$message  = sprintf('x-openregister-lifecycle.states."%s".refusesDeleteMessage must be text.', $state);
			$errors[] = self::error(code: 'lifecycle-state-refuses-delete-malformed', message: $message);
		}

		return $errors;
	}//end refusesDeleteErrors()

	/**
	 * A transition may not ask for a field the state it leads to hides.
	 *
	 * The two declarations would otherwise contradict each other at run time:
	 * the form asks for the value and the render strips it back out, and the
	 * user fills in a field that vanishes. Refusing the pair at schema save is
	 * the only moment both halves are in front of the same reader.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 * @param mixed $transitions The declared transitions.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validateInputsAgainstHiddenFields(array $annotation, mixed $transitions): array {
		$states = ($annotation['states'] ?? null);
		if (is_array($states) === false || is_array($transitions) === false) {
			return [];
		}

		$errors = [];
		foreach ($transitions as $action => $spec) {
			foreach (self::hiddenInputHits(spec: $spec, states: $states) as $hit) {
				$errors[] = self::hiddenInputError(action: (string)$action, hit: $hit);
			}
		}

		return $errors;
	}//end validateInputsAgainstHiddenFields()

	/**
	 * The refusal for a transition asking for an input its target state hides.
	 *
	 * @param string                               $action The transition's action name.
	 * @param array{field: string, target: string} $hit    The hidden input and the state hiding it.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private static function hiddenInputError(string $action, array $hit): array {
		$message = sprintf(
			'Transition "%s" asks for input "%s", which state "%s" hides.',
			$action,
			$hit['field'],
			$hit['target']
		);
		return self::error(code: 'lifecycle-input-hidden-in-target', message: $message);
	}//end hiddenInputError()

	/**
	 * Every input a transition asks for that its target state hides, in declaration order.
	 *
	 * @param mixed                $spec   The declared transition.
	 * @param array<string, mixed> $states The declared state blocks.
	 *
	 * @return array<int, array{field: string, target: string}> The hidden inputs and the state hiding them.
	 */
	private static function hiddenInputHits(mixed $spec, array $states): array {
		if (is_array($spec) === false || is_array(($spec['inputs'] ?? null)) === false) {
			return [];
		}

		$target = (string)($spec['to'] ?? '');
		$hidden = self::hiddenFieldsOf(block: ($states[$target] ?? null));
		$hits   = [];
		foreach ($spec['inputs'] as $input) {
			$field = self::inputFieldName(input: $input);
			if (in_array($field, $hidden, true) === true) {
				$hits[] = ['field' => $field, 'target' => $target];
			}
		}

		return $hits;
	}//end hiddenInputHits()

	/**
	 * The field a declared input asks for, as a bare name or under `field`, or null.
	 *
	 * @param mixed $input The declared input.
	 *
	 * @return string|null The field name.
	 */
	private static function inputFieldName(mixed $input): ?string {
		if (is_string($input) === true) {
			return $input;
		}

		if (is_array($input) === true && is_string(($input['field'] ?? null)) === true) {
			return $input['field'];
		}

		return null;
	}//end inputFieldName()

	/**
	 * Every field name a state block hides, whatever the rule's conditions.
	 *
	 * The check this feeds is a contradiction between two declarations, not a
	 * runtime decision, so a conditionally hidden field counts: the transition
	 * would ask for a field that sometimes vanishes, which is the same mistake.
	 * A malformed entry is skipped rather than thrown on, because this feeds a
	 * cross-check and the shape itself is refused elsewhere.
	 *
	 * @param mixed $block The state block.
	 *
	 * @return array<int, string> The hidden field names.
	 */
	private static function hiddenFieldsOf(mixed $block): array {
		$entries = null;
		if (is_array($block) === true) {
			$entries = ($block['fields']['hidden'] ?? null);
		}

		if (is_array($entries) === false) {
			return [];
		}

		$hidden = [];
		foreach ($entries as $entry) {
			$hidden = array_merge($hidden, self::namedFieldsOf(entry: $entry));
		}

		return $hidden;
	}//end hiddenFieldsOf()

	/**
	 * The non-empty string field names one hidden entry declares.
	 *
	 * @param mixed $entry The declared entry.
	 *
	 * @return array<int, string> The field names, in declaration order.
	 */
	private static function namedFieldsOf(mixed $entry): array {
		if (is_array($entry) === false) {
			return [];
		}

		return array_values(
			array_filter(
				self::declaredNames(entry: $entry),
				static fn (mixed $name): bool => is_string($name) === true && $name !== ''
			)
		);
	}//end namedFieldsOf()

	/**
	 * The field names an entry declares, under `fields` or `field`, as a list.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return array<mixed> The declared names, or an empty list when none are declared.
	 */
	private static function declaredNames(array $entry): array {
		$names = ($entry['fields'] ?? ($entry['field'] ?? null));
		if (is_string($names) === true) {
			return [$names];
		}

		if (is_array($names) === true) {
			return $names;
		}

		return [];
	}//end declaredNames()

	/**
	 * One validation error.
	 *
	 * @param string $code    The error code.
	 * @param string $message The message a schema author reads.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private static function error(string $code, string $message): array {
		return ['code' => $code, 'message' => $message];
	}//end error()
}//end class

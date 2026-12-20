<?php

/**
 * OpenRegister StateFieldBlockValidator
 *
 * Schema-save validation of one lifecycle state's `fields` block: the rule
 * kinds, the entries under each kind, their field names, groups and conditions.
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
 * The `fields` half of a lifecycle state's validation.
 *
 * Split out of {@see LifecycleStateValidator}, which validates the state map
 * itself (names, freeze and delete flags, conditions) and hands each block's
 * `fields` here. Every check REFUSES rather than warns: a field rule naming a
 * property that does not exist matches nothing, which reads as enforced and is not.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class StateFieldBlockValidator {

	/**
	 * The rule kinds a state's `fields` block may declare.
	 *
	 * @var array<int, string>
	 */
	private const FIELD_RULE_KINDS = ['hidden', 'readOnly', 'required'];

	/**
	 * Constructor.
	 *
	 * @param StateConditionValidator $conditions Validates the field rule conditions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly StateConditionValidator $conditions,
	) {
	}//end __construct()

	/**
	 * Validate one state's `fields` block.
	 *
	 * @param array<string, mixed> $block The state block.
	 * @param StateConditionSite   $site  The state and properties the block sits in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validate(array $block, StateConditionSite $site): array {
		$fields = ($block['fields'] ?? null);
		if ($fields === null) {
			return [];
		}

		if (is_array($fields) === false || $fields === []) {
			return [self::fieldsMalformedError(state: $site->state)];
		}

		$errors = [];
		foreach ($fields as $kind => $entries) {
			$scope  = new StateFieldRuleScope(state: $site->state, kind: (string)$kind, properties: $site->properties);
			$errors = array_merge($errors, $this->validateFieldRuleKind(entries: $entries, scope: $scope));
		}

		return $errors;
	}//end validate()

	/**
	 * The refusal for a `fields` block that is not a non-empty object.
	 *
	 * @param string $state The state name.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private static function fieldsMalformedError(string $state): array {
		$message = sprintf(
			'x-openregister-lifecycle.states."%s".fields must be a non-empty object of '
			. '"hidden", "readOnly" and/or "required" lists.',
			$state
		);
		return self::error(code: 'lifecycle-state-fields-malformed', message: $message);
	}//end fieldsMalformedError()

	/**
	 * Validate the entries one rule kind of a `fields` block declares.
	 *
	 * @param mixed               $entries The entries declared under the kind.
	 * @param StateFieldRuleScope $scope   The state, rule kind and properties the entries sit in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateFieldRuleKind(mixed $entries, StateFieldRuleScope $scope): array {
		$kindError = self::fieldRuleKindError(entries: $entries, scope: $scope);
		if ($kindError !== null) {
			return [$kindError];
		}

		$errors = [];
		foreach ($entries as $entry) {
			$errors = array_merge($errors, $this->validateFieldRuleEntry(entry: $entry, scope: $scope));
		}

		return $errors;
	}//end validateFieldRuleKind()

	/**
	 * The error for an unknown rule kind or a kind with no entries, or null.
	 *
	 * @param mixed               $entries The entries declared under the kind.
	 * @param StateFieldRuleScope $scope   The state, rule kind and properties the entries sit in.
	 *
	 * @return array{code: string, message: string}|null The error, or null.
	 */
	private static function fieldRuleKindError(mixed $entries, StateFieldRuleScope $scope): ?array {
		$prefix = sprintf('x-openregister-lifecycle.states."%s".fields', $scope->state);
		if (in_array($scope->kind, self::FIELD_RULE_KINDS, true) === false) {
			$allowed = implode(', ', self::FIELD_RULE_KINDS);
			$message = sprintf('%s declares "%s"; only %s are rule kinds.', $prefix, $scope->kind, $allowed);
			return self::error(code: 'lifecycle-state-fields-unknown-kind', message: $message);
		}

		if (is_array($entries) === false || $entries === []) {
			$message = sprintf('%s."%s" must be a non-empty list of entries.', $prefix, $scope->kind);
			return self::error(code: 'lifecycle-state-fields-malformed', message: $message);
		}

		return null;
	}//end fieldRuleKindError()

	/**
	 * Validate one `{fields, groups, when}` entry.
	 *
	 * @param mixed               $entry The declared entry.
	 * @param StateFieldRuleScope $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateFieldRuleEntry(mixed $entry, StateFieldRuleScope $scope): array {
		$shapeError = $this->fieldRuleEntryShapeError(entry: $entry, scope: $scope);
		if ($shapeError !== null) {
			return [$shapeError];
		}

		$errors = $this->validateFieldRuleNames(names: self::fieldRuleNames(entry: $entry), scope: $scope);

		$groupError = $this->validateFieldRuleGroups(entry: $entry, scope: $scope);
		if ($groupError !== null) {
			$errors[] = $groupError;
		}

		return array_merge($errors, $this->validateFieldRuleCondition(entry: $entry, scope: $scope));
	}//end validateFieldRuleEntry()

	/**
	 * Validate an entry's optional `when` (or `condition`) clause.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param StateFieldRuleScope  $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateFieldRuleCondition(array $entry, StateFieldRuleScope $scope): array {
		$when = ($entry['when'] ?? ($entry['condition'] ?? null));
		if ($when === null) {
			return [];
		}

		$site = new StateConditionSite(
			state: $scope->state,
			label: sprintf('fields."%s" condition', $scope->kind),
			properties: $scope->properties
		);
		return $this->conditions->validate(condition: $when, site: $site);
	}//end validateFieldRuleCondition()

	/**
	 * The error for an entry that is not an object or names no field, or null.
	 *
	 * @param mixed               $entry The declared entry.
	 * @param StateFieldRuleScope $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array{code: string, message: string}|null The error, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function fieldRuleEntryShapeError(mixed $entry, StateFieldRuleScope $scope): ?array {
		if (is_array($entry) === false) {
			return [
				'code' => 'lifecycle-state-field-entry-malformed',
				'message' => 'An entry of ' . $scope->path() . ' must be an object with a "fields" list.',
			];
		}

		if (self::fieldRuleNames(entry: $entry) === []) {
			return [
				'code' => 'lifecycle-state-field-entry-malformed',
				'message' => 'An entry of ' . $scope->path() . ' must name at least one field.',
			];
		}

		return null;
	}//end fieldRuleEntryShapeError()

	/**
	 * The field names an entry declares, under `fields` or `field`, as a list.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return array<mixed> The declared names, or an empty list when none are declared.
	 */
	private static function fieldRuleNames(array $entry): array {
		$names = ($entry['fields'] ?? ($entry['field'] ?? null));
		if (is_string($names) === true) {
			return [$names];
		}

		if (is_array($names) === false) {
			return [];
		}

		return $names;
	}//end fieldRuleNames()

	/**
	 * Check every name an entry declares is a string the schema declares as a property.
	 *
	 * @param array<mixed>        $names The declared names.
	 * @param StateFieldRuleScope $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateFieldRuleNames(array $names, StateFieldRuleScope $scope): array {
		$errors = [];
		foreach ($names as $name) {
			$error = self::fieldRuleNameError(name: $name, scope: $scope);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end validateFieldRuleNames()

	/**
	 * The error for a declared name that is not a string or not a declared property, or null.
	 *
	 * @param mixed               $name  The declared name.
	 * @param StateFieldRuleScope $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array{code: string, message: string}|null The error, or null.
	 */
	private static function fieldRuleNameError(mixed $name, StateFieldRuleScope $scope): ?array {
		if (is_string($name) === false || $name === '') {
			$message = $scope->path() . ' names a field that is not a string.';
			return self::error(code: 'lifecycle-state-field-entry-malformed', message: $message);
		}

		if (isset($scope->properties[$name]) === true) {
			return null;
		}

		$message = sprintf('%s names field "%s", which is not declared in `properties`.', $scope->path(), $name);
		return self::error(code: 'lifecycle-state-field-missing', message: $message);
	}//end fieldRuleNameError()

	/**
	 * Validate an entry's optional `groups` clause.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param StateFieldRuleScope  $scope The state, rule kind and properties the entry sits in.
	 *
	 * @return array{code: string, message: string}|null The error, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateFieldRuleGroups(array $entry, StateFieldRuleScope $scope): ?array {
		$groups = ($entry['groups'] ?? null);
		// Absent (read as '') and a single group id are both well-formed.
		if (is_string(($groups ?? '')) === true) {
			return null;
		}

		if (is_array($groups) === false || $groups === []) {
			$message = $scope->path() . ' declares `groups` that is neither '
				. 'a group id nor a non-empty list of them. Omit `groups` to apply the rule to everyone.';
			return self::error(code: 'lifecycle-state-field-groups-malformed', message: $message);
		}

		return self::groupMemberError(groups: $groups, scope: $scope);
	}//end validateFieldRuleGroups()

	/**
	 * The error for the first listed group that is not a non-empty string, or null.
	 *
	 * @param array<mixed>        $groups The listed groups.
	 * @param StateFieldRuleScope $scope  The state, rule kind and properties the entry sits in.
	 *
	 * @return array{code: string, message: string}|null The error, or null.
	 */
	private static function groupMemberError(array $groups, StateFieldRuleScope $scope): ?array {
		foreach ($groups as $group) {
			if (is_string($group) === false || $group === '') {
				$message = $scope->path() . ' lists a group that is not a non-empty string.';
				return self::error(code: 'lifecycle-state-field-groups-malformed', message: $message);
			}
		}

		return null;
	}//end groupMemberError()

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

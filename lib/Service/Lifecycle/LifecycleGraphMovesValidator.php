<?php

/**
 * The shape rules for a graph block's `form`, `sideMoves` and `reopen`.
 *
 * A form names schema properties the actor fills with a move; a side move sets
 * a second (boolean) property; a reopen names the sibling it returns to and the
 * action it requires. None of the three may write the lifecycle field itself,
 * and a side move may not take an action name the engine already gives out.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Validates the graph-mode extras at schema save.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One shape check per declared key, each answering its own error.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleGraphMovesValidator {

	/**
	 * The errors of a graph block's `form`, `sideMoves` and `reopen`.
	 *
	 * @param array<string, mixed> $graph  The `graph` block.
	 * @param array<string, mixed> $schema The full schema definition.
	 * @param string               $field  The lifecycle field.
	 *
	 * @return list<array{code: string, message: string}> The errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validate(array $graph, array $schema, string $field): array {
		$properties = ($schema['properties'] ?? []);
		if (is_array($properties) === false) {
			$properties = [];
		}

		$errors = [];
		if (array_key_exists('form', $graph) === true) {
			$errors = $this->formErrors(form: $graph['form'], where: 'graph.form', context: ['properties' => $properties, 'field' => $field]);
			$errors = array_merge($errors, $this->formOnErrors(form: $graph['form']));
		}

		if (array_key_exists('sideMoves', $graph) === true) {
			$errors = array_merge($errors, $this->sideMoveErrors(sideMoves: $graph['sideMoves'], context: ['properties' => $properties, 'field' => $field]));
		}

		if (array_key_exists('reopen', $graph) === true) {
			$errors = array_merge($errors, $this->reopenErrors(reopen: $graph['reopen'], context: ['properties' => $properties, 'field' => $field]));
		}

		return $errors;
	}//end validate()

	/**
	 * The errors of one `form`: declared properties, required among them, never the lifecycle field.
	 *
	 * @param mixed                $form    The `form` declaration.
	 * @param string               $where   Where it sits, for the message.
	 * @param array<string, mixed> $context The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function formErrors(mixed $form, string $where, array $context): array {
		$properties = ($form['properties'] ?? null);
		if (is_array($form) === false || is_array($properties) === false || $properties === []) {
			return [self::formError(message: sprintf('x-openregister-lifecycle.%s must declare a non-empty `properties` list.', $where))];
		}

		$errors = array_values(
			array_filter(
				array_map(
					fn (mixed $property): ?array => $this->formPropertyError(property: $property, where: $where, context: $context),
					$properties
				)
			)
		);

		return array_merge($errors, $this->formRequiredErrors(required: ($form['required'] ?? []), properties: $properties, where: $where));
	}//end formErrors()

	/**
	 * The error of one name in a form's `properties`: undeclared, or the lifecycle field itself.
	 *
	 * @param mixed                $property The listed property name.
	 * @param string               $where    Where the form sits, for the message.
	 * @param array<string, mixed> $context  The schema `properties` and the lifecycle `field`.
	 *
	 * @return array{code: string, message: string}|null Null when the name is valid.
	 */
	private function formPropertyError(mixed $property, string $where, array $context): ?array {
		if (is_string($property) === false || isset($context['properties'][$property]) === false) {
			return self::formError(
				message: sprintf('x-openregister-lifecycle.%s property "%s" is not declared in `properties`.', $where, self::shown(value: $property))
			);
		}

		if ($property === $context['field']) {
			return self::formError(message: sprintf('x-openregister-lifecycle.%s may not name the lifecycle field "%s".', $where, $property));
		}

		return null;
	}//end formPropertyError()

	/**
	 * The errors of a form's `required`: a list, each entry one of the form's `properties`.
	 *
	 * @param mixed        $required   The `required` declaration.
	 * @param array<mixed> $properties The form's `properties`.
	 * @param string       $where      Where the form sits, for the message.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function formRequiredErrors(mixed $required, array $properties, string $where): array {
		if (is_array($required) === false) {
			return [self::formError(message: sprintf('x-openregister-lifecycle.%s.required must be a list.', $where))];
		}

		$errors = [];
		foreach ($required as $name) {
			if (is_string($name) === false || in_array($name, $properties, true) === false) {
				$errors[] = self::formError(
					message: sprintf('x-openregister-lifecycle.%s.required "%s" is not one of its `properties`.', $where, self::shown(value: $name))
				);
			}
		}

		return $errors;
	}//end formRequiredErrors()

	/**
	 * The error of a graph form's `on`, when it is neither `any` nor `final`.
	 *
	 * @param mixed $form The graph's `form`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function formOnErrors(mixed $form): array {
		if (is_array($form) === false || array_key_exists('on', $form) === false || in_array($form['on'], ['any', 'final'], true) === true) {
			return [];
		}

		return [self::formError(message: 'x-openregister-lifecycle.graph.form.on must be one of any|final.')];
	}//end formOnErrors()

	/**
	 * The errors of `sideMoves`: a map of named moves, each setting a boolean property or carrying a form.
	 *
	 * @param mixed                $sideMoves The `sideMoves` declaration.
	 * @param array<string, mixed> $context   The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function sideMoveErrors(mixed $sideMoves, array $context): array {
		if (is_array($sideMoves) === false || $sideMoves === [] || array_is_list($sideMoves) === true) {
			return [self::sideMoveError(message: 'x-openregister-lifecycle.graph.sideMoves must be a map of named side moves.')];
		}

		$errors = [];
		foreach ($sideMoves as $name => $sideMove) {
			$errors = array_merge($errors, $this->namedSideMoveErrors(name: (string) $name, sideMove: $sideMove, context: $context));
		}

		return $errors;
	}//end sideMoveErrors()

	/**
	 * The errors of one entry of `sideMoves`: a free action name, an object, then its own shape.
	 *
	 * @param string               $name     The side move's name.
	 * @param mixed                $sideMove The side move.
	 * @param array<string, mixed> $context  The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function namedSideMoveErrors(string $name, mixed $sideMove, array $context): array {
		if ($name === GraphMoveCatalogue::REOPEN || str_starts_with($name, 'move-to-') === true) {
			return [self::sideMoveError(
				message: sprintf('x-openregister-lifecycle.graph.sideMoves "%s" takes an action name the graph already uses.', $name)
			)];
		}

		if (is_array($sideMove) === false) {
			return [self::sideMoveError(message: sprintf('x-openregister-lifecycle.graph.sideMoves "%s" must be an object.', $name))];
		}

		return $this->oneSideMoveErrors(name: $name, sideMove: $sideMove, context: $context);
	}//end namedSideMoveErrors()

	/**
	 * The errors of one side move: its field a declared property other than the lifecycle field, `set` a boolean.
	 *
	 * @param string               $name     The side move's name.
	 * @param array<string, mixed> $sideMove The side move.
	 * @param array<string, mixed> $context  The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function oneSideMoveErrors(string $name, array $sideMove, array $context): array {
		$where = sprintf('graph.sideMoves.%s', $name);
		$field = ($sideMove['field'] ?? null);
		$hasForm = array_key_exists('form', $sideMove);
		if ($field === null && $hasForm === false) {
			return [self::sideMoveError(message: sprintf('x-openregister-lifecycle.%s must declare a `field` or a `form`.', $where))];
		}

		$errors = $this->sideMoveFieldErrors(sideMove: $sideMove, where: $where, context: $context);
		if (self::isBadLabel(declaration: $sideMove) === true) {
			$errors[] = self::sideMoveError(message: sprintf('x-openregister-lifecycle.%s.label must be a non-empty string.', $where));
		}

		if ($hasForm === true) {
			$errors = array_merge($errors, $this->formErrors(form: $sideMove['form'], where: $where . '.form', context: $context));
		}

		return $errors;
	}//end oneSideMoveErrors()

	/**
	 * The errors of a side move's `field` and `set`, when it declares a field.
	 *
	 * @param array<string, mixed> $sideMove The side move.
	 * @param string               $where    Where it sits, for the message.
	 * @param array<string, mixed> $context  The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function sideMoveFieldErrors(array $sideMove, string $where, array $context): array {
		$field = ($sideMove['field'] ?? null);
		if ($field === null) {
			return [];
		}

		$errors = [];
		if (self::namesOtherDeclaredProperty(field: $field, context: $context) === false) {
			$errors[] = self::sideMoveError(
				message: sprintf('x-openregister-lifecycle.%s.field must name a declared property other than the lifecycle field.', $where)
			);
		}

		if (is_bool($sideMove['set'] ?? null) === false) {
			$errors[] = self::sideMoveError(message: sprintf('x-openregister-lifecycle.%s.set must be true or false.', $where));
		}

		return $errors;
	}//end sideMoveFieldErrors()

	/**
	 * Whether a side move's field names a declared property other than the lifecycle field.
	 *
	 * @param mixed                $field   The declared field.
	 * @param array<string, mixed> $context The schema `properties` and the lifecycle `field`.
	 *
	 * @return bool
	 */
	private static function namesOtherDeclaredProperty(mixed $field, array $context): bool {
		return is_string($field) === true && isset($context['properties'][$field]) === true && $field !== $context['field'];
	}//end namesOtherDeclaredProperty()

	/**
	 * Whether a declaration carries a `label` that is not a non-empty string.
	 *
	 * @param array<string, mixed> $declaration The declaration.
	 *
	 * @return bool
	 */
	private static function isBadLabel(array $declaration): bool {
		if (array_key_exists('label', $declaration) === false) {
			return false;
		}

		return is_string($declaration['label']) === false || $declaration['label'] === '';
	}//end isBadLabel()

	/**
	 * The errors of `reopen`: `to` is `first`, a uuid or a filter; `requires` a non-empty action.
	 *
	 * @param mixed                $reopen  The `reopen` declaration.
	 * @param array<string, mixed> $context The schema `properties` and the lifecycle `field`.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	private function reopenErrors(mixed $reopen, array $context): array {
		if (is_array($reopen) === false) {
			return [self::reopenError(message: 'x-openregister-lifecycle.graph.reopen must be an object.')];
		}

		$errors = [];
		if (self::isReopenTarget(target: ($reopen['to'] ?? 'first')) === false) {
			$errors[] = self::reopenError(
				message: 'x-openregister-lifecycle.graph.reopen.to must be "first", a sibling uuid or a {property: value} filter.'
			);
		}

		if (self::isBadRequires(reopen: $reopen) === true) {
			$errors[] = self::reopenError(message: 'x-openregister-lifecycle.graph.reopen.requires must name an action.');
		}

		if (array_key_exists('form', $reopen) === true) {
			$errors = array_merge($errors, $this->formErrors(form: $reopen['form'], where: 'graph.reopen.form', context: $context));
		}

		return $errors;
	}//end reopenErrors()

	/**
	 * Whether a reopen `to` is a non-empty string (`first` or a uuid) or a non-empty filter map.
	 *
	 * @param mixed $target The declared target.
	 *
	 * @return bool
	 */
	private static function isReopenTarget(mixed $target): bool {
		if (is_string($target) === true) {
			return $target !== '';
		}

		return is_array($target) === true && $target !== [] && array_is_list($target) === false;
	}//end isReopenTarget()

	/**
	 * Whether a reopen declares a `requires` that does not name an action.
	 *
	 * @param array<string, mixed> $reopen The `reopen` declaration.
	 *
	 * @return bool
	 */
	private static function isBadRequires(array $reopen): bool {
		if (array_key_exists('requires', $reopen) === false) {
			return false;
		}

		return is_string($reopen['requires']) === false || trim($reopen['requires']) === '';
	}//end isBadRequires()

	/**
	 * A declared value as a message shows it: the string, else its type.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function shown(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return gettype($value);
	}//end shown()

	/**
	 * One error entry.
	 *
	 * @param string $code    The error code.
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string}
	 */
	private static function error(string $code, string $message): array {
		return ['code' => $code, 'message' => $message];
	}//end error()

	/**
	 * One `lifecycle-graph-form-invalid` error.
	 *
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string}
	 */
	private static function formError(string $message): array {
		return self::error(code: 'lifecycle-graph-form-invalid', message: $message);
	}//end formError()

	/**
	 * One `lifecycle-graph-sidemove-invalid` error.
	 *
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string}
	 */
	private static function sideMoveError(string $message): array {
		return self::error(code: 'lifecycle-graph-sidemove-invalid', message: $message);
	}//end sideMoveError()

	/**
	 * One `lifecycle-graph-reopen-invalid` error.
	 *
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string}
	 */
	private static function reopenError(string $message): array {
		return self::error(code: 'lifecycle-graph-reopen-invalid', message: $message);
	}//end reopenError()
}//end class

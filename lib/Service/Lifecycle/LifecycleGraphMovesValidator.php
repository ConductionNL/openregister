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

		$check  = new LifecycleGraphMovesCheck(properties: $properties, field: $field);
		$errors = [];
		if (array_key_exists('form', $graph) === true) {
			$errors = $check->formErrors(form: $graph['form'], where: 'graph.form');
			$errors = array_merge($errors, LifecycleGraphMovesCheck::formOnErrors(form: $graph['form']));
		}

		if (array_key_exists('sideMoves', $graph) === true) {
			$errors = array_merge($errors, $check->sideMoveErrors(sideMoves: $graph['sideMoves']));
		}

		if (array_key_exists('reopen', $graph) === true) {
			$errors = array_merge($errors, $check->reopenErrors(reopen: $graph['reopen']));
		}

		return $errors;
	}//end validate()
}//end class

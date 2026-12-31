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

		$check = new LifecycleGraphMovesCheck(properties: $properties, field: $field);

		return array_merge(
			$this->formErrors(check: $check, graph: $graph),
			$this->sideMoveErrors(check: $check, graph: $graph),
			$this->reopenErrors(check: $check, graph: $graph)
		);
	}//end validate()

	/**
	 * The errors of the graph block's `form`: none when the key is absent.
	 *
	 * @param LifecycleGraphMovesCheck $check The check over the schema's properties.
	 * @param array<string, mixed>     $graph The `graph` block.
	 *
	 * @return list<array{code: string, message: string}> The errors (empty = valid).
	 */
	private function formErrors(LifecycleGraphMovesCheck $check, array $graph): array {
		if (array_key_exists('form', $graph) === false) {
			return [];
		}

		return array_merge(
			$check->formErrors(form: $graph['form'], where: 'graph.form'),
			$check->formOnErrors(form: $graph['form'])
		);
	}//end formErrors()

	/**
	 * The errors of the graph block's `sideMoves`: none when the key is absent.
	 *
	 * @param LifecycleGraphMovesCheck $check The check over the schema's properties.
	 * @param array<string, mixed>     $graph The `graph` block.
	 *
	 * @return list<array{code: string, message: string}> The errors (empty = valid).
	 */
	private function sideMoveErrors(LifecycleGraphMovesCheck $check, array $graph): array {
		if (array_key_exists('sideMoves', $graph) === false) {
			return [];
		}

		return $check->sideMoveErrors(sideMoves: $graph['sideMoves']);
	}//end sideMoveErrors()

	/**
	 * The errors of the graph block's `reopen`: none when the key is absent.
	 *
	 * @param LifecycleGraphMovesCheck $check The check over the schema's properties.
	 * @param array<string, mixed>     $graph The `graph` block.
	 *
	 * @return list<array{code: string, message: string}> The errors (empty = valid).
	 */
	private function reopenErrors(LifecycleGraphMovesCheck $check, array $graph): array {
		if (array_key_exists('reopen', $graph) === false) {
			return [];
		}

		return $check->reopenErrors(reopen: $graph['reopen']);
	}//end reopenErrors()
}//end class

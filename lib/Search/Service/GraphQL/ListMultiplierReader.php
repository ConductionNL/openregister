<?php

/**
 * List Multiplier Reader
 *
 * Reads the list multiplier a GraphQL field gets from its `first` argument.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
 */

namespace OCA\OpenRegister\Search\Service\GraphQL;

use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ValueNode;
use GraphQL\Language\AST\VariableNode;

/**
 * Resolves the `first` argument of a field to a cost multiplier.
 */
class ListMultiplierReader {

	/**
	 * Get the list multiplier for a field (from the `first` argument).
	 *
	 * @param FieldNode $field The field node
	 * @param array<string, mixed>|null $variables Query variables
	 *
	 * @return int The multiplier
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
	 */
	public function forField(FieldNode $field, ?array $variables): int {
		foreach ($field->arguments as $arg) {
			if ($arg->name->value !== 'first') {
				continue;
			}

			$multiplier = $this->argumentMultiplier(value: $arg->value, variables: $variables);
			if ($multiplier !== null) {
				return $multiplier;
			}
		}

		return 1;
	}//end forField()

	/**
	 * The multiplier one `first` argument gives: its int literal, or the numeric variable it names.
	 *
	 * Variable references (e.g. `$limit` in `first: $limit`) are resolved against the query variables.
	 *
	 * @param ValueNode                 $value     The argument value
	 * @param array<string, mixed>|null $variables Query variables
	 *
	 * @return int|null The multiplier, at least 1, or null when this argument gives none
	 */
	private function argumentMultiplier(ValueNode $value, ?array $variables): ?int {
		if ($value instanceof IntValueNode) {
			return max(1, (int)$value->value);
		}

		if ($value instanceof VariableNode === false) {
			return null;
		}

		return $this->variableMultiplier(name: $value->name->value, variables: $variables);
	}//end argumentMultiplier()

	/**
	 * The multiplier a `first: $name` variable gives: its numeric value, at least 1.
	 *
	 * @param string                    $name      The variable name
	 * @param array<string, mixed>|null $variables Query variables
	 *
	 * @return int|null The multiplier, or null when there are no variables or the value is not numeric
	 */
	private function variableMultiplier(string $name, ?array $variables): ?int {
		if ($variables === null) {
			return null;
		}

		$variable = ($variables[$name] ?? null);
		if (is_numeric(value: $variable) === true) {
			return max(1, (int)$variable);
		}

		return null;
	}//end variableMultiplier()
}//end class

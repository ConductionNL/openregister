<?php

/**
 * Where a selection set sits while a query's complexity is analysed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service\GraphQL
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\GraphQL;

use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ValueNode;
use GraphQL\Language\AST\VariableNode;

/**
 * The nesting depth of a selection set and the query variables it can read.
 */
final class SelectionContext {
	/**
	 * Constructor.
	 *
	 * @param int                       $depth     Nesting depth of the selection set.
	 * @param array<string, mixed>|null $variables Query variables.
	 */
	public function __construct(
		public readonly int $depth,
		public readonly ?array $variables,
	) {
	}//end __construct()

	/**
	 * The context one level deeper.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
	 */
	public function deeper(): self {
		return new self(depth: ($this->depth + 1), variables: $this->variables);
	}//end deeper()

	/**
	 * Get the list multiplier for a field (from the `first` argument).
	 *
	 * @param FieldNode $field The field node
	 *
	 * @return int The multiplier
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
	 */
	public function listMultiplier(FieldNode $field): int {
		foreach ($field->arguments as $arg) {
			if ($arg->name->value !== 'first') {
				continue;
			}

			$multiplier = $this->argumentMultiplier(value: $arg->value);
			if ($multiplier !== null) {
				return $multiplier;
			}
		}

		return 1;
	}//end listMultiplier()

	/**
	 * The multiplier one `first` argument gives: its int literal, or the numeric variable it names.
	 *
	 * Variable references (e.g. `$limit` in `first: $limit`) are resolved against the query variables.
	 *
	 * @param ValueNode $value The argument value
	 *
	 * @return int|null The multiplier, at least 1, or null when this argument gives none
	 */
	private function argumentMultiplier(ValueNode $value): ?int {
		if ($value instanceof IntValueNode) {
			return max(1, (int)$value->value);
		}

		if ($value instanceof VariableNode === false) {
			return null;
		}

		return $this->variableMultiplier(name: $value->name->value);
	}//end argumentMultiplier()

	/**
	 * The multiplier a `first: $name` variable gives: its numeric value, at least 1.
	 *
	 * @param string $name The variable name
	 *
	 * @return int|null The multiplier, or null when there are no variables or the value is not numeric
	 */
	private function variableMultiplier(string $name): ?int {
		if ($this->variables === null) {
			return null;
		}

		$variable = ($this->variables[$name] ?? null);
		if (is_numeric(value: $variable) === true) {
			return max(1, (int)$variable);
		}

		return null;
	}//end variableMultiplier()
}//end class

<?php

/**
 * OpenRegister ConditionAst
 *
 * Whether a node is a well-formed JSON-AST expression.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;

/**
 * The JSON-AST shape check, over the evaluator's own operator table.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * schema save path's declaration validators (listed in phpmd.xml StaticAccess).
 * Split out of ConditionDialect, whose isWellFormedAst() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @spec openspec/specs/flow-engine/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class ConditionAst {

	/**
	 * Whether a node is a well-formed JSON-AST expression.
	 *
	 * The operator set is read from {@see CalculationEvaluator::operators()},
	 * the same table the evaluator's `match` dispatches on, so an operator
	 * added to the evaluator is accepted here in the same edit and a condition
	 * can never be refused for an operator the engine would have run.
	 *
	 * `lit` is not descended into: its argument is a literal, and a literal
	 * that happens to be a single-key map is data, not an expression.
	 *
	 * The operators whose catalogue arity is `dict` (`dateAdd`, `dateDiff`,
	 * `sequence`) take a NAMED-KEY object rather than a list, so their argument
	 * is walked value by value. Reading that object as a node instead would
	 * refuse every one of them: a three-key map is not a single-key node. The
	 * arity is read from the catalogue rather than listed here, so an operator
	 * that joins them later needs no edit in this file.
	 *
	 * @param mixed $node The node to check.
	 *
	 * @return bool True when every operator in the tree is one the evaluator holds.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function isWellFormed(mixed $node): bool {
		if (is_array($node) === false) {
			// A bare scalar is a literal operand, which is well formed.
			return true;
		}

		if (array_is_list($node) === true) {
			return self::everyItemIsWellFormed(items: $node);
		}

		if (count($node) !== 1) {
			return false;
		}

		$op = (string)array_key_first($node);

		return self::isWellFormedOperation(op: $op, args: $node[$op]);
	}//end isWellFormed()

	/**
	 * Whether one operator and its argument are well formed.
	 *
	 * @param string $op The operator key.
	 * @param mixed $args The operator's argument.
	 *
	 * @return bool True when the evaluator holds the operator and every node below it.
	 */
	private static function isWellFormedOperation(string $op, mixed $args): bool {
		if (array_key_exists($op, CalculationEvaluator::operators()) === false) {
			return false;
		}

		if ($op === 'lit') {
			return true;
		}

		if (CalculationEvaluator::operators()[$op]['arity'] === 'dict') {
			return is_array($args) === true && self::everyItemIsWellFormed(items: array_values($args)) === true;
		}

		return self::isWellFormed(node: $args);
	}//end isWellFormedOperation()

	/**
	 * Whether every item of a list is a well-formed node or literal.
	 *
	 * @param array<int, mixed> $items The items.
	 *
	 * @return bool True when all of them are.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private static function everyItemIsWellFormed(array $items): bool {
		foreach ($items as $item) {
			if (self::isWellFormed(node: $item) === false) {
				return false;
			}
		}

		return true;
	}//end everyItemIsWellFormed()
}//end class

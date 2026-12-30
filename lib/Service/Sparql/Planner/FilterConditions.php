<?php

/**
 * OpenRegister FilterConditions
 *
 * Turns FILTER comparisons into plan filter conditions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;

/**
 * Turns a FILTER that is a conjunction of comparisons between a variable and a literal into plan
 * filter conditions on the variable's column. A comparison on a variable the pattern does not bind
 * is an error in SPARQL, so the filter is false and the pattern matches nothing (null). Any other
 * expression needs the function library (task F.2) and answers `unsupported_feature`. Literals
 * reach the condition as their lexical form; XSD-typed comparison is task F.2.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class FilterConditions {

	private const OPERATORS = ['=' => 'eq', '!=' => 'ne', '<' => 'lt', '>' => 'gt', '<=' => 'lte', '>=' => 'gte'];

	private const MIRRORED = ['eq' => 'eq', 'ne' => 'ne', 'lt' => 'gt', 'gt' => 'lt', 'lte' => 'gte', 'gte' => 'lte'];

	/**
	 * Create the converter for one pattern's variables.
	 *
	 * @param array<string, ColumnRef> $variables Term key to its column.
	 */
	public function __construct(
		private readonly array $variables,
	) {
	}//end __construct()

	/**
	 * The conditions of a filter expression, added to the ones already there.
	 *
	 * @param array<string,mixed> $expression The FILTER expression.
	 * @param array<string,mixed> $conditions The conditions so far.
	 *
	 * @return array<string,mixed>|null The conditions, or null when the filter is always false.
	 *
	 * @throws SparqlPlanningException For an expression other than a conjunction of comparisons.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function apply(array $expression, array $conditions): ?array {
		if (($expression['op'] ?? null) === '&&') {
			return $this->conjunction(arguments: $expression['args'], conditions: $conditions);
		}

		[$variable, $operator, $value] = self::comparison(expression: $expression);
		$ref = ($this->variables['?'.$variable] ?? null);
		if ($ref === null) {
			return null;
		}

		return self::with(conditions: $conditions, condition: [$ref->name(), $operator, $value]);
	}//end apply()

	/**
	 * Every argument of a conjunction applied in turn.
	 *
	 * @param list<array<string,mixed>> $arguments  The conjuncts.
	 * @param array<string,mixed>       $conditions The conditions so far.
	 *
	 * @return array<string,mixed>|null
	 */
	private function conjunction(array $arguments, array $conditions): ?array {
		foreach ($arguments as $argument) {
			$conditions = $this->apply(expression: $argument, conditions: $conditions);
			if ($conditions === null) {
				return null;
			}
		}

		return $conditions;
	}//end conjunction()

	/**
	 * The conditions with one more comparison on a column.
	 *
	 * @param array<string,mixed>                    $conditions The conditions so far.
	 * @param array{0: string, 1: string, 2: string} $condition  The column, operator and value.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws SparqlPlanningException For a second comparison with the same operator on a column.
	 */
	private static function with(array $conditions, array $condition): array {
		[$key, $operator, $value] = $condition;
		$existing = self::comparisonsOn(conditions: $conditions, key: $key);
		if (isset($existing[$operator]) === true) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'two '.$operator.' comparisons on one variable'
			);
		}

		$existing[$operator] = $value;
		$conditions[$key]    = $existing;

		return $conditions;
	}//end with()

	/**
	 * The comparisons already on a column, a bound value read as `eq`.
	 *
	 * @param array<string,mixed> $conditions The conditions so far.
	 * @param string              $key        The column.
	 *
	 * @return array<string,mixed>
	 */
	private static function comparisonsOn(array $conditions, string $key): array {
		$existing = ($conditions[$key] ?? []);
		if (is_array($existing) === false) {
			return ['eq' => $existing];
		}

		return $existing;
	}//end comparisonsOn()

	/**
	 * The variable, operator and literal of one comparison, the variable always on the left.
	 *
	 * @param array<string,mixed> $expression The expression.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 *
	 * @throws SparqlPlanningException For anything other than a variable compared with a literal.
	 */
	private static function comparison(array $expression): array {
		$operator       = self::operator(expression: $expression);
		[$left, $right] = $expression['args'];
		if (($left['type'] ?? '') === 'literal') {
			[$left, $right] = [$right, $left];
			$operator       = self::MIRRORED[$operator];
		}

		if (($left['type'] ?? '') !== 'var' || ($right['type'] ?? '') !== 'literal') {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'a FILTER comparison other than a variable with a literal'
			);
		}

		return [(string) $left['value'], $operator, (string) $right['value']];
	}//end comparison()

	/**
	 * The plan operator of a binary comparison.
	 *
	 * @param array<string,mixed> $expression The expression.
	 *
	 * @return string
	 *
	 * @throws SparqlPlanningException For anything other than a binary comparison.
	 */
	private static function operator(array $expression): string {
		$operator = (self::OPERATORS[($expression['op'] ?? '')] ?? null);
		if ($operator === null || count($expression['args'] ?? []) !== 2) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'a FILTER expression other than a comparison'
			);
		}

		return $operator;
	}//end operator()
}//end class

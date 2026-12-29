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
 * expression needs the function library (task F.2) and answers `unsupported_feature`.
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
	 * The conditions of a filter expression, added to the ones already there.
	 *
	 * @param array<string,mixed>      $expression The FILTER expression.
	 * @param array<string, ColumnRef> $variables  Term key to its column.
	 * @param array<string, mixed>     $conditions The conditions so far.
	 *
	 * @return array<string, mixed>|null The conditions, or null when the filter is always false.
	 *
	 * @throws SparqlPlanningException For an expression other than a conjunction of comparisons.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function add(array $expression, array $variables, array $conditions): ?array {
		if (($expression['op'] ?? null) === '&&') {
			foreach ($expression['args'] as $argument) {
				$conditions = $this->add(expression: $argument, variables: $variables, conditions: $conditions);
				if ($conditions === null) {
					return null;
				}
			}

			return $conditions;
		}

		[$variable, $operator, $value] = self::comparison(expression: $expression);
		if (isset($variables['?'.$variable]) === false) {
			return null;
		}

		$key      = $variables['?'.$variable]->name();
		$existing = ($conditions[$key] ?? []);
		if (is_array($existing) === false) {
			$existing = ['eq' => $existing];
		}

		if (isset($existing[$operator]) === true) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'two '.$operator.' comparisons on one variable'
			);
		}

		$existing[$operator] = $value;
		$conditions[$key]    = $existing;

		return $conditions;
	}//end add()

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
		$operator = self::OPERATORS[($expression['op'] ?? '')] ?? null;
		$args     = ($expression['args'] ?? []);
		if ($operator === null || count($args) !== 2) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'a FILTER expression other than a comparison'
			);
		}

		[$left, $right] = $args;
		if (($left['type'] ?? '') === 'literal' && ($right['type'] ?? '') === 'var') {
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
}//end class

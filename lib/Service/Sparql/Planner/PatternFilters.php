<?php

/**
 * OpenRegister PatternFilters
 *
 * Places FILTER conditions above a planned pattern.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;

/**
 * Places a planned pattern's own conditions (its bound terms) and its FILTER comparisons in one
 * Filter above the pattern, or answers null when a FILTER is always false for it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PatternFilters {

	/**
	 * Create the placement for one planned pattern.
	 *
	 * @param PatternPlan $planned The planned pattern.
	 */
	public function __construct(
		private readonly PatternPlan $planned,
	) {
	}//end __construct()

	/**
	 * The pattern's root under its conditions, or null when a filter is always false.
	 *
	 * @param list<array<string,mixed>> $filters The FILTER expressions.
	 *
	 * @return PlanNode|null
	 *
	 * @throws SparqlPlanningException For a FILTER the planner cannot compile yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function root(array $filters): ?PlanNode {
		$conditions = $this->conditions(filters: $filters);
		if ($conditions === null) {
			return null;
		}

		if ($conditions === []) {
			return $this->planned->root;
		}

		return new Filter(input: $this->planned->root, condition: $conditions);
	}//end root()

	/**
	 * The pattern's own conditions with every filter's added, or null when a filter is always false.
	 *
	 * @param list<array<string,mixed>> $filters The FILTER expressions.
	 *
	 * @return array<string,mixed>|null
	 */
	private function conditions(array $filters): ?array {
		$filtering  = new FilterConditions(variables: $this->planned->bindings->variables());
		$conditions = $this->planned->bindings->conditions();
		foreach ($filters as $filter) {
			$conditions = $filtering->apply(expression: $filter, conditions: $conditions);
			if ($conditions === null) {
				return null;
			}
		}

		return $conditions;
	}//end conditions()
}//end class

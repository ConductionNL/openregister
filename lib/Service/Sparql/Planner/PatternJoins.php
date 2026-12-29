<?php

/**
 * OpenRegister PatternJoins
 *
 * Composes group plans into unions and joins.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;

/**
 * Composes subject-group plans: the candidate scans of one group unioned, each side projected
 * to the group's variables in one order, and the groups joined left to right on their shared
 * variables.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PatternJoins {
	/**
	 * The union of a group's candidate scans, each projected to the group's variables in one order.
	 *
	 * @param list<PatternPlan> $sides The candidates' plans, all for the same variables.
	 * @param string            $alias The union alias.
	 *
	 * @return PatternPlan
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function unioned(array $sides, string $alias): PatternPlan {
		$order = array_keys($sides[0]->variables);
		$root  = null;
		foreach ($sides as $position => $side) {
			$node = $side->root;
			if ($side->conditions !== []) {
				$node = new Filter(input: $node, condition: $side->conditions);
			}

			$node = new Project(input: $node, columns: array_map(static fn (string $key): ColumnRef => $side->variables[$key], $order));
			if ($root === null) {
				$root = $node;
				continue;
			}

			$root = new Union(left: $root, right: $node, alias: $alias.$position);
		}

		$variables = [];
		foreach ($order as $key) {
			$variables[$key] = new ColumnRef(alias: $alias.(count($sides) - 1), column: $sides[0]->variables[$key]->column);
		}

		return new PatternPlan(root: $root, variables: $variables);
	}//end unioned()

	/**
	 * The groups joined left to right on their shared variables.
	 *
	 * @param PatternPlan       $first The first group plan.
	 * @param list<PatternPlan> $plans The other group plans.
	 *
	 * @return PatternPlan
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function joined(PatternPlan $first, array $plans): PatternPlan {
		$result = $first;
		foreach ($plans as $plan) {
			$pairs = [];
			foreach (array_intersect_key($result->variables, $plan->variables) as $key => $left) {
				$pairs[] = [$left, $plan->variables[$key]];
			}

			$result = new PatternPlan(
				root: new Join(sides: new JoinSides(left: $result->root, right: $plan->root), pairs: $pairs),
				variables: $result->variables + $plan->variables,
				conditions: array_merge($result->conditions, $plan->conditions)
			);
		}

		return $result;
	}//end joined()
}//end class

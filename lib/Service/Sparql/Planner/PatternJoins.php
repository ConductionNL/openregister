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
 * Composes subject-group plans: the candidate scans of one group unioned, each side filtered by its
 * own conditions and projected to the group's variables in one order, and the groups joined left
 * to right on their shared variables. A UNION ALL takes its column names from its first side, so
 * the union's variables read the first candidate's column names.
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
	 * The union of a group's candidate scans.
	 *
	 * @param list<PatternPlan> $sides The candidates' plans, all for the same variables.
	 * @param string            $alias The union alias prefix.
	 *
	 * @return PatternPlan
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function unioned(array $sides, string $alias): PatternPlan {
		$order = array_keys($sides[0]->bindings->variables());
		$root  = self::side(plan: $sides[0], order: $order);
		foreach (array_slice($sides, 1, null, true) as $position => $side) {
			$root = new Union(left: $root, right: self::side(plan: $side, order: $order), alias: $alias.$position);
		}

		$variables = [];
		foreach ($sides[0]->bindings->variables() as $key => $ref) {
			$variables[$key] = new ColumnRef(alias: $alias.(count($sides) - 1), column: $ref->column);
		}

		return new PatternPlan(root: $root, bindings: new PatternBindings(variables: $variables));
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
			$result = self::join(left: $result, right: $plan);
		}

		return $result;
	}//end joined()

	/**
	 * Two plans joined on their shared variables.
	 *
	 * @param PatternPlan $left  The left plan.
	 * @param PatternPlan $right The right plan.
	 *
	 * @return PatternPlan
	 */
	private static function join(PatternPlan $left, PatternPlan $right): PatternPlan {
		$rightVariables = $right->bindings->variables();
		$pairs          = [];
		foreach (array_intersect_key($left->bindings->variables(), $rightVariables) as $key => $ref) {
			$pairs[] = [$ref, $rightVariables[$key]];
		}

		$root = new Join(sides: new JoinSides(left: $left->root, right: $right->root), pairs: $pairs);

		return new PatternPlan(root: $root, bindings: $left->bindings->merged(other: $right->bindings));
	}//end join()

	/**
	 * One union side: its scan under its own conditions, projected to the variables in order.
	 *
	 * @param PatternPlan  $plan  The side.
	 * @param list<string> $order The variable keys in output order.
	 *
	 * @return Project
	 */
	private static function side(PatternPlan $plan, array $order): Project {
		$node       = $plan->root;
		$conditions = $plan->bindings->conditions();
		if ($conditions !== []) {
			$node = new Filter(input: $node, condition: $conditions);
		}

		$variables = $plan->bindings->variables();

		return new Project(input: $node, columns: array_map(static fn (string $key): ColumnRef => $variables[$key], $order));
	}//end side()
}//end class

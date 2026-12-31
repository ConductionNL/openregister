<?php

/**
 * OpenRegister Recursive
 *
 * The nodes a relation reaches from a start, step after step, up to a depth cap.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * The nodes a relation reaches from a start, step after step (SPARQL `p+`), up to a depth cap.
 *
 * Its rows have the columns `node` (a node reached), `depth` (the step that reached it, from 1)
 * and `truncated` (1 on every row when the walk went on past the cap, else 0). The edges are a
 * plan of their own, so every step reads through its scans and their access rules.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */
final class Recursive implements PlanNode {

	/**
	 * Walk a relation.
	 *
	 * @param PlanNode      $edges The plan that selects the edge columns.
	 * @param RecursionWalk $walk  The start, the edge and the cap.
	 * @param string        $alias The alias the nodes above name the walk's columns with.
	 *
	 * @throws InvalidPlan When the alias is empty.
	 */
	public function __construct(
		public readonly PlanNode $edges,
		public readonly RecursionWalk $walk,
		public readonly string $alias,
	) {
		if ($alias === '') {
			throw new InvalidPlan('A recursion alias cannot be empty');
		}
	}//end __construct()

	/**
	 * The edge plan.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
	 */
	#[\Override]
	public function children(): array {
		return [$this->edges];
	}//end children()
}//end class

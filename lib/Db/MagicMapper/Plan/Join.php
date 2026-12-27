<?php

/**
 * OpenRegister Join
 *
 * An inner join of two plans.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * An inner join of two plans on pairs of equal columns, such as a relation
 * column of the left scan and `_uuid` of the right one. A join without pairs
 * is a cross product.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Join implements PlanNode {

	/**
	 * The left plan.
	 *
	 * @var PlanNode
	 */
	public readonly PlanNode $left;

	/**
	 * The right plan.
	 *
	 * @var PlanNode
	 */
	public readonly PlanNode $right;

	/**
	 * Combine two plans.
	 *
	 * @param JoinSides $sides The two plans, left side first.
	 * @param list<array{ColumnRef, ColumnRef}> $pairs Pairs of equal columns, left side first.
	 */
	public function __construct(
		JoinSides $sides,
		public readonly array $pairs=[],
	) {
		$this->left  = $sides->left;
		$this->right = $sides->right;
	}//end __construct()

	/**
	 * The left and the right plan.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	#[\Override]
	public function children(): array {
		return [$this->left, $this->right];
	}//end children()
}//end class

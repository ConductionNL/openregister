<?php

/**
 * OpenRegister Union
 *
 * The rows of both plans.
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
 * The rows of both plans (SPARQL UNION), unbound where a plan lacks a column.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Union implements PlanNode {

	/**
	 * Combine two plans.
	 *
	 * @param PlanNode                       $left  The left plan.
	 * @param PlanNode                       $right The right plan.
	 */
	public function __construct(
		public readonly PlanNode $left,
		public readonly PlanNode $right,
	) {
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

<?php

/**
 * OpenRegister PlanNode
 *
 * One node of a magic query plan.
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
 * One node of a magic query plan (REQ-SEA-003).
 *
 * A plan is a tree: Scan and Values are leaves, Join, LeftJoin, Union and
 * Minus combine two plans, and Filter, Extend, Project, Sort, Slice and
 * Distinct wrap one. MagicMapper::executePlan() compiles the tree to one SQL
 * statement; every Scan carries its own access rules there.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
interface PlanNode {

	/**
	 * The plans directly under this node, left to right.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function children(): array;
}//end interface

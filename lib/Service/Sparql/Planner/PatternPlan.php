<?php

/**
 * OpenRegister PatternPlan
 *
 * A planned pattern: its plan node and its bindings.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;

/**
 * A planned pattern while the planner composes it: the plan node, and the bindings (variables and
 * the filter conditions still to be placed above the joins).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PatternPlan {

	/**
	 * Create the planned pattern.
	 *
	 * @param PlanNode        $root     The plan node.
	 * @param PatternBindings $bindings Its variables and conditions.
	 */
	public function __construct(
		public readonly PlanNode $root,
		public readonly PatternBindings $bindings=new PatternBindings(),
	) {
	}//end __construct()
}//end class

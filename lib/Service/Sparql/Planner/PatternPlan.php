<?php

/**
 * OpenRegister PatternPlan
 *
 * A planned pattern: its plan node, its variables and its filters.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;

/**
 * A planned pattern while the planner composes it: the plan node, the column each variable reads
 * (keyed `?name` or `_:label`), and the filter conditions on scan columns (`alias.column` to a
 * value or an operator map, as `Filter` takes them) still to be placed above the joins.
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
	 * @param PlanNode                 $root       The plan node.
	 * @param array<string, ColumnRef> $variables  Term key to its column.
	 * @param array<string, mixed>     $conditions Filter conditions on scan columns.
	 */
	public function __construct(
		public readonly PlanNode $root,
		public readonly array $variables=[],
		public readonly array $conditions=[],
	) {
	}//end __construct()
}//end class

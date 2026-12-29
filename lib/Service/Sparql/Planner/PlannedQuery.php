<?php

/**
 * OpenRegister PlannedQuery
 *
 * The plan for a query pattern and where each variable is read.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;

/**
 * The plan for a query pattern, and the column each variable is read from. A null plan means the
 * pattern matches nothing for this caller (no schema maps it), so the result is empty without a
 * statement: a hidden property cannot be observed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PlannedQuery {

	/**
	 * Create the planned query.
	 *
	 * @param MagicQueryPlan|null      $plan      The plan, or null for no rows.
	 * @param array<string, ColumnRef> $variables Variable name to its column; a subject variable reads `_uuid`.
	 */
	public function __construct(
		public readonly ?MagicQueryPlan $plan,
		public readonly array $variables=[],
	) {
	}//end __construct()

	/**
	 * Whether the pattern matches nothing for this caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function isEmpty(): bool {
		return $this->plan === null;
	}//end isEmpty()
}//end class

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
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;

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

	/**
	 * This query under DISTINCT.
	 *
	 * Every solution without bindings is the same solution, so with no variables DISTINCT keeps
	 * at most one row.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function distinct(): self {
		if ($this->plan === null) {
			return $this;
		}

		if ($this->variables === []) {
			return new self(plan: new MagicQueryPlan(root: new Slice(input: $this->plan->root, bounds: new SliceBounds(limit: 1))));
		}

		return new self(plan: new MagicQueryPlan(root: new Distinct(input: $this->plan->root)), variables: $this->variables);
	}//end distinct()
}//end class

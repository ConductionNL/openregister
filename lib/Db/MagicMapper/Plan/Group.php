<?php

/**
 * Group: groups the rows of a plan and computes aggregates per group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Groups the rows of its input by key columns and selects the keys with one aggregate each.
 *
 * The group reads only what its input yields, and every scan below it carries its access rules,
 * so a count never includes a row the caller may not list (REQ-SEA-007, REQ-SAC-001). Without
 * keys the whole input is one group.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
 */
final class Group implements PlanNode {

	/**
	 * Build a group.
	 *
	 * @param PlanNode        $input      The plan grouped.
	 * @param list<ColumnRef> $keys       The columns grouped by.
	 * @param list<Aggregate> $aggregates The aggregates per group.
	 *
	 * @throws InvalidPlan When the group selects nothing.
	 */
	public function __construct(
		public readonly PlanNode $input,
		public readonly array $keys,
		public readonly array $aggregates,
	) {
		if ($keys === [] && $aggregates === []) {
			throw new InvalidPlan('A group needs a key or an aggregate');
		}
	}//end __construct()

	/**
	 * The plan grouped.
	 *
	 * @return list<PlanNode>
	 */
	#[\Override]
	public function children(): array {
		return [$this->input];
	}//end children()
}//end class

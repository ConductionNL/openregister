<?php

/**
 * OpenRegister Filter
 *
 * Keeps the rows a condition admits.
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
 * Keeps the rows a condition admits. The condition uses the flat filter
 * dialect of `searchObjects`, keyed by `alias.column`.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Filter implements PlanNode {

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode $input The plan under this node.
	 * @param array<string, mixed> $condition The condition.
	 */
	public function __construct(
		public readonly PlanNode $input,
		public readonly array $condition,
	) {
	}//end __construct()

	/**
	 * The plan under this node.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	#[\Override]
	public function children(): array {
		return [$this->input];
	}//end children()
}//end class

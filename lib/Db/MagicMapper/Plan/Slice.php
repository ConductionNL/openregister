<?php

/**
 * OpenRegister Slice
 *
 * Keeps a window of the rows.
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
 * Keeps a window of the rows: skips `offset` rows and keeps at most `limit`
 * (SPARQL OFFSET and LIMIT; null keeps the rest).
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Slice implements PlanNode {

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode $input  The plan under this node.
	 * @param int      $offset The rows to skip.
	 * @param int|null $limit  The most rows to keep; null keeps the rest.
	 *
	 * @throws InvalidPlan When the offset or the limit is negative.
	 */
	public function __construct(
		public readonly PlanNode $input,
		public readonly int $offset=0,
		public readonly ?int $limit=null,
	) {
		if ($offset < 0 || ($limit !== null && $limit < 0)) {
			throw new InvalidPlan('A slice needs a non-negative offset and limit');
		}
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

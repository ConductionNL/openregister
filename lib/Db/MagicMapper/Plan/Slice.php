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
	 * The rows to skip.
	 *
	 * @var int
	 */
	public readonly int $offset;

	/**
	 * The most rows to keep; null keeps the rest.
	 *
	 * @var ?int
	 */
	public readonly ?int $limit;

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode    $input  The plan under this node.
	 * @param SliceBounds $bounds The offset and limit; checked when they are built.
	 */
	public function __construct(
		public readonly PlanNode $input,
		SliceBounds $bounds=new SliceBounds(),
	) {
		$this->offset = $bounds->offset;
		$this->limit  = $bounds->limit;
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

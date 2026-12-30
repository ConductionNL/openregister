<?php

/**
 * OpenRegister Recursion Walk
 *
 * Where a recursive walk starts, what it follows and how deep it may go.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Where a recursive walk starts, the edge it follows and its depth cap. A walk deeper than the
 * cap is cut off and its result is marked truncated.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */
final class RecursionWalk {

	/**
	 * The default depth cap (REQ-SEA-006).
	 */
	public const DEFAULT_CAP = 8;

	/**
	 * Describe the walk.
	 *
	 * @param RecursionEdge         $edge  The relation followed.
	 * @param string|int|float|null $start The value of the from column the walk starts at; bound, never inlined.
	 * @param int                   $cap   The deepest step returned, at least 1.
	 *
	 * @throws InvalidPlan When the cap is below 1.
	 */
	public function __construct(
		public readonly RecursionEdge $edge,
		public readonly string|int|float|null $start,
		public readonly int $cap = self::DEFAULT_CAP,
	) {
		if ($cap < 1) {
			throw new InvalidPlan('A recursion depth cap must be at least 1');
		}
	}//end __construct()
}//end class

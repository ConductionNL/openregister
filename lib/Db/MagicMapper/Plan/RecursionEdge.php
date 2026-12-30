<?php

/**
 * OpenRegister Recursion Edge
 *
 * The two columns of a relation a recursive walk follows.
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
 * The columns of the edge plan a recursive walk follows: from the column a step starts at to
 * the column it reaches (for `ex:parent+`, the object's own id and its parent).
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */
final class RecursionEdge {

	/**
	 * Name the two columns.
	 *
	 * @param string $from The column a step starts at.
	 * @param string $to   The column a step reaches.
	 *
	 * @throws InvalidPlan When a column is empty.
	 */
	public function __construct(
		public readonly string $from,
		public readonly string $to,
	) {
		if ($from === '' || $to === '') {
			throw new InvalidPlan('A recursion edge needs a from and a to column');
		}
	}//end __construct()
}//end class

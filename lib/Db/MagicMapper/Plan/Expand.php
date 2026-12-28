<?php

/**
 * OpenRegister Expand
 *
 * Expands an array column of objects into one row per element.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Turns the array in one column of its input into one row per element.
 *
 * Each output row keeps the input row's columns and adds `<variable>`, the element as JSON, and
 * `<variable>_index`, its position in the array counted from 0, so the layer above can build the
 * skolem subject `{document}#this/<column>/<index>`. A row whose column holds no array has no
 * element and gives no row, as a pattern into a missing array does. The read rules sit in the
 * scans under the input, so the expansion cannot show an element of a row the caller may not read.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */
final class Expand implements PlanNode {

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode $input    The plan under this node.
	 * @param string   $column   The array column of the input's first scan.
	 * @param string   $variable The name of the element column; the position column is `<variable>_index`.
	 *
	 * @throws InvalidPlan When the column or the variable is not a plain identifier.
	 */
	public function __construct(
		public readonly PlanNode $input,
		public readonly string $column,
		public readonly string $variable,
	) {
		foreach ([$column, $variable] as $name) {
			if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,57}$/', $name) !== 1) {
				throw new InvalidPlan('An expand names plain identifiers: '.$name);
			}
		}
	}//end __construct()

	/**
	 * The plan under this node.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
	 */
	#[\Override]
	public function children(): array {
		return [$this->input];
	}//end children()
}//end class

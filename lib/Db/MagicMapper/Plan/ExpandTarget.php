<?php

/**
 * OpenRegister ExpandTarget
 *
 * What an Expand reads: the array column, the element's name and the fields to read.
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
 * The column, the variable and the fields of an Expand, each checked as a plain identifier.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */
final class ExpandTarget {

	/**
	 * Name what an expand reads.
	 *
	 * @param string       $column   The array column of the input's first scan.
	 * @param string       $variable The name of the element column; the position column is `<variable>_index`.
	 * @param list<string> $fields   Fields of an element to read as columns `<variable>_<field>`.
	 *
	 * @throws InvalidPlan When the column, the variable or a field is not a plain identifier.
	 */
	public function __construct(
		public readonly string $column,
		public readonly string $variable,
		public readonly array $fields = [],
	) {
		foreach ([$column, $variable, ...$fields] as $name) {
			if (is_string($name) === false) {
				throw new InvalidPlan('An expand names plain identifiers');
			}

			if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,57}$/', $name) !== 1) {
				throw new InvalidPlan('An expand names plain identifiers: '.$name);
			}
		}
	}//end __construct()
}//end class

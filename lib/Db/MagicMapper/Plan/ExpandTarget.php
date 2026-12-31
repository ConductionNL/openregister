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
 * The array column of an Expand and how its element is named, the column checked as a plain identifier.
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
	 * @param string        $column  The array column of the input's first scan.
	 * @param ExpandElement $element The element's variable and the fields to read.
	 *
	 * @throws InvalidPlan When the column is not a plain identifier.
	 */
	public function __construct(
		public readonly string $column,
		public readonly ExpandElement $element,
	) {
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,57}$/', $column) !== 1) {
			throw new InvalidPlan('An expand names plain identifiers: '.$column);
		}
	}//end __construct()
}//end class

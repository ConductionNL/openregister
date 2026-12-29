<?php

/**
 * OpenRegister Values
 *
 * A leaf of inline rows.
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
 * A leaf of inline rows, as SPARQL VALUES gives them.
 *
 * Every row has one value per variable; null leaves a variable unbound.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Values implements PlanNode {

	/**
	 * Build the rows.
	 *
	 * The composed rows are a derived table: the nodes above name its columns with `$alias`
	 * and the variable names.
	 *
	 * @param list<string>            $variables The variable names.
	 * @param list<list<scalar|null>> $rows      One value per variable in each row.
	 * @param string                  $alias     The alias the nodes above name the columns with.
	 *
	 * @throws InvalidPlan When a row does not have one value per variable, or the alias is empty.
	 */
	public function __construct(
		public readonly array $variables,
		public readonly array $rows,
		public readonly string $alias = 'values',
	) {
		if ($alias === '') {
			throw new InvalidPlan('A VALUES alias cannot be empty');
		}

		foreach ($rows as $row) {
			if (count($row) !== count($variables)) {
				throw new InvalidPlan('Every VALUES row needs one value per variable');
			}
		}
	}//end __construct()

	/**
	 * Inline rows have no plans under them.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	#[\Override]
	public function children(): array {
		return [];
	}//end children()
}//end class

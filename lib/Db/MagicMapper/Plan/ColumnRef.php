<?php

/**
 * OpenRegister ColumnRef
 *
 * A column of one scan in a plan, named by the scan alias.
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
 * A column of one scan, named by the alias of that scan: `pand.heeftAdres`.
 *
 * The column is a property name or a metadata column (`_uuid`, `_created`).
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ColumnRef {

	/**
	 * Name a column.
	 *
	 * @param string $alias  The alias of the scan.
	 * @param string $column The property or metadata column.
	 *
	 * @throws InvalidPlan When the alias or the column is empty.
	 */
	public function __construct(
		public readonly string $alias,
		public readonly string $column,
	) {
		if ($alias === '' || $column === '') {
			throw new InvalidPlan('A column reference needs a scan alias and a column');
		}
	}//end __construct()

	/**
	 * The reference as `alias.column`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function name(): string {
		return $this->alias . '.' . $this->column;
	}//end name()
}//end class

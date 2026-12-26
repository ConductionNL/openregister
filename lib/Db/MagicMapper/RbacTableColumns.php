<?php

/**
 * RbacTableColumns
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Rbac\NestedMatchPath;
use OCA\OpenRegister\Service\Rbac\RuleColumns;

/**
 * The columns one magic table really has, as an authorization match block sees them.
 *
 * Schemas shared by registers whose magic tables diverged can name a property
 * one table never got. RuleColumns judges a key against the schema; this
 * judges it against the table being queried (openregister#11364).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class RbacTableColumns {

	/**
	 * Constructor.
	 *
	 * @param \Closure(string): bool $hasColumn Whether the table has a column, by lowercased name.
	 */
	public function __construct(
		private readonly \Closure $hasColumn,
	) {
	}//end __construct()

	/**
	 * Whether a block names a top-level property whose column the table lacks.
	 *
	 * Nested paths read inside a JSON column and are left to their own checks.
	 *
	 * @param array<string, mixed> $block The match conditions.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function namesAMissingColumn(array $block): bool {
		foreach (array_keys($block) as $property) {
			if (NestedMatchPath::isNested(key: (string)$property) === true) {
				continue;
			}

			$column = strtolower((new RuleColumns())->columnOf(key: (string)$property));
			if (($this->hasColumn)($column) === false) {
				return true;
			}
		}

		return false;
	}//end namesAMissingColumn()
}//end class

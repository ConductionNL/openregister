<?php

/**
 * HierarchyParentScope
 *
 * The parent column of a hierarchy, on the table a root read searches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Where a `_roots=true` read finds the parent of a record: the quoted,
 * `t.`-prefixed parent column, and the table read (ADR-011 Rule 2,
 * operation object).
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
 */
final class HierarchyParentScope
{

	/**
	 * Constructor.
	 *
	 * @param string      $column      The quoted parent column, `t.`-prefixed.
	 * @param TableSearch $tableSearch The table read.
	 */
	public function __construct(
		public readonly string $column,
		public readonly TableSearch $tableSearch,
	) {
	}//end __construct()

	/**
	 * The table as the filtered-query builder reads it.
	 *
	 * @return MagicReadTable
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	public function readTable(): MagicReadTable {
		return new MagicReadTable(
			schema: $this->tableSearch->table->schema,
			registerId: $this->tableSearch->table->register->getId(),
			tableName: $this->tableSearch->tableName
		);
	}//end readTable()
}//end class

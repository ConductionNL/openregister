<?php

/**
 * ChildCountQuery
 *
 * The grouped read a page's child counts are taken from.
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

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The query a child count runs on: the table's filtered read, built on the
 * same access path the list takes, and the parent column the counts are
 * grouped by (ADR-011 Rule 2, operation object).
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-the-tree-loads-one-level-at-a-time-with-child-counts
 */
final class ChildCountQuery
{
	/**
	 * Constructor.
	 *
	 * @param IQueryBuilder $filtered     The table's filtered read (access and lifecycle predicates applied).
	 * @param string        $parentColumn The sanitised parent column the children point at.
	 */
	public function __construct(
		public readonly IQueryBuilder $filtered,
		public readonly string $parentColumn,
	) {
	}//end __construct()
}//end class

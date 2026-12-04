<?php

/**
 * EmptyTables
 *
 * Finds the magic tables of a walk that hold no row at all, in one statement.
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

use OCP\IDBConnection;

/**
 * The tables of a statistics walk that hold no row, found with one plain
 * `COUNT(*)` per table sent together (UnionCounts).
 *
 * A filtered count (RBAC, multi-tenancy, drafts, archive, deleted lens) only
 * narrows the rows of its own table, so a table without any row counts 0 for
 * every reader: the walk then needs neither the table's schema nor its filtered
 * count query. Only the zero answers are used; a table with rows is counted
 * exactly as before, so no count is revealed that the reader could not read.
 * A chunk whose statement fails leaves its tables out, and they are counted as
 * before.
 *
 * @spec openspec/changes/dashboard-counts-skip-empty-tables/tasks.md#task-1.1
 */
final class EmptyTables {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The connection the statement runs on.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The keys of the tables that hold no row.
	 *
	 * @param array<string, string> $tables Table names without the table prefix, keyed by the caller.
	 *
	 * @return array<string, true> The keys of the empty tables; a table whose count failed is not among them.
	 *
	 * @spec openspec/changes/dashboard-counts-skip-empty-tables/tasks.md#task-1.1
	 */
	public function among(array $tables): array {
		$queries = [];
		foreach ($tables as $key => $tableName) {
			$query = $this->db->getQueryBuilder();
			$query->selectAlias($query->createFunction('COUNT(*)'), 'count')->from($tableName);
			$queries[$key] = $query;
		}

		$empty = [];
		foreach ((new UnionCounts(db: $this->db))->counts(queries: $queries) as $key => $count) {
			if ($count === 0) {
				$empty[(string) $key] = true;
			}
		}

		return $empty;
	}//end among()
}//end class

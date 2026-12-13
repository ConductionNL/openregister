<?php

/**
 * EmptyTables
 *
 * Finds the magic tables of a statistics walk that hold no row at all, in one statement.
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

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\IDBConnection;

/**
 * The tables of a statistics walk that hold no row, found with one plain
 * `COUNT(*)` per table sent together (UnionCounts).
 *
 * A filtered count (RBAC, multi-tenancy, drafts, archive, deleted lens) only
 * narrows the rows of its own table, so a table without any row counts 0 for
 * every reader: the walk then needs no filtered count query for it. Only the zero answers are used; a table with rows is counted
 * exactly as before, so no count is revealed that the reader could not read.
 * A chunk whose statement fails leaves its tables out, and they are counted as
 * before.
 *
 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.1
 */
final class EmptyTables {

	/**
	 * Whether each probed pair's table holds no row, kept between remember() and forget().
	 *
	 * The totals walk and the chart walk of one answer probe the same tables.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $memo = null;

	/**
	 * The tables the database catalogue estimates at no rows, kept like $memo; null when not read yet.
	 *
	 * @var array<string, true>|null
	 */
	private ?array $estimatedEmpty = null;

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
	 * Keep each probe's answer until forget(): the window of one read-only answer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function remember(): void {
		$this->memo           = [];
		$this->estimatedEmpty = null;
	}//end remember()

	/**
	 * Drop the kept answers, so a later count after a write probes again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function forget(): void {
		$this->memo           = null;
		$this->estimatedEmpty = null;
	}//end forget()

	/**
	 * The pairs of a walk whose table holds no row at all, keyed "<register>:<schema>".
	 *
	 * Only for a walk of two pairs or more, as the batched counts, and only the
	 * tables the database catalogue estimates at no rows are probed (a table
	 * estimated to hold rows is counted as before, so a walk over full tables
	 * pays one catalogue read, not a probe per table). The estimate only picks
	 * what to probe; the probe's exact count decides. A failed probe reports no
	 * pair, which leaves every pair to the counts of before.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs The walk's register and schema ids (tables in the table list).
	 *
	 * @return array<string, true> The keys of the pairs whose table is empty.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function ofPairs(array $pairs): array {
		if (count($pairs) < 2) {
			return [];
		}

		[$empty, $tables] = $this->splitByMemo(pairs: $pairs);
		$tables = $this->worthProbing(tables: $tables);
		if ($tables === []) {
			return $empty;
		}

		return $empty + $this->probe(tables: $tables);
	}//end ofPairs()

	/**
	 * The pairs the memo already knows to be empty, and the tables of the pairs it does not know.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs The register and schema ids.
	 *
	 * @return array{0: array<string, true>, 1: array<string, string>} The known-empty keys, and the unknown tables by key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	private function splitByMemo(array $pairs): array {
		$empty  = [];
		$tables = [];
		foreach ($pairs as $ids) {
			$key = $ids[0].':'.$ids[1];
			if (isset($this->memo[$key]) === false) {
				$tables[$key] = MagicMapperInterface::TABLE_PREFIX.$ids[0].'_'.$ids[1];
			} else if ($this->memo[$key] === true) {
				$empty[$key] = true;
			}
		}

		return [$empty, $tables];
	}//end splitByMemo()

	/**
	 * Probe the tables for rows and remember each answer for the window.
	 *
	 * @param array<string, string> $tables Table names without the table prefix, by key.
	 *
	 * @return array<string, true> The keys of the empty tables; none when the probe fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	private function probe(array $tables): array {
		try {
			$found = $this->among(tables: $tables);
		} catch (\Throwable $e) {
			$found = [];
		}

		if ($this->memo !== null) {
			foreach (array_keys($tables) as $key) {
				$this->memo[$key] = isset($found[$key]);
			}
		}

		return $found;
	}//end probe()

	/**
	 * The tables worth an exact probe: those the catalogue estimates at no rows.
	 *
	 * A table left out is remembered as holding rows for the window. Without an
	 * estimate (the catalogue read failed) every table is probed.
	 *
	 * @param array<string, string> $tables Table names without the table prefix, keyed by the caller.
	 *
	 * @return array<string, string> The tables to probe, keyed as given.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.3
	 */
	private function worthProbing(array $tables): array {
		$this->estimatedEmpty ??= $this->readEstimatedEmpty();
		if ($this->estimatedEmpty === []) {
			return $tables;
		}

		foreach ($tables as $key => $tableName) {
			if (isset($this->estimatedEmpty[$tableName]) === false) {
				unset($tables[$key]);
				if ($this->memo !== null) {
					$this->memo[$key] = false;
				}
			}
		}

		return $tables;
	}//end worthProbing()

	/**
	 * The magic tables the database catalogue estimates at no rows (MySQL/MariaDB
	 * information_schema TABLE_ROWS, PostgreSQL pg_class reltuples; -1 there is
	 * "never analysed"), keyed by name without the table prefix.
	 *
	 * @return array<string, true> The tables; [] when the estimate cannot be read,
	 *     which makes every table worth probing (an install with magic tables but
	 *     no estimated-empty one gets the marker key instead).
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.3
	 */
	private function readEstimatedEmpty(): array {
		try {
			$rows = $this->estimatedEmptyRows();
		} catch (\Throwable $e) {
			return [];
		}

		// Never empty once read, so an install without an estimated-empty table probes nothing.
		$estimated = ['' => true];
		foreach ($rows as $row) {
			$estimated[(string) strstr((string) ($row['table_name'] ?? ''), 'openregister_table_')] = true;
		}

		return $estimated;
	}//end readEstimatedEmpty()

	/**
	 * The catalogue rows of the magic tables estimated at no rows, for this platform.
	 *
	 * @return array<int, array<string, mixed>> Rows with `table_name`.
	 *
	 * @throws \Throwable When the catalogue cannot be read.
	 */
	private function estimatedEmptyRows(): array {
		$sql = "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()
			AND table_name LIKE '*PREFIX*openregister_table_%' AND table_rows = 0";
		if ($this->db->getDatabasePlatform() instanceof PostgreSQLPlatform) {
			$sql = "SELECT relname AS table_name FROM pg_class WHERE relkind = 'r'
				AND relname LIKE '*PREFIX*openregister_table_%' AND reltuples <= 0";
		}

		$result = $this->db->executeQuery($sql);
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end estimatedEmptyRows()

	/**
	 * The keys of the tables that hold no row.
	 *
	 * @param array<string, string> $tables Table names without the table prefix, keyed by the caller.
	 *
	 * @return array<string, true> The keys of the empty tables; a table whose count failed is not among them.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.1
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

	/**
	 * Of the given magic tables, the ones that hold no row at all, by full table name.
	 *
	 * For a scan that reads every table but only rows of a kind (the deleted
	 * rows of the trash): a table without any row has none of them, for every
	 * reader, so the scan can pass it by. A table is named here only when the
	 * exact count says 0; a failed probe names none.
	 *
	 * @param array<string, array{registerId: int, schemaId: int}> $tables The tables, by full name.
	 *
	 * @return array<string, true> The full names of the tables without rows.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	public function tablesWithoutRows(array $tables): array {
		$names = [];
		$pairs = [];
		foreach ($tables as $fullName => $info) {
			$ids = [(int) $info['registerId'], (int) $info['schemaId']];
			$names[$ids[0].':'.$ids[1]] = (string) $fullName;
			$pairs[] = $ids;
		}

		try {
			$empty = $this->ofPairs(pairs: $pairs);
		} catch (\Throwable $e) {
			return [];
		}

		return self::fullNamesOf(empty: $empty, names: $names);
	}//end tablesWithoutRows()

	/**
	 * The full table names of the empty keys.
	 *
	 * @param array<string, true>   $empty Keys "<register>:<schema>" of empty tables.
	 * @param array<string, string> $names Full table name by key.
	 *
	 * @return array<string, true> The full names of the tables without rows.
	 */
	private static function fullNamesOf(array $empty, array $names): array {
		$without = [];
		foreach (array_keys($empty) as $key) {
			if (isset($names[$key]) === true) {
				$without[$names[$key]] = true;
			}
		}

		return $without;
	}//end fullNamesOf()

	/**
	 * The register and schema ids whose table is not known to be empty.
	 *
	 * @param array<int, array{0: int, 1: int}> $ids   The register and schema ids.
	 * @param array<string, true>               $empty Keys "<register>:<schema>" of empty tables.
	 *
	 * @return array<int, array{0: int, 1: int}> The other ids.
	 *
	 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
	 */
	public function idsWithRows(array $ids, array $empty): array {
		if ($empty === []) {
			return $ids;
		}

		return array_values(array_filter($ids, static fn (array $pair): bool => isset($empty[$pair[0].':'.$pair[1]]) === false));
	}//end idsWithRows()
}//end class

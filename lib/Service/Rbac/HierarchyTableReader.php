<?php

/**
 * Reads the children of one hierarchy level, chunk by chunk.
 *
 * Split from {@see HierarchyDescender}, which decides which tables are
 * hierarchical; this class only reads one level of one table.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\CatalogueScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SqliteCatalogueReader;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the children of a set of parents from a magic table.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class HierarchyTableReader {

	/**
	 * How many parent uuids may go into one level's `IN (...)`.
	 *
	 * A grant set is small, but a level of a wide tree is not, and some
	 * backends refuse a very long IN list outright. The level is read in
	 * chunks so a wide tree answers rather than erroring.
	 *
	 * @var integer
	 */
	private const CHUNK = 500;

	/**
	 * Column names per table, for the lifetime of one request.
	 *
	 * @var array<string, string[]>
	 */
	private array $columns = [];

	/**
	 * The columns a primed read answered for every magic table this request.
	 *
	 * @var array<string, true>
	 */
	private array $primed = [];

	/**
	 * Per magic table (without the instance prefix), which primed columns it carries.
	 *
	 * @var array<string, string[]>
	 */
	private array $primedColumns = [];

	/**
	 * Whether the catalogue could not be read this request; it is then not asked again.
	 *
	 * @var boolean
	 */
	private bool $catalogueFailed = false;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The children of a set of parents, as child uuid => parent uuid.
	 *
	 * @param HierarchyLevel $level       The magic table, the parent column and the most rows to read.
	 * @param string[]       $parentUuids The parents to read children of.
	 *
	 * @return array<string, string> Child UUID => parent UUID.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function childrenOf(HierarchyLevel $level, array $parentUuids): array {
		return $this->readChildren(
			read: new ChildrenRead(table: $level->table, parentColumn: $level->parentColumn, limit: $level->limit),
			parentUuids: $parentUuids
		);
	}//end childrenOf()

	/**
	 * Read the children of the given parents chunk by chunk, until the read's limit is met.
	 *
	 * @param ChildrenRead $read        The table, the parent column and the limit; collects the children.
	 * @param string[]     $parentUuids The parents to read children of.
	 *
	 * @return array<string, string> Child UUID => parent UUID.
	 */
	private function readChildren(ChildrenRead $read, array $parentUuids): array {
		if ($this->nothingToRead(parentUuids: $parentUuids, limit: $read->limit) === true) {
			return [];
		}

		foreach (array_chunk($parentUuids, self::CHUNK) as $chunk) {
			$read->children = array_replace($read->children, $this->childrenInChunk(read: $read, parents: $chunk));

			if ($read->limitMet() === true) {
				break;
			}
		}

		return $read->children;
	}//end readChildren()

	/**
	 * Whether a children read can be answered without a query: no parents, or a limit below one.
	 *
	 * @param array        $parentUuids The parents.
	 * @param integer|null $limit       The limit, or null for none.
	 *
	 * @return bool True when the answer is no children.
	 */
	private function nothingToRead(array $parentUuids, int|null $limit): bool {
		return (empty($parentUuids) === true || ($limit !== null && $limit < 1));
	}//end nothingToRead()

	/**
	 * The children of one chunk of parents, as child uuid => parent uuid.
	 *
	 * @param ChildrenRead $read    The table, the parent column, and how many rows the read still takes.
	 * @param string[]     $parents The parents of this chunk.
	 *
	 * @return array<string, string> Child UUID => parent UUID.
	 */
	private function childrenInChunk(ChildrenRead $read, array $parents): array {
		$result = $this->childrenQuery(read: $read, parents: $parents)->executeQuery();
		$children = $this->childrenFromRows(rows: $result->fetchAll(), parentColumn: $read->parentColumn);

		$result->closeCursor();

		return $children;
	}//end childrenInChunk()

	/**
	 * The query for one chunk's children, bounded when the read has a remaining budget.
	 *
	 * A bounded read also leaves out a row that names itself as its parent, so a
	 * self-loop cannot spend the budget.
	 *
	 * @param ChildrenRead       $read    The table, the parent column and the remaining budget.
	 * @param array<int, string> $parents The parent uuids of this chunk.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function childrenQuery(ChildrenRead $read, array $parents): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('_uuid', $read->parentColumn)
			->from($read->table)
			->where(
				$qb->expr()->in(
					$read->parentColumn,
					$qb->createNamedParameter($parents, IQueryBuilder::PARAM_STR_ARRAY)
				)
			);
		self::boundByBudget(qb: $qb, read: $read);

		return $qb;
	}//end childrenQuery()

	/**
	 * Bound a children query by the read's remaining budget, leaving out self-parented rows; unbounded reads are left alone.
	 *
	 * @param IQueryBuilder $qb   The children query.
	 * @param ChildrenRead  $read The read, for its budget and parent column.
	 *
	 * @return void
	 */
	private static function boundByBudget(IQueryBuilder $qb, ChildrenRead $read): void {
		$limit = $read->remaining();
		if ($limit !== null) {
			$qb->andWhere($qb->expr()->neq('_uuid', $read->parentColumn));
			$qb->setMaxResults($limit);
		}
	}//end boundByBudget()

	/**
	 * Child uuid => parent uuid from fetched rows, dropping blanks and self-parents.
	 *
	 * @param array<int, array<string, mixed>> $rows         The rows.
	 * @param string                           $parentColumn The parent column.
	 *
	 * @return array<string, string> Child uuid => parent uuid.
	 */
	private function childrenFromRows(array $rows, string $parentColumn): array {
		$children = [];
		foreach ($rows as $row) {
			$childUuid = (string)($row['_uuid'] ?? '');
			$parentUuid = (string)($row[$parentColumn] ?? '');
			if ($this->isChildRow(childUuid: $childUuid, parentUuid: $parentUuid) === false) {
				// A row naming ITSELF as its parent is the shortest cycle
				// there is, and it is the one an import writes. Dropping it
				// here means the expander never has to treat it specially.
				continue;
			}

			$children[$childUuid] = $parentUuid;
		}

		return $children;
	}//end childrenFromRows()

	/**
	 * Whether a row names a child and a different parent.
	 *
	 * @param string $childUuid  The child's uuid.
	 * @param string $parentUuid The parent's uuid.
	 *
	 * @return bool True when both are set and differ.
	 */
	private function isChildRow(string $childUuid, string $parentUuid): bool {
		return ($childUuid !== '' && $parentUuid !== '' && $childUuid !== $parentUuid);
	}//end isChildRow()

	/**
	 * Drop the per-table column memo and the primed answers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/fast-non-admin-object-reads/specs/object-reads/spec.md
	 */
	public function forgetColumns(): void {
		$this->columns         = [];
		$this->primed          = [];
		$this->primedColumns   = [];
		$this->catalogueFailed = false;
	}//end forgetColumns()

	/**
	 * Read, in one catalogue query, which magic tables carry any of these columns.
	 *
	 * A caller that is about to ask {@see self::tableHasColumn()} about many tables
	 * for a few known columns (one per hierarchical schema, for every register)
	 * primes them first. The answers then come from this one read: 40 to 50 ms on
	 * 1,800 magic tables, against one query per table otherwise (#19943). The read
	 * returns only the rows of the asked columns, never every column of every
	 * magic table.
	 *
	 * On SQLite, or when the read fails, nothing is primed and each table is read
	 * on its own, which logs a failure once as before.
	 *
	 * @param string[] $columns The column names to look for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/fast-non-admin-object-reads/specs/object-reads/spec.md
	 */
	public function primeColumns(array $columns): void {
		$wanted = $this->unprimed(columns: $columns);
		if ($wanted === [] || $this->primeSkipped() === true) {
			return;
		}

		try {
			$rows = $this->readMagicColumns(columns: $wanted);
		} catch (Throwable) {
			// Not primed: tableHasColumn() reads the table itself, and logs if that fails too.
			return;
		}

		foreach ($rows as $name => $found) {
			$this->recordPrimed(table: self::unprefixed(name: $name), found: array_intersect($found, $wanted));
		}

		$this->primed += array_fill_keys($wanted, true);
	}//end primeColumns()

	/**
	 * The asked columns, lower-cased and de-duplicated, that are not primed yet.
	 *
	 * @param string[] $columns The column names asked for.
	 *
	 * @return string[]
	 */
	private function unprimed(array $columns): array {
		$wanted = [];
		foreach ($columns as $column) {
			$column = strtolower((string)$column);
			if ($column !== '' && array_key_exists($column, $this->primed) === false) {
				$wanted[$column] = $column;
			}
		}

		return array_values($wanted);
	}//end unprimed()

	/**
	 * Whether priming is skipped: after a failed read this request, or on SQLite.
	 *
	 * @return bool
	 */
	private function primeSkipped(): bool {
		return $this->catalogueFailed === true || (new SqliteCatalogueReader(db: $this->db))->applies() === true;
	}//end primeSkipped()

	/**
	 * Add primed columns a table was found to carry.
	 *
	 * @param string   $table The table, without the instance prefix.
	 * @param string[] $found The primed columns it carries.
	 *
	 * @return void
	 */
	private function recordPrimed(string $table, array $found): void {
		$this->primedColumns[$table] = array_values(array_unique(array_merge($this->primedColumns[$table] ?? [], $found)));
	}//end recordPrimed()

	/**
	 * A catalogue table name without the instance prefix, as callers name it.
	 *
	 * @param string $name The table name the catalogue gives, e.g. `oc_openregister_table_1_10`.
	 *
	 * @return string E.g. `openregister_table_1_10`.
	 */
	private static function unprefixed(string $name): string {
		$at = strrpos($name, MagicMapperInterface::TABLE_PREFIX);
		if ($at === false) {
			return $name;
		}

		return substr($name, $at);
	}//end unprefixed()

	/**
	 * The magic tables carrying any of the given columns, from information_schema.
	 *
	 * @param string[] $columns Lower-cased column names.
	 *
	 * @return array<string, string[]> Table name => lower-cased column names among the asked ones.
	 *
	 * @throws Throwable When the catalogue cannot be read.
	 */
	private function readMagicColumns(array $columns): array {
		$marks = implode(', ', array_fill(0, count($columns), '?'));
		$sql   = 'SELECT table_name, column_name FROM information_schema.columns WHERE table_name LIKE ? AND LOWER(column_name) IN ('
			. $marks . ') AND ' . (new CatalogueScope(db: $this->db))->condition();

		return $this->tablesFromRows(
			rows: $this->db->prepare($sql)->execute(array_merge(['%' . MagicMapperInterface::TABLE_PREFIX . '%'], $columns))->fetchAll()
		);
	}//end readMagicColumns()

	/**
	 * Whether a table carries a column.
	 *
	 * @param string $table The table, without the instance prefix.
	 * @param string $column The column.
	 *
	 * @return bool True when the column is there.
	 *
	 * @spec openspec/changes/fast-non-admin-object-reads/specs/object-reads/spec.md
	 */
	public function tableHasColumn(string $table, string $column): bool {
		if (array_key_exists(strtolower($column), $this->primed) === true) {
			return in_array(strtolower($column), $this->primedColumns[$table] ?? [], true);
		}

		if (array_key_exists($table, $this->columns) === false) {
			$this->columns[$table] = $this->columnsOf(table: $table);
		}

		return in_array(strtolower($column), $this->columns[$table], true);
	}//end tableHasColumn()

	/**
	 * The lower-cased column names of one table, read from the catalogue for that table alone.
	 *
	 * The catalogue was read for every magic table at once, so the first hierarchy
	 * check of a request listed the columns of all of them: 3.7 s on an instance with
	 * 1,881 magic tables, on every request a non-admin made. Only the table asked about
	 * is read now, through a LIKE on its name without the instance prefix.
	 *
	 * 🔴 NOT `IDBConnection::getPrefix()`. OCP exposes no such method: calling it is
	 * a runtime Error, and because the catch below takes every Throwable, the lookup
	 * would answer "the table carries no columns" on every call. A hierarchy grant then
	 * silently stops descending. The prefix is matched on the table's own name instead.
	 *
	 * @param string $table The table, without the instance prefix.
	 *
	 * @return string[] The column names; none when the table is not there or the catalogue cannot be read,
	 *                  and after one failed read none for the rest of the request.
	 */
	private function columnsOf(string $table): array {
		if ($this->catalogueFailed === true) {
			return [];
		}

		try {
			$tables = $this->readTables(pattern: '%' . $table);
		} catch (Throwable $e) {
			$this->markCatalogueFailed(table: $table, error: $e);
			return [];
		}

		return self::columnsOfTable(tables: $tables, table: $table);
	}//end columnsOf()

	/**
	 * Remember that the catalogue could not be read this request, and log it once.
	 *
	 * @param string    $table The table whose columns were asked for.
	 * @param Throwable $error Why the read failed.
	 *
	 * @return void
	 */
	private function markCatalogueFailed(string $table, Throwable $error): void {
		$this->catalogueFailed = true;
		$this->logger->warning(
			message: '[HierarchyDescender] Could not read the columns of {table}; nothing is inherited this request',
			context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $table, 'exception' => $error->getMessage()]
		);
	}//end markCatalogueFailed()

	/**
	 * The columns of one table among the tables a LIKE matched.
	 *
	 * The LIKE also lets `_` match any character, so only the table itself, with or
	 * without the instance prefix, is kept.
	 *
	 * @param array<string, string[]> $tables The matched tables and their columns.
	 * @param string                  $table  The table, without the instance prefix.
	 *
	 * @return string[]
	 */
	private static function columnsOfTable(array $tables, string $table): array {
		foreach ($tables as $name => $columns) {
			if ($name === $table || str_ends_with($name, '_' . $table) === true) {
				return $columns;
			}
		}

		return [];
	}//end columnsOfTable()

	/**
	 * The tables matching a LIKE pattern with their lower-cased column names.
	 *
	 * @param string $pattern The LIKE pattern.
	 *
	 * @return array<string, string[]> Table name => lower-cased column names.
	 *
	 * @throws Throwable When the catalogue cannot be read.
	 */
	private function readTables(string $pattern): array {
		$sqlite = new SqliteCatalogueReader(db: $this->db);
		if ($sqlite->applies() === true) {
			return $sqlite->columnNamesByTable(pattern: $pattern);
		}

		return $this->readInformationSchema(pattern: $pattern);
	}//end readTables()

	/**
	 * The tables matching a LIKE pattern with their lower-cased column names, from information_schema.
	 *
	 * @param string $pattern The LIKE pattern.
	 *
	 * @return array<string, string[]> Table name => lower-cased column names.
	 *
	 * @throws Throwable When the catalogue cannot be read.
	 */
	private function readInformationSchema(string $pattern): array {
		$sql  = 'SELECT table_name, column_name FROM information_schema.columns WHERE table_name LIKE ? AND '
			. (new CatalogueScope(db: $this->db))->condition();
		return $this->tablesFromRows(rows: $this->db->prepare($sql)->execute([$pattern])->fetchAll());
	}//end readInformationSchema()

	/**
	 * Catalogue rows grouped as table => lower-cased column names; either column-name casing is read.
	 *
	 * @param array<int, array<string, mixed>> $rows The catalogue rows.
	 *
	 * @return array<string, string[]>
	 */
	private function tablesFromRows(array $rows): array {
		$tables = [];
		foreach ($rows as $row) {
			$table = (string)($row['table_name'] ?? $row['TABLE_NAME'] ?? '');
			$column = (string)($row['column_name'] ?? $row['COLUMN_NAME'] ?? '');
			if ($table !== '' && $column !== '') {
				$tables[$table][] = strtolower($column);
			}
		}

		return $tables;
	}//end tablesFromRows()
}//end class

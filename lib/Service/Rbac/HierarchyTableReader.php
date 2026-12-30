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

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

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
	 * Which magic tables carry which columns, for the lifetime of one request.
	 *
	 * @var HierarchyColumnCatalogue
	 */
	private HierarchyColumnCatalogue $catalogue;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		LoggerInterface $logger,
	) {
		$this->catalogue = new HierarchyColumnCatalogue(db: $db, logger: $logger);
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
		$this->catalogue->forgetColumns();
	}//end forgetColumns()

	/**
	 * Read, in one catalogue query, which magic tables carry any of these columns.
	 *
	 * @param string[] $columns The column names to look for.
	 *
	 * @return void
	 *
	 * @see HierarchyColumnCatalogue::primeColumns()
	 *
	 * @spec openspec/changes/fast-non-admin-object-reads/specs/object-reads/spec.md
	 */
	public function primeColumns(array $columns): void {
		$this->catalogue->primeColumns(columns: $columns);
	}//end primeColumns()

	/**
	 * Whether a magic table carries a column.
	 *
	 * @param string $table  The table, without the instance prefix.
	 * @param string $column The column.
	 *
	 * @return bool
	 *
	 * @see HierarchyColumnCatalogue::tableHasColumn()
	 *
	 * @spec openspec/changes/fast-non-admin-object-reads/specs/object-reads/spec.md
	 */
	public function tableHasColumn(string $table, string $column): bool {
		return $this->catalogue->tableHasColumn(table: $table, column: $column);
	}//end tableHasColumn()
}//end class

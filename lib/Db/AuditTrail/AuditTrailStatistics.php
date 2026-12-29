<?php

/**
 * AuditTrailStatistics: aggregate reads over the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditTrail;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Row counts and sizes of the audit trail. Every read answers zeros or empty
 * lists when the database fails.
 *
 * @spec exclude audit statistics plumbing moved out of AuditTrailMapper, not a capability of its own
 */
final class AuditTrailStatistics {

	private const EMPTY_TOTALS = ['total' => 0, 'size' => 0];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        The database.
	 * @param string        $tableName The audit trail table.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $tableName,
	) {
	}//end __construct()

	/**
	 * The number of rows and their total size.
	 *
	 * @param AuditStatisticsScope $scope The scope, with its exclusions.
	 *
	 * @return array{total: int, size: int}
	 */
	public function totals(AuditStatisticsScope $scope): array {
		try {
			$result = $this->totalsQuery(scope: $scope)->executeQuery()->fetch();

			return ['total' => (int) ($result['total'] ?? 0), 'size' => (int) ($result['size'] ?? 0)];
		} catch (\Exception $e) {
			return self::EMPTY_TOTALS;
		}
	}//end totals()

	/**
	 * The query behind the totals.
	 *
	 * @param AuditStatisticsScope $scope The scope.
	 *
	 * @return IQueryBuilder
	 */
	private function totalsQuery(AuditStatisticsScope $scope): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(
			$qb->createFunction('COUNT(id) as total'),
			$qb->createFunction('COALESCE(SUM(size), 0) as size')
		)
			->from($this->tableName);

		$scope->narrow(qb: $qb);
		foreach ($scope->exclude as $combination) {
			self::exclude(qb: $qb, combination: $combination);
		}

		return $qb;
	}//end totalsQuery()

	/**
	 * The objects with the most rows in the window.
	 *
	 * @param AuditStatisticsScope $scope The scope, with its hours and limit.
	 *
	 * @return array{objects: array<int, array<string, mixed>>}
	 */
	public function mostActiveObjects(AuditStatisticsScope $scope): array {
		try {
			$rows = $this->mostActiveRows(scope: $scope);
		} catch (\Exception $e) {
			return ['objects' => []];
		}

		$objects = [];
		foreach ($rows as $row) {
			$objects[] = ['id' => $row['object'], 'name' => 'Object ' . $row['object'], 'count' => (int) $row['count']];
		}

		return ['objects' => $objects];
	}//end mostActiveObjects()

	/**
	 * Totals per schema in one query, with empty totals for a schema without rows.
	 *
	 * @param array<int, int> $schemaIds The schema ids.
	 *
	 * @return array<int, array{total: int, size: int}>
	 */
	public function totalsPerSchema(array $schemaIds): array {
		if (empty($schemaIds) === true) {
			return [];
		}

		$empty = array_fill_keys($schemaIds, self::EMPTY_TOTALS);
		try {
			return ($this->schemaTotals(schemaIds: $schemaIds) + $empty);
		} catch (\Exception $e) {
			return $empty;
		}
	}//end totalsPerSchema()

	/**
	 * The totals per register and schema, for the registers given: one grouped
	 * read in place of one totals() query per register and per pair.
	 *
	 * Keyed by the stored register value, then the stored schema value ('' for
	 * a row without one), exactly as totals() compares them, so a register's
	 * totals are the sum over its schemas and a pair's totals are its entry.
	 *
	 * @param array<int, int> $registerIds The register ids.
	 *
	 * @return array<int|string, array<int|string, array{total: int, size: int}>>
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function totalsPerPair(array $registerIds): array {
		if ($registerIds === []) {
			return [];
		}

		$totals = [];
		foreach (array_chunk(array_map('strval', $registerIds), 1000) as $chunk) {
			$qb = $this->pairQuery();
			$qb->where($qb->expr()->in('register', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			$this->collectPairs(qb: $qb, totals: $totals);
		}

		return $totals;
	}//end totalsPerPair()

	/**
	 * The totals of every stored register/schema pair in one grouped read over
	 * the whole table, keyed as {@see self::totalsPerPair()} keys them ('' for
	 * a row without a register or schema). The sum over all pairs is the
	 * instance total, and the pairs outside the valid combinations are the
	 * orphans, so one read answers what took a full count, a count with one
	 * exclusion per combination and a grouped read per register before.
	 *
	 * @return array<int|string, array<int|string, array{total: int, size: int}>>|null Null when the read fails.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-1
	 */
	public function totalsOfEveryPair(): ?array {
		try {
			$totals = [];
			$this->collectPairs(qb: $this->pairQuery(), totals: $totals);

			return $totals;
		} catch (\Exception $e) {
			return null;
		}
	}//end totalsOfEveryPair()

	/**
	 * The grouped read of the total and size of every register/schema pair.
	 *
	 * @return IQueryBuilder
	 */
	private function pairQuery(): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('register', 'schema', $qb->createFunction('COUNT(id) as total'), $qb->createFunction('COALESCE(SUM(size), 0) as size'))
			->from($this->tableName)
			->groupBy('register', 'schema');

		return $qb;
	}//end pairQuery()

	/**
	 * Run a pair query and add its rows to the totals, keyed by register then schema.
	 *
	 * @param IQueryBuilder                                                        $qb     The pair query.
	 * @param array<int|string, array<int|string, array{total: int, size: int}>>   $totals The totals so far.
	 *
	 * @return void
	 */
	private function collectPairs(IQueryBuilder $qb, array &$totals): void {
		foreach ($this->rowsOf(qb: $qb) as $row) {
			$totals[(string) ($row['register'] ?? '')][(string) ($row['schema'] ?? '')] = $this->figures(row: $row);
		}
	}//end collectPairs()

	/**
	 * The total and size of a grouped row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{total: int, size: int}
	 */
	private function figures(array $row): array {
		return ['total' => (int) ($row['total'] ?? 0), 'size' => (int) ($row['size'] ?? 0)];
	}//end figures()

	/**
	 * Run a query and yield its rows one by one, closing the cursor after the last.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return \Generator<int, array<string, mixed>>
	 */
	private function rowsOf(IQueryBuilder $qb): \Generator {
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			yield $row;
		}

		$result->closeCursor();
	}//end rowsOf()

	/**
	 * The totals of the schemas that have rows.
	 *
	 * @param array<int, int> $schemaIds The schema ids.
	 *
	 * @return array<int, array{total: int, size: int}>
	 */
	private function schemaTotals(array $schemaIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('schema', $qb->createFunction('COUNT(id) as total'), $qb->createFunction('COALESCE(SUM(size), 0) as size'))
			->from($this->tableName)
			->where($qb->expr()->in('schema', $qb->createNamedParameter(array_map('strval', $schemaIds), IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('schema');

		$totals = [];
		foreach ($this->rowsOf(qb: $qb) as $row) {
			$totals[(int) $row['schema']] = $this->figures(row: $row);
		}

		return $totals;
	}//end schemaTotals()

	/**
	 * The count per object in the window, highest first.
	 *
	 * @param AuditStatisticsScope $scope The scope.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function mostActiveRows(AuditStatisticsScope $scope): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('object', $qb->createFunction('COUNT(*) as count'))
			->from($this->tableName)
			->where($scope->createdInWindow(qb: $qb))
			->groupBy('object')
			->orderBy('count', 'DESC');
		$scope->narrow(qb: $qb);

		if ($scope->limit !== null) {
			$qb->setMaxResults($scope->limit);
		}

		return $qb->executeQuery()->fetchAll();
	}//end mostActiveRows()

	/**
	 * Leave out one register/schema combination.
	 *
	 * @param IQueryBuilder      $qb          The query.
	 * @param array<string, int> $combination The combination.
	 *
	 * @return void
	 */
	private static function exclude(IQueryBuilder $qb, array $combination): void {
		$conditions = $qb->expr()->orX();
		foreach (['register', 'schema'] as $column) {
			if (($combination[$column] ?? null) !== null) {
				$conditions->add($qb->expr()->isNull($column));
				$conditions->add($qb->expr()->neq($column, $qb->createNamedParameter($combination[$column], IQueryBuilder::PARAM_INT)));
			}
		}

		if ($conditions->count() > 0) {
			$qb->andWhere($conditions);
		}
	}//end exclude()
}//end class

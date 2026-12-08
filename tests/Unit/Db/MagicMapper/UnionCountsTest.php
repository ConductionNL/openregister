<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\UnionCounts;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Many count queries as one UNION ALL statement, each keeping its own SQL and
 * (renamed) parameters; anything that cannot be combined or run is left out.
 */
class UnionCountsTest extends TestCase {

	/**
	 * Statements run: [sql, params, types].
	 *
	 * @var array<int, array{0: string, 1: array, 2: array}>
	 */
	private array $statements = [];

	public function testQueriesRunAsOneStatementWithTheirParametersRenamed(): void {
		$db = $this->db(fn (string $sql): array => [['pair_index' => 1, 'count' => '7'], ['pair_index' => '0', 'count' => 5]]);

		$counts = (new UnionCounts($db))->counts([
			'a' => $this->query(
				'SELECT COUNT(*) AS `count` FROM `t1` t WHERE t._name::text = :dcValue1 AND x IN (:dcValue2)',
				['dcValue1' => 'x', 'dcValue2' => [1, 2]],
				['dcValue1' => 2, 'dcValue2' => 101]
			),
			'b' => $this->query("SELECT COUNT(*) AS `count` FROM `t2` t WHERE t.a = :dcValue1 AND t.b = 'c:dcValue1'", ['dcValue1' => 'y'], ['dcValue1' => 2]),
		]);

		$this->assertSame(['b' => 7, 'a' => 5], $counts);
		$this->assertCount(1, $this->statements);
		[$sql, $params, $types] = $this->statements[0];
		$this->assertSame(
			'SELECT 0 AS pair_index, c0.* FROM (SELECT COUNT(*) AS `count` FROM `t1` t WHERE t._name::text = :u0_dcValue1 AND x IN (:u0_dcValue2)) c0'
			. ' UNION ALL '
			. "SELECT 1 AS pair_index, c1.* FROM (SELECT COUNT(*) AS `count` FROM `t2` t WHERE t.a = :u1_dcValue1 AND t.b = 'c:dcValue1') c1",
			$sql,
			'casts and quoted text are left alone'
		);
		$this->assertSame(['u0_dcValue1' => 'x', 'u0_dcValue2' => [1, 2], 'u1_dcValue1' => 'y'], $params);
		$this->assertSame(['u0_dcValue1' => 2, 'u0_dcValue2' => 101, 'u1_dcValue1' => 2], $types);
	}

	public function testAChunkWithAPositionalParameterIsLeftOut(): void {
		$db = $this->db(fn (string $sql): array => []);

		$counts = (new UnionCounts($db))->counts([
			'a' => $this->query('SELECT COUNT(*) AS `count` FROM `t1` WHERE a = ?', [0 => 'x'], [0 => 2]),
			'b' => $this->query('SELECT COUNT(*) AS `count` FROM `t2`', [], []),
		]);

		$this->assertSame([], $counts);
		$this->assertSame([], $this->statements, 'nothing is run');
	}

	public function testAFailedStatementOrAMissingRowLeavesTheChunkOut(): void {
		$queries = [
			'a' => $this->query('SELECT COUNT(*) AS `count` FROM `t1`', [], []),
			'b' => $this->query('SELECT COUNT(*) AS `count` FROM `t2`', [], []),
		];

		$failing = $this->db(static function (string $sql): array {
			throw new \RuntimeException('too many tables');
		});
		$this->assertSame([], (new UnionCounts($failing))->counts($queries));

		$short = $this->db(fn (string $sql): array => [['pair_index' => 0, 'count' => 3]]);
		$this->assertSame([], (new UnionCounts($short))->counts($queries));
	}

	public function testQueriesAreSentInChunks(): void {
		$db = $this->db(function (string $sql): array {
			$rows = [];
			for ($i = 0; $i < substr_count($sql, 'UNION ALL') + 1; $i++) {
				$rows[] = ['pair_index' => $i, 'count' => 1];
			}
			return $rows;
		});
		$queries = [];
		for ($i = 0; $i < UnionCounts::CHUNK + 5; $i++) {
			$queries['k' . $i] = $this->query('SELECT COUNT(*) AS `count` FROM `t' . $i . '`', [], []);
		}

		$counts = (new UnionCounts($db))->counts($queries);

		$this->assertCount(UnionCounts::CHUNK + 5, $counts);
		$this->assertCount(2, $this->statements);
	}

	public function testNoQueriesRunNothing(): void {
		$db = $this->db(fn (string $sql): array => []);

		$this->assertSame([], (new UnionCounts($db))->counts([]));
		$this->assertSame([], $this->statements);
	}

	public function testAQuestionMarkInTheSqlLeavesTheChunkOutEvenWithoutParameters(): void {
		$db = $this->db(fn (string $sql): array => [['pair_index' => 0, 'count' => 1]]);

		$counts = (new UnionCounts($db))->counts(['a' => $this->query('SELECT COUNT(*) AS `count` FROM `t1` WHERE a = ?', [], [])]);

		$this->assertSame([], $counts);
		$this->assertSame([], $this->statements, 'nothing is run');
	}

	public function testARowForAnUnknownMemberOrWithoutACountLeavesTheChunkOut(): void {
		$queries = ['a' => $this->query('SELECT COUNT(*) AS `count` FROM `t1`', [], [])];

		$this->assertSame([], (new UnionCounts($this->db(fn (string $sql): array => [['pair_index' => 3, 'count' => 1]])))->counts($queries));
		$this->assertSame([], (new UnionCounts($this->db(fn (string $sql): array => [['pair_index' => 0]])))->counts($queries));
		$this->assertSame([], (new UnionCounts($this->db(fn (string $sql): array => [['count' => 1]])))->counts($queries));
	}

	public function testANamedPlaceholderThatIsNotAParameterIsLeftAsWritten(): void {
		$db = $this->db(fn (string $sql): array => [['pair_index' => 0, 'count' => 2]]);

		$counts = (new UnionCounts($db))->counts(['a' => $this->query('SELECT COUNT(*) AS `count` FROM `t1` WHERE a = :given AND b = :other', ['given' => 'x'], [])]);

		$this->assertSame(['a' => 2], $counts);
		$this->assertSame('SELECT 0 AS pair_index, c0.* FROM (SELECT COUNT(*) AS `count` FROM `t1` WHERE a = :u0_given AND b = :other) c0', $this->statements[0][0]);
		$this->assertSame(['u0_given' => 'x'], $this->statements[0][1]);
		$this->assertSame([], $this->statements[0][2], 'a parameter without a type carries none');
	}

	private function query(string $sql, array $params, array $types): IQueryBuilder {
		$query = $this->createMock(IQueryBuilder::class);
		$query->method('getSQL')->willReturn($sql);
		$query->method('getParameters')->willReturn($params);
		$query->method('getParameterTypes')->willReturn($types);
		return $query;
	}

	private function db(callable $rows): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(function (string $sql, array $params = [], array $types = []) use ($rows): IResult {
			$this->statements[] = [$sql, $params, $types];
			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($rows($sql));
			return $result;
		});
		return $db;
	}
}//end class

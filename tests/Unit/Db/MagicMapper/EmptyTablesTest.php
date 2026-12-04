<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-counts-skip-empty-tables/tasks.md#task-1.1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\EmptyTables;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The tables of a walk without any row, found with one unfiltered COUNT(*) per
 * table in one statement; a failed statement reports no table as empty.
 */
class EmptyTablesTest extends TestCase {

	/**
	 * Statements run.
	 *
	 * @var array<int, string>
	 */
	private array $statements = [];

	public function testOnlyTablesWithoutRowsAreReported(): void {
		$db = $this->db(['openregister_table_1_10' => 0, 'openregister_table_1_11' => 4, 'openregister_table_2_10' => 0]);

		$empty = (new EmptyTables($db))->among([
			'1:10' => 'openregister_table_1_10',
			'1:11' => 'openregister_table_1_11',
			'2:10' => 'openregister_table_2_10',
		]);

		$this->assertSame(['1:10' => true, '2:10' => true], $empty);
		$this->assertCount(1, $this->statements, 'one statement for the walk');
		$this->assertStringNotContainsString('WHERE', $this->statements[0], 'an unfiltered count');
	}

	public function testAFailedStatementReportsNoTableAsEmpty(): void {
		$db = $this->db(null);

		$this->assertSame([], (new EmptyTables($db))->among(['1:10' => 'openregister_table_1_10', '1:11' => 'openregister_table_1_11']));
	}

	/**
	 * A connection whose query builders render `SELECT COUNT(*) AS count FROM <table>`
	 * and whose statement answers the given row counts (null: the statement fails).
	 *
	 * @param array<string, int>|null $rows Rows per table.
	 *
	 * @return IDBConnection
	 */
	private function db(?array $rows): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function (): IQueryBuilder {
			$table = '';
			$query = $this->createMock(IQueryBuilder::class);
			$query->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
			$query->method('selectAlias')->willReturnSelf();
			$query->method('from')->willReturnCallback(function (string $name) use ($query, &$table): IQueryBuilder {
				$table = $name;
				return $query;
			});
			$query->method('getSQL')->willReturnCallback(function () use (&$table): string {
				return 'SELECT COUNT(*) AS `count` FROM `oc_' . $table . '`';
			});
			$query->method('getParameters')->willReturn([]);
			$query->method('getParameterTypes')->willReturn([]);
			return $query;
		});
		$db->method('executeQuery')->willReturnCallback(function (string $sql) use ($rows): IResult {
			$this->statements[] = $sql;
			if ($rows === null) {
				throw new \RuntimeException('statement failed');
			}

			preg_match_all('/SELECT (\d+) AS pair_index, c\d+\.\* FROM \(SELECT COUNT\(\*\) AS `count` FROM `oc_([a-z0-9_]+)`\)/', $sql, $parts, PREG_SET_ORDER);
			$answer = [];
			foreach ($parts as [, $index, $table]) {
				$answer[] = ['pair_index' => (int) $index, 'count' => (string) $rows[$table]];
			}

			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($answer);
			return $result;
		});
		return $db;
	}
}//end class

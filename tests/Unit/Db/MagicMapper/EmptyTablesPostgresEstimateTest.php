<?php

/**
 * EmptyTables on PostgreSQL: the empty-table estimate is read from pg_class,
 * not from information_schema.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\EmptyTables;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\UnionCounts::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class EmptyTablesPostgresEstimateTest extends TestCase {

	/**
	 * The statements run, in order.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * On PostgreSQL the estimate comes from pg_class and only the tables it names are probed.
	 *
	 * @return void
	 */
	public function testThePostgresEstimateIsReadFromPgClass(): void {
		$rows = ['openregister_table_1_10' => 0, 'openregister_table_1_11' => 4];

		$empty = (new EmptyTables($this->db($rows, ['openregister_table_1_10'])))->ofPairs([[1, 10], [1, 11]]);

		$this->assertSame(['1:10' => true], $empty);
		$this->assertCount(2, $this->statements);
		$this->assertStringContainsString('FROM pg_class', $this->statements[0]);
		$this->assertStringNotContainsString('information_schema', $this->statements[0]);
		$this->assertStringContainsString('openregister_table_1_10', $this->statements[1]);
		$this->assertStringNotContainsString('openregister_table_1_11', $this->statements[1], 'estimated full: not probed');
	}//end testThePostgresEstimateIsReadFromPgClass()

	/**
	 * A PostgreSQL connection answering the estimate and the counts.
	 *
	 * @param array<string, int> $rows     Row count per table without prefix.
	 * @param list<string>       $estimate Tables pg_class estimates at no rows.
	 *
	 * @return IDBConnection
	 */
	private function db(array $rows, array $estimate): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
		$db->method('getQueryBuilder')->willReturnCallback(
			function (): IQueryBuilder {
				$table = '';
				$query = $this->createMock(IQueryBuilder::class);
				$query->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
				$query->method('selectAlias')->willReturnSelf();
				$query->method('from')->willReturnCallback(
					function (string $name) use ($query, &$table): IQueryBuilder {
						$table = $name;
						return $query;
					}
				);
				$query->method('getSQL')->willReturnCallback(
					function () use (&$table): string {
						return 'SELECT COUNT(*) AS `count` FROM `oc_' . $table . '`';
					}
				);
				$query->method('getParameters')->willReturn([]);
				$query->method('getParameterTypes')->willReturn([]);
				return $query;
			}
		);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql) use ($rows, $estimate): IResult {
				$this->statements[] = $sql;
				$result = $this->createMock(IResult::class);
				if (str_contains($sql, 'pg_class') === true) {
					$result->method('fetchAll')->willReturn(array_map(static fn (string $t): array => ['table_name' => 'oc_' . $t], $estimate));
					return $result;
				}

				$pattern = '/SELECT (\d+) AS pair_index, c\d+\.\* FROM \(SELECT COUNT\(\*\) AS `count` FROM `oc_([a-z0-9_]+)`\)/';
				preg_match_all($pattern, $sql, $parts, PREG_SET_ORDER);
				$answer = [];
				foreach ($parts as [, $index, $table]) {
					$answer[] = ['pair_index' => (int) $index, 'count' => (string) $rows[$table]];
				}

				$result->method('fetchAll')->willReturn($answer);
				return $result;
			}
		);

		return $db;
	}//end db()
}//end class

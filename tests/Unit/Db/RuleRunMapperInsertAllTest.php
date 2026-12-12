<?php

/**
 * RuleRunMapper::insertAll(): many run rows in one statement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\RuleRun;
use OCA\OpenRegister\Db\RuleRunMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The run rows of one save go in as one multi-row INSERT (per 100 rows), and row by row on Oracle.
 */
final class RuleRunMapperInsertAllTest extends TestCase {

	/**
	 * The statements executed, each as [sql, params, types].
	 *
	 * @var array<int, array{0: string, 1: array, 2: array}>
	 */
	private array $statements = [];

	/**
	 * A connection that records executeStatement() and answers the given provider.
	 *
	 * @param string $provider The database provider.
	 *
	 * @return IDBConnection
	 */
	private function db(string $provider): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn($provider);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params = [], array $types = []): int {
				$this->statements[] = [$sql, $params, $types];
				return intdiv(count($params), 10);
			}
		);

		return $db;
	}//end db()

	/**
	 * A run row.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return RuleRun
	 */
	private static function runRow(string $ruleId): RuleRun {
		$run = new RuleRun();
		$run->setRuleId($ruleId);
		$run->setSchemaSlug('zaak');
		$run->setRegisterSlug('zaken');
		$run->setObjectUuid('u1');
		$run->setVerdict('fired');
		$run->setActor('admin');
		$run->setCreated(new DateTime('2026-12-12T10:00:00+00:00'));

		return $run;
	}//end runRow()

	/**
	 * Two rows are one INSERT with two value tuples, in order, with the created column typed as a datetime.
	 *
	 * @return void
	 */
	public function testRowsGoInAsOneStatement(): void {
		(new RuleRunMapper($this->db(IDBConnection::PLATFORM_POSTGRES)))->insertAll([self::runRow('a'), self::runRow('b')]);

		$this->assertCount(1, $this->statements);
		[$sql, $params, $types] = $this->statements[0];
		$this->assertStringStartsWith(
			'INSERT INTO *PREFIX*openregister_rule_runs (rule_id, schema_slug, register_slug, object_uuid, verdict, operand, operand_value, message, actor, created) VALUES ',
			$sql
		);
		$this->assertSame(2, substr_count($sql, '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'));
		$this->assertCount(20, $params);
		$this->assertSame(['a', 'zaak', 'zaken', 'u1', 'fired', null, null, null, 'admin'], array_slice($params, 0, 9));
		$this->assertSame('b', $params[10]);
		$this->assertSame(IQueryBuilder::PARAM_DATETIME_MUTABLE, $types[9]);
		$this->assertSame(IQueryBuilder::PARAM_STR, $types[0]);
	}//end testRowsGoInAsOneStatement()

	/**
	 * More rows than one statement carries are split per INSERT_BATCH; none is nothing.
	 *
	 * @return void
	 */
	public function testManyRowsAreChunkedAndNoneIsNothing(): void {
		$mapper = new RuleRunMapper($this->db(IDBConnection::PLATFORM_MYSQL));
		$mapper->insertAll([]);
		$this->assertSame([], $this->statements);

		$runs = [];
		for ($i = 0; $i < (RuleRunMapper::INSERT_BATCH + 1); $i++) {
			$runs[] = self::runRow('r' . $i);
		}

		$mapper->insertAll($runs);
		$this->assertCount(2, $this->statements);
		$this->assertCount((RuleRunMapper::INSERT_BATCH * 10), $this->statements[0][1]);
		$this->assertCount(10, $this->statements[1][1]);
	}//end testManyRowsAreChunkedAndNoneIsNothing()

	/**
	 * Oracle has no multi-row VALUES: each row goes through insert().
	 *
	 * @return void
	 */
	public function testOracleInsertsRowByRow(): void {
		$mapper = $this->getMockBuilder(RuleRunMapper::class)
			->setConstructorArgs([$this->db(IDBConnection::PLATFORM_ORACLE)])
			->onlyMethods(['insert'])
			->getMock();
		$mapper->expects($this->exactly(2))->method('insert')->willReturnArgument(0);

		$mapper->insertAll([self::runRow('a'), self::runRow('b')]);

		$this->assertSame([], $this->statements);
	}//end testOracleInsertsRowByRow()
}//end class

<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicTableBuildLock;
use OCA\OpenRegister\Db\MagicMapper\MagicTableBusyException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicTableBuildLock
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableBuildLockTest extends TestCase {

	/**
	 * A connection on the platform that records every statement.
	 *
	 * @param string          $provider  The platform.
	 * @param list<string>    $statements Filled with the statements run.
	 * @param string|int|bool $fetched   What a statement's fetchOne() answers.
	 *
	 * @return MagicTableSql The connection and its config.
	 */
	private function connection(string $provider, array &$statements, string|int|bool $fetched=1): MagicTableSql {
		$result = $this->createStub(IResult::class);
		$result->method('fetchOne')->willReturn($fetched);

		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn($provider);
		$db->method('executeQuery')->willReturnCallback(
			static function (string $sql) use (&$statements, $result): IResult {
				$statements[] = $sql;
				return $result;
			}
		);

		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValueString')->willReturn('oc_');

		return new MagicTableSql(db: $db, config: $config, logger: new NullLogger());
	}//end connection()

	public function testPostgresHoldsAnAdvisoryLockAroundTheWork(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements));

		$answer = $lock->hold(
			table: 'oc_openregister_table_1_2',
			work: static function () use (&$statements): string {
				$statements[] = 'work';
				return 'built';
			}
		);

		$this->assertSame('built', $answer);
		$this->assertSame(['SELECT pg_advisory_lock(hashtext(?))', 'work', 'SELECT pg_advisory_unlock(hashtext(?))'], $statements);
	}//end testPostgresHoldsAnAdvisoryLockAroundTheWork()

	public function testTheLockIsReleasedWhenTheWorkFails(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements));

		try {
			$lock->hold(table: 't', work: static fn () => throw new RuntimeException('ddl failed'));
			$this->fail('The failure of the work must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('ddl failed', $e->getMessage());
		}

		$this->assertSame('SELECT pg_advisory_unlock(hashtext(?))', end($statements));
	}//end testTheLockIsReleasedWhenTheWorkFails()

	public function testMysqlTakesANamedLockAndReleasesIt(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_MARIADB, statements: $statements));

		$this->assertTrue($lock->hold(table: 't', work: static fn (): bool => true));
		$this->assertSame(['SELECT GET_LOCK(?, ?)', 'SELECT RELEASE_LOCK(?)'], $statements);
	}//end testMysqlTakesANamedLockAndReleasesIt()

	public function testAMysqlLockThatIsNotFreeInTimeIsBusyAndRunsNothing(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_MYSQL, statements: $statements, fetched: 0));

		$this->expectException(MagicTableBusyException::class);
		$lock->hold(table: 't', work: fn (): bool => $this->fail('The work must not run without the lock.'));
	}//end testAMysqlLockThatIsNotFreeInTimeIsBusyAndRunsNothing()

	public function testSqliteRunsTheWorkWithoutALockStatement(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_SQLITE, statements: $statements));

		$this->assertSame(3, $lock->hold(table: 't', work: static fn (): int => 3));
		$this->assertSame([], $statements);
	}//end testSqliteRunsTheWorkWithoutALockStatement()
}//end class

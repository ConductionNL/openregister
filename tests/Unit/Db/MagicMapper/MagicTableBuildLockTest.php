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
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableBuildLock::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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

	/**
	 * A memory cache whose add() answers in turn from $adds, recording every call.
	 *
	 * @param list<bool>   $adds  What each add() answers; the last answer repeats.
	 * @param list<string> $calls Filled with 'add <key> <ttl>' and 'cad <key>' per call.
	 * @param list<string> $tokens Filled with the value each add() and cad() carried.
	 *
	 * @return IMemcache The cache.
	 */
	private function locks(array $adds, array &$calls, array &$tokens): IMemcache {
		$cache = $this->createStub(IMemcache::class);
		$cache->method('add')->willReturnCallback(
			static function (string $key, mixed $value, int $ttl) use (&$adds, &$calls, &$tokens): bool {
				$calls[]  = 'add ' . $key . ' ' . $ttl;
				$tokens[] = $value;
				return count($adds) > 1 ? array_shift($adds) : $adds[0];
			}
		);
		$cache->method('cad')->willReturnCallback(
			static function (string $key, mixed $old) use (&$calls, &$tokens): bool {
				$calls[]  = 'cad ' . $key;
				$tokens[] = $old;
				return true;
			}
		);

		return $cache;
	}//end locks()

	public function testWithAMemoryCacheTheLockRunsNoDatabaseStatement(): void {
		$statements = [];
		$calls      = [];
		$tokens     = [];
		$lock       = new MagicTableBuildLock(
			sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements),
			locks: $this->locks(adds: [true], calls: $calls, tokens: $tokens)
		);

		$this->assertSame('built', $lock->hold(table: 'oc_openregister_table_1_2', work: static fn (): string => 'built'));

		// A pooler in transaction mode would send a session lock and its unlock to different connections.
		$this->assertSame([], $statements);
		$this->assertCount(2, $calls);
		$this->assertStringStartsWith('add openregister_table_', $calls[0]);
		$this->assertStringEndsWith(' ' . MagicTableBuildLock::LEASE_SECONDS, $calls[0]);
		$this->assertStringStartsWith('cad openregister_table_', $calls[1]);
		$this->assertSame($tokens[0], $tokens[1], 'Only the lock this builder took is released.');
	}//end testWithAMemoryCacheTheLockRunsNoDatabaseStatement()

	public function testAWaiterRunsOnceTheOtherBuilderReleasesTheLock(): void {
		$statements = [];
		$calls      = [];
		$tokens     = [];
		$lock       = new MagicTableBuildLock(
			sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements),
			locks: $this->locks(adds: [false, false, true], calls: $calls, tokens: $tokens)
		);

		$this->assertSame(7, $lock->hold(table: 't', work: static fn (): int => 7));
		$this->assertSame(3, count(array_filter($calls, static fn (string $call): bool => str_starts_with($call, 'add '))));
	}//end testAWaiterRunsOnceTheOtherBuilderReleasesTheLock()

	public function testAMemoryCacheLockThatIsNotFreeInTimeIsBusyAndRunsNothing(): void {
		$statements = [];
		$calls      = [];
		$tokens     = [];
		$lock       = new MagicTableBuildLock(
			sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements),
			locks: $this->locks(adds: [false], calls: $calls, tokens: $tokens),
			wait: 0.0
		);

		try {
			$lock->hold(table: 't', work: fn (): bool => $this->fail('The work must not run without the lock.'));
			$this->fail('A lock that stays taken must answer busy.');
		} catch (MagicTableBusyException) {
			$this->assertNotContains('cad', array_map(static fn (string $call): string => substr($call, 0, 3), $calls), 'A lock never taken is not released.');
		}
	}//end testAMemoryCacheLockThatIsNotFreeInTimeIsBusyAndRunsNothing()

	public function testTheMemoryCacheLockIsReleasedWhenTheWorkFails(): void {
		$statements = [];
		$calls      = [];
		$tokens     = [];
		$lock       = new MagicTableBuildLock(
			sql: $this->connection(provider: IDBConnection::PLATFORM_POSTGRES, statements: $statements),
			locks: $this->locks(adds: [true], calls: $calls, tokens: $tokens)
		);

		try {
			$lock->hold(table: 't', work: static fn () => throw new RuntimeException('ddl failed'));
			$this->fail('The failure of the work must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('ddl failed', $e->getMessage());
		}

		$this->assertStringStartsWith('cad ', (string)end($calls));
	}//end testTheMemoryCacheLockIsReleasedWhenTheWorkFails()

	public function testSqliteRunsTheWorkWithoutALockStatement(): void {
		$statements = [];
		$lock       = new MagicTableBuildLock(sql: $this->connection(provider: IDBConnection::PLATFORM_SQLITE, statements: $statements));

		$this->assertSame(3, $lock->hold(table: 't', work: static fn (): int => 3));
		$this->assertSame([], $statements);
	}//end testSqliteRunsTheWorkWithoutALockStatement()
}//end class

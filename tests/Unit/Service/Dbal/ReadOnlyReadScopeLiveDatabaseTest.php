<?php

/**
 * {@see \OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope} against a real PostgreSQL and a real MariaDB.
 *
 * The statement tests in ReadOnlyReadScopeTest prove WHICH statements the
 * scope sends; only a database proves they DO what the guard relies on: that
 * a slow query is stopped by the timeout and that a data-changing function
 * call inside the scope is refused by the database itself, whatever the SQL
 * guard let through.
 *
 * Each database is named by a PDO DSN in the environment and its case is
 * skipped without one:
 * - OPENREGISTER_TEST_PGSQL_DSN, e.g. `pgsql:host=127.0.0.1;dbname=test;user=test;password=test`
 *   (the same variable ChunkDutchSearchTest reads);
 * - OPENREGISTER_TEST_MYSQL_DSN, e.g. `mysql:host=127.0.0.1;dbname=test;user=test;password=test`,
 *   MariaDB or MySQL.
 * The user needs CREATE on that database; every object the test creates is
 * dropped again.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dbal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-29-dbal-query-schema-guarded-and-previewed/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * A slow query is stopped and a data-changing function call is refused, on the database itself.
 */
#[CoversClass(\OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope::class)]
class ReadOnlyReadScopeLiveDatabaseTest extends TestCase {

	/**
	 * The table and function the test creates, removed again in tearDown.
	 */
	private const TABLE = 'or_ro_scope_probe';

	/**
	 * The data-changing function the test creates.
	 */
	private const FUNCTION = 'or_ro_scope_write';

	/**
	 * The connection of the running case, for tearDown.
	 *
	 * @var Connection|null
	 */
	private ?Connection $connection = null;

	/**
	 * The databases, by the environment variable that names each.
	 *
	 * @return array<string, array{string}>
	 */
	public static function databases(): array {
		return [
			'PostgreSQL' => ['OPENREGISTER_TEST_PGSQL_DSN'],
			'MariaDB or MySQL' => ['OPENREGISTER_TEST_MYSQL_DSN'],
		];
	}//end databases()

	/**
	 * A DBAL connection on the database a PDO DSN names; the case is skipped without one.
	 *
	 * @param string $variable The environment variable.
	 *
	 * @return Connection The connection.
	 */
	private function connect(string $variable): Connection {
		$dsn = getenv($variable);
		if (is_string($dsn) === false || $dsn === '') {
			$this->markTestSkipped($variable.' names no database.');
		}

		[$scheme, $rest] = explode(':', $dsn, 2);
		$params = [];
		foreach (explode(';', $rest) as $pair) {
			if (str_contains($pair, '=') === true) {
				[$key, $value] = explode('=', $pair, 2);
				$params[trim($key)] = trim($value);
			}
		}

		$driver = ($scheme === 'pgsql') ? 'pdo_pgsql' : 'pdo_mysql';
		$this->connection = DriverManager::getConnection(
			[
				'driver'   => $driver,
				'host'     => ($params['host'] ?? '127.0.0.1'),
				'port'     => (int) ($params['port'] ?? (($driver === 'pdo_pgsql') ? 5432 : 3306)),
				'dbname'   => ($params['dbname'] ?? ''),
				'user'     => ($params['user'] ?? ''),
				'password' => ($params['password'] ?? ''),
			]
		);

		$this->createProbe(connection: $this->connection);

		return $this->connection;
	}//end connect()

	/**
	 * A one-column table and a function that inserts into it.
	 *
	 * @param Connection $connection The connection.
	 *
	 * @return void
	 */
	private function createProbe(Connection $connection): void {
		$this->dropProbe(connection: $connection);
		$connection->executeStatement('CREATE TABLE '.self::TABLE.' (n INT)');

		if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
			$connection->executeStatement(
				'CREATE FUNCTION '.self::FUNCTION.'() RETURNS integer LANGUAGE sql AS '
				."'INSERT INTO ".self::TABLE." (n) VALUES (1) RETURNING n'"
			);
			return;
		}

		$connection->executeStatement(
			'CREATE FUNCTION '.self::FUNCTION.'() RETURNS INT MODIFIES SQL DATA '
			.'BEGIN INSERT INTO '.self::TABLE.' (n) VALUES (1); RETURN 1; END'
		);
	}//end createProbe()

	/**
	 * Remove the table and the function.
	 *
	 * @param Connection $connection The connection.
	 *
	 * @return void
	 */
	private function dropProbe(Connection $connection): void {
		if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
			$connection->executeStatement('DROP FUNCTION IF EXISTS '.self::FUNCTION.'()');
		} else {
			$connection->executeStatement('DROP FUNCTION IF EXISTS '.self::FUNCTION);
		}

		$connection->executeStatement('DROP TABLE IF EXISTS '.self::TABLE);
	}//end dropProbe()

	/**
	 * Drop what the case created.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->connection !== null) {
			$this->dropProbe(connection: $this->connection);
			$this->connection->close();
			$this->connection = null;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A query that runs for about five seconds on this platform.
	 *
	 * @param Connection $connection The connection.
	 *
	 * @return string The SQL.
	 */
	private function slowQuery(Connection $connection): string {
		if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
			return 'SELECT pg_sleep(5)';
		}

		// SLEEP() is interrupted without an error on MariaDB, so the slow query
		// is real work: a cross join of a recursive sequence (capped at 1001
		// rows by max_recursive_iterations, still about 45 s untimed).
		return 'WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < 3000) '
			.'SELECT COUNT(*) FROM seq a, seq b, seq c';
	}//end slowQuery()

	/**
	 * The timeout stops a slow query, and the session is usable without a timeout afterwards.
	 *
	 * @param string $variable The environment variable naming the database.
	 *
	 * @return void
	 */
	#[DataProvider('databases')]
	public function testASlowQueryIsStoppedByTheTimeout(string $variable): void {
		$connection = $this->connect(variable: $variable);
		$scope      = new ReadOnlyReadScope();

		$started = microtime(true);
		$stopped = null;
		try {
			$scope->run(
				connection: $connection,
				read: fn () => $connection->fetchOne($this->slowQuery(connection: $connection)),
				timeoutMs: 300
			);
		} catch (Throwable $error) {
			$stopped = $error;
		}

		$elapsed = (microtime(true) - $started);

		$this->assertNotNull($stopped, 'the slow query ran to its end');
		// It ran until the timeout, and was then stopped BY the timeout: not by
		// a statement the database refused before the query started.
		$this->assertGreaterThanOrEqual(0.25, $elapsed, 'the query failed before the timeout: '.$stopped->getMessage());
		$this->assertLessThan(3.0, $elapsed, 'the query was not stopped near the timeout');
		$this->assertMatchesRegularExpression(
			'/canceling statement due to statement timeout|max_statement_time exceeded|maximum statement execution time exceeded/i',
			$stopped->getMessage()
		);

		// The connection is still usable, outside a transaction and without the timeout.
		$this->assertFalse($connection->isTransactionActive());
		$this->assertSame(1, (int) $connection->fetchOne('SELECT 1'));
		$this->assertSessionHasNoTimeout(connection: $connection);
	}//end testASlowQueryIsStoppedByTheTimeout()

	/**
	 * A data-changing function call inside the scope is refused by the database and writes nothing.
	 *
	 * @param string $variable The environment variable naming the database.
	 *
	 * @return void
	 */
	#[DataProvider('databases')]
	public function testADataChangingFunctionCallIsRefusedByTheDatabase(string $variable): void {
		$connection = $this->connect(variable: $variable);
		$scope      = new ReadOnlyReadScope();

		$refused = null;
		try {
			$scope->run(
				connection: $connection,
				read: fn () => $connection->fetchOne('SELECT '.self::FUNCTION.'()')
			);
		} catch (Throwable $error) {
			$refused = $error;
		}

		$this->assertNotNull($refused, 'the function wrote inside the read-only scope');
		$this->assertMatchesRegularExpression('/read[- ]only/i', $refused->getMessage());
		$this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE));

		// Control: outside the scope the same call writes, so the refusal is the scope's.
		$this->assertSame(1, (int) $connection->fetchOne('SELECT '.self::FUNCTION.'()'));
		$this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE));
	}//end testADataChangingFunctionCallIsRefusedByTheDatabase()

	/**
	 * A plain write inside the scope is refused too, and a read inside it answers.
	 *
	 * @param string $variable The environment variable naming the database.
	 *
	 * @return void
	 */
	#[DataProvider('databases')]
	public function testAReadAnswersAndAWriteIsRefused(string $variable): void {
		$connection = $this->connect(variable: $variable);
		$scope      = new ReadOnlyReadScope();

		$this->assertSame(
			2,
			(int) $scope->run(connection: $connection, read: fn () => $connection->fetchOne('SELECT 1 + 1'))
		);

		$refused = null;
		try {
			$scope->run(
				connection: $connection,
				read: fn () => $connection->executeStatement('INSERT INTO '.self::TABLE.' (n) VALUES (2)')
			);
		} catch (Throwable $error) {
			$refused = $error;
		}

		$this->assertNotNull($refused, 'the insert ran inside the read-only scope');
		$this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE));
	}//end testAReadAnswersAndAWriteIsRefused()

	/**
	 * The session timeout is back at zero (none) after the scope.
	 *
	 * @param Connection $connection The connection.
	 *
	 * @return void
	 */
	private function assertSessionHasNoTimeout(Connection $connection): void {
		$platform = $connection->getDatabasePlatform();
		if ($platform instanceof PostgreSQLPlatform) {
			$this->assertSame('0', (string) $connection->fetchOne('SHOW statement_timeout'));
			return;
		}

		if ($platform instanceof MariaDBPlatform) {
			$this->assertSame(0.0, (float) $connection->fetchOne('SELECT @@SESSION.max_statement_time'));
			return;
		}

		if ($platform instanceof AbstractMySQLPlatform) {
			$this->assertSame(0, (int) $connection->fetchOne('SELECT @@SESSION.max_execution_time'));
		}
	}//end assertSessionHasNoTimeout()
}//end class

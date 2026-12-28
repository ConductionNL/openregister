<?php

/**
 * Tests for SqliteCatalogueReader: table and column names read from a SQLite catalogue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and mock callbacks.

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\SqliteCatalogueReader;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

/**
 * Runs the reader against an in-memory SQLite database behind a mocked connection.
 *
 * @covers \OCA\OpenRegister\Db\SqliteCatalogueReader
 * @uses \OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue
 */
final class SqliteCatalogueReaderTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create two magic tables and one other table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped('pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_1_2 (_id INTEGER PRIMARY KEY, _UUID VARCHAR(36), titel CLOB)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_1_3 (_id INTEGER PRIMARY KEY, bedrag NUMERIC(20, 6))');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
	}//end setUp()

	/**
	 * A connection on the given platform whose statements run on the in-memory database.
	 *
	 * @param object $platform The platform the connection reports.
	 *
	 * @return IDBConnection
	 */
	private function connectionOn(object $platform): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params=[]): IResult {
				$pdoStatement = $this->pdo->prepare($sql);
				$pdoStatement->execute($params);
				return $this->resultOver(statement: $pdoStatement);
			}
		);

		return $db;
	}//end connectionOn()

	/**
	 * A prepared statement over PDO.
	 *
	 * @param string $sql The query.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(string $sql): IPreparedStatement {
		$pdoStatement = $this->pdo->prepare($sql);
		$statement    = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function ($params=null) use ($pdoStatement): IResult {
				$pdoStatement->execute($params ?? []);
				return $this->resultOver(statement: $pdoStatement);
			}
		);
		$statement->method('fetch')->willReturnCallback(static fn (): mixed => $pdoStatement->fetch(PDO::FETCH_ASSOC));
		$statement->method('fetchAll')->willReturnCallback(static fn (): array => $pdoStatement->fetchAll(PDO::FETCH_ASSOC));

		return $statement;
	}//end statement()

	/**
	 * A result over a PDO statement.
	 *
	 * @param PDOStatement $statement The executed statement.
	 *
	 * @return IResult
	 */
	private function resultOver(PDOStatement $statement): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnCallback(static fn (): mixed => $statement->fetch(PDO::FETCH_ASSOC));
		$result->method('fetchAll')->willReturnCallback(static fn (): array => $statement->fetchAll(PDO::FETCH_ASSOC));

		return $result;
	}//end resultOver()

	/**
	 * The reader applies to a SQLite connection only.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue((new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform())))->applies());
		$this->assertFalse((new SqliteCatalogueReader(db: $this->connectionOn(platform: new PostgreSQLPlatform())))->applies());
	}//end testItAppliesToSqliteOnly()

	/**
	 * An existing table is found by its full name; a missing one is not.
	 *
	 * @return void
	 */
	public function testATableIsFoundByItsFullName(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertTrue($reader->tableExists(fullTableName: 'oc_openregister_table_1_2'));
		$this->assertFalse($reader->tableExists(fullTableName: 'oc_openregister_table_9_9'));
	}//end testATableIsFoundByItsFullName()

	/**
	 * Table names matching a LIKE pattern come back as a plain sorted list.
	 *
	 * @return void
	 */
	public function testTableNamesLikeAPatternAreAPlainList(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertSame(['oc_openregister_table_1_2', 'oc_openregister_table_1_3'], $reader->tableNamesLike(pattern: 'oc_openregister_table_%'));
		$this->assertSame([], $reader->tableNamesLike(pattern: 'oc_nothing_%'));
	}//end testTableNamesLikeAPatternAreAPlainList()

	/**
	 * Column names per matching table come back lower-cased, in column order.
	 *
	 * @return void
	 */
	public function testColumnNamesPerTableAreLowerCased(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertSame(
			[
				'oc_openregister_table_1_2' => ['_id', '_uuid', 'titel'],
				'oc_openregister_table_1_3' => ['_id', 'bedrag'],
			],
			$reader->columnNamesByTable(pattern: 'oc_openregister_table_%')
		);
	}//end testColumnNamesPerTableAreLowerCased()
}//end class

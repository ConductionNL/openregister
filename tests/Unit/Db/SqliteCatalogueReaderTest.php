<?php

/**
 * SqliteCatalogueReaderTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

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
 * The reader answers catalogue questions against a real in-memory SQLite database.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
class SqliteCatalogueReaderTest extends TestCase {

	/**
	 * The SQLite database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create two magic tables, an index and an unrelated table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped('pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_7 (_id INTEGER PRIMARY KEY, _UUID VARCHAR(255) NOT NULL, Titel CLOB)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_9 (_id INTEGER PRIMARY KEY, bedrag NUMERIC(20, 6))');
		$this->pdo->exec('CREATE INDEX oc_openregister_table_3_7_uuid ON oc_openregister_table_3_7 (_UUID)');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
	}//end setUp()

	/**
	 * A connection mock on the given platform whose prepared statements run on the SQLite database.
	 *
	 * @param object $platform The platform it names.
	 *
	 * @return IDBConnection
	 */
	private function connectionOn(object $platform): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));

		return $db;
	}//end connectionOn()

	/**
	 * A prepared statement over the SQLite database.
	 *
	 * @param string $sql The SQL.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(string $sql): IPreparedStatement {
		$pdoStatement = $this->pdo->prepare($sql);
		$statement    = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function ($params = null) use ($pdoStatement): IResult {
				$pdoStatement->execute($params ?? []);
				return $this->resultOver(statement: $pdoStatement);
			}
		);

		return $statement;
	}//end statement()

	/**
	 * A result over an executed PDO statement.
	 *
	 * @param PDOStatement $statement The statement.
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
	 * The reader applies to a SQLite connection only, and not to one whose platform cannot be read.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue((new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform())))->applies());
		$this->assertFalse((new SqliteCatalogueReader(db: $this->connectionOn(platform: new PostgreSQLPlatform())))->applies());

		$broken = $this->createMock(IDBConnection::class);
		$broken->method('getDatabasePlatform')->willThrowException(new \RuntimeException('no connection'));
		$this->assertFalse((new SqliteCatalogueReader(db: $broken))->applies());
	}//end testItAppliesToSqliteOnly()

	/**
	 * A table is found by its exact name; an index or a missing table is not a table.
	 *
	 * @return void
	 */
	public function testATableIsFoundByItsExactName(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertTrue($reader->tableExists(fullTableName: 'oc_openregister_table_3_7'));
		$this->assertFalse($reader->tableExists(fullTableName: 'oc_openregister_table_3_8'));
		$this->assertFalse($reader->tableExists(fullTableName: 'oc_openregister_table_3_7_uuid'));
	}//end testATableIsFoundByItsExactName()

	/**
	 * Table names come back as a plain sorted list of names, without the index and the unrelated table.
	 *
	 * @return void
	 */
	public function testTableNamesLikeAPatternAreAPlainList(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertSame(
			['oc_openregister_table_3_7', 'oc_openregister_table_3_9'],
			$reader->tableNamesLike(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame([], $reader->tableNamesLike(pattern: 'oc_nothing_%'));
	}//end testTableNamesLikeAPatternAreAPlainList()

	/**
	 * Column names come back lower-cased, in declaration order, keyed by table.
	 *
	 * @return void
	 */
	public function testColumnNamesAreLowerCasedPerTable(): void {
		$reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));

		$this->assertSame(
			[
				'oc_openregister_table_3_7' => ['_id', '_uuid', 'titel'],
				'oc_openregister_table_3_9' => ['_id', 'bedrag'],
			],
			$reader->columnNamesByTable(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame([], $reader->columnNamesByTable(pattern: 'oc_nothing_%'));
	}//end testColumnNamesAreLowerCasedPerTable()
}//end class

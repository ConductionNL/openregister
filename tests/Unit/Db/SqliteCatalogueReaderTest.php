<?php

/**
 * SqliteCatalogueReader: the SQLite catalogue reads for code outside the magic-table area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue;
use OCA\OpenRegister\Db\SqliteCatalogueReader;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The reader answers each catalogue question from a real in-memory SQLite database.
 */
#[CoversClass(SqliteCatalogueReader::class)]
#[UsesClass(SqliteCatalogue::class)]
class SqliteCatalogueReaderTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * A reader over a SQLite connection to that database.
	 *
	 * @var SqliteCatalogueReader
	 */
	private SqliteCatalogueReader $reader;

	/**
	 * Two magic tables, an index and one other table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped('pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_7 (_id INTEGER PRIMARY KEY, _uuid VARCHAR(255) NOT NULL, Title CLOB DEFAULT NULL)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_4_1 (_id INTEGER PRIMARY KEY, amount NUMERIC(20, 6))');
		$this->pdo->exec('CREATE INDEX oc_or_3_7_uuid ON oc_openregister_table_3_7 (_uuid)');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
		$this->reader = new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));
	}//end setUp()

	/**
	 * Only a SQLite connection applies, and a connection that cannot name its platform does not.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue($this->reader->applies());
		$this->assertFalse((new SqliteCatalogueReader(db: $this->connectionOn(platform: new PostgreSQLPlatform())))->applies());

		$broken = $this->createMock(IDBConnection::class);
		$broken->method('getDatabasePlatform')->willThrowException(new \RuntimeException('no connection'));
		$this->assertFalse((new SqliteCatalogueReader(db: $broken))->applies());
	}//end testItAppliesToSqliteOnly()

	/**
	 * A table exists by its full name; an index or a missing table does not count.
	 *
	 * @return void
	 */
	public function testATableExistsOnlyByItsOwnName(): void {
		$this->assertTrue($this->reader->tableExists(fullTableName: 'oc_openregister_table_3_7'));
		$this->assertFalse($this->reader->tableExists(fullTableName: 'oc_openregister_table_9_9'));
		$this->assertFalse($this->reader->tableExists(fullTableName: 'oc_or_3_7_uuid'));
	}//end testATableExistsOnlyByItsOwnName()

	/**
	 * The names of the matching tables come back as a plain list.
	 *
	 * @return void
	 */
	public function testTableNamesComeBackAsAPlainList(): void {
		$names = $this->reader->tableNamesLike(pattern: 'oc_openregister_table_%');
		sort($names);

		$this->assertSame(['oc_openregister_table_3_7', 'oc_openregister_table_4_1'], $names);
		$this->assertSame([], $this->reader->tableNamesLike(pattern: 'oc_nothing_%'));
	}//end testTableNamesComeBackAsAPlainList()

	/**
	 * Every matching table's columns come back lower-cased, keyed by table.
	 *
	 * @return void
	 */
	public function testColumnNamesAreKeyedByTableAndLowerCased(): void {
		$tables = $this->reader->columnNamesByTable(pattern: 'oc_openregister_table_%');
		ksort($tables);

		$this->assertSame(
			[
				'oc_openregister_table_3_7' => ['_id', '_uuid', 'title'],
				'oc_openregister_table_4_1' => ['_id', 'amount'],
			],
			$tables
		);
		$this->assertSame([], $this->reader->columnNamesByTable(pattern: 'oc_nothing_%'));
	}//end testColumnNamesAreKeyedByTableAndLowerCased()

	/**
	 * A connection mock that names a platform and runs every query on the in-memory database.
	 *
	 * @param object $platform The platform it names.
	 *
	 * @return IDBConnection
	 */
	private function connectionOn(object $platform): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []): IResult {
				$pdoStatement = $this->pdo->prepare($sql);
				$pdoStatement->execute($params);
				return $this->resultOver(statement: $pdoStatement);
			}
		);

		return $db;
	}//end connectionOn()

	/**
	 * A prepared statement over the in-memory database.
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
}//end class

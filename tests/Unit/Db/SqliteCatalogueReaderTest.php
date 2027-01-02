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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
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
 * The reader answers catalogue questions against a real in-memory SQLite database.
 *
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Db\SqliteCatalogueReader::class)]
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
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_7 (_ID INTEGER PRIMARY KEY, _uuid VARCHAR(255) NOT NULL, Titel CLOB DEFAULT NULL)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_8 (_id INTEGER PRIMARY KEY, bedrag NUMERIC(20, 6))');
		$this->pdo->exec('CREATE INDEX oc_or_3_7_uuid ON oc_openregister_table_3_7 (_uuid)');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
	}//end setUp()

	/**
	 * A reader on a connection mock that names the platform and runs prepare() on the SQLite database.
	 *
	 * @param object $platform The platform the connection names.
	 *
	 * @return SqliteCatalogueReader
	 */
	private function readerOn(object $platform): SqliteCatalogueReader {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));

		return new SqliteCatalogueReader(db: $db);
	}//end readerOn()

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
		$result->method('fetchAll')->willReturnCallback(static fn (): array => $statement->fetchAll(PDO::FETCH_ASSOC));

		return $result;
	}//end resultOver()

	/**
	 * Only a SQLite connection applies; a connection that cannot name its platform does not.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue($this->readerOn(platform: new SqlitePlatform())->applies());
		$this->assertFalse($this->readerOn(platform: new PostgreSQLPlatform())->applies());

		$broken = $this->createMock(IDBConnection::class);
		$broken->method('getDatabasePlatform')->willThrowException(new \RuntimeException('no connection'));
		$this->assertFalse((new SqliteCatalogueReader(db: $broken))->applies());
	}//end testItAppliesToSqliteOnly()

	/**
	 * A table exists only under its exact prefixed name; an index of that name does not count.
	 *
	 * @return void
	 */
	public function testATableExistsOnlyUnderItsFullName(): void {
		$reader = $this->readerOn(platform: new SqlitePlatform());

		$this->assertTrue($reader->tableExists(fullTableName: 'oc_openregister_table_3_7'));
		$this->assertFalse($reader->tableExists(fullTableName: 'openregister_table_3_7'));
		$this->assertFalse($reader->tableExists(fullTableName: 'oc_openregister_table_9_9'));
		$this->assertFalse($reader->tableExists(fullTableName: 'oc_or_3_7_uuid'));
	}//end testATableExistsOnlyUnderItsFullName()

	/**
	 * The table names matching a pattern come back as a plain sorted list.
	 *
	 * @return void
	 */
	public function testTableNamesLikeAnswersThePlainNamesInOrder(): void {
		$reader = $this->readerOn(platform: new SqlitePlatform());

		$this->assertSame(
			['oc_openregister_table_3_7', 'oc_openregister_table_3_8'],
			$reader->tableNamesLike(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame([], $reader->tableNamesLike(pattern: 'oc_nothing_%'));
	}//end testTableNamesLikeAnswersThePlainNamesInOrder()

	/**
	 * Each matching table answers its column names lower-cased, in column order; other tables are left out.
	 *
	 * @return void
	 */
	public function testColumnNamesByTableAreLowerCasedPerMatchingTable(): void {
		$reader = $this->readerOn(platform: new SqlitePlatform());

		$this->assertSame(
			[
				'oc_openregister_table_3_7' => ['_id', '_uuid', 'titel'],
				'oc_openregister_table_3_8' => ['_id', 'bedrag'],
			],
			$reader->columnNamesByTable(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame([], $reader->columnNamesByTable(pattern: 'oc_nothing_%'));
	}//end testColumnNamesByTableAreLowerCasedPerMatchingTable()
}//end class

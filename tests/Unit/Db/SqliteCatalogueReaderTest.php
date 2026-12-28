<?php

/**
 * Tests for SqliteCatalogueReader: the catalogue questions a caller asks on SQLite.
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\SqliteCatalogueReader;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The reader answers from SQLite's own catalogue and applies to SQLite only.
 *
 * @covers \OCA\OpenRegister\Db\SqliteCatalogueReader
 */
class SqliteCatalogueReaderTest extends TestCase {

	/**
	 * The SQLite database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create two magic tables and an unrelated one.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped(message: 'pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_7 (_id INTEGER PRIMARY KEY, _uuid VARCHAR(255) NOT NULL, Titel CLOB DEFAULT NULL)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_8 (_id INTEGER PRIMARY KEY, bedrag NUMERIC(20, 6) DEFAULT 0)');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
	}//end setUp()

	/**
	 * A connection on the given platform whose prepared statements run on the SQLite database.
	 *
	 * @param object $platform The platform the connection names.
	 *
	 * @return IDBConnection
	 */
	private function connectionOn(object $platform): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(
			function (string $sql): IPreparedStatement {
				$pdoStatement = $this->pdo->prepare($sql);
				$statement    = $this->createMock(originalClassName: IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function ($params = null) use ($pdoStatement): IResult {
						$pdoStatement->execute($params ?? []);
						$result = $this->createMock(originalClassName: IResult::class);
						$result->method('fetchAll')->willReturnCallback(static fn (): array => $pdoStatement->fetchAll(PDO::FETCH_ASSOC));

						return $result;
					}
				);

				return $statement;
			}
		);

		return $db;
	}//end connectionOn()

	/**
	 * The reader over the SQLite database.
	 *
	 * @return SqliteCatalogueReader
	 */
	private function reader(): SqliteCatalogueReader {
		return new SqliteCatalogueReader(db: $this->connectionOn(platform: new SqlitePlatform()));
	}//end reader()

	/**
	 * The reader applies to a SQLite connection and to nothing else.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue(condition: $this->reader()->applies());
		$this->assertFalse(condition: (new SqliteCatalogueReader(db: $this->connectionOn(platform: new PostgreSQLPlatform())))->applies());
	}//end testItAppliesToSqliteOnly()

	/**
	 * A table is found by its full name, and a missing one is not.
	 *
	 * @return void
	 */
	public function testATableExistsOnlyUnderItsFullName(): void {
		$this->assertTrue(condition: $this->reader()->tableExists(fullTableName: 'oc_openregister_table_3_7'));
		$this->assertFalse(condition: $this->reader()->tableExists(fullTableName: 'oc_openregister_table_3_9'));
		$this->assertFalse(condition: $this->reader()->tableExists(fullTableName: 'openregister_table_3_7'));
	}//end testATableExistsOnlyUnderItsFullName()

	/**
	 * The names of the tables matching a pattern come back sorted, and an unmatched pattern gives none.
	 *
	 * @return void
	 */
	public function testTableNamesAreListedByPatternInOrder(): void {
		$this->assertSame(
			expected: ['oc_openregister_table_3_7', 'oc_openregister_table_3_8'],
			actual: $this->reader()->tableNamesLike(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame(expected: [], actual: $this->reader()->tableNamesLike(pattern: 'oc_nothing_%'));
	}//end testTableNamesAreListedByPatternInOrder()

	/**
	 * The column names of every matching table are lower-cased and keyed by table.
	 *
	 * @return void
	 */
	public function testColumnNamesAreLowerCasedPerTable(): void {
		$this->assertSame(
			expected: [
				'oc_openregister_table_3_7' => ['_id', '_uuid', 'titel'],
				'oc_openregister_table_3_8' => ['_id', 'bedrag'],
			],
			actual: $this->reader()->columnNamesByTable(pattern: 'oc_openregister_table_%')
		);
		$this->assertSame(expected: [], actual: $this->reader()->columnNamesByTable(pattern: 'oc_nothing_%'));
	}//end testColumnNamesAreLowerCasedPerTable()
}//end class

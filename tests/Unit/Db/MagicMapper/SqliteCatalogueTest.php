<?php

/**
 * SqliteCatalogueTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableColumnReader;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexCatalogue;
use OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The catalogue reads run against a real in-memory SQLite database.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
class SqliteCatalogueTest extends TestCase {

	/**
	 * The SQLite database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * A connection whose statements run on the SQLite database.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	/**
	 * Create a magic table, an index and an unrelated table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped('pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec(
			'CREATE TABLE oc_openregister_table_3_7 (_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, _uuid VARCHAR(255) NOT NULL,'
			. " titel CLOB DEFAULT NULL, bedrag NUMERIC(20, 6) DEFAULT '0', datum DATE DEFAULT NULL, _deleted CLOB DEFAULT NULL)"
		);
		$this->pdo->exec('CREATE INDEX oc_or_3_7_uuid ON oc_openregister_table_3_7 (_uuid)');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER)');
		$this->db = $this->connectionOn(platform: new SqlitePlatform());
	}//end setUp()

	/**
	 * A connection mock on the given platform that runs prepare() and executeQuery() on the SQLite database.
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
		$statement->method('fetch')->willReturnCallback(static fn (): mixed => $pdoStatement->fetch(PDO::FETCH_ASSOC));
		$statement->method('fetchAll')->willReturnCallback(static fn (): array => $pdoStatement->fetchAll(PDO::FETCH_ASSOC));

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
	 * Only a SQLite connection reads this catalogue.
	 *
	 * @return void
	 */
	public function testItAppliesToSqliteOnly(): void {
		$this->assertTrue(SqliteCatalogue::appliesTo(db: $this->db));
		$this->assertFalse(SqliteCatalogue::appliesTo(db: $this->connectionOn(platform: new PostgreSQLPlatform())));

		$broken = $this->createMock(IDBConnection::class);
		$broken->method('getDatabasePlatform')->willThrowException(new \RuntimeException('no connection'));
		$this->assertFalse(SqliteCatalogue::appliesTo(db: $broken));
	}//end testItAppliesToSqliteOnly()

	/**
	 * Tables are found by name and by pattern, only tables.
	 *
	 * @return void
	 */
	public function testTablesAreFoundByNameAndPattern(): void {
		$catalogue = new SqliteCatalogue(db: $this->db);

		$this->assertTrue($catalogue->tableExists(fullTableName: 'oc_openregister_table_3_7'));
		$this->assertFalse($catalogue->tableExists(fullTableName: 'oc_openregister_table_3_8'));
		$this->assertFalse($catalogue->tableExists(fullTableName: 'oc_or_3_7_uuid'));
		$this->assertSame(
			[['table_name' => 'oc_openregister_table_3_7']],
			$catalogue->tablesLike(pattern: 'oc_openregister_table_%')
		);
	}//end testTablesAreFoundByNameAndPattern()

	/**
	 * The column names of every matching table come back lower-cased, keyed by table.
	 *
	 * @return void
	 */
	public function testColumnNamesAreReadForEveryMatchingTable(): void {
		$tables = (new SqliteCatalogue(db: $this->db))->columnNamesByTable(pattern: 'oc_openregister_table_%');

		$this->assertSame(['oc_openregister_table_3_7'], array_keys($tables));
		$this->assertSame(['_id', '_uuid', 'titel', 'bedrag', 'datum', '_deleted'], $tables['oc_openregister_table_3_7']);
		$this->assertSame([], (new SqliteCatalogue(db: $this->db))->columnNamesByTable(pattern: 'oc_nothing_%'));
	}//end testColumnNamesAreReadForEveryMatchingTable()

	/**
	 * Columns answer as information_schema rows: type without size, sizes split out.
	 *
	 * @return void
	 */
	public function testColumnsAnswerInTheInformationSchemaShape(): void {
		$columns = array_column((new SqliteCatalogue(db: $this->db))->columns(fullTableName: 'oc_openregister_table_3_7'), null, 'column_name');

		$this->assertSame(['_id', '_uuid', 'titel', 'bedrag', 'datum', '_deleted'], array_keys($columns));
		$this->assertSame(
			[
				'column_name' => '_uuid',
				'data_type' => 'varchar',
				'column_type' => 'varchar(255)',
				'character_maximum_length' => 255,
				'numeric_precision' => null,
				'numeric_scale' => null,
				'is_nullable' => 'NO',
				'column_default' => null,
			],
			$columns['_uuid']
		);
		$this->assertSame(['numeric', 20, 6, null, 'YES', "'0'"], [
			$columns['bedrag']['data_type'],
			$columns['bedrag']['numeric_precision'],
			$columns['bedrag']['numeric_scale'],
			$columns['bedrag']['character_maximum_length'],
			$columns['bedrag']['is_nullable'],
			$columns['bedrag']['column_default'],
		]);
		$this->assertSame('date', $columns['datum']['data_type']);
		$this->assertSame('clob', $columns['titel']['data_type']);
		$this->assertSame([], (new SqliteCatalogue(db: $this->db))->columns(fullTableName: 'oc_missing'));
	}//end testColumnsAnswerInTheInformationSchemaShape()

	/**
	 * The live column reader of a table update reads SQLite's catalogue.
	 *
	 * @return void
	 */
	public function testTheColumnReaderReadsSqlite(): void {
		$reader  = new MagicTableColumnReader(db: $this->db, logger: $this->createMock(LoggerInterface::class));
		$columns = $reader->read(tableName: 'openregister_table_3_7', fullTableName: 'oc_openregister_table_3_7');

		$this->assertSame('varchar', $columns['_uuid']['type']);
		$this->assertSame(255, $columns['_uuid']['length']);
		$this->assertFalse($columns['_uuid']['nullable']);
		$this->assertTrue($columns['titel']['nullable']);
	}//end testTheColumnReaderReadsSqlite()

	/**
	 * The decimal sizes a save checks against are read on SQLite.
	 *
	 * @return void
	 */
	public function testDecimalSizesAreReadOnSqlite(): void {
		$sizes = new MagicNumberColumnSizes(db: $this->db, tablePrefix: 'oc_');
		$sizes->forget(fullTableName: 'oc_openregister_table_3_7');

		$this->assertSame(['bedrag' => ['precision' => 20, 'scale' => 6]], $sizes->sizes(tableName: 'openregister_table_3_7'));
	}//end testDecimalSizesAreReadOnSqlite()

	/**
	 * The index names of a table are read on SQLite.
	 *
	 * @return void
	 */
	public function testIndexNamesAreReadOnSqlite(): void {
		$names = (new MagicTableIndexCatalogue(db: $this->db))->names(fullTableName: 'oc_openregister_table_3_7', isPostgres: false);

		$this->assertContains('oc_or_3_7_uuid', $names);
	}//end testIndexNamesAreReadOnSqlite()
	/**
	 * A decimal without a scale gets scale 0, and a type without sizes carries none.
	 *
	 * @return void
	 */
	public function testTheSizesOfADeclaredType(): void {
		$sizes = new \ReflectionMethod(SqliteCatalogue::class, 'sizes');

		$this->assertSame([null, 10, 0], $sizes->invoke(null, 'decimal', 'DECIMAL(10)'));
		$this->assertSame([null, 12, 4], $sizes->invoke(null, 'numeric', 'numeric( 12 , 4 )'));
		$this->assertSame([64, null, null], $sizes->invoke(null, 'varchar', 'varchar(64)'));
		$this->assertSame([null, null, null], $sizes->invoke(null, 'text', 'text'));
	}//end testTheSizesOfADeclaredType()
}//end class

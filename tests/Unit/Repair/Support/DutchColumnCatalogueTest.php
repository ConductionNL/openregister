<?php

/**
 * DutchColumnCatalogue reads the shard tables and their columns on SQLite too.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Repair\Support\DutchColumnCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The repair step's catalogue reads run against a real in-memory SQLite database.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
class DutchColumnCatalogueTest extends TestCase {

	/**
	 * The SQLite database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * The catalogue under test.
	 *
	 * @var DutchColumnCatalogue
	 */
	private DutchColumnCatalogue $catalogue;

	/**
	 * Create a register, one of its shard tables and an unrelated table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped(message: 'pdo_sqlite is not loaded');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE oc_openregister_registers (id INTEGER, slug VARCHAR(255))');
		$this->pdo->exec("INSERT INTO oc_openregister_registers VALUES (3, 'ori')");
		$this->pdo->exec('CREATE TABLE oc_openregister_table_3_7 (_id INTEGER PRIMARY KEY, titel CLOB, Bedrag CLOB)');
		$this->pdo->exec('CREATE TABLE oc_openregister_table_9_1 (_id INTEGER PRIMARY KEY)');

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []): IResult {
				$sql = str_replace('*PREFIX*', 'oc_', $sql);
				$pdoStatement = $this->pdo->prepare($sql);
				$pdoStatement->execute($params);
				$result = $this->createMock(originalClassName: IResult::class);
				$result->method('fetchAll')->willReturnCallback(static fn (int $mode = PDO::FETCH_ASSOC): array => $pdoStatement->fetchAll($mode));
				return $result;
			}
		);

		$this->catalogue = new DutchColumnCatalogue(db: $db, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end setUp()

	/**
	 * A prepared statement over the SQLite database.
	 *
	 * @param string $sql The SQL.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(string $sql): IPreparedStatement {
		$pdoStatement = $this->pdo->prepare($sql);
		$statement    = $this->createMock(originalClassName: IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function ($params = null) use ($pdoStatement): IResult {
				$pdoStatement->execute($params ?? null);
				$result = $this->createMock(originalClassName: IResult::class);
				$result->method('fetchAll')->willReturnCallback(static fn (): array => $pdoStatement->fetchAll(PDO::FETCH_ASSOC));
				return $result;
			}
		);

		$statement->method('bindValue')->willReturnCallback(static fn ($name, $value): bool => $pdoStatement->bindValue($name, $value));
		$statement->method('fetch')->willReturnCallback(static fn (): mixed => $pdoStatement->fetch(PDO::FETCH_ASSOC));

		return $statement;
	}//end statement()

	/**
	 * Only the numbered shard tables of the register in scope are listed.
	 *
	 * @return void
	 */
	public function testShardTablesAreListedOnSqlite(): void {
		$this->assertSame(expected: ['oc_openregister_table_3_7'], actual: $this->catalogue->shardTables());
	}//end testShardTablesAreListedOnSqlite()

	/**
	 * A table's column names come from SQLite's own catalogue.
	 *
	 * @return void
	 */
	public function testColumnsAreReadOnSqlite(): void {
		$this->assertSame(expected: ['_id', 'titel', 'Bedrag'], actual: $this->catalogue->columnsOf(table: 'oc_openregister_table_3_7'));
		$this->assertSame(expected: [], actual: $this->catalogue->columnsOf(table: 'oc_openregister_table_3_99'));
	}//end testColumnsAreReadOnSqlite()
}//end class

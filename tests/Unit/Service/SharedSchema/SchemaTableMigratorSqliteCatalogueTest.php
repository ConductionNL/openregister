<?php

/**
 * SchemaTableMigrator checks that a table exists from the SQLite catalogue on SQLite only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator;
use OCP\DB\IPreparedStatement;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator::class)]
final class SchemaTableMigratorSqliteCatalogueTest extends TestCase {

	/**
	 * Whether the migrator finds a table.
	 *
	 * @param IDBConnection        $db     The connection
	 * @param ObjectTablesInterface $tables The object tables, which answer first on SQLite
	 *
	 * @return bool
	 */
	private function exists(IDBConnection $db, ObjectTablesInterface $tables): bool {
		$migrator = new SchemaTableMigrator(
			db: $db,
			config: $this->createMock(originalClassName: IConfig::class),
			tables: $tables,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		return (new \ReflectionMethod(SchemaTableMigrator::class, 'tableExists'))->invoke($migrator, 'oc_openregister_table_1_5');
	}//end exists()

	/**
	 * On SQLite the answer comes from SQLite's catalogue and information_schema is never queried.
	 *
	 * @return void
	 */
	public function testOnSqliteTheCatalogueAnswers(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('prepare');
		$tables = $this->createMock(originalClassName: ObjectTablesInterface::class);
		$tables->method('sqliteTableExists')->with('oc_openregister_table_1_5')->willReturn(true);

		$this->assertTrue(condition: $this->exists(db: $db, tables: $tables));
	}//end testOnSqliteTheCatalogueAnswers()

	/**
	 * A SQLite answer of false is final: the table is absent and information_schema is not tried.
	 *
	 * @return void
	 */
	public function testOnSqliteAMissingTableIsAbsent(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('prepare');
		$tables = $this->createMock(originalClassName: ObjectTablesInterface::class);
		$tables->method('sqliteTableExists')->willReturn(false);

		$this->assertFalse(condition: $this->exists(db: $db, tables: $tables));
	}//end testOnSqliteAMissingTableIsAbsent()

	/**
	 * Elsewhere the information_schema query decides, as before.
	 *
	 * @return void
	 */
	public function testElsewhereInformationSchemaDecides(): void {
		$statement = $this->createMock(originalClassName: IPreparedStatement::class);
		$statement->method('fetchOne')->willReturn(false);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('prepare')->with($this->stringContains(string: 'information_schema.tables'))->willReturn($statement);
		$tables = $this->createMock(originalClassName: ObjectTablesInterface::class);
		$tables->method('sqliteTableExists')->willReturn(null);

		$this->assertFalse(condition: $this->exists(db: $db, tables: $tables));
	}//end testElsewhereInformationSchemaDecides()
}//end class

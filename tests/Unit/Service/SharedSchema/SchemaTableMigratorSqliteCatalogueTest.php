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
use OCA\OpenRegister\Kernel\Contracts\Core\TableCatalogueInterface;
use OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator;
use OCP\DB\IPreparedStatement;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator
 */
final class SchemaTableMigratorSqliteCatalogueTest extends TestCase {

	/**
	 * Whether the migrator finds a table.
	 *
	 * @param IDBConnection           $db        The connection
	 * @param TableCatalogueInterface $catalogue The SQLite catalogue
	 *
	 * @return bool
	 */
	private function exists(IDBConnection $db, TableCatalogueInterface $catalogue): bool {
		$migrator = new SchemaTableMigrator(
			db: $db,
			config: $this->createMock(IConfig::class),
			tables: $this->createMock(ObjectTablesInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			sqliteCatalogue: $catalogue
		);

		return (new \ReflectionMethod(SchemaTableMigrator::class, 'tableExists'))->invoke($migrator, 'oc_openregister_table_1_5');
	}//end exists()

	/**
	 * On SQLite the answer comes from the catalogue and information_schema is never queried.
	 *
	 * @return void
	 */
	public function testOnSqliteTheCatalogueAnswers(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('prepare');
		$catalogue = $this->createMock(TableCatalogueInterface::class);
		$catalogue->method('applies')->willReturn(true);
		$catalogue->method('tableExists')->willReturnCallback(static fn (string $name): bool => $name === 'oc_openregister_table_1_5');

		$this->assertTrue($this->exists(db: $db, catalogue: $catalogue));
	}//end testOnSqliteTheCatalogueAnswers()

	/**
	 * Elsewhere the information_schema query decides, as before.
	 *
	 * @return void
	 */
	public function testElsewhereInformationSchemaDecides(): void {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('fetchOne')->willReturn(false);
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('prepare')->with($this->stringContains('information_schema.tables'))->willReturn($statement);
		$catalogue = $this->createMock(TableCatalogueInterface::class);
		$catalogue->method('applies')->willReturn(false);
		$catalogue->expects($this->never())->method('tableExists');

		$this->assertFalse($this->exists(db: $db, catalogue: $catalogue));
	}//end testElsewhereInformationSchemaDecides()
}//end class

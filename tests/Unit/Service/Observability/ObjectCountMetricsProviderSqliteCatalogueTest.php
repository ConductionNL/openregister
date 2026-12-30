<?php

/**
 * ObjectCountMetricsProvider lists magic tables from the SQLite catalogue on SQLite only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Kernel\Contracts\Core\TableCatalogueInterface;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider::class)]
final class ObjectCountMetricsProviderSqliteCatalogueTest extends TestCase {

	/**
	 * The listed table names for a catalogue and connection.
	 *
	 * @param IDBConnection           $db        The connection
	 * @param TableCatalogueInterface $catalogue The SQLite catalogue
	 *
	 * @return array<int, string>
	 */
	private function listed(IDBConnection $db, TableCatalogueInterface $catalogue): array {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');
		$provider = new ObjectCountMetricsProvider(db: $db, config: $config, logger: $this->createMock(originalClassName: LoggerInterface::class), sqliteCatalogue: $catalogue);

		return (new \ReflectionMethod(ObjectCountMetricsProvider::class, 'listedTables'))->invoke($provider, 'oc_');
	}//end listed()

	/**
	 * On SQLite the tables come from the catalogue and information_schema is never queried.
	 *
	 * @return void
	 */
	public function testOnSqliteTheTablesComeFromTheCatalogue(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('prepare');
		$catalogue = $this->createMock(originalClassName: TableCatalogueInterface::class);
		$catalogue->method('applies')->willReturn(true);
		$catalogue->expects($this->once())->method('tableNamesLike')->with('oc_openregister_table_%')->willReturn(['oc_openregister_table_1_5']);

		$this->assertSame(expected: ['oc_openregister_table_1_5'], actual: $this->listed(db: $db, catalogue: $catalogue));
	}//end testOnSqliteTheTablesComeFromTheCatalogue()

	/**
	 * Elsewhere the information_schema query is unchanged and the catalogue is not asked for tables.
	 *
	 * @return void
	 */
	public function testElsewhereInformationSchemaIsStillQueried(): void {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchAll')->willReturn([['table_name' => 'oc_openregister_table_1_5']]);
		$statement = $this->createMock(originalClassName: IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('prepare')->with($this->stringContains(string: 'information_schema.tables'))->willReturn($statement);
		$catalogue = $this->createMock(originalClassName: TableCatalogueInterface::class);
		$catalogue->method('applies')->willReturn(false);
		$catalogue->expects($this->never())->method('tableNamesLike');

		$this->assertSame(expected: ['oc_openregister_table_1_5'], actual: $this->listed(db: $db, catalogue: $catalogue));
	}//end testElsewhereInformationSchemaIsStillQueried()
}//end class

<?php

/**
 * Tests for MagicTableCatalogQuery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCP\DB\IPreparedStatement;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The catalogue query lists the magic tables, and one schema's pairs without look-alikes.
 */
final class MagicTableCatalogQueryTest extends TestCase {

	/**
	 * Every listed table is named without its prefix.
	 *
	 * @return void
	 */
	public function testTableNamesDropThePrefix(): void {
		$query = $this->query(rows: [['table_name' => 'oc_openregister_table_1_2'], ['table_name' => 'oc_openregister_table_3_4']]);

		$this->assertSame(['openregister_table_1_2', 'openregister_table_3_4'], $query->tableNames());
	}//end testTableNamesDropThePrefix()

	/**
	 * A schema's pairs keep only the tables of exactly that schema.
	 *
	 * @return void
	 */
	public function testPairsOfSchemaDropLookAlikes(): void {
		$query = $this->query(
			rows: [
				['table_name' => 'oc_openregister_table_1_5'],
				['table_name' => 'oc_openregister_table_2_15'],
				['table_name' => 'oc_openregister_table_3_5_old'],
				['table_name' => 'oc_openregister_table_4_5'],
			]
		);

		$this->assertSame([['registerId' => 1, 'schemaId' => 5], ['registerId' => 4, 'schemaId' => 5]], $query->pairsOfSchema(schemaId: 5));
	}//end testPairsOfSchemaDropLookAlikes()

	/**
	 * A catalogue that cannot be read gives a schema no pairs, and logs why.
	 *
	 * @return void
	 */
	public function testAFailedQueryGivesNoPairsAndIsLogged(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$db->method('prepare')->willThrowException(new RuntimeException('no catalogue'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$query = new MagicTableCatalogQuery(sql: new MagicTableSql(db: $db, config: $this->createMock(IConfig::class), logger: $logger));

		$this->assertSame([], $query->pairsOfSchema(schemaId: 5));
	}//end testAFailedQueryGivesNoPairsAndIsLogged()

	/**
	 * A catalogue query over a statement that returns the given rows.
	 *
	 * @param list<array<string, string>> $rows The rows.
	 *
	 * @return MagicTableCatalogQuery The query.
	 */
	private function query(array $rows): MagicTableCatalogQuery {
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$db->method('prepare')->willReturn($stmt);

		return new MagicTableCatalogQuery(sql: new MagicTableSql(db: $db, config: $this->createMock(IConfig::class), logger: $this->createMock(LoggerInterface::class)));
	}//end query()
}//end class

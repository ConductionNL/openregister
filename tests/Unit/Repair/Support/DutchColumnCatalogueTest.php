<?php

/**
 * Direct tests for DutchColumnCatalogue: which shard tables and columns the Dutch-column rename visits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair\Support
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use Exception;
use OCA\OpenRegister\Repair\Support\DutchColumnCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The register lookup per slug prefix, the shard-name match, the schema function per platform, and the skips.
 *
 * @covers \OCA\OpenRegister\Repair\Support\DutchColumnCatalogue
 */
final class DutchColumnCatalogueTest extends TestCase {

	/**
	 * SQL prepared, in order.
	 *
	 * @var list<string>
	 */
	private array $prepared = [];

	/**
	 * A prepared statement that yields the given rows once.
	 *
	 * @param list<array<string, string>> $rows The rows.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(array $rows): IPreparedStatement {
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));

		return $stmt;
	}//end statement()

	/**
	 * A connection whose registers answer per slug prefix and whose prepared statements yield the given rows.
	 *
	 * @param array<string, list<int>>    $idsByPrefix The register ids per slug prefix.
	 * @param list<array<string, string>> $rows        The rows every prepared statement yields.
	 * @param object|null                 $platform    The database platform.
	 *
	 * @return IDBConnection
	 */
	private function db(array $idsByPrefix, array $rows, ?object $platform=null): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params) use ($idsByPrefix): IResult {
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($idsByPrefix[rtrim($params[0], '%')] ?? []);
				return $result;
			}
		);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($rows): IPreparedStatement {
				$this->prepared[] = $sql;
				return $this->statement(rows: $rows);
			}
		);
		$db->method('getDatabasePlatform')->willReturn($platform ?? new \stdClass());

		return $db;
	}//end db()

	/**
	 * Only shards of the ori and credential-broker registers, named `..._table_<register>_<digits>`, are returned,
	 * each once.
	 *
	 * @return void
	 */
	public function testOnlyTheShardsOfTheMatchedRegistersAreReturned(): void {
		$rows = [
			['table_name' => 'oc_openregister_table_3_12'],
			['table_name' => 'oc_openregister_table_3_12'],
			['table_name' => 'oc_openregister_table_31_4'],
			['table_name' => 'oc_openregister_table_7_9'],
			['table_name' => 'oc_openregister_table_3_12_old'],
			['table_name' => 'oc_openregister_table_9_1'],
			['table_name' => ''],
		];
		$db        = $this->db(idsByPrefix: ['ori' => [3, 7], 'credential-broker' => [7, 9]], rows: $rows);
		$catalogue = new DutchColumnCatalogue(db: $db, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(['oc_openregister_table_3_12', 'oc_openregister_table_7_9', 'oc_openregister_table_9_1'], $catalogue->shardTables());
		$this->assertStringContainsString('table_schema = DATABASE()', $this->prepared[0]);
	}//end testOnlyTheShardsOfTheMatchedRegistersAreReturned()

	/**
	 * Without a matching register no table is listed at all.
	 *
	 * @return void
	 */
	public function testNoMatchingRegisterListsNothing(): void {
		$db        = $this->db(idsByPrefix: [], rows: [['table_name' => 'oc_openregister_table_3_1']]);
		$catalogue = new DutchColumnCatalogue(db: $db, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame([], $catalogue->shardTables());
		$this->assertSame([], $this->prepared);
	}//end testNoMatchingRegisterListsNothing()

	/**
	 * A register lookup that fails is a warning and the repair skips.
	 *
	 * @return void
	 */
	public function testAFailingRegisterLookupSkipsWithAWarning(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willThrowException(new Exception('no registers table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('RenameDutchColumns: could not resolve the registers; skipping.', ['exception' => 'no registers table']);

		$this->assertSame([], (new DutchColumnCatalogue(db: $db, logger: $logger))->shardTables());
	}//end testAFailingRegisterLookupSkipsWithAWarning()

	/**
	 * The columns of a table are listed, without blanks; on PostgreSQL the schema is current_schema().
	 *
	 * @return void
	 */
	public function testColumnsAreListedAndPostgresUsesItsSchemaFunction(): void {
		$postgres = $this->getMockBuilder(\stdClass::class)->setMockClassName('PostgreSQLPlatformProbe')->getMock();
		$catalogue = new DutchColumnCatalogue(
			db: $this->db(
				idsByPrefix: [],
				rows: [['column_name' => 'naam'], ['column_name' => ''], ['column_name' => 'omschrijving']],
				platform: $postgres
			),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(['naam', 'omschrijving'], $catalogue->columnsOf(table: 'oc_openregister_table_3_12'));
		$this->assertStringContainsString('table_schema = current_schema()', $this->prepared[0]);
	}//end testColumnsAreListedAndPostgresUsesItsSchemaFunction()

	/**
	 * A column read that fails is a warning naming the table, and the table is skipped.
	 *
	 * @return void
	 */
	public function testAFailingColumnReadSkipsTheTable(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willThrowException(new RuntimeException('denied'));
		$db->method('getDatabasePlatform')->willReturn(new \stdClass());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('RenameDutchColumns: could not read columns; skipping table.', ['table' => 'oc_t', 'exception' => 'denied']);

		$this->assertSame([], (new DutchColumnCatalogue(db: $db, logger: $logger))->columnsOf(table: 'oc_t'));
	}//end testAFailingColumnReadSkipsTheTable()
}//end class

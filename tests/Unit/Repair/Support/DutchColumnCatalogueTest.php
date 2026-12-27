<?php

/**
 * Unit tests for DutchColumnCatalogue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Repair\Support\DutchColumnCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The Dutch-column rename finds the shard tables of the `ori` and `credential-broker` registers and their columns.
 */
#[CoversClass(DutchColumnCatalogue::class)]
final class DutchColumnCatalogueTest extends TestCase {

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Each catalogue statement prepared: [sql, bindings].
	 *
	 * @var array<int, array{0: string, 1: array<string, string>}>
	 */
	private array $prepared = [];

	/**
	 * Build the connection and logger mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Answer the register-id query per slug prefix.
	 *
	 * @param array<string, array<int, mixed>> $idsByPrefix Ids per `<prefix>%` pattern.
	 *
	 * @return void
	 */
	private function registers(array $idsByPrefix): void {
		$this->db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params) use ($idsByPrefix): IResult {
				$this->assertStringContainsString('openregister_registers', $sql);
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($idsByPrefix[$params[0]] ?? []);
				return $result;
			}
		);
	}

	/**
	 * Answer every prepared catalogue statement with the given rows.
	 *
	 * @param array<int, array<string, string>> $rows     Rows the statement yields.
	 * @param string                            $platform Platform class of the connection.
	 *
	 * @return void
	 */
	private function catalogue(array $rows, string $platform=MySQLPlatform::class): void {
		$this->db->method('getDatabasePlatform')->willReturn($this->createMock($platform));
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql) use ($rows): IPreparedStatement {
				$index = count($this->prepared);
				$this->prepared[$index] = [$sql, []];
				$stmt = $this->createMock(IPreparedStatement::class);
				$stmt->method('bindValue')->willReturnCallback(
					function (string $name, string $value) use ($index): bool {
						$this->prepared[$index][1][$name] = $value;
						return true;
					}
				);
				$stmt->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
				return $stmt;
			}
		);
	}

	/**
	 * Only numbered shards of the in-scope registers are returned, each once, in listing order.
	 *
	 * @return void
	 */
	public function testShardTablesMatchesNumberedShardsOfBothRegisters(): void {
		$this->registers(['ori%' => [3, '7'], 'credential-broker%' => [7, 12]]);
		$this->catalogue(
			[
				['table_name' => 'oc_openregister_table_3_14'],
				['table_name' => 'oc_openregister_table_3_14'],
				['table_name' => 'oc_openregister_table_31_2'],
				['table_name' => 'oc_openregister_table_7_5'],
				['table_name' => 'oc_openregister_table_12_x'],
				['table_name' => 'oc_openregister_table_12_'],
				['table_name' => ''],
				['table_name' => 'oc_openregister_table_12_9'],
			]
		);

		$this->assertSame(
			['oc_openregister_table_3_14', 'oc_openregister_table_7_5', 'oc_openregister_table_12_9'],
			(new DutchColumnCatalogue($this->db, $this->logger))->shardTables()
		);
		$this->assertCount(1, $this->prepared);
		$this->assertStringContainsString('information_schema.tables', $this->prepared[0][0]);
		$this->assertStringEndsWith('table_schema = DATABASE()', $this->prepared[0][0]);
		$this->assertSame(['pattern' => '%openregister\_table\_%'], $this->prepared[0][1]);
	}

	/**
	 * Without a register in scope the catalogue is never read.
	 *
	 * @return void
	 */
	public function testNoRegisterMeansNoTables(): void {
		$this->registers([]);
		$this->db->expects($this->never())->method('prepare');

		$this->assertSame([], (new DutchColumnCatalogue($this->db, $this->logger))->shardTables());
	}

	/**
	 * A failing register query is logged and yields no tables.
	 *
	 * @return void
	 */
	public function testARegisterQueryFailureIsLoggedAndSkipped(): void {
		$this->db->method('executeQuery')->willThrowException(new RuntimeException('no table'));
		$this->db->expects($this->never())->method('prepare');
		$this->logger->expects($this->once())->method('warning')->with(
			'RenameDutchColumns: could not resolve the registers; skipping.',
			['exception' => 'no table']
		);

		$this->assertSame([], (new DutchColumnCatalogue($this->db, $this->logger))->shardTables());
	}

	/**
	 * A failing table listing is logged and yields no tables.
	 *
	 * @return void
	 */
	public function testATableListingFailureIsLoggedAndSkipped(): void {
		$this->registers(['ori%' => [3]]);
		$this->db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$this->db->method('prepare')->willThrowException(new RuntimeException('denied'));
		$this->logger->expects($this->once())->method('warning')->with(
			'RenameDutchColumns: could not list tables; skipping.',
			['exception' => 'denied']
		);

		$this->assertSame([], (new DutchColumnCatalogue($this->db, $this->logger))->shardTables());
	}

	/**
	 * A listing without any shard table yields nothing.
	 *
	 * @return void
	 */
	public function testNoListedTableMeansNoShards(): void {
		$this->registers(['ori%' => [3]]);
		$this->catalogue([]);

		$this->assertSame([], (new DutchColumnCatalogue($this->db, $this->logger))->shardTables());
	}

	/**
	 * The columns of a table come from information_schema.columns, scoped to the instance's own schema on PostgreSQL.
	 *
	 * @return void
	 */
	public function testColumnsOfReadsTheCatalogueOnPostgres(): void {
		$this->catalogue(
			[['column_name' => '_uuid'], ['column_name' => ''], ['column_name' => 'naam']],
			PostgreSQLPlatform::class
		);

		$columns = (new DutchColumnCatalogue($this->db, $this->logger))->columnsOf('oc_openregister_table_3_14');

		$this->assertSame(['_uuid', 'naam'], $columns);
		$this->assertStringContainsString('information_schema.columns', $this->prepared[0][0]);
		$this->assertStringEndsWith('table_schema = current_schema()', $this->prepared[0][0]);
		$this->assertSame(['table' => 'oc_openregister_table_3_14'], $this->prepared[0][1]);
	}

	/**
	 * A failing column read is logged with the table and yields no columns.
	 *
	 * @return void
	 */
	public function testAColumnReadFailureIsLoggedAndSkipped(): void {
		$this->db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$this->db->method('prepare')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			'RenameDutchColumns: could not read columns; skipping table.',
			['table' => 't', 'exception' => 'gone']
		);

		$this->assertSame([], (new DutchColumnCatalogue($this->db, $this->logger))->columnsOf('t'));
	}
}

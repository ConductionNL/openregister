<?php

/**
 * MagicBulkTableColumns: reading a magic table's column names on MySQL and PostgreSQL.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the magic table column reader.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCP\DB\IPreparedStatement;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for MagicBulkTableColumns.
 */
class MagicBulkTableColumnsTest extends TestCase {

	/**
	 * The connection.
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
	 * The unit under test.
	 *
	 * @var MagicBulkTableColumns
	 */
	private MagicBulkTableColumns $columns;

	/**
	 * Wire the reader with table prefix 'nc_'.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$config       = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->with('dbtableprefix', 'oc_')->willReturn('nc_');
		$this->columns = new MagicBulkTableColumns(sql: new MagicTableSql(db: $this->db, config: $config, logger: $this->logger));
	}

	/**
	 * A prepared statement yielding these rows.
	 *
	 * @param array $rows   The rows fetch() returns, in order.
	 * @param array $params The parameters execute() must receive.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(array $rows, array $params): IPreparedStatement {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->expects($this->once())->method('execute')->with($params);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		return $statement;
	}

	/**
	 * MySQL lists the prefixed table's columns with SHOW COLUMNS, reading Field.
	 *
	 * @return void
	 */
	public function testMySqlColumns(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$this->db->expects($this->once())->method('prepare')->with('SHOW COLUMNS FROM `nc_openregister_table_1_2`')
			->willReturn($this->statement([['Field' => 'id', 'Type' => 'int'], ['Field' => 'uuid']], []));
		$this->assertSame(['id', 'uuid'], $this->columns->of('openregister_table_1_2'));
	}

	/**
	 * PostgreSQL reads information_schema for the prefixed table name, reading column_name.
	 *
	 * @return void
	 */
	public function testPostgresColumns(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$this->db->expects($this->once())->method('prepare')
			->with($this->stringContains('information_schema.columns'))
			->willReturn($this->statement([['column_name' => 'id'], ['column_name' => 'title']], ['nc_t']));
		$this->assertSame(['id', 'title'], $this->columns->of('t'));
	}

	/**
	 * An empty table definition is an empty list, logged at debug.
	 *
	 * @return void
	 */
	public function testNoColumns(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$this->db->method('prepare')->willReturn($this->statement([], []));
		$this->logger->expects($this->once())->method('debug');
		$this->assertSame([], $this->columns->of('t'));
	}

	/**
	 * A failing read logs an error naming the table and answers no columns.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndEmpty(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$this->db->method('prepare')->willThrowException(new RuntimeException('no table'));
		$this->logger->expects($this->once())->method('error')->with(
			'[MagicBulkHandler] Failed to get table columns',
			$this->callback(static fn (array $c): bool => $c['table'] === 't' && $c['error'] === 'no table')
		);
		$this->assertSame([], $this->columns->of('t'));
	}
}

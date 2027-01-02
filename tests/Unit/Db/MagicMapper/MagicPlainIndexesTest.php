<?php

/**
 * Unit tests for MagicPlainIndexes.
 *
 * @category Tests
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

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicPlainIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for MagicPlainIndexes: the SQL of the equality, composite and deleted/owner indexes per database.
 */
class MagicPlainIndexesTest extends TestCase {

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
	 * The statements executed, in order.
	 *
	 * @var string[]
	 */
	private array $executed = [];

	/**
	 * Mock the connection, recording each statement.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->executed[] = $sql;
				return 0;
			}
		);
	}

	/**
	 * The indexes under test.
	 *
	 * @return MagicPlainIndexes
	 */
	private function indexes(): MagicPlainIndexes {
		return new MagicPlainIndexes(db: $this->db, logger: $this->logger);
	}

	/**
	 * An index run over table t1 for column "name".
	 *
	 * @param bool $isPostgres Whether the database is PostgreSQL.
	 *
	 * @return MagicTableIndexRun
	 */
	private function indexRun(bool $isPostgres): MagicTableIndexRun {
		$run = new MagicTableIndexRun(tableName: 't1', fullTableName: 'oc_t1');
		$run->isPostgres   = $isPostgres;
		$run->column       = 'name';
		$run->quotedColumn = 'QCOL';
		return $run;
	}

	/**
	 * Use this database platform class.
	 *
	 * @param string $platform The platform class to mock.
	 *
	 * @return void
	 */
	private function platform(string $platform): void {
		$this->db->method('getDatabasePlatform')->willReturn($this->createMock($platform));
	}

	/**
	 * A column is quoted the way its database quotes identifiers.
	 *
	 * @return void
	 */
	public function testQuotedColumnFollowsTheDatabase(): void {
		$run = $this->indexRun(isPostgres: true);
		$run->column = 'my"col';
		$this->assertSame('"my""col"', $this->indexes()->quotedColumn($run));

		$run = $this->indexRun(isPostgres: false);
		$run->column = 'my`col';
		$this->assertSame('`my``col`', $this->indexes()->quotedColumn($run));
	}

	/**
	 * PostgreSQL gets a hash index on text and a plain one otherwise, both IF NOT EXISTS.
	 *
	 * @return void
	 */
	public function testPostgresEqualityIndexes(): void {
		$this->indexes()->createEqualityIndex($this->indexRun(isPostgres: true), true);
		$this->indexes()->createEqualityIndex($this->indexRun(isPostgres: true), false);
		$this->assertSame(
			[
				'CREATE INDEX IF NOT EXISTS t1_name_eq_idx ON oc_t1 USING HASH (QCOL)',
				'CREATE INDEX IF NOT EXISTS t1_name_eq_idx ON oc_t1 (QCOL)',
			],
			$this->executed
		);
	}

	/**
	 * SQLite gets a plain IF NOT EXISTS index, text or not.
	 *
	 * @return void
	 */
	public function testSqliteEqualityIndex(): void {
		$this->platform(SqlitePlatform::class);
		$this->indexes()->createEqualityIndex($this->indexRun(isPostgres: false), true);
		$this->assertSame(['CREATE INDEX IF NOT EXISTS t1_name_eq_idx ON oc_t1 (QCOL)'], $this->executed);
	}

	/**
	 * MySQL indexes a text column by its leading 191 characters, without IF NOT EXISTS.
	 *
	 * @return void
	 */
	public function testMysqlEqualityIndexes(): void {
		$this->platform(MySQLPlatform::class);
		$this->indexes()->createEqualityIndex($this->indexRun(isPostgres: false), true);
		$this->indexes()->createEqualityIndex($this->indexRun(isPostgres: false), false);
		$this->assertSame(
			[
				'CREATE INDEX t1_name_eq_idx ON oc_t1 (QCOL(191))',
				'CREATE INDEX t1_name_eq_idx ON oc_t1 (QCOL)',
			],
			$this->executed
		);
	}

	/**
	 * A failing equality index is skipped with a debug line.
	 *
	 * @return void
	 */
	public function testAFailingEqualityIndexIsSkipped(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willThrowException(new Exception('duplicate key name'));
		$this->logger->expects($this->once())->method('debug')->with(
			'[MagicMapper] Skipped the equality index of a required property',
			['tableName' => 't1', 'column' => 'name', 'error' => 'duplicate key name']
		);
		(new MagicPlainIndexes(db: $db, logger: $this->logger))->createEqualityIndex($this->indexRun(isPostgres: true), false);
	}

	/**
	 * A composite index is named from a hash of its columns, quoted per database, and recorded on the run.
	 *
	 * @return void
	 */
	public function testCompositeIndexes(): void {
		$hash = substr(md5('a,b'), 0, 12);
		$pg   = $this->indexRun(isPostgres: true);
		$this->indexes()->createCompositeIndex($pg, ['a', 'b']);
		$my = $this->indexRun(isPostgres: false);
		$this->indexes()->createCompositeIndex($my, ['a', 'b']);

		$this->assertSame(
			[
				"CREATE INDEX IF NOT EXISTS t1_{$hash}_cmp_idx ON oc_t1 (\"a\", \"b\")",
				"CREATE INDEX t1_{$hash}_cmp_idx ON oc_t1 (`a`, `b`)",
			],
			$this->executed
		);
		$this->assertSame(['a+b'], $pg->compositeIndexes);
		$this->assertSame(['a+b'], $my->compositeIndexes);
	}

	/**
	 * A failing composite index is skipped, logged and not recorded on the run.
	 *
	 * @return void
	 */
	public function testAFailingCompositeIndexIsNotRecorded(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willThrowException(new Exception('bad column'));
		$this->logger->expects($this->once())->method('debug')->with(
			$this->stringContains('Skipped composite index'),
			['tableName' => 't1', 'columns' => ['a'], 'error' => 'bad column']
		);
		$run = $this->indexRun(isPostgres: true);
		(new MagicPlainIndexes(db: $db, logger: $this->logger))->createCompositeIndex($run, ['a']);
		$this->assertSame([], $run->compositeIndexes);
	}

	/**
	 * The MySQL deleted/owner index covers both columns, and an existing one is skipped with a debug line.
	 *
	 * @return void
	 */
	public function testDeletedOwnerIndex(): void {
		$this->indexes()->createMySqlDeletedOwnerIndex($this->indexRun(isPostgres: false));
		$this->assertSame(['CREATE INDEX t1_deleted_owner_idx ON oc_t1 (_deleted, _owner)'], $this->executed);

		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willThrowException(new Exception('exists'));
		$this->logger->expects($this->once())->method('debug')
			->with('[MagicMapper] Skipped _deleted/_owner index', ['tableName' => 't1', 'error' => 'exists']);
		(new MagicPlainIndexes(db: $db, logger: $this->logger))->createMySqlDeletedOwnerIndex($this->indexRun(isPostgres: false));
	}
}

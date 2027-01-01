<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The first writes to a new register+schema race to build its table.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableAlreadyExists::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableBuildLock::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DatabaseErrorChain::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class MagicTableHandlerBuildRaceTest extends TestCase {

	private const CACHE_KEY = '4_8';

	/**
	 * The statements run on the connection.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * The columns of the schema and of the live table, identical.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const COLUMNS = ['_uuid' => ['name' => '_uuid', 'type' => 'string', 'nullable' => false, 'default' => null]];

	protected function setUp(): void {
		parent::setUp();
		MagicMapper::clearAllStaticCaches();
		$this->statements = [];
	}//end setUp()

	protected function tearDown(): void {
		MagicMapper::clearAllStaticCaches();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A handler on PostgreSQL that records its statements.
	 *
	 * @param MagicMapperInterface $magicMapper The mapper.
	 *
	 * @return MagicTableHandler The handler.
	 */
	private function handler(MagicMapperInterface $magicMapper): MagicTableHandler {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql): IResult {
				$this->statements[] = $sql;
				return $this->createStub(IResult::class);
			}
		);

		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValueString')->willReturn('oc_');

		return new MagicTableHandler(
			sql: new MagicTableSql(db: $db, config: $config, logger: $this->createStub(LoggerInterface::class)),
			appConfig: $this->createStub(IAppConfig::class),
			magicMapper: $magicMapper
		);
	}//end handler()

	/**
	 * A mapper whose table exists as the given answers say, in order, with current columns.
	 *
	 * @param list<bool> $exists The answers of the table-exists check.
	 *
	 * @return MagicMapperInterface&MockObject The mapper.
	 */
	private function mapper(array $exists): MagicMapperInterface&MockObject {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getCacheKey')->willReturn(self::CACHE_KEY);
		$mapper->method('checkTableExistsInDatabase')->willReturnOnConsecutiveCalls(...$exists);
		$mapper->method('hasRegisterSchemaChanged')->willReturn(false);
		$mapper->method('buildTableColumnsFromSchema')->willReturn(self::COLUMNS);
		$mapper->method('getExistingTableColumns')->willReturn(self::COLUMNS);
		$mapper->method('findMissingColumns')->willReturn([]);

		return $mapper;
	}//end mapper()

	/**
	 * The table of register 4 and schema 8.
	 *
	 * @return MagicTableTarget The target.
	 */
	private static function target(): MagicTableTarget {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(8);

		return new MagicTableTarget(register: $register, schema: $schema);
	}//end target()

	public function testAWaiterFindsTheTableAnotherRequestBuiltAndCreatesNothing(): void {
		$mapper = $this->mapper(exists: [false, true]);
		$mapper->expects($this->never())->method('createTableForRegisterSchema');
		$mapper->expects($this->once())->method('invalidateTableMemos');

		$this->assertTrue($this->handler(magicMapper: $mapper)->ensureTargetTable(target: self::target()));
		$this->assertSame(['SELECT pg_advisory_lock(hashtext(?))', 'SELECT pg_advisory_unlock(hashtext(?))'], $this->statements);
	}//end testAWaiterFindsTheTableAnotherRequestBuiltAndCreatesNothing()

	public function testTheFirstRequestCreatesTheTableUnderTheLock(): void {
		$mapper = $this->mapper(exists: [false, false]);
		$mapper->expects($this->once())->method('createTableForRegisterSchema')->willReturnCallback(
			function (): bool {
				$this->statements[] = 'create';
				return true;
			}
		);

		$this->assertTrue($this->handler(magicMapper: $mapper)->ensureTargetTable(target: self::target()));
		$this->assertSame(['SELECT pg_advisory_lock(hashtext(?))', 'create', 'SELECT pg_advisory_unlock(hashtext(?))'], $this->statements);
	}//end testTheFirstRequestCreatesTheTableUnderTheLock()

	/**
	 * Each way a database says the table was created meanwhile.
	 *
	 * @return array<string, array{string}>
	 */
	public static function alreadyExists(): array {
		return [
			'PostgreSQL duplicate table' => ['SQLSTATE[42P07]: Duplicate table: 7 ERROR:  relation "oc_openregister_table_4_8" already exists'],
			'PostgreSQL type catalogue' => ['SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "pg_type_typname_nsp_index"'],
			'MySQL table exists' => ["SQLSTATE[42S01]: Base table or view already exists: 1050 Table 'oc_openregister_table_4_8' already exists"],
		];
	}//end alreadyExists()

	#[DataProvider('alreadyExists')]
	public function testATableThatAppearedMeanwhileIsUsed(string $message): void {
		$mapper = $this->mapper(exists: [false, false, true]);
		$mapper->expects($this->once())->method('createTableForRegisterSchema')
			->willThrowException(new Exception('Failed to create table', 0, new PDOException($message)));

		$this->assertTrue($this->handler(magicMapper: $mapper)->ensureTargetTable(target: self::target()));
	}//end testATableThatAppearedMeanwhileIsUsed()

	public function testAnotherCreateFailureStillFails(): void {
		$mapper = $this->mapper(exists: [false, false]);
		$mapper->method('createTableForRegisterSchema')
			->willThrowException(new Exception('Failed to create table', 0, new PDOException('SQLSTATE[42601]: Syntax error')));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to create/update table');
		$this->handler(magicMapper: $mapper)->ensureTargetTable(target: self::target());
	}//end testAnotherCreateFailureStillFails()

	public function testAnExistingVerifiedTableTakesNoLock(): void {
		$mapper = $this->mapper(exists: [true]);
		$mapper->expects($this->never())->method('createTableForRegisterSchema');

		$this->assertTrue($this->handler(magicMapper: $mapper)->ensureTargetTable(target: self::target()));
		$this->assertSame([], $this->statements);
	}//end testAnExistingVerifiedTableTakesNoLock()
}//end class

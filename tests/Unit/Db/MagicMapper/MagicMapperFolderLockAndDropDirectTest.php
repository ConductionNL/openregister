<?php

/**
 * MagicMapper's folder-id lookup, lock and unlock by uuid, and dropTable's cache and failure paths.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCache;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * FindFolderIdsByUuids on SQLite; lockObject/unlockObject over their lookups; dropTable.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperFolderLockAndDropDirectTest extends TestCase {

	/**
	 * The process-wide table caches as they were before the test.
	 *
	 * @var array<string, array>
	 */
	private array $savedCaches = [];

	/**
	 * Query builders handed out by the SQLite connection.
	 *
	 * @var int
	 */
	private int $queryBuilders = 0;

	protected function setUp(): void {
		parent::setUp();
		foreach (['existsAt', 'tableNames'] as $name) {
			$this->savedCaches[$name] = (new ReflectionProperty(MagicTableCache::class, $name))->getValue();
		}
	}//end setUp()

	protected function tearDown(): void {
		foreach ($this->savedCaches as $name => $value) {
			(new ReflectionProperty(MagicTableCache::class, $name))->setValue(null, $value);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A mapper with the given public methods doubled.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods=[], ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, mixed $default): mixed => $default);

		$this->inject($mapper, 'config', $config);
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $name   Property name.
	 * @param mixed       $value  Value.
	 *
	 * @return void
	 */
	private function inject(MagicMapper $mapper, string $name, mixed $value): void {
		MagicMapperFields::set($name, $mapper, $value);
	}//end inject()

	/**
	 * A mapper whose live magic tables are two SQLite tables with folders, plus one that cannot be read.
	 *
	 * @param LoggerInterface|null $logger Logger to inject.
	 *
	 * @return MagicMapper
	 */
	private function folderTables(?LoggerInterface $logger=null): MagicMapper {
		$database = (new ReflectionClass(MigratedSqliteDatabase::class))->newInstanceWithoutConstructor();
		$test     = $this;
		\Closure::bind(
			function () use ($test): void {
				$this->test       = $test;
				$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
			},
			$database,
			MigratedSqliteDatabase::class
		)();

		/** @var Connection $doctrine */
		$doctrine = $database->connection();
		foreach (['openregister_table_1_7', 'openregister_table_2_8'] as $table) {
			$doctrine->executeStatement('CREATE TABLE '.$table.' (_uuid TEXT, _folder TEXT, _deleted TEXT)');
		}

		$rows = [
			'openregister_table_1_7' => [['u-1', '41', null], ['u-2', null, null], ['u-3', '43', '{"deleted":true}'], ['u-9', '49', null]],
			'openregister_table_2_8' => [['u-4', '44', null], ['u-5', 'not-a-folder', null]],
		];
		foreach ($rows as $table => $tableRows) {
			foreach ($tableRows as [$uuid, $folder, $deleted]) {
				$doctrine->insert($table, ['_uuid' => $uuid, '_folder' => $folder, '_deleted' => $deleted]);
			}
		}

		$bridged = $database->idbConnection();
		$db      = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($bridged): IQueryBuilder {
				$this->queryBuilders++;
				return $bridged->getQueryBuilder();
			}
		);

		$mapper = $this->mapper([], $logger);
		$this->inject($mapper, 'db', $db);
		(new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->liveMagicTables = (
			[
				'openregister_table_1_7' => ['registerId' => 1, 'schemaId' => 7],
				'openregister_table_3_9' => ['registerId' => 3, 'schemaId' => 9],
				'openregister_table_2_8' => ['registerId' => 2, 'schemaId' => 8],
			]
		);

		return $mapper;
	}//end folderTables()

	public function testTheFoldersOfLiveObjectsAreFoundInEveryLiveTable(): void {
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context['table']];
			}
		);

		$mapper = $this->folderTables($logger);

		$folders = $mapper->findFolderIdsByUuids(['u-1', 'u-2', 'u-3', 'u-4', 'u-5', 'u-1', '', 7, null, 'missing']);
		ksort($folders);

		// u-2 has no folder, u-3 is deleted, u-5's folder is no id; u-9 was not asked.
		$this->assertSame(['u-1' => 41, 'u-4' => 44], $folders);
		// The table that cannot be read is named, and the tables after it are still read.
		$this->assertSame([['[MagicMapper] findFolderIdsByUuids: could not read a table', 'openregister_table_3_9']], $warnings);
		$this->assertSame(3, $this->queryBuilders);
	}//end testTheFoldersOfLiveObjectsAreFoundInEveryLiveTable()

	public function testNoUsableUuidAsksNoTable(): void {
		$mapper = $this->folderTables();

		$this->assertSame([], $mapper->findFolderIdsByUuids([]));
		$this->assertSame([], $mapper->findFolderIdsByUuids(['', 3, null, ['u-1']]));
		$this->assertSame(0, $this->queryBuilders);
	}//end testNoUsableUuidAsksNoTable()

	/**
	 * The object, register and schema findAcross answers for u-lock, asked without access filters.
	 *
	 * @param MagicMapper&MockObject $mapper The mapper.
	 *
	 * @return array{object: ObjectEntity, register: Register, schema: Schema}
	 */
	private function found(MagicMapper $mapper): array {
		$found = ['object' => new ObjectEntity(), 'register' => new Register(), 'schema' => new Schema()];
		$found['object']->setUuid('u-lock');
		$mapper->expects($this->once())->method('findAcross')
			->with(
				$this->callback(static fn (MagicIdentifierFind $find): bool => $find->identifier === 'u-lock' && $find->includeDeleted === false && $find->registerIdScope === null),
				false,
				false
			)
			->willReturn($found);

		return $found;
	}//end found()

	public function testLockingByUuidLocksTheObjectWhereverItLivesAndAnswersTheLock(): void {
		$mapper = $this->mapper(['findAcross', 'lockIn']);
		$found  = $this->found($mapper);

		$locked = new ObjectEntity();
		$locked->setLocked(['user' => 'admin', 'expiration' => '2026-12-07T13:00:00+00:00']);
		$mapper->expects($this->once())->method('lockIn')
			->with(
				new RegisterSchema(register: $found['register'], schema: $found['schema']),
				new MagicObjectLock(entity: $found['object'], duration: 600)
			)
			->willReturn($locked);

		$this->assertSame(
			['locked' => ['user' => 'admin', 'expiration' => '2026-12-07T13:00:00+00:00'], 'uuid' => 'u-lock'],
			$mapper->lockObject('u-lock', 600)
		);
	}//end testLockingByUuidLocksTheObjectWhereverItLivesAndAnswersTheLock()

	public function testUnlockingByUuidReleasesTheCallersLockWithoutBreakingAnother(): void {
		$mapper = $this->mapper(['findAcross', 'unlockIn']);
		$found  = $this->found($mapper);

		$mapper->expects($this->once())->method('unlockIn')
			->with(new RegisterSchema($found['register'], $found['schema']), new MagicObjectUnlock($found['object'], null, false))
			->willReturn($found['object']);

		$this->assertTrue($mapper->unlockObject('u-lock'));
	}//end testUnlockingByUuidReleasesTheCallersLockWithoutBreakingAnother()

	/**
	 * A database double that quotes through the platform and records the statements it runs.
	 *
	 * @param array $statements Receives the statements.
	 *
	 * @return IDBConnection
	 */
	private function droppingDatabase(array &$statements): IDBConnection {
		$platform = $this->createMock(\Doctrine\DBAL\Platforms\AbstractPlatform::class);
		$platform->method('quoteIdentifier')->willReturnCallback(static fn (string $name): string => '"'.$name.'"');

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		$connection->method('executeStatement')->willReturnCallback(
			static function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				return 0;
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getConnection')->willReturn($connection);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}//end droppingDatabase()

	public function testDroppingATableForgetsTheRegisterSchemaCacheEntryThatNamesIt(): void {
		$statements = [];
		$healer     = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->expects($this->once())->method('forget')->with('openregister_table_1_7');

		$mapper = $this->mapper(['getMetadataColumnHealer']);
		$mapper->method('getMetadataColumnHealer')->willReturn($healer);
		$this->inject($mapper, 'db', $this->droppingDatabase($statements));

		$exists = new ReflectionProperty(MagicTableCache::class, 'existsAt');
		$names  = new ReflectionProperty(MagicTableCache::class, 'tableNames');
		$exists->setValue(null, ['1_7' => time(), '2_8' => time(), '1_6' => time()]);
		$names->setValue(null, ['1_7' => 'openregister_table_1_7', '2_8' => 'openregister_table_2_8']);

		$mapper->dropTable('openregister_table_1_7');

		$this->assertSame(['DROP TABLE IF EXISTS "oc_openregister_table_1_7"'], $statements);
		$this->assertSame(['2_8', '1_6'], array_keys($exists->getValue()));
		$this->assertSame(['2_8' => 'openregister_table_2_8'], $names->getValue());
	}//end testDroppingATableForgetsTheRegisterSchemaCacheEntryThatNamesIt()

	public function testATableThatCannotBeDroppedIsLoggedAndThrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[MagicMapper] Failed to drop table',
			$this->callback(
				static fn (array $context): bool => $context['tableName'] === 'openregister_table_1_7'
					&& $context['error'] === 'no connection'
			)
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no connection'));

		$mapper = $this->mapper([], $logger);
		$this->inject($mapper, 'db', $db);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('no connection');
		$mapper->dropTable('openregister_table_1_7');
	}//end testATableThatCannotBeDroppedIsLoggedAndThrown()
}//end class

<?php

/**
 * Direct calls of MagicMapper's carrier entry points no test called by name.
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

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * The early answers of the RegisterSchema-carrier entry points, and unlockIn's write and event.
 */
class MagicMapperCarrierEntriesDirectTest extends TestCase {

	/**
	 * A mapper with the given methods doubled and a database that must not be asked.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 * @param IDBConnection|null   $database Database to inject; by default one that must not be asked.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods, ?LoggerInterface $logger=null, ?IDBConnection $database=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$db = $database;
		if ($db === null) {
			$db = $this->createMock(IDBConnection::class);
			$db->expects($this->never())->method('getQueryBuilder');
		}

		$this->inject($mapper, 'db', $db);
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
	 * The register 3 / schema 7 pair.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	public function testAUuidBatchWithoutUuidsFindsNothingWithoutLookingForTheTable(): void {
		$mapper = $this->mapper(['tableExistsForRegisterSchema']);
		$mapper->expects($this->never())->method('tableExistsForRegisterSchema');

		$this->assertSame([], $mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: [])));
	}//end testAUuidBatchWithoutUuidsFindsNothingWithoutLookingForTheTable()

	public function testAUuidBatchOnAMissingTableFindsNothing(): void {
		$table  = $this->table();
		$mapper = $this->mapper(['tableExistsForRegisterSchema']);
		$mapper->expects($this->once())->method('tableExistsForRegisterSchema')
			->with($table->register, $table->schema)->willReturn(false);

		$this->assertSame([], $mapper->findByUuidsIn($table, new UuidBatchLookup(uuids: ['u-1'], includeDeleted: true)));
	}//end testAUuidBatchOnAMissingTableFindsNothing()

	public function testBatchDeletesWithoutUuidsDeleteNothing(): void {
		$mapper = $this->mapper(['tableExistsForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->expects($this->never())->method('tableExistsForRegisterSchema');

		$this->assertSame(0, $mapper->softDeleteByUuidsIn($this->table(), []));
		$this->assertSame(0, $mapper->hardDeleteByUuidsIn($this->table(), []));
	}//end testBatchDeletesWithoutUuidsDeleteNothing()

	public function testBatchDeletesOnAMissingTableDeleteNothing(): void {
		$mapper = $this->mapper(['tableExistsForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->expects($this->exactly(2))->method('tableExistsForRegisterSchema')->willReturn(false);

		$this->assertSame(0, $mapper->softDeleteByUuidsIn($this->table(), ['u-1', 'u-2']));
		$this->assertSame(0, $mapper->hardDeleteByUuidsIn($this->table(), ['u-1']));
	}//end testBatchDeletesOnAMissingTableDeleteNothing()

	public function testDeletingAllOfAMissingTableDeletesNothingAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('table does not exist'),
			$this->callback(
				static fn (array $context): bool => $context['registerId'] === 3
					&& $context['schemaId'] === 7
					&& $context['tableName'] === 'openregister_table_3_7'
			)
		);

		$mapper = $this->mapper(['tableExistsForRegisterSchema', 'getTableNameForRegisterSchema'], $logger);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->method('tableExistsForRegisterSchema')->willReturn(false);

		$this->assertSame(0, $mapper->hardDeleteAllIn($this->table()));
	}//end testDeletingAllOfAMissingTableDeletesNothingAndWarns()

	public function testARelationBatchWithoutUuidsFindsNothingWithoutLookingForTheTable(): void {
		$mapper = $this->mapper(['checkTableExistsInDatabase']);
		$mapper->expects($this->never())->method('checkTableExistsInDatabase');

		$found = $mapper->findByRelationBatchIn(
			new RegisterSchemaRef(register: 3, schema: 7),
			new RelationBatchLookup(uuids: [], fieldName: 'owner')
		);

		$this->assertSame([], $found);
	}//end testARelationBatchWithoutUuidsFindsNothingWithoutLookingForTheTable()

	public function testARelationBatchLooksInThePairsOwnTableAndFindsNothingWhenItIsMissing(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$mapper = $this->mapper(['checkTableExistsInDatabase']);
		$this->inject($mapper, 'config', $config);
		$mapper->expects($this->once())->method('checkTableExistsInDatabase')
			->with('openregister_table_3_7')->willReturn(false);

		$found = $mapper->findByRelationBatchIn(
			new RegisterSchemaRef(register: '3', schema: '7'),
			new RelationBatchLookup(uuids: ['u-1'], fieldName: 'owner', additionalFieldNames: ['member'])
		);

		$this->assertSame([], $found);
	}//end testARelationBatchLooksInThePairsOwnTableAndFindsNothingWhenItIsMissing()

	/**
	 * A mapper over an existing table whose emptying statement is the given query builder.
	 *
	 * @param IQueryBuilder $qb The builder the mapper gets from the database.
	 *
	 * @return MagicMapper
	 */
	private function emptyingMapper(IQueryBuilder $qb): MagicMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$mapper = $this->mapper(['tableExistsForRegisterSchema', 'getTableNameForRegisterSchema'], null, $db);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->method('tableExistsForRegisterSchema')->willReturn(true);
		$this->inject($mapper, 'objectIndex', null);
		$this->inject($mapper, 'userSession', $this->createMock(IUserSession::class));

		return $mapper;
	}//end emptyingMapper()

	/**
	 * A query builder that records which tables it deletes from and updates and which conditions it gets.
	 *
	 * @param string[] $log Receives one entry per call, in order.
	 *
	 * @return IQueryBuilder
	 */
	private function recordingBuilder(array &$log): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column): string => 'eq:'.$column);
		$expr->method('isNull')->willReturnCallback(static fn (string $column): string => 'isNull:'.$column);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('delete')->willReturnCallback(function (string $table) use (&$log, $qb) {
			$log[] = 'delete:'.$table;
			return $qb;
		});
		$qb->method('update')->willReturnCallback(function (string $table) use (&$log, $qb) {
			$log[] = 'update:'.$table;
			return $qb;
		});
		$qb->method('set')->willReturnCallback(function (string $column) use (&$log, $qb) {
			$log[] = 'set:'.$column;
			return $qb;
		});
		$qb->method('where')->willReturnCallback(function (string $condition) use (&$log, $qb) {
			$log[] = $condition;
			return $qb;
		});
		$qb->method('andWhere')->willReturnCallback(function (string $condition) use (&$log, $qb) {
			$log[] = $condition;
			return $qb;
		});
		$qb->method('executeStatement')->willReturn(4);

		return $qb;
	}//end recordingBuilder()

	public function testHardDeletingAllRemovesTheRowsOfThePairOnly(): void {
		$log    = [];
		$mapper = $this->emptyingMapper($this->recordingBuilder($log));

		$this->assertSame(4, $mapper->hardDeleteAllIn($this->table()));
		$this->assertSame(['delete:openregister_table_3_7', 'eq:_register', 'eq:_schema'], $log);
	}//end testHardDeletingAllRemovesTheRowsOfThePairOnly()

	public function testSoftDeletingAllMarksOnlyRowsThatAreNotDeletedYet(): void {
		$log    = [];
		$mapper = $this->emptyingMapper($this->recordingBuilder($log));

		$this->assertSame(4, $mapper->softDeleteAllIn($this->table()));
		$this->assertSame(
			['update:openregister_table_3_7', 'set:_deleted', 'eq:_register', 'eq:_schema', 'isNull:_deleted'],
			$log
		);
	}//end testSoftDeletingAllMarksOnlyRowsThatAreNotDeletedYet()

	public function testUnlockInBreaksTheLockWritesThePairAndAnnouncesIt(): void {
		$table  = $this->table();
		$entity = new ObjectEntity();
		$entity->setUuid('u-locked');
		$entity->setLocked(['user' => 'someone-else', 'process' => 'import']);

		$mapper = $this->mapper(['updateObjectEntity']);
		$mapper->expects($this->once())->method('updateObjectEntity')
			->with($entity, $table->register, $table->schema)
			->willReturnCallback(
				function (ObjectEntity $written) {
					// The lock is gone by the time the row is written.
					$this->assertNull($written->getLocked());
					return $written;
				}
			);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(
				static fn ($event): bool => $event instanceof ObjectUnlockedEvent && $event->getObject() === $entity
			)
		);
		$this->inject($mapper, 'eventDispatcher', $dispatcher);
		$this->inject($mapper, 'userSession', $this->createMock(IUserSession::class));

		$this->assertSame($entity, $mapper->unlockIn($table, new MagicObjectUnlock(entity: $entity, break: true)));
	}//end testUnlockInBreaksTheLockWritesThePairAndAnnouncesIt()
}//end class

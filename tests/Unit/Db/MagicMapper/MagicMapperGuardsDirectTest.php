<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public MagicMapper methods no test called, through the
 * guards that answer before any table is read or written:
 * findByUuidsIn, findRelatedTo and findByRelationBatchIn answer nothing for
 * nothing asked; hardDeleteByUuidsIn and softDeleteByUuidsIn delete nothing
 * for no uuids; searchBy, countBy and searchPaginatedBy answer empty when the
 * given id list leaves nothing to select (and the query's own _ids narrow it);
 * insertWith refuses an object without register and schema; recordFolderOf
 * refuses an object without uuid or context; deleteObjectIn refuses an object
 * without uuid.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\FolderRecord;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\MagicMapper\MagicPaginatedSearch;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class MagicMapperGuardsDirectTest extends TestCase {

	/**
	 * The database; a guard that answers first never asks it.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Register lookups.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * Schema lookups.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * Object events; a refused write dispatches none.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $events;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->events = $this->createMock(IEventDispatcher::class);
	}//end setUp()

	private function mapper(): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		// The query timer runs what it measures, as the real one does; every other service is a mock.
		$timer = new class implements QueryTimerInterface {
			/**
			 * Run the query unmeasured.
			 *
			 * @param string        $operation The operation.
			 * @param callable      $run       The query.
			 * @param callable|null $table     The table name, not read.
			 *
			 * @return mixed What the query returns.
			 */
			public function measure(string $operation, callable $run, ?callable $table=null): mixed {
				return $run();
			}
		};
		$container->method('get')->willReturnCallback(fn (string $id) => ($id === QueryTimerInterface::class ? $timer : $this->createMock($id)));

		return new MagicMapper(
			$this->db,
			new MagicMapperLookups($this->schemaMapper, $this->registerMapper, $container),
			new MagicMapperIdentity(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$this->createMock(IConfig::class),
				$this->createMock(IAppConfig::class),
				$this->events,
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end mapper()

	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * No statement may be built: each guard answers before the database is asked.
	 *
	 * @return void
	 */
	private function expectNoQuery(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->db->expects($this->never())->method('prepare');
		$this->db->expects($this->never())->method('executeQuery');
		$this->db->expects($this->never())->method('executeStatement');
	}//end expectNoQuery()

	public function testNothingAskedFindsNothingWithoutAQuery(): void {
		$this->expectNoQuery();
		$mapper = $this->mapper();

		$this->assertSame([], $mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: [])));
		$this->assertSame([], $mapper->findRelatedTo(''));
		$this->assertSame(
			[],
			$mapper->findByRelationBatchIn(
				new RegisterSchemaRef(register: 3, schema: 9),
				new RelationBatchLookup(uuids: [], fieldName: 'owner')
			)
		);
	}//end testNothingAskedFindsNothingWithoutAQuery()

	public function testNoUuidsDeletesNothingWithoutAQuery(): void {
		$this->expectNoQuery();
		$mapper = $this->mapper();

		$this->assertSame(0, $mapper->hardDeleteByUuidsIn($this->table(), []));
		$this->assertSame(0, $mapper->softDeleteByUuidsIn($this->table(), []));
	}//end testNoUuidsDeletesNothingWithoutAQuery()

	public function testAnEmptyIdListSelectsNothing(): void {
		$this->expectNoQuery();
		$this->registerMapper->expects($this->never())->method('find');
		$mapper = $this->mapper();
		$query = ['@self' => ['register' => 3, 'schema' => 9]];

		$this->assertSame([], $mapper->searchBy(new MagicSearchRequest(query: $query, ids: [])));
		$this->assertSame(0, $mapper->countBy(new MagicSearchRequest(query: $query, ids: [])));
		$this->assertSame(
			['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []],
			$mapper->searchPaginatedBy(new MagicPaginatedSearch(searchQuery: $query, countQuery: $query, ids: []))
		);
	}//end testAnEmptyIdListSelectsNothing()

	public function testGivenIdsNarrowTheQuerysOwnIdsToTheirOverlap(): void {
		$this->expectNoQuery();
		$mapper = $this->mapper();
		$query = ['@self' => ['register' => 3, 'schema' => 9], '_ids' => ['a', 'b']];

		// Disjoint lists leave nothing: the ids given never widen the query's own.
		$this->assertSame([], $mapper->searchBy(new MagicSearchRequest(query: $query, ids: ['c'])));
		$this->assertSame(0, $mapper->countBy(new MagicSearchRequest(query: $query, ids: ['c'])));
		$this->assertSame(
			0,
			$mapper->searchPaginatedBy(new MagicPaginatedSearch(searchQuery: $query, countQuery: $query, ids: ['c']))['total']
		);
	}//end testGivenIdsNarrowTheQuerysOwnIdsToTheirOverlap()

	public function testInsertWithoutRegisterAndSchemaIsRefusedUnwritten(): void {
		$this->expectNoQuery();
		$this->events->expects($this->never())->method('dispatchTyped');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot insert object without register and schema context');

		$this->mapper()->insertWith(new MagicObjectInsert(entity: new ObjectEntity()));
	}//end testInsertWithoutRegisterAndSchemaIsRefusedUnwritten()

	/**
	 * A refused insert still uses up a requested deferral.
	 *
	 * Otherwise the flag outlives the refused insert and the next insert, by any
	 * caller, would hold its created event back with nobody left to announce it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testARefusedInsertDoesNotLeaveItsDeferralForTheNextInsert(): void {
		$mapper = $this->mapper();
		$mapper->deferNextInsertAnnouncement();
		try {
			$mapper->insertWith(new MagicObjectInsert(entity: new ObjectEntity()));
			$this->fail('an insert without register and schema must be refused');
		} catch (Exception) {
			// The refusal is expected; what matters is the flag afterwards.
		}

		$pending = (new \ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'deferNextAnnouncement'))->getValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper));
		$this->assertFalse($pending, 'the deferral must not survive the refused insert');
	}//end testARefusedInsertDoesNotLeaveItsDeferralForTheNextInsert()

	public function testRecordFolderOfRefusesAnObjectWithoutUuid(): void {
		$this->expectNoQuery();
		$this->registerMapper->expects($this->never())->method('find');

		$entity = new ObjectEntity();
		$entity->setRegister('3');
		$entity->setSchema('9');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot record an object folder without the object uuid');

		$this->mapper()->recordFolderOf($entity, new FolderRecord(expected: null, folderId: '42'));
	}//end testRecordFolderOfRefusesAnObjectWithoutUuid()

	public function testRecordFolderOfRefusesAnObjectWithoutContext(): void {
		$this->expectNoQuery();

		$entity = new ObjectEntity();
		$entity->setUuid('6b766b00-0000-4000-8000-000000000001');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot record an object folder without register and schema context');

		$this->mapper()->recordFolderOf($entity, new FolderRecord(expected: null, folderId: '42'));
	}//end testRecordFolderOfRefusesAnObjectWithoutContext()

	public function testDeleteObjectInRefusesAnObjectWithoutUuid(): void {
		$this->expectNoQuery();
		$this->events->expects($this->never())->method('dispatchTyped');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot delete object entity without UUID');

		$this->mapper()->deleteObjectIn(
			$this->table(),
			new MagicObjectDelete(entity: new ObjectEntity(), hardDelete: true, dispatchEvents: false)
		);
	}//end testDeleteObjectInRefusesAnObjectWithoutUuid()
}//end class

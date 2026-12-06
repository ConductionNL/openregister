<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public MagicMapper methods no test called, through the
 * answers they give when the table is missing, the listing is empty or the
 * object may not be written, before any row is read or written:
 * countOrFailIn counts 0 for a missing table without magic mapping;
 * findSlugBackfillPageIn gives an empty page that keeps its cursor;
 * deleteAllIn deletes nothing from a missing table and says so;
 * findLinkedTo finds nothing for a schema without a table and nothing when
 * its query fails; findBySchemaListed skips other schemas' tables and a
 * table whose register cannot be read; findDeletedAcross finds nothing
 * without magic tables; updateObjectIn refuses an object read without its
 * metadata; updateChange refuses an update whose stored object cannot be
 * read; unlockIn leaves a lock it may not release and announces nothing;
 * ultraFastBulkSaveGroup refuses a batch without register and schema
 * before it looks either up.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper\LinkedEntityRef;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\MagicMapper\SlugBackfillCursor;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MagicMapperTableGuardsDirectTest extends TestCase {

	/**
	 * The database; raw statements answer from $tables, query builders are refused.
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
	 * Object events.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $events;

	/**
	 * The mapper's log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The signed-in user, if any.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The magic tables information_schema lists (bare names, no prefix configured).
	 *
	 * @var list<string>
	 */
	private array $tables = [];

	/**
	 * Every SQL statement prepared, in order.
	 *
	 * @var list<string>
	 */
	private array $prepared = [];

	protected function setUp(): void {
		parent::setUp();
		MagicMapper::clearAllStaticCaches();
		$this->db = $this->createMock(IDBConnection::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->events = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->session = $this->createMock(IUserSession::class);

		$this->db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$this->db->method('getQueryBuilder')->willThrowException(new RuntimeException('no query builder in this test'));
		$this->db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));
	}//end setUp()

	protected function tearDown(): void {
		MagicMapper::clearAllStaticCaches();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A statement over information_schema lists $tables; one naming a single table finds none;
	 * any other statement fails.
	 *
	 * @param string $sql The statement.
	 *
	 * @return IPreparedStatement The statement double.
	 */
	private function statement(string $sql): IPreparedStatement {
		$this->prepared[] = $sql;
		if (str_contains($sql, 'information_schema') === false) {
			throw new RuntimeException('statement refused: ' . $sql);
		}

		$rows = [];
		if (str_contains($sql, 'LIKE') === true) {
			$rows = array_map(static fn (string $name): array => ['table_name' => $name], $this->tables);
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);

		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
		$statement->method('fetchAll')->willReturn($rows);
		return $statement;
	}//end statement()

	private function mapper(): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				// No query timer: a timed read runs as it is.
				if ($id === QueryTimerInterface::class) {
					throw new RuntimeException('no query timer');
				}

				return $this->createMock($id);
			}
		);

		return new MagicMapper(
			$this->db,
			new MagicMapperLookups($this->schemaMapper, $this->registerMapper, $container),
			new MagicMapperIdentity(
				$this->session,
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$this->createMock(IConfig::class),
				$this->createMock(IAppConfig::class),
				$this->events,
				$this->logger
			)
		);
	}//end mapper()

	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('meldingen');
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	private function object(string $uuid='5b0e2f9a-1c1d-4e6f-8a2b-3c4d5e6f7a8b'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema('9');
		return $object;
	}//end object()

	public function testAMissingTableWithoutMagicMappingCountsNothing(): void {
		$this->assertSame(0, $this->mapper()->countOrFailIn($this->table(), []));
		$this->assertCount(1, $this->prepared, 'only the table-exists probe runs');
	}//end testAMissingTableWithoutMagicMappingCountsNothing()

	public function testAMissingTableGivesAnEmptySlugBackfillPageThatKeepsItsCursor(): void {
		$page = $this->mapper()->findSlugBackfillPageIn($this->table(), new SlugBackfillCursor(afterId: 41, pageSize: 100));

		$this->assertSame(['rows' => [], 'fetched' => 0, 'lastId' => 41], $page);
	}//end testAMissingTableGivesAnEmptySlugBackfillPageThatKeepsItsCursor()

	public function testDeletingAllFromAMissingTableDeletesNothingAndWarns(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('table does not exist'),
			$this->callback(
				static fn (array $context): bool => $context['tableName'] === 'openregister_table_3_9'
					&& $context['registerId'] === 3
					&& $context['schemaId'] === 9
			)
		);

		$this->assertSame(0, $this->mapper()->deleteAllIn($this->table(), hardDelete: true));
	}//end testDeletingAllFromAMissingTableDeletesNothingAndWarns()

	public function testASchemaWithoutATableHasNoLinkedObjects(): void {
		$this->tables = ['openregister_table_3_10'];

		$found = $this->mapper()->findLinkedTo($this->table()->schema, new LinkedEntityRef(columnName: 'owner', entityId: 'abc'));

		$this->assertSame([], $found);
		$this->assertCount(1, $this->prepared, 'no linked query for a schema without a table');
	}//end testASchemaWithoutATableHasNoLinkedObjects()

	public function testAFailingLinkedQueryFindsNothing(): void {
		$this->tables = ['openregister_table_3_9'];
		$this->logger->expects($this->once())->method('debug')->with(
			$this->stringContains('findByLinkedEntity query failed'),
			$this->callback(
				static fn (array $context): bool => $context['table'] === 'openregister_table_3_9'
					&& $context['column'] === 'owner'
					&& $context['entityId'] === 'abc'
			)
		);

		$found = $this->mapper()->findLinkedTo($this->table()->schema, new LinkedEntityRef(columnName: 'owner', entityId: 'abc'));

		$this->assertSame([], $found);
		$this->assertCount(2, $this->prepared, 'the linked query was tried');
	}//end testAFailingLinkedQueryFindsNothing()

	public function testListingBySchemaSkipsOtherSchemasAndAnUnreadableRegister(): void {
		$this->tables = ['openregister_table_3_9', 'openregister_table_4_10'];
		$this->registerMapper->expects($this->once())->method('find')->with(3)->willThrowException(new Exception('register gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to search table for findBySchema'),
			$this->callback(static fn (array $context): bool => $context['registerId'] === 3 && $context['schemaId'] === 9)
		);

		$this->assertSame([], $this->mapper()->findBySchemaListed(9, new ListQuery(limit: 5)));
	}//end testListingBySchemaSkipsOtherSchemasAndAnUnreadableRegister()

	public function testNoMagicTablesHaveNoDeletedObjects(): void {
		$this->assertSame([], $this->mapper()->findDeletedAcross(new ListQuery(limit: 20, offset: 0), filter: new DeletedFilter()));
	}//end testNoMagicTablesHaveNoDeletedObjects()

	public function testAnObjectReadWithoutItsMetadataIsNotWrittenBack(): void {
		$partial = new PartialObjectEntity();
		$partial->setUuid('5b0e2f9a-1c1d-4e6f-8a2b-3c4d5e6f7a8b');
		$this->events->expects($this->never())->method('dispatchTyped');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot write object 5b0e2f9a-1c1d-4e6f-8a2b-3c4d5e6f7a8b back: it was read without its metadata.');

		$this->mapper()->updateObjectIn($this->table(), new MagicObjectChange(entity: $partial));
	}//end testAnObjectReadWithoutItsMetadataIsNotWrittenBack()

	public function testAnUpdateWhoseStoredObjectCannotBeReadIsRefused(): void {
		$this->events->expects($this->never())->method('dispatchTyped');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('the update is refused'),
			$this->callback(static fn (array $context): bool => $context['entityUuid'] === '5b0e2f9a-1c1d-4e6f-8a2b-3c4d5e6f7a8b')
		);

		try {
			$this->mapper()->updateChange(new MagicObjectChange(entity: $this->object()), $this->table());
			$this->fail('the update went ahead without its stored object');
		} catch (ObjectLookupFailedException $e) {
			$this->assertSame('The stored object could not be read, so it was not updated.', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}
	}//end testAnUpdateWhoseStoredObjectCannotBeReadIsRefused()

	public function testALockHeldBySomeoneElseIsNotReleasedOrAnnounced(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->session->method('getUser')->willReturn($bob);
		$object = $this->object();
		$object->setLocked(
			[
				'user' => 'alice',
				'process' => 'edit',
				'lockedAt' => (new DateTime('-1 minute'))->format('c'),
				'expiration' => (new DateTime('+1 hour'))->format('c'),
				'duration' => 3600,
			]
		);
		$this->events->expects($this->never())->method('dispatchTyped');

		try {
			$this->mapper()->unlockIn($this->table(), new MagicObjectUnlock(entity: $object));
			$this->fail('bob released alice\'s lock');
		} catch (Exception $e) {
			$this->assertStringStartsWith('Object is locked by', $e->getMessage());
		}

		$this->assertTrue($object->isLocked(), 'the lock stays');
		$this->assertSame([], $this->prepared, 'nothing is read or written');
	}//end testALockHeldBySomeoneElseIsNotReleasedOrAnnounced()

	public function testABulkSaveWithoutRegisterAndSchemaIsRefusedWithoutLookups(): void {
		$this->registerMapper->expects($this->never())->method('find');
		$this->schemaMapper->expects($this->never())->method('find');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot bulk save without register and schema context');

		$this->mapper()->ultraFastBulkSaveGroup(new MagicBulkSaveGroup(insertObjects: []));
	}//end testABulkSaveWithoutRegisterAndSchemaIsRefusedWithoutLookups()
}//end class

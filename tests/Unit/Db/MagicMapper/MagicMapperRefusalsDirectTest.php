<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two MagicMapper refusals no other test reaches: unlockIn leaves a lock held
 * by someone else, reads and writes nothing and announces nothing (the break
 * path is pinned in MagicMapperCarrierEntriesDirectTest), and
 * ultraFastBulkSaveGroup, which no test called by name, refuses a batch
 * without register and schema before it looks either up.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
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

class MagicMapperRefusalsDirectTest extends TestCase {

	/**
	 * The database; a refusal never asks it.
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
	 * Object events; a refusal dispatches none.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $events;

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->events = $this->createMock(IEventDispatcher::class);
		$this->session = $this->createMock(IUserSession::class);

		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->db->expects($this->never())->method('prepare');
		$this->db->expects($this->never())->method('executeQuery');
		$this->db->expects($this->never())->method('executeStatement');
	}//end setUp()

	private function mapper(): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $this->createMock($id));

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
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end mapper()

	public function testALockHeldBySomeoneElseIsNotReleasedOrAnnounced(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->session->method('getUser')->willReturn($bob);

		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		$object = new ObjectEntity();
		$object->setUuid('5b0e2f9a-1c1d-4e6f-8a2b-3c4d5e6f7a8b');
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
			$this->mapper()->unlockIn(new RegisterSchema(register: $register, schema: $schema), new MagicObjectUnlock(entity: $object));
			$this->fail('bob released alice\'s lock');
		} catch (Exception $e) {
			$this->assertStringStartsWith('Object is locked by', $e->getMessage());
		}

		$this->assertTrue($object->isLocked(), 'the lock stays');
		$this->assertSame('alice', $object->getLocked()['user']);
	}//end testALockHeldBySomeoneElseIsNotReleasedOrAnnounced()

	public function testABulkSaveWithoutRegisterAndSchemaIsRefusedWithoutLookups(): void {
		$this->registerMapper->expects($this->never())->method('find');
		$this->schemaMapper->expects($this->never())->method('find');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot bulk save without register and schema context');

		$this->mapper()->ultraFastBulkSaveGroup(new MagicBulkSaveGroup(insertObjects: []));
	}//end testABulkSaveWithoutRegisterAndSchemaIsRefusedWithoutLookups()
}//end class

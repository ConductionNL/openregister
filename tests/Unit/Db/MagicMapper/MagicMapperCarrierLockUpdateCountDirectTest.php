<?php

/**
 * Direct calls of MagicMapper's lockIn, updateObjectIn and countOrFailIn, which no test called by name.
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

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * A lock nobody can own, a partial read written back, and a count of a table that is not there.
 */
class MagicMapperCarrierLockUpdateCountDirectTest extends TestCase {

	/**
	 * A mapper with the given methods doubled and a database that must not be asked.
	 *
	 * @param string[] $methods Methods to double.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$this->inject($mapper, 'db', $db);
		$this->inject($mapper, 'logger', new NullLogger());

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
	 * A register 3 / schema 7 pair; magic mapping is not switched on for it.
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

	public function testALockWithoutASignedInUserIsRefusedAndNothingIsWritten(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-free');

		$mapper = $this->mapper(['getTableNameForRegisterSchema', 'updateObjectEntity']);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->expects($this->never())->method('updateObjectEntity');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->inject($mapper, 'userSession', $session);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$this->inject($mapper, 'eventDispatcher', $dispatcher);

		try {
			$mapper->lockIn($this->table(), new MagicObjectLock(entity: $entity, duration: 60, process: 'import'));
			$this->fail('A lock without an owner was taken.');
		} catch (Exception $e) {
			$this->assertSame('No user logged in', $e->getMessage());
		}

		// The refused attempt leaves the object as it was.
		$this->assertNull($entity->getLocked());
	}//end testALockWithoutASignedInUserIsRefusedAndNothingIsWritten()

	public function testAPartialReadIsNeverWrittenBack(): void {
		$entity = new PartialObjectEntity();
		$entity->setUuid('u-partial');

		$mapper = $this->mapper(['findInTable', 'updateObjectEntity']);
		$mapper->expects($this->never())->method('findInTable');
		$mapper->expects($this->never())->method('updateObjectEntity');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot write object u-partial back: it was read without its metadata.');

		$mapper->updateObjectIn($this->table(), new MagicObjectChange(entity: $entity));
	}//end testAPartialReadIsNeverWrittenBack()

	public function testACountOfAMissingTableWithoutMagicMappingIsZeroAndCreatesNothing(): void {
		$table  = $this->table();
		$mapper = $this->mapper(['existsTableForRegisterSchema', 'ensureTableForRegisterSchema']);
		$mapper->expects($this->once())->method('existsTableForRegisterSchema')
			->with($table->register, $table->schema)->willReturn(false);
		$mapper->expects($this->never())->method('ensureTableForRegisterSchema');

		$this->assertSame(0, $mapper->countOrFailIn($table, ['status' => 'open']));
	}//end testACountOfAMissingTableWithoutMagicMappingIsZeroAndCreatesNothing()
}//end class

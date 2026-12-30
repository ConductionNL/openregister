<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicMapper::insertObjectIn, which no test called by name: a create fills in
 * its register, schema and uuid and takes the id its INSERT generated; a lost
 * insert reads the stored id; a taken identifier is refused to the caller that
 * claims it; what a creating hook adds is written; and a hook's refusal stands
 * when no stored row turns the create into an update. The table writes
 * (saveObjectToRegisterSchemaTable, findObjectInRegisterSchemaTable) are
 * stubbed, so nothing reaches a database.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

class MagicMapperInsertObjectInDirectTest extends TestCase {

	private const TABLE = 'openregister_table_3_7';

	/**
	 * The row writes the mapper handed to the table.
	 *
	 * @var list<MagicRowWrite>
	 */
	private array $writes = [];

	/**
	 * A mapper whose table and row writes are stubbed and whose database is never asked.
	 *
	 * @param IEventDispatcher|null $events The object event dispatcher.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(?IEventDispatcher $events=null): MagicMapper&MockObject {
		$this->writes = [];
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(
				['ensureTableForRegisterSchema', 'getTableNameForRegisterSchema', 'saveObjectToRegisterSchemaTable', 'findObjectInRegisterSchemaTable']
			)
			->getMock();
		$mapper->method('ensureTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn(self::TABLE);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$this->inject($mapper, 'db', $db);
		$this->inject($mapper, 'logger', new NullLogger());
		$this->inject($mapper, 'eventDispatcher', ($events ?? $this->createMock(IEventDispatcher::class)));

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
	 * Record each row write and report $insertedId as the generated key.
	 *
	 * @param MagicMapper&MockObject $mapper     The mapper.
	 * @param int|null               $insertedId The `_id` the INSERT generated, null for a lost insert.
	 *
	 * @return void
	 */
	private function writesInsert(MagicMapper&MockObject $mapper, ?int $insertedId): void {
		$mapper->method('saveObjectToRegisterSchemaTable')->willReturnCallback(
			function (MagicRowWrite $write) use ($insertedId): string {
				$this->writes[]    = $write;
				$write->insertedId = $insertedId;
				return (string)$write->objectData['@self']['id'];
			}
		);
	}//end writesInsert()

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

	public function testACreateFillsInItsPlaceAndUuidAndTakesTheGeneratedId(): void {
		$mapper = $this->mapper();
		$this->writesInsert($mapper, 41);
		$mapper->expects($this->never())->method('findObjectInRegisterSchemaTable');

		$entity = new ObjectEntity();
		$entity->setObject(['title' => 'Kademuur']);

		$stored = $mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity, dispatchEvents: false));

		$this->assertSame($entity, $stored);
		$this->assertSame(41, $stored->getId());
		$this->assertSame('3', $stored->getRegister());
		$this->assertSame('7', $stored->getSchema());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$stored->getUuid());

		$this->assertCount(1, $this->writes);
		$this->assertSame(self::TABLE, $this->writes[0]->tableName);
		$this->assertTrue($this->writes[0]->failIfExists, 'a create claims its identifier');
		$this->assertSame($stored->getUuid(), $this->writes[0]->objectData['@self']['id']);
	}//end testACreateFillsInItsPlaceAndUuidAndTakesTheGeneratedId()

	public function testAGivenUuidIsKept(): void {
		$mapper = $this->mapper();
		$this->writesInsert($mapper, 5);

		$entity = new ObjectEntity();
		$entity->setUuid('0f6c2a1e-7d3b-4c5a-9e8f-1a2b3c4d5e6f');

		$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity, dispatchEvents: false));

		$this->assertSame('0f6c2a1e-7d3b-4c5a-9e8f-1a2b3c4d5e6f', $entity->getUuid());
		$this->assertSame('0f6c2a1e-7d3b-4c5a-9e8f-1a2b3c4d5e6f', $this->writes[0]->objectData['@self']['id']);
	}//end testAGivenUuidIsKept()

	public function testALostInsertTakesTheStoredId(): void {
		$mapper = $this->mapper();
		$this->writesInsert($mapper, null);
		$mapper->expects($this->once())->method('findObjectInRegisterSchemaTable')
			->with($this->isType('string'), self::TABLE)
			->willReturn(['_id' => '77']);

		$stored = $mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: new ObjectEntity(), dispatchEvents: false));

		$this->assertSame(77, $stored->getId());
	}//end testALostInsertTakesTheStoredId()

	public function testALostInsertWhoseRowIsGoneIsNotReportedAsWritten(): void {
		$mapper = $this->mapper();
		$this->writesInsert($mapper, null);
		$mapper->method('findObjectInRegisterSchemaTable')->willReturn(null);

		$entity = new ObjectEntity();
		try {
			$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity, dispatchEvents: false));
			$this->fail('an insert whose row is not there afterwards reported success');
		} catch (Exception $e) {
			$this->assertStringContainsString('is not there afterwards', $e->getMessage());
		}

		$this->assertNull($entity->getId());
	}//end testALostInsertWhoseRowIsGoneIsNotReportedAsWritten()

	public function testATakenIdentifierIsRefusedToTheCallerThatClaimsIt(): void {
		$mapper = $this->mapper();
		$taken  = new ObjectExistsException(uuid: '0f6c2a1e-7d3b-4c5a-9e8f-1a2b3c4d5e6f');
		$mapper->method('saveObjectToRegisterSchemaTable')->willThrowException($taken);
		$mapper->expects($this->never())->method('findObjectInRegisterSchemaTable');

		$entity = new ObjectEntity();
		$entity->setUuid('0f6c2a1e-7d3b-4c5a-9e8f-1a2b3c4d5e6f');
		try {
			$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity, dispatchEvents: false, failIfExists: true));
			$this->fail('a taken identifier was not refused');
		} catch (ObjectExistsException $e) {
			$this->assertSame($taken, $e);
		}

		$this->assertNull($entity->getId());
	}//end testATakenIdentifierIsRefusedToTheCallerThatClaimsIt()

	public function testWhatACreatingHookAddsIsWritten(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event): void {
				if ($event instanceof ObjectCreatingEvent) {
					$event->setModifiedData(['reference' => 'Z-2026-001']);
				}
			}
		);
		$mapper = $this->mapper($events);
		$this->writesInsert($mapper, 3);

		$entity = new ObjectEntity();
		$entity->setObject(['title' => 'Kademuur']);
		$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity));

		$this->assertSame('Kademuur', $entity->getObject()['title']);
		$this->assertSame('Z-2026-001', $entity->getObject()['reference']);
		$this->assertSame('Z-2026-001', $this->writes[0]->objectData['reference']);
	}//end testWhatACreatingHookAddsIsWritten()

	public function testWithoutEventsNoCreatingHookRuns(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->never())->method('dispatchTyped');
		$mapper = $this->mapper($events);
		$this->writesInsert($mapper, 3);

		$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: new ObjectEntity(), dispatchEvents: false));

		$this->assertCount(1, $this->writes);
	}//end testWithoutEventsNoCreatingHookRuns()

	public function testAHookRefusalStandsWhenNoStoredRowMakesItAnUpdate(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			static function (object $event): void {
				if ($event instanceof ObjectCreatingEvent) {
					$event->setErrors(['message' => 'Not in the initial status']);
					$event->stopPropagation();
				}
			}
		);
		$mapper = $this->mapper($events);
		$mapper->expects($this->never())->method('saveObjectToRegisterSchemaTable');
		$mapper->expects($this->once())->method('findObjectInRegisterSchemaTable')->willReturn(null);

		$entity = new ObjectEntity();
		try {
			$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: $entity));
			$this->fail('a create a hook refused was written');
		} catch (HookStoppedException $e) {
			$this->assertSame('Not in the initial status', $e->getMessage());
		}

		$this->assertNull($entity->getId());
	}//end testAHookRefusalStandsWhenNoStoredRowMakesItAnUpdate()

	public function testAHookRefusalOfAClaimingCreateDoesNotLookForAStoredRow(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			static function (object $event): void {
				if ($event instanceof ObjectCreatingEvent) {
					$event->stopPropagation();
				}
			}
		);
		$mapper = $this->mapper($events);
		$mapper->expects($this->never())->method('saveObjectToRegisterSchemaTable');
		$mapper->expects($this->never())->method('findObjectInRegisterSchemaTable');

		$this->expectException(HookStoppedException::class);
		$this->expectExceptionMessage('Object creation rejected by hook');

		$mapper->insertObjectIn($this->table(), new MagicObjectInsert(entity: new ObjectEntity(), failIfExists: true));
	}//end testAHookRefusalOfAClaimingCreateDoesNotLookForAStoredRow()
}//end class

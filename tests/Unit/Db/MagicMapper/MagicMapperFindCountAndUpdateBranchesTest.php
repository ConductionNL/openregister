<?php

/**
 * MagicMapper::find(), countBy()'s failures and updateObjectIn()'s branches no test ran.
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
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Exception\ConditionGroupException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * Find, countBy and updateObjectIn, with the reads and writes they hand on doubled.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperFindCountAndUpdateBranchesTest extends TestCase {

	/**
	 * A mapper with the given public or protected methods doubled.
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
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		// No query timer registered: the query runs untimed.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(
			new class('not registered') extends \RuntimeException implements NotFoundExceptionInterface {
			}
		);
		$this->inject($mapper, 'container', $container);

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
	 * The register 1 / schema 7 pair.
	 *
	 * @return RegisterSchema
	 */
	private static function table(): RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(7);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	public function testFindLooksInTheGivenRegisterAndSchemaScopedToTheRegister(): void {
		$table  = self::table();
		$object = new ObjectEntity();

		$mapper = $this->mapper(['findObject']);
		$mapper->expects($this->once())->method('findObject')->willReturnCallback(
			function (MagicIdentifierFind $find, ?RegisterSchema $given, bool $rbac, bool $multitenancy) use ($table, $object): ObjectEntity {
				$this->assertSame('u-1', $find->identifier);
				$this->assertTrue($find->includeDeleted);
				$this->assertSame(1, $find->registerIdScope);
				$this->assertSame($table->register, $given->register);
				$this->assertSame($table->schema, $given->schema);
				$this->assertFalse($rbac);
				$this->assertTrue($multitenancy);

				return $object;
			}
		);

		$this->assertSame($object, $mapper->find('u-1', $table->register, $table->schema, true, false));
	}//end testFindLooksInTheGivenRegisterAndSchemaScopedToTheRegister()

	public function testFindWithoutBothRegisterAndSchemaLooksEverywhere(): void {
		$register = self::table()->register;
		$object   = new ObjectEntity();

		$mapper = $this->mapper(['findObject']);
		$mapper->expects($this->once())->method('findObject')->willReturnCallback(
			function (MagicIdentifierFind $find, ?RegisterSchema $given) use ($object): ObjectEntity {
				$this->assertSame(1, $find->registerIdScope);
				$this->assertFalse($find->includeDeleted);
				$this->assertNull($given);

				return $object;
			}
		);

		$this->assertSame($object, $mapper->find(5, $register));
	}//end testFindWithoutBothRegisterAndSchemaLooksEverywhere()

	/**
	 * A mapper whose register double finds only register 1 and whose schema double finds only schema 7.
	 *
	 * @param LoggerInterface|null $logger Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function countingMapper(?LoggerInterface $logger=null): MagicMapper {
		$table  = self::table();
		$mapper = $this->mapper(['countObjectsInRegisterSchemaTable'], $logger);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id) use ($table): Register {
				if ((int)$id !== 1) {
					throw new DoesNotExistException('register '.$id.' not found');
				}

				return $table->register;
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($table): Schema {
				if ((int)$id !== 7) {
					throw new DoesNotExistException('schema '.$id.' not found');
				}

				return $table->schema;
			}
		);
		$this->inject($mapper, 'registerMapper', $registers);
		$this->inject($mapper, 'schemaMapper', $schemas);

		return $mapper;
	}//end countingMapper()

	public function testACountWhoseSchemaCannotBeFoundIsZeroAndSaysWhy(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Failed to resolve register/schema for count',
			$this->callback(static fn (array $context): bool => $context['error'] === 'schema 404 not found')
		);

		$mapper = $this->countingMapper($logger);
		$mapper->expects($this->never())->method('countObjectsInRegisterSchemaTable');

		$this->assertSame(0, $mapper->countBy(new MagicSearchRequest(query: ['register' => 1, 'schema' => 404])));
	}//end testACountWhoseSchemaCannotBeFoundIsZeroAndSaysWhy()

	public function testACountWithoutASchemaIsZero(): void {
		$mapper = $this->countingMapper();
		$mapper->expects($this->never())->method('countObjectsInRegisterSchemaTable');

		$this->assertSame(0, $mapper->countBy(new MagicSearchRequest(query: ['_register' => 1])));
	}//end testACountWithoutASchemaIsZero()

	public function testARefusedConditionReachesTheCallerInsteadOfACountOfZero(): void {
		$mapper = $this->countingMapper();
		$mapper->method('countObjectsInRegisterSchemaTable')
			->willThrowException(new ConditionGroupException('unknown operator', '_where.0'));

		$this->expectException(ConditionGroupException::class);
		$mapper->countBy(new MagicSearchRequest(query: ['_register' => '1', '_schema' => '7', '_where' => [['bad']]]));
	}//end testARefusedConditionReachesTheCallerInsteadOfACountOfZero()

	/**
	 * A mapper that writes rows of register 1 / schema 7 into a recorder.
	 *
	 * @param array            $written    Receives the rows written.
	 * @param IEventDispatcher $dispatcher The dispatcher hooks listen on.
	 * @param string[]         $methods    Further methods to double.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function updatingMapper(array &$written, IEventDispatcher $dispatcher, array $methods=[]): MagicMapper {
		$mapper = $this->mapper(
			['ensureTableForRegisterSchema', 'getTableNameForRegisterSchema', 'saveObjectToRegisterSchemaTable', ...$methods]
		);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_7');
		$mapper->method('saveObjectToRegisterSchemaTable')->willReturnCallback(
			static function (MagicRowWrite $write) use (&$written): string {
				$written[] = [$write->tableName, $write->objectData];
				return 'u-1';
			}
		);
		$this->inject($mapper, 'eventDispatcher', $dispatcher);

		return $mapper;
	}//end updatingMapper()

	public function testWithoutTheOldObjectItIsReadFromTheTableForTheHooks(): void {
		$table = self::table();
		$old   = new ObjectEntity();
		$old->setUuid('u-1');

		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setObject(['title' => 'New']);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(
				static fn ($event): bool => $event instanceof ObjectUpdatingEvent
					&& $event->getOldObject() === $old
					&& $event->getNewObject() === $entity
			)
		);

		$written = [];
		$mapper  = $this->updatingMapper($written, $dispatcher, ['findInTable']);
		$mapper->expects($this->once())->method('findInTable')
			->with(new RegisterSchema(register: $table->register, schema: $table->schema), new MagicIdentifierFind(identifier: 'u-1'), false, false)
			->willReturn($old);

		$this->assertSame($entity, $mapper->updateObjectIn($table, new MagicObjectChange(entity: $entity)));
		$this->assertSame('openregister_table_1_7', $written[0][0]);
	}//end testWithoutTheOldObjectItIsReadFromTheTableForTheHooks()

	public function testDataAHookChangesIsMergedIntoTheObjectBeforeItIsWritten(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setObject(['title' => 'New', 'status' => 'open']);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (ObjectUpdatingEvent $event): void {
				$event->setModifiedData(['status' => 'triaged', 'priority' => 'high']);
			}
		);

		$written = [];
		$mapper  = $this->updatingMapper($written, $dispatcher);

		$mapper->updateObjectIn(self::table(), new MagicObjectChange(entity: $entity, oldEntity: new ObjectEntity()));

		$this->assertSame(
			['title' => 'New', 'status' => 'triaged', 'priority' => 'high'],
			array_intersect_key($entity->getObject(), ['title' => true, 'status' => true, 'priority' => true])
		);
		$this->assertSame('triaged', $written[0][1]['status']);
		$this->assertSame('high', $written[0][1]['priority']);
	}//end testDataAHookChangesIsMergedIntoTheObjectBeforeItIsWritten()

	public function testAnObjectWithoutUuidIsNotWritten(): void {
		$written = [];
		$mapper  = $this->updatingMapper($written, $this->createMock(IEventDispatcher::class));

		try {
			$mapper->updateObjectIn(self::table(), new MagicObjectChange(entity: new ObjectEntity(), oldEntity: new ObjectEntity()));
			$this->fail('An object without uuid has no row to update.');
		} catch (\Exception $e) {
			$this->assertSame('Cannot update object entity without UUID', $e->getMessage());
		}

		$this->assertSame([], $written);
	}//end testAnObjectWithoutUuidIsNotWritten()
}//end class

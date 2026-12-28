<?php

/**
 * MagicMapper::delete() and the stored table version that decides whether a table is synced again.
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

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * Delete, and hasRegisterSchemaChanged / storeRegisterSchemaVersion over the stored version.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperDeleteAndTableVersionDirectTest extends TestCase {

	/**
	 * The static caches this test writes, as they were before it.
	 *
	 * @var array<string, array>
	 */
	private array $savedCaches = [];

	/**
	 * The operations the query timer measured: [operation, table].
	 *
	 * @var array
	 */
	private array $measured = [];

	protected function setUp(): void {
		parent::setUp();
		foreach (['tableStructureCache', 'calcVersionCache'] as $name) {
			$property                 = new ReflectionProperty(MagicMapper::class, $name);
			$this->savedCaches[$name] = $property->getValue();
			$property->setValue(null, []);
		}
	}//end setUp()

	protected function tearDown(): void {
		foreach ($this->savedCaches as $name => $value) {
			(new ReflectionProperty(MagicMapper::class, $name))->setValue(null, $value);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A mapper with the given public methods doubled.
	 *
	 * @param string[]             $methods   Methods to double.
	 * @param IAppConfig|null      $appConfig App config.
	 * @param LoggerInterface|null $logger    Logger.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods=[], ?IAppConfig $appConfig=null, ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$this->inject($mapper, 'appConfig', ($appConfig ?? $this->createMock(IAppConfig::class)));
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
		(new ReflectionProperty(MagicMapper::class, $name))->setValue($mapper, $value);
	}//end inject()

	/**
	 * A container that answers a recording query timer (or none), and no job list or request.
	 *
	 * @param bool $withTimer Whether a query timer is registered.
	 *
	 * @return ContainerInterface
	 */
	private function container(bool $withTimer): ContainerInterface {
		$timer = new class($this->measured) implements QueryTimerInterface {
			/**
			 * @param array $measured Receives [operation, table].
			 */
			public function __construct(private array &$measured) {
			}

			public function measure(string $operation, callable $run, ?callable $table=null): mixed {
				$result           = $run();
				$this->measured[] = [$operation, ($table === null ? null : $table())];
				return $result;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($timer, $withTimer): mixed {
				if ($id === QueryTimerInterface::class && $withTimer === true) {
					return $timer;
				}

				throw new class('not registered: '.$id) extends \RuntimeException implements NotFoundExceptionInterface {
				};
			}
		);

		return $container;
	}//end container()

	/**
	 * A mapper set up to delete an object of register 1 / schema 7.
	 *
	 * @param bool                         $withTimer  Whether a query timer is registered.
	 * @param IEventDispatcher&MockObject  $dispatcher The event dispatcher.
	 * @param ObjectEntity                 $deleted    What deleteObjectIn answers.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function deletingMapper(bool $withTimer, IEventDispatcher $dispatcher, ObjectEntity $deleted): MagicMapper {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(7);

		$mapper = $this->mapper(['deleteObjectIn', 'getTableNameForRegisterSchema']);
		$mapper->method('getTableNameForRegisterSchema')->with($register, $schema)->willReturn('openregister_table_1_7');
		$mapper->expects($this->once())->method('deleteObjectIn')
			->with(
				$this->callback(fn (RegisterSchema $table): bool => $table->register === $register && $table->schema === $schema),
				$this->callback(fn (MagicObjectDelete $delete): bool => $delete->entity instanceof ObjectEntity && $delete->hardDelete === true && $delete->dispatchEvents === true)
			)
			->willReturn($deleted);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$this->inject($mapper, 'registerMapper', $registers);
		$this->inject($mapper, 'schemaMapper', $schemas);
		$this->inject($mapper, 'container', $this->container($withTimer));
		$this->inject($mapper, 'eventDispatcher', $dispatcher);
		$this->inject($mapper, 'db', $this->createMock(IDBConnection::class));
		$this->inject($mapper, 'userSession', $this->createMock(IUserSession::class));

		return $mapper;
	}//end deletingMapper()

	/**
	 * An object of register 1 / schema 7.
	 *
	 * @param string $uuid Its uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('7');

		return $object;
	}//end object()

	public function testDeletingHardDeletesInTheObjectsTableTimedAndAnnouncesTheDeletion(): void {
		$deleted = self::object('u-gone');

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->with(
			$this->callback(static fn ($event): bool => $event instanceof ObjectDeletedEvent && $event->getObject() === $deleted)
		);

		$mapper = $this->deletingMapper(true, $dispatcher, $deleted);

		$this->assertSame($deleted, $mapper->delete(self::object('u-gone')));
		$this->assertSame([['delete', 'openregister_table_1_7']], $this->measured);
	}//end testDeletingHardDeletesInTheObjectsTableTimedAndAnnouncesTheDeletion()

	public function testWithoutAQueryTimerTheDeleteStillRuns(): void {
		$deleted    = self::object('u-gone');
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped');

		$mapper = $this->deletingMapper(false, $dispatcher, $deleted);

		$this->assertSame($deleted, $mapper->delete(self::object('u-gone')));
		$this->assertSame([], $this->measured);
	}//end testWithoutAQueryTimerTheDeleteStillRuns()

	public function testOnlyAnObjectCanBeDeleted(): void {
		$mapper = $this->mapper(['deleteObjectIn']);
		$mapper->expects($this->never())->method('deleteObjectIn');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Entity must be an instance of ObjectEntity');
		$mapper->delete(new class extends Entity {
		});
	}//end testOnlyAnObjectCanBeDeleted()

	public function testAnObjectWhoseRegisterCannotBeFoundIsNotDeleted(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Failed to resolve register from entity',
			$this->callback(static fn (array $context): bool => $context['registerId'] === '404' && $context['error'] === 'gone')
		);

		$mapper = $this->mapper(['deleteObjectIn'], null, $logger);
		$mapper->expects($this->never())->method('deleteObjectIn');

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new DoesNotExistException('gone'));
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$this->inject($mapper, 'registerMapper', $registers);
		$this->inject($mapper, 'schemaMapper', $schemas);

		$object = self::object('u-orphan');
		$object->setRegister('404');

		$this->expectExceptionMessage('Cannot delete object without register and schema context');
		$mapper->delete($object);
	}//end testAnObjectWhoseRegisterCannotBeFoundIsNotDeleted()

	/**
	 * Register 1 / schema 7 with the given properties, last updated at the given moment.
	 *
	 * @param array  $properties The schema's properties.
	 * @param string $updated    The schema's updated moment.
	 *
	 * @return array{Register, Schema}
	 */
	private static function pair(array $properties, string $updated='2026-12-01 10:00:00'): array {
		$register = new Register();
		$register->setId(1);
		$register->setTitle('Cases');
		$register->setUpdated(new DateTime('2026-11-01 09:00:00'));
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Case');
		$schema->setProperties($properties);
		$schema->setUpdated(new DateTime($updated));

		return [$register, $schema];
	}//end pair()

	public function testAStoredVersionIsUnchangedUntilTheSchemaChanges(): void {
		$stored    = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$app.'/'.$key] = $value;
				return true;
			}
		);
		$appConfig->expects($this->never())->method('getValueString');

		$mapper = $this->mapper([], $appConfig);

		[$register, $schema] = self::pair(['title' => ['type' => 'string']]);
		$mapper->storeRegisterSchemaVersion($register, $schema);

		$this->assertSame(['openregister/table_version_1_7'], array_keys($stored));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $stored['openregister/table_version_1_7']);
		$this->assertFalse($mapper->hasRegisterSchemaChanged($register, $schema));

		// The same schema edited later: a new property and a new updated moment.
		[$register, $edited] = self::pair(['title' => ['type' => 'string'], 'amount' => ['type' => 'number']], '2026-12-02 10:00:00');
		$this->assertTrue($mapper->hasRegisterSchemaChanged($register, $edited));
	}//end testAStoredVersionIsUnchangedUntilTheSchemaChanges()

	public function testTheStoredVersionIsReadFromTheAppConfigOnceAndThenRemembered(): void {
		[$register, $schema] = self::pair(['title' => ['type' => 'string']]);

		$version = null;
		$writer  = $this->createMock(IAppConfig::class);
		$writer->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$version): bool {
				$version = $value;
				return true;
			}
		);
		$this->mapper([], $writer)->storeRegisterSchemaVersion($register, $schema);

		// A fresh process: nothing remembered, the version is in the app config.
		(new ReflectionProperty(MagicMapper::class, 'tableStructureCache'))->setValue(null, []);
		$reader = $this->createMock(IAppConfig::class);
		$reader->expects($this->once())->method('getValueString')
			->with('openregister', 'table_version_1_7', '')
			->willReturn($version);

		$mapper = $this->mapper([], $reader);
		$this->assertFalse($mapper->hasRegisterSchemaChanged($register, $schema));
		$this->assertFalse($mapper->hasRegisterSchemaChanged($register, $schema));
	}//end testTheStoredVersionIsReadFromTheAppConfigOnceAndThenRemembered()

	public function testATableWithoutAStoredVersionCountsAsChanged(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->exactly(2))->method('getValueString')->willReturn('');

		$mapper = $this->mapper([], $appConfig);

		[$register, $schema] = self::pair([]);
		$this->assertTrue($mapper->hasRegisterSchemaChanged($register, $schema));
		// Nothing was remembered: the app config is asked again.
		$this->assertTrue($mapper->hasRegisterSchemaChanged($register, $schema));
	}//end testATableWithoutAStoredVersionCountsAsChanged()
}//end class

<?php

/**
 * An insert answers 'create' even when a created-event listener writes the same object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * The create audit row of an object whose on-create step updates it (buildiq incident template, REQ-BQRR-003).
 */
class MagicMapperInsertWriteActionTest extends TestCase {

	public function testAnInsertStaysACreateWhenACreatedListenerWritesTheSameObject(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$mapper = $this->mapper(events: $events);
		$action = new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'lastWriteAction');

		$mapper->method('insertObjectIn')->willReturnCallback(
			function (RegisterSchema $table, MagicObjectInsert $insert) use ($mapper, $action): ObjectEntity {
				$action->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), 'create');
				return $insert->entity;
			}
		);

		$dispatched = [];
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($mapper, $action, &$dispatched): void {
				$dispatched[] = $event::class;
				// The listener's own save of the same object goes through the update branch.
				$action->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), 'update');
			}
		);

		$mapper->insertWith(new MagicObjectInsert(entity: new ObjectEntity()), $this->table());

		$this->assertSame([ObjectCreatedEvent::class], $dispatched);
		$this->assertSame('create', $mapper->getLastWriteAction());
	}//end testAnInsertStaysACreateWhenACreatedListenerWritesTheSameObject()

	public function testAnInsertOverATakenIdentifierStaysAnUpdate(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$mapper = $this->mapper(events: $events);
		$action = new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'lastWriteAction');

		$mapper->method('insertObjectIn')->willReturnCallback(
			function (RegisterSchema $table, MagicObjectInsert $insert) use ($mapper, $action): ObjectEntity {
				$action->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), 'update');
				return $insert->entity;
			}
		);

		$mapper->insertWith(new MagicObjectInsert(entity: new ObjectEntity()), $this->table());

		$this->assertSame('update', $mapper->getLastWriteAction());
	}//end testAnInsertOverATakenIdentifierStaysAnUpdate()

	private function mapper(IEventDispatcher $events): MagicMapper&\PHPUnit\Framework\MockObject\MockObject {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $this->createMock($id));

		return $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $container),
					new MagicMapperIdentity(
						$this->createMock(IUserSession::class),
						$this->createMock(IGroupManager::class),
						$this->createMock(IUserManager::class)
					),
					new MagicMapperRuntime(
						$this->createMock(IConfig::class),
						$this->createMock(IAppConfig::class),
						$events,
						$this->createMock(LoggerInterface::class)
					),
				]
			)
			->onlyMethods(['insertObjectIn'])
			->getMock();
	}//end mapper()

	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(5);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()
}//end class

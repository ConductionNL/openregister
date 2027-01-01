<?php

/**
 * MagicMapperWiring registers one factory for MagicMapper, and that factory
 * builds the mapper from the container: the connection, the schema and register
 * mappers, the user session, group and user managers, the config, app config,
 * event dispatcher and logger.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperWiring;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for the MagicMapper service registration.
 *
 * @spec exclude Service wiring only; the mapper's behaviour is covered by its own tests.
 */
#[CoversClass(MagicMapperWiring::class)]
final class MagicMapperWiringTest extends TestCase {

	/**
	 * The wiring registers exactly one service, under the MagicMapper class name.
	 *
	 * @return void
	 */
	public function testRegistersOneFactoryForMagicMapper(): void {
		$names   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())
			->method('registerService')
			->willReturnCallback(
				function (string $name, callable $factory) use (&$names): void {
					$names[] = $name;
				}
			);

		(new MagicMapperWiring())->register(context: $context);

		$this->assertSame([MagicMapper::class], $names);
	}//end testRegistersOneFactoryForMagicMapper()

	/**
	 * The registered factory builds a MagicMapper and asks the container for every collaborator it needs.
	 *
	 * @return void
	 */
	public function testFactoryBuildsMagicMapperFromTheContainer(): void {
		$factory = null;
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')
			->willReturnCallback(
				function (string $name, callable $registered) use (&$factory): void {
					$factory = $registered;
				}
			);
		(new MagicMapperWiring())->register(context: $context);

		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->willReturnCallback(
				function (string $id) use (&$asked): object {
					$asked[] = $id;
					return $this->createMock($id);
				}
			);

		$mapper = $factory($container);

		$this->assertInstanceOf(MagicMapper::class, $mapper);
		foreach ([
			'OCP\IDBConnection',
			SchemaMapperInterface::class,
			RegisterMapperInterface::class,
			'OCP\IUserSession',
			'OCP\IGroupManager',
			'OCP\IUserManager',
			'OCP\IConfig',
			'OCP\IAppConfig',
			'OCP\EventDispatcher\IEventDispatcher',
			'Psr\Log\LoggerInterface',
		] as $id) {
			$this->assertContains($id, $asked, $id.' is taken from the container');
		}
	}//end testFactoryBuildsMagicMapperFromTheContainer()
}//end class

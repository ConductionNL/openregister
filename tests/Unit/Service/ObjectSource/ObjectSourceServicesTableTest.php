<?php

/**
 * Unit tests for ObjectSourceWiring's service table, read from a JSON file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the object source wiring table: every service, every argument and their order.
 */
class ObjectSourceServicesTableTest extends TestCase {

	/**
	 * The table equals the constant it replaced, service for service and in order.
	 *
	 * One deliberate change since: OrganisationObjectSourceProvider takes the
	 * organisationService argument as OrganisationServiceInterface.
	 *
	 * @return void
	 */
	public function testTheTableEqualsTheConstantItReplaced(): void {
		$services = ObjectSourceWiring::services();
		$hash     = hash(algo: 'sha256', data: json_encode(value: $services, flags: JSON_THROW_ON_ERROR));

		$this->assertCount(expectedCount: 26, haystack: $services);
		$this->assertSame(expected: '18188aaf26a6a7e48af635a395f613e869ba237a90f1f328b254a926a9113c23', actual: $hash);
	}//end testTheTableEqualsTheConstantItReplaced()

	/**
	 * Every service the table names is a class, and every argument names a container id.
	 *
	 * @return void
	 */
	public function testEveryServiceIsAClassWithNamedArguments(): void {
		foreach (ObjectSourceWiring::services() as $class => $arguments) {
			$this->assertTrue(condition: class_exists(class: $class), message: $class);
			foreach ($arguments as $name => $id) {
				$this->assertIsString(actual: $name, message: $class);
				$this->assertNotSame(expected: '', actual: $id, message: $class . '::' . $name);
			}
		}
	}//end testEveryServiceIsAClassWithNamedArguments()

	/**
	 * register() builds a listed service from the table: the `(container)` marker passes the
	 * container itself, and every other argument is resolved from it by id.
	 *
	 * @return void
	 */
	public function testRegisterBuildsAServiceFromTheTable(): void {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		ObjectSourceWiring::register(context: $context);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[IAppManager::class, $this->createMock(originalClassName: IAppManager::class)],
				[LoggerInterface::class, $this->createMock(originalClassName: LoggerInterface::class)],
			]
		);

		$this->assertSame(expected: array_keys(ObjectSourceWiring::services()), actual: array_keys($factories));
		$bridge = $factories[OptionalAppBridge::class]($container);
		$this->assertInstanceOf(expected: OptionalAppBridge::class, actual: $bridge);
		$this->assertSame(expected: $container, actual: $bridge->container);
	}//end testRegisterBuildsAServiceFromTheTable()
}//end class

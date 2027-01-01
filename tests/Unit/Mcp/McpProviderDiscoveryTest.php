<?php

/**
 * The MCP provider discovery registers McpToolsService and nothing else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Kernel\Contracts\Integrations\BuiltInToolProvidersInterface;
use OCA\OpenRegister\Mcp\BuiltIn\IntegrationsToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\ObjectsToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\RegistersToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\SchemasToolProvider;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\McpProviderDiscovery;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCP\App\IAppManager;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;

class McpProviderDiscoveryTest extends TestCase {

	/**
	 * register() registers one service, McpToolsService, and no listeners.
	 *
	 * @return void
	 */
	public function testRegistersMcpToolsServiceOnly(): void {
		$context = new RecordingRegistrationContext();
		(new McpProviderDiscovery())->register(context: $context);

		$this->assertSame(
			['OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService'],
			$context->services
		);
		$this->assertCount(0, $context->listeners);
	}//end testRegistersMcpToolsServiceOnly()

	/**
	 * The factory builds McpToolsService when every collaborator is a test double
	 * and no app is installed.
	 *
	 * @return void
	 */
	public function testTheFactoryBuildsMcpToolsService(): void {
		$context = new RecordingRegistrationContext();
		(new McpProviderDiscovery())->register(context: $context);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn([]);

		$doubles   = [IAppManager::class => $appManager];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$doubles) {
				if (isset($doubles[$id]) === false) {
					$class        = new ReflectionClass(objectOrClass: $id);
					$doubles[$id] = $class->isFinal() === true ? $class->newInstanceWithoutConstructor() : $this->createMock($id);
				}

				return $doubles[$id];
			}
		);

		$service = ($context->factories[McpToolsService::class])($container);

		$this->assertInstanceOf(McpToolsService::class, $service);
	}//end testTheFactoryBuildsMcpToolsService()
	/**
	 * The built-in providers are Integrations' own four, then the contributed ones in their order.
	 *
	 * @return void
	 */
	public function testTheContributedProvidersFollowTheOwnBuiltIns(): void {
		$own = [
			RegistersToolProvider::class    => $this->createMock(IMcpToolProvider::class),
			SchemasToolProvider::class      => $this->createMock(IMcpToolProvider::class),
			ObjectsToolProvider::class      => $this->createMock(IMcpToolProvider::class),
			IntegrationsToolProvider::class => $this->createMock(IMcpToolProvider::class),
		];
		$first  = $this->createMock(IMcpToolProvider::class);
		$second = $this->createMock(IMcpToolProvider::class);

		$contributed = $this->createMock(BuiltInToolProvidersInterface::class);
		$contributed->method('providers')->willReturn([$first, $second]);

		$services  = $own + [BuiltInToolProvidersInterface::class => $contributed];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		$providers = (new ReflectionMethod(McpProviderDiscovery::class, 'builtInProviders'))
			->invoke(new McpProviderDiscovery(), $container);

		$this->assertSame([...array_values($own), $first, $second], $providers);
	}//end testTheContributedProvidersFollowTheOwnBuiltIns()
}//end class

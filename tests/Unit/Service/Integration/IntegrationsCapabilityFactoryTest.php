<?php

/**
 * IntegrationsCapabilityFactory: Integrations registers and builds the integrations capability.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Capabilities\IntegrationsCapability;
use OCA\OpenRegister\Capabilities\IntegrationsCapabilityServices;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafRegistryInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationsCapabilityFactory;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\IAppContainer;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationsCapabilityFactory::class)]
final class IntegrationsCapabilityFactoryTest extends TestCase {

	/**
	 * register() registers one factory, under the capability's class name, that builds the capability.
	 *
	 * @return void
	 */
	public function testRegistersTheCapabilityFactory(): void {
		$factories = $this->factoriesOf(register: static function (IRegistrationContext $context): void {
			(new IntegrationsCapabilityFactory())->register(context: $context);
		});

		$this->assertSame(expected: [IntegrationsCapability::class], actual: array_keys($factories));
		$container = $this->createMock(originalClassName: IAppContainer::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $this->createMock(originalClassName: $id));
		$this->assertInstanceOf(expected: IntegrationsCapability::class, actual: $factories[IntegrationsCapability::class]($container));
	}//end testRegistersTheCapabilityFactory()

	/**
	 * The Integrations wiring registers the capability factory, so the capability CapabilityRegistrar lists still resolves.
	 *
	 * @return void
	 */
	public function testTheIntegrationsWiringRegistersIt(): void {
		$factories = $this->factoriesOf(register: static function (IRegistrationContext $context): void {
			IntegrationWiring::register(context: $context);
		});

		$this->assertArrayHasKey(key: IntegrationsCapability::class, array: $factories);
	}//end testTheIntegrationsWiringRegistersIt()

	/**
	 * The capability is built with the container's semantic provider port (the Core catalogue),
	 * so `semanticProviders` advertises the cached list rather than always [].
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 *
	 * @return void
	 */
	public function testTheCapabilityReadsTheSemanticProviderCatalogue(): void {
		$catalogue = $this->createMock(originalClassName: SemanticProvidersInterface::class);
		$registry = $this->createMock(originalClassName: IntegrationCatalogueInterface::class);
		$leaves = $this->createMock(originalClassName: LeafRegistryInterface::class);
		$cache = $this->createMock(originalClassName: ICache::class);
		$caches = $this->createMock(originalClassName: ICacheFactory::class);
		$caches->expects($this->once())->method('createDistributed')
			->with(IntegrationsCapability::CACHE_PREFIX)->willReturn($cache);
		$given = [
			SemanticProvidersInterface::class => $catalogue,
			IntegrationCatalogueInterface::class => $registry,
			LeafRegistryInterface::class => $leaves,
			'OCP\ICacheFactory' => $caches,
		];
		$container = $this->createMock(originalClassName: IAppContainer::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $given[$id] ?? $this->createMock(originalClassName: $id)
		);

		$capability = IntegrationsCapabilityFactory::build(container: $container);
		$services = (new ReflectionProperty(IntegrationsCapability::class, 'services'))->getValue($capability);

		$this->assertInstanceOf(expected: IntegrationsCapabilityServices::class, actual: $services);
		$this->assertSame(expected: $catalogue, actual: $services->semanticProviders);
		$this->assertSame(expected: $leaves, actual: $services->leafRegistry);
		$this->assertSame(expected: $cache, actual: $services->cache);
		$this->assertSame(expected: $registry, actual: (new ReflectionProperty(IntegrationsCapability::class, 'registry'))->getValue($capability));
	}//end testTheCapabilityReadsTheSemanticProviderCatalogue()

	/**
	 * The factories a registration call registers, name => factory.
	 *
	 * @param callable(IRegistrationContext): void $register The registration call.
	 *
	 * @return array<string, callable>
	 */
	private function factoriesOf(callable $register): array {
		$factories = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		$register($context);
		return $factories;
	}//end factoriesOf()
}//end class

<?php

/**
 * IntegrationsBootstrap registers and boots exactly what IntegrationRegistrar registers and boots.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Service\Integration\IntegrationRegistrar;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\IntegrationsBootstrap;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\Federation\ICloudFederationProviderManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(IntegrationsBootstrap::class)]
#[UsesClass(IntegrationRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationBoot::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationMailSeams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationOutboundClientFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistryFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationsCapabilityFactory::class)]
final class IntegrationsBootstrapTest extends TestCase {

	/**
	 * The entry registers the same services, factories and aliases as the registrar, in the same order.
	 *
	 * @return void
	 */
	public function testTheEntryRegistersWhatTheRegistrarRegisters(): void {
		$viaBootstrap = new RecordingRegistrationContext();
		IntegrationsBootstrap::register(context: $viaBootstrap);
		$direct = new RecordingRegistrationContext();
		IntegrationRegistrar::register(context: $direct);

		$this->assertNotEmpty(actual: $viaBootstrap->services);
		$this->assertSame(expected: array_keys($direct->services), actual: array_keys($viaBootstrap->services));
		$this->assertSame(expected: array_keys($direct->factories), actual: array_keys($viaBootstrap->factories));
		$this->assertSame(expected: $direct->aliases, actual: $viaBootstrap->aliases);
	}//end testTheEntryRegistersWhatTheRegistrarRegisters()

	/**
	 * boot() reaches the registrar's boot step, which asks for the integration registry.
	 *
	 * @return void
	 */
	public function testBootAsksForTheIntegrationRegistry(): void {
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->expects($this->once())->method('get')
			->with(IntegrationRegistry::class)
			->willThrowException(new RuntimeException(message: 'no registry'));

		IntegrationsBootstrap::boot(server: $server);
	}//end testBootAsksForTheIntegrationRegistry()

	/**
	 * bootLeafRegistry() installs the lazy leaf loader on the integration registry.
	 *
	 * @return void
	 */
	public function testBootLeafRegistryInstallsTheLeafLoader(): void {
		$leaves = $this->createMock(originalClassName: LeafRegistry::class);
		$leaves->expects($this->once())->method('getDescriptors')->willReturn([]);

		$loader   = null;
		$registry = $this->createMock(originalClassName: IntegrationRegistry::class);
		$registry->expects($this->once())->method('setLeafLoader')->willReturnCallback(
			function (callable $installed) use (&$loader): void {
				$loader = $installed;
			}
		);

		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[IntegrationRegistry::class, $registry],
				[LeafRegistry::class, $leaves],
			]
		);

		IntegrationsBootstrap::bootLeafRegistry(server: $server);
		$this->assertIsCallable(actual: $loader);
		$loader();
	}//end testBootLeafRegistryInstallsTheLeafLoader()

	/**
	 * bootObjectSources() adds the external-register provider to the object source registry.
	 *
	 * @return void
	 */
	public function testBootObjectSourcesAddsTheExternalRegisterProvider(): void {
		$provider = $this->createMock(originalClassName: ObjectSourceProvider::class);
		$registry = $this->createMock(originalClassName: ObjectSourceProvidersInterface::class);
		$registry->expects($this->once())->method('addProvider')->with($provider)->willReturn(true);
		$registry->expects($this->once())->method('addLoader')->willReturnCallback(
			static function (callable $loader) use ($registry): void {
				$loader($registry);
			}
		);

		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[ObjectSourceProvidersInterface::class, $registry],
				[OpenConnectorHttpProvider::class, $provider],
			]
		);

		IntegrationsBootstrap::bootObjectSources(server: $server);
	}//end testBootObjectSourcesAddsTheExternalRegisterProvider()

	/**
	 * bootFederation() hands Nextcloud's federation manager the OCM provider.
	 *
	 * @return void
	 */
	public function testBootFederationAddsTheOcmProvider(): void {
		$manager = $this->createMock(originalClassName: ICloudFederationProviderManager::class);
		$manager->expects($this->once())->method('addCloudFederationProvider')
			->with('openregister', 'OpenRegister', $this->isInstanceOf(className: \Closure::class));
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->with(ICloudFederationProviderManager::class)->willReturn($manager);

		IntegrationsBootstrap::bootFederation(server: $server);
	}//end testBootFederationAddsTheOcmProvider()
}//end class

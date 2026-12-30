<?php

/**
 * IntegrationBoot installs the built-in provider and leaf loaders and the OCM provider, skipping quietly when a piece is absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationBoot;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCP\Federation\ICloudFederationProviderManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationBoot::class)]
final class IntegrationBootTest extends TestCase {

	public function testBootAndLeafLoaderSkipQuietlyWithoutARegistry(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->exactly(2))->method('get')->with(IntegrationRegistry::class)
			->willThrowException(new RuntimeException('not bound'));

		$boot = new IntegrationBoot();
		$boot->boot(server: $server);
		$boot->bootLeafRegistry(server: $server);
	}//end testBootAndLeafLoaderSkipQuietlyWithoutARegistry()

	public function testBootInstallsTheBuiltinLoaderWithoutBuildingAProvider(): void {
		$registry = $this->createMock(IntegrationRegistry::class);
		$registry->expects($this->once())->method('setBuiltinLoader');
		$registry->expects($this->never())->method('addProvider');
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')->with(IntegrationRegistry::class)->willReturn($registry);

		(new IntegrationBoot())->boot(server: $server);
	}//end testBootInstallsTheBuiltinLoaderWithoutBuildingAProvider()

	public function testBootFederationAddsTheOcmProviderLazily(): void {
		$provider = $this->createMock(OpenRegisterCloudFederationProvider::class);
		$added    = [];
		$manager  = $this->createMock(ICloudFederationProviderManager::class);
		$manager->expects($this->once())->method('addCloudFederationProvider')->willReturnCallback(
			function (string $type, string $name, \Closure $factory) use (&$added): void {
				$added = [$type, $name, $factory];
			}
		);
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[ICloudFederationProviderManager::class, $manager],
				[OpenRegisterCloudFederationProvider::class, $provider],
			]
		);

		(new IntegrationBoot())->bootFederation(server: $server);

		$this->assertSame(['openregister', 'OpenRegister'], [$added[0], $added[1]]);
		$this->assertSame($provider, ($added[2])());
	}//end testBootFederationAddsTheOcmProviderLazily()
}//end class

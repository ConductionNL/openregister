<?php

/**
 * A component's object-source providers join the registry on its first read, and a failing one is logged and skipped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderLoaderInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProviderLoader;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\ObjectSource\ObjectSourceProviderLoader
 */
final class ObjectSourceBootProvidersTest extends TestCase {

	/**
	 * The contract is bound to the loader in the object source registrar.
	 *
	 * @return void
	 */
	public function testTheContractIsBoundToTheLoader(): void {
		$this->assertSame(
			ObjectSourceProviderLoader::class,
			ObjectSourceRegistrar::BINDINGS[ObjectSourceProviderLoaderInterface::class]
		);
	}//end testTheContractIsBoundToTheLoader()

	/**
	 * The providers are resolved only when the registry runs the loader, and a failing one is logged and skipped.
	 *
	 * @return void
	 */
	public function testAFailingProviderIsLoggedAndTheNextOneStillJoins(): void {
		$good      = $this->createMock(ObjectSourceProvider::class);
		$registry  = $this->createMock(ObjectSourceRegistry::class);
		$logger    = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(ContainerInterface::class);

		$registry->expects($this->once())->method('addProvider')->with($good)->willReturn(true);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not register Broken: boom'));
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($good) {
				if ($id === 'Good') {
					return $good;
				}

				throw new \RuntimeException('boom');
			}
		);

		$loader = null;
		$registry->expects($this->once())->method('addLoader')->willReturnCallback(
			static function (callable $callable) use (&$loader): void {
				$loader = $callable;
			}
		);

		(new ObjectSourceProviderLoader(registry: $registry, container: $container, logger: $logger))->addProviders(providerClasses: ['Broken', 'Good']);

		// Nothing is resolved while booting: the loader has only been stored.
		$this->assertIsCallable($loader);
		$loader($registry);
	}//end testAFailingProviderIsLoggedAndTheNextOneStillJoins()
}//end class

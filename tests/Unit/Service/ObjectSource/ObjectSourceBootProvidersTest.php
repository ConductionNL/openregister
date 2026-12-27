<?php

/**
 * A component's object-source providers join the registry on its first read, and a failing one is logged and skipped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar::bootProviders
 * @covers \OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring::bootProviders
 */
final class ObjectSourceBootProvidersTest extends TestCase {

	/**
	 * Without a registry binding nothing is installed and nothing throws.
	 *
	 * @return void
	 */
	public function testWithoutARegistryNothingHappens(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willThrowException(new \RuntimeException('no registry'));

		ObjectSourceRegistrar::bootProviders(server: $server, providerClasses: ['A']);

		$this->addToAssertionCount(1);
	}//end testWithoutARegistryNothingHappens()

	/**
	 * The providers are resolved only when the loader runs, and a failing one is logged and skipped.
	 *
	 * @return void
	 */
	public function testAFailingProviderIsLoggedAndTheNextOneStillJoins(): void {
		$good     = $this->createMock(ObjectSourceProvider::class);
		$registry = $this->createMock(ObjectSourceRegistry::class);
		$logger   = $this->createMock(LoggerInterface::class);

		$registry->expects($this->once())->method('addProvider')->with($good)->willReturn(true);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not register Broken: boom'));

		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($registry, $logger, $good) {
				return match ($id) {
					ObjectSourceRegistry::class => $registry,
					LoggerInterface::class      => $logger,
					'Good'                      => $good,
					default                     => throw new \RuntimeException('boom'),
				};
			}
		);

		$loader = null;
		$registry->expects($this->once())->method('addLoader')->willReturnCallback(
			static function (callable $callable) use (&$loader): void {
				$loader = $callable;
			}
		);

		ObjectSourceRegistrar::bootProviders(server: $server, providerClasses: ['Broken', 'Good']);

		// Nothing is built at boot: the loader has only been stored.
		$this->assertIsCallable($loader);
		$loader($registry);
	}//end testAFailingProviderIsLoggedAndTheNextOneStillJoins()
}//end class

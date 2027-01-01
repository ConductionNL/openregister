<?php

/**
 * Without a container override the share lookup asks the server container, and an unknown id resolves to nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Service\Sharing\ObjectShareLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Sharing\ObjectShareLookup::class)]
class ObjectShareLookupServerContainerTest extends TestCase {

	private const UNKNOWN = 'OCA\\OpenRegister\\Tests\\NoSuchService';

	private const BUILDS = 'openregister.test.objectShareLookup.builds';

	private const THROWS = 'openregister.test.objectShareLookup.throws';

	/**
	 * The default container, built when no override is given.
	 *
	 * @return ContainerInterface
	 */
	private function defaultContainer(): ContainerInterface {
		$method = new \ReflectionMethod(ObjectShareLookup::class, 'container');
		return $method->invoke(new ObjectShareLookup());
	}//end defaultContainer()

	/**
	 * A lookup of a service the server cannot resolve answers null.
	 *
	 * @return void
	 */
	public function testLookupOfAnUnresolvableServiceIsNull(): void {
		$this->assertNull((new ObjectShareLookup())->lookup(serviceName: self::UNKNOWN));
	}//end testLookupOfAnUnresolvableServiceIsNull()

	/**
	 * Register services on the server container: one that builds, one whose factory throws.
	 *
	 * @return \stdClass The service the building id resolves to
	 */
	private function registerServices(): \stdClass {
		$service = new \stdClass();
		\OC::$server->registerService(self::BUILDS, static fn (): \stdClass => $service);
		\OC::$server->registerService(
			self::THROWS,
			static function (): never {
				throw new \RuntimeException('cannot build');
			}
		);
		return $service;
	}//end registerServices()

	/**
	 * The default container resolves through the server container: has() is true for a service that builds.
	 *
	 * @return void
	 */
	public function testDefaultContainerResolvesAServiceThatBuilds(): void {
		$service   = $this->registerServices();
		$container = $this->defaultContainer();

		$this->assertInstanceOf(ContainerInterface::class, $container);
		$this->assertTrue($container->has(self::BUILDS));
		$this->assertSame($service, $container->get(self::BUILDS));
		$this->assertSame($service, (new ObjectShareLookup())->lookup(serviceName: self::BUILDS));
	}//end testDefaultContainerResolvesAServiceThatBuilds()

	/**
	 * A service whose factory throws is one the default container does not have, and lookup() answers null.
	 *
	 * @return void
	 */
	public function testDefaultContainerDoesNotHaveAServiceThatThrows(): void {
		$this->registerServices();

		$this->assertFalse($this->defaultContainer()->has(self::THROWS));
		$this->assertNull((new ObjectShareLookup())->lookup(serviceName: self::THROWS));
	}//end testDefaultContainerDoesNotHaveAServiceThatThrows()
}//end class

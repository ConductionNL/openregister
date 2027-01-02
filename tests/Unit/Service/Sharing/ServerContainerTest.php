<?php

/**
 * The server container resolves what the Nextcloud server container builds, and does not have what it cannot build.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Service\Sharing\ServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(ServerContainer::class)]
class ServerContainerTest extends TestCase {

	private const BUILDS = 'openregister.test.serverContainer.builds';

	private const THROWS = 'openregister.test.serverContainer.throws';

	/**
	 * Register one service that builds and one whose factory throws.
	 *
	 * @return \stdClass The service that builds.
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
	 * A service the server container builds is had and returned as the same instance.
	 *
	 * @return void
	 */
	public function testResolvesAServiceThatBuilds(): void {
		$service   = $this->registerServices();
		$container = new ServerContainer();

		$this->assertTrue($container->has(self::BUILDS));
		$this->assertSame($service, $container->get(self::BUILDS));
	}//end testResolvesAServiceThatBuilds()

	/**
	 * A service whose factory throws is not had, and get() lets the failure through.
	 *
	 * @return void
	 */
	public function testDoesNotHaveAServiceThatThrows(): void {
		$this->registerServices();
		$container = new ServerContainer();

		$this->assertFalse($container->has(self::THROWS));

		$this->expectException(Throwable::class);
		$container->get(self::THROWS);
	}//end testDoesNotHaveAServiceThatThrows()
}//end class

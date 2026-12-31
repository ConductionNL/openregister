<?php

/**
 * Unit tests for ObjectExportServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectExportCaller;
use OCA\OpenRegister\Controller\Support\ObjectExportLookups;
use OCA\OpenRegister\Controller\Support\ObjectExportServices;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportCaller::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportLookups::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportServices::class)]
class ObjectExportServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$userSession = $this->double(IUserSession::class);
		$exportService = $this->double(ObjectExporterInterface::class);
		$container = $this->double(ContainerInterface::class);
		$logger = $this->double(LoggerInterface::class);

		$services = new ObjectExportServices(
			export: new ObjectExportCaller(
				userSession: $userSession,
				exportService: $exportService
			),
			lookup: new ObjectExportLookups(
				container: $container,
				logger: $logger
			)
		);

		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($exportService, $services->exportService);
		$this->assertSame($container, $services->container);
		$this->assertSame($logger, $services->logger);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class

<?php

/**
 * TimeTrackerLinkService resolves TimeManager's mappers late and degrades to null when it cannot.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\TimeTrackerLinkMapperInterface;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\TimeTrackerLinkService;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\TimeTrackerLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
final class TimeTrackerLinkServiceResolveMapperTest extends TestCase {

	/**
	 * Resolve a mapper class through the private resolver.
	 *
	 * @param ContainerInterface $container The container
	 * @param LoggerInterface    $logger    The logger
	 * @param string             $class     The class to resolve
	 *
	 * @return object|null
	 */
	private function resolve(ContainerInterface $container, LoggerInterface $logger, string $class): ?object {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->with('timemanager')->willReturn(true);

		$service = new TimeTrackerLinkService(
			$this->createMock(TimeTrackerLinkMapperInterface::class),
			$this->createMock(IDBConnection::class),
			$container,
			new LinkServiceRuntime($apps, $this->createMock(IUserSession::class), $logger)
		);

		return (new \ReflectionMethod(TimeTrackerLinkService::class, 'resolveMapper'))->invoke($service, $class);
	}//end resolve()

	/**
	 * A mapper the container builds is returned.
	 *
	 * @return void
	 */
	public function testAResolvableMapperIsReturned(): void {
		$mapper    = new \ArrayObject();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(\ArrayObject::class)->willReturn($mapper);

		$this->assertSame($mapper, $this->resolve($container, $this->createMock(LoggerInterface::class), \ArrayObject::class));
	}//end testAResolvableMapperIsReturned()

	/**
	 * A mapper the container cannot build is null, logged at debug level.
	 *
	 * @return void
	 */
	public function testAnUnbuildableMapperIsNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no wiring'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('TimeTrackerLinkService: ArrayObject unavailable: no wiring');

		$this->assertNull($this->resolve($container, $logger, \ArrayObject::class));
	}//end testAnUnbuildableMapperIsNull()
}//end class

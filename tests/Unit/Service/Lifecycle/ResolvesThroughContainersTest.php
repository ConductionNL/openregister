<?php

/**
 * ResolvesThroughContainersTest: a service is looked up in the app container, then the server container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\ContainerLookup;
use OCA\OpenRegister\Service\Lifecycle\ResolvesThroughContainers;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * A host for the trait that exposes its lookup.
 */
final class ContainerLookupHost {
	use ResolvesThroughContainers;

	/**
	 * Look a service up.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed
	 */
	public function find(string $id): mixed {
		return $this->lookUp(id: $id, logPrefix: '[Test] Unresolved: ');
	}//end find()
}//end class

#[CoversTrait(\OCA\OpenRegister\Service\Lifecycle\ResolvesThroughContainers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\ContainerLookup::class)]
class ResolvesThroughContainersTest extends TestCase {

	/**
	 * A container answering the service or throwing the message.
	 *
	 * @param string       $class  The container type.
	 * @param object|string $answer The service, or the message to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(string $class, object|string $answer): ContainerInterface {
		$container = $this->createMock($class);
		if (is_string($answer) === true) {
			$container->method('get')->willThrowException(new RuntimeException($answer));
			return $container;
		}

		$container->method('get')->willReturn($answer);

		return $container;
	}//end container()

	/**
	 * The app container wins; the server container is not asked.
	 *
	 * @return void
	 */
	public function testAppContainerWins(): void {
		$service = new stdClass();
		$server  = $this->createMock(IServerContainer::class);
		$server->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$host = new ContainerLookupHost(new ContainerLookup($this->container(ContainerInterface::class, $service), $server, $logger));

		$this->assertSame($service, $host->find('Some\\Service'));
	}//end testAppContainerWins()

	/**
	 * When the app container cannot build it, the server container answers.
	 *
	 * @return void
	 */
	public function testServerContainerIsTheFallback(): void {
		$service = new stdClass();
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$lookup = new ContainerLookup(
			$this->container(ContainerInterface::class, 'not in app'),
			$this->container(IServerContainer::class, $service),
			$logger
		);

		$this->assertSame($service, (new ContainerLookupHost($lookup))->find('Some\\Service'));
	}//end testServerContainerIsTheFallback()

	/**
	 * When neither can, the lookup answers null and logs both reasons once.
	 *
	 * @return void
	 */
	public function testNeitherContainerLogsBothReasons(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('[Test] Unresolved: not in app | not on server');
		$lookup = new ContainerLookup(
			$this->container(ContainerInterface::class, 'not in app'),
			$this->container(IServerContainer::class, 'not on server'),
			$logger
		);

		$this->assertNull((new ContainerLookupHost($lookup))->find('Some\\Service'));
	}//end testNeitherContainerLogsBothReasons()
}//end class

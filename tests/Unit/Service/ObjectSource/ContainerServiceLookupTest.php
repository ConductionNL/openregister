<?php

/**
 * ContainerServiceLookup: resolving another app's service without breaking when it is absent.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\ContainerServiceLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * An absent class or an unresolvable service is null; only a failing container is logged.
 *
 * @spec exclude Pins the lookup trait's four outcomes; the object source providers cover the scenarios.
 */
#[CoversClass(ContainerServiceLookup::class)]
final class ContainerServiceLookupTest extends TestCase {

	/**
	 * A class that uses the trait, over the given container and logger.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return object
	 */
	private function lookup(ContainerInterface $container, LoggerInterface $logger): object {
		return new class ($container, $logger) {
			use ContainerServiceLookup;

			private const SOURCE_LABEL = 'tables';

			public function __construct(
				private readonly ContainerInterface $container,
				private readonly LoggerInterface $logger,
			) {
			}

			public function resolve(string $class): ?object {
				return $this->resolveService($class);
			}
		};
	}//end lookup()

	public function testAnInstalledServiceIsReturned(): void {
		$service   = new stdClass();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(stdClass::class)->willReturn($service);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame($service, $this->lookup($container, $logger)->resolve(stdClass::class));
	}//end testAnInstalledServiceIsReturned()

	public function testAnAbsentClassIsNullWithoutAskingTheContainer(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertNull($this->lookup($container, $logger)->resolve('OCA\\NotInstalled\\Service\\Missing'));
	}//end testAnAbsentClassIsNullWithoutAskingTheContainer()

	public function testAServiceThatIsNotAnObjectIsNullAndNotLogged(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn('not an object');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertNull($this->lookup($container, $logger)->resolve(stdClass::class));
	}//end testAServiceThatIsNotAnObjectIsNullAndNotLogged()

	public function testAFailingContainerIsLoggedWithTheSourceLabelAndAnswersNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no such service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ObjectSource:tables] could not resolve '.stdClass::class.': no such service'
		);

		$this->assertNull($this->lookup($container, $logger)->resolve(stdClass::class));
	}//end testAFailingContainerIsLoggedWithTheSourceLabelAndAnswersNull()
}//end class

<?php

/**
 * LeanBootLogTest: an exception the lean path cannot answer is logged through the container's logger (ADR-015).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanBoot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanBoot::class)]
class LeanBootLogTest extends TestCase {

	/**
	 * The exception's message is logged as an error, with the app and the exception as context.
	 *
	 * @return void
	 */
	public function testAnExceptionIsLoggedAsAnErrorWithItsContext(): void {
		$exception = new RuntimeException('lean dispatch failed');
		$logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'lean dispatch failed',
			['app' => 'openregister', 'exception' => $exception]
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(LoggerInterface::class)->willReturn($logger);

		LeanBoot::logException(container: $container, exception: $exception);
	}//end testAnExceptionIsLoggedAsAnErrorWithItsContext()
}//end class

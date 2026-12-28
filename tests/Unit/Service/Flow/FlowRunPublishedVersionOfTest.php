<?php

/**
 * Direct tests for FlowRunVersionPin::publishedVersionOf().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunVersionPin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunVersionPin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndGate::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
final class FlowRunPublishedVersionOfTest extends TestCase {

	/**
	 * The mapper's published version of the flow comes back as is.
	 *
	 * @return void
	 */
	public function testPublishedVersionFromTheMapper(): void {
		$version = new FlowVersion();
		$mapper  = $this->createMock(FlowVersionMapperInterface::class);
		$mapper->expects($this->once())->method('findPublished')->with('flow-1')->willReturn($version);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertSame($version, (new FlowRunVersionPin($this->container($mapper), $logger))->publishedVersionOf('flow-1'));
	}

	/**
	 * A flow without a published version has none.
	 *
	 * @return void
	 */
	public function testNoPublishedVersion(): void {
		$mapper = $this->createMock(FlowVersionMapperInterface::class);
		$mapper->method('findPublished')->willReturn(null);

		$this->assertNull((new FlowRunVersionPin($this->container($mapper), $this->createMock(LoggerInterface::class)))->publishedVersionOf('flow-1'));
	}

	/**
	 * A failing read is logged as an error naming the flow and answers none.
	 *
	 * @return void
	 */
	public function testFailingReadIsLoggedAndNull(): void {
		$mapper = $this->createMock(FlowVersionMapperInterface::class);
		$mapper->method('findPublished')->willThrowException(new RuntimeException('db weg'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[FlowRunVersionPin] Could not read the published version of flow "flow-1": db weg',
			$this->callback(static fn (array $context): bool => $context['flow'] === 'flow-1')
		);

		$this->assertNull((new FlowRunVersionPin($this->container($mapper), $logger))->publishedVersionOf('flow-1'));
	}

	/**
	 * A mapper the container cannot give, or something else than a version mapper, answers none.
	 *
	 * @return void
	 */
	public function testMissingOrForeignMapperIsNull(): void {
		$missing = $this->createMock(ContainerInterface::class);
		$missing->method('get')->willThrowException(new RuntimeException('niet geregistreerd'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('Could not resolve the version mapper for flow "flow-1"'));

		$this->assertNull((new FlowRunVersionPin($missing, $logger))->publishedVersionOf('flow-1'));
		$this->assertNull(
			(new FlowRunVersionPin($this->container(new \stdClass()), $this->createMock(LoggerInterface::class)))->publishedVersionOf('flow-1')
		);
	}

	/**
	 * A container that hands out the given version mapper.
	 *
	 * @param object $mapper The mapper.
	 *
	 * @return ContainerInterface
	 */
	private function container(object $mapper): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowVersionMapperInterface::class)->willReturn($mapper);

		return $container;
	}
}

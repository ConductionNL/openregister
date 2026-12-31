<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Flow\FlowDirectNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeContext;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\FlowRunRecords;
use OCA\OpenRegister\Service\Flow\FlowRunStartBuilder;
use OCA\OpenRegister\Service\Flow\FlowRunStartParts;
use RuntimeException;

/**
 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-contributed-node-executes-under-the-runs-acting-identity
 */
class FlowRunStartPartsTest extends TestCase {
	private function parts(ContainerInterface $container): FlowRunStartParts {
		$walk = new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $this->createMock(FlowNodeRegistryInterface::class));
		$logger = $this->createMock(LoggerInterface::class);
		$records = new FlowRunRecords(
			stores: new FlowRunStores(mapper: $this->createMock(FlowRunMapperInterface::class), stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: $walk,
			logger: $logger,
			container: $container
		);

		return new FlowRunStartParts(records: $records, walk: $walk, logger: $logger, container: $container);
	}

	public function testTheScopeIsResolvedOnceFromTheContainer(): void {
		$scope = $this->createMock(FlowRunAsScope::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(FlowRunAsScope::class)->willReturn($scope);
		$parts = $this->parts($container);

		$this->assertSame($scope, $parts->identityScope());
		$this->assertSame($scope, $parts->identityScope());
	}

	public function testAContainerThatCannotBuildTheScopeAnswersNullOnce(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no scope'));
		$parts = $this->parts($container);

		$this->assertNull($parts->identityScope());
		$this->assertNull($parts->identityScope());
	}

	public function testSomethingElseThanAScopeIsNoScope(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$this->assertNull($this->parts($container)->identityScope());
	}

	public function testTheStartPartsAreBuilt(): void {
		$parts = $this->parts($this->createMock(ContainerInterface::class));

		$this->assertInstanceOf(FlowRunStartBuilder::class, $parts->starts());
		$this->assertInstanceOf(FlowNodeContext::class, $parts->nodeContext());
		$this->assertInstanceOf(FlowDirectNodeCall::class, $parts->directNodeCall());
	}
}

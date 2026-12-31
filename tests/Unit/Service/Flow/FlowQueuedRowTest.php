<?php

/**
 * Unit tests for FlowQueuedRow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalPlaceItems;
use OCA\OpenRegister\Service\Flow\FlowQueuedRow;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunStamp;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A queued run takes the flow's lent credential and its debug setting; without a readable flow it runs as the caller.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowQueuedRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCredentialIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDebugItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStamp::class)]
class FlowQueuedRowTest extends TestCase {

	private const ATTRIBUTION = ['user' => 'bob', 'organisation' => 'org-1'];

	/**
	 * A container whose flow mapper answers findByUuid with the given callback.
	 *
	 * @param callable $find The lookup.
	 *
	 * @return ContainerInterface
	 */
	private function container(callable $find): ContainerInterface {
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->willReturnCallback($find);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowMapperInterface::class)->willReturn($flows);

		return $container;
	}

	public function testAFlowThatLendsItsOwnersCredentialAndAsksForDebugItems(): void {
		$flow = new Flow();
		$flow->setCredentialIdentity(Flow::CREDENTIAL_IDENTITY_OWNER);
		$flow->setOwner('alice');
		$flow->setLimits([FlowRunTerminalPlaceItems::DEBUG_KEY => 5]);

		$stamp = new FlowRunStamp(attribution: self::ATTRIBUTION, version: 3);
		$run   = (new FlowQueuedRow(container: $this->container(static fn (): Flow => $flow), stamp: $stamp))->build(
			flowId: 'flow-1',
			options: new FlowRunQueueOptions(trigger: 'manual', context: ['a' => 1])
		);

		$this->assertInstanceOf(FlowRun::class, $run);
		$this->assertSame('flow-1', $run->getFlowId());
		$this->assertSame(FlowRun::STATUS_QUEUED, $run->getStatus());
		$this->assertSame('alice', $run->getCredentialIdentity());
		$this->assertSame('bob', $run->getRunAs());
		$this->assertSame('bob', $run->getTriggeredBy());
		$this->assertSame('org-1', $run->getOrganisation());
		$this->assertSame(3, $run->getFlowVersion());
		$this->assertSame(['a' => 1, FlowRunTerminalPlaceItems::DEBUG_KEY => 5], $run->getContext());
	}

	public function testAFlowThatCannotBeReadRunsAsTheCallerWithTheContextAsGiven(): void {
		$queued = new FlowQueuedRow(
			container: $this->container(
				static function (): never {
					throw new DoesNotExistException('gone');
				}
			),
			stamp: new FlowRunStamp(attribution: self::ATTRIBUTION, version: null)
		);

		$run = $queued->build(
			flowId: 'flow-2',
			options: new FlowRunQueueOptions(trigger: 'manual', context: ['a' => 1])
		);

		$this->assertSame('bob', $run->getCredentialIdentity());
		$this->assertSame(['a' => 1], $run->getContext());
	}

	public function testARunnerFlowKeepsTheCallersCredential(): void {
		$flow = new Flow();
		$flow->setOwner('alice');

		$stamp = new FlowRunStamp(attribution: self::ATTRIBUTION, version: 1);
		$run   = (new FlowQueuedRow(container: $this->container(static fn (): Flow => $flow), stamp: $stamp))->build(
			flowId: 'flow-3',
			options: new FlowRunQueueOptions()
		);

		$this->assertSame('bob', $run->getCredentialIdentity());
	}
}//end class

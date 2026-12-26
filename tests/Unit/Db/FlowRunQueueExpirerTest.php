<?php

/**
 * The queued-run expiry fails only the runs that are still queued, with the reason given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\BackgroundJob\FlowRunWorkerServices;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunQueueExpirer;
use OCA\OpenRegister\Db\FlowRunQueueExpirerInterface;
use OCA\OpenRegister\Db\FlowRunQueueExpiry;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancerInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
#[CoversClass(FlowRunQueueExpirer::class)]
#[CoversClass(FlowRunWorkerServices::class)]
#[UsesClass(FlowRunQueueExpiry::class)]
#[UsesClass(FlowRun::class)]
class FlowRunQueueExpirerTest extends TestCase {

	private FlowRunMapperInterface&MockObject $runs;

	protected function setUp(): void {
		parent::setUp();
		$this->runs = $this->createMock(FlowRunMapperInterface::class);
	}

	private function flowRun(string $uuid, string $status): FlowRun {
		$run = new FlowRun();
		$run->setUuid($uuid);
		$run->setFlowId('f1');
		$run->setStatus($status);

		return $run;
	}

	public function testReadsWithTheCutOffAndCapAndFailsTheQueuedRunsWithTheReason(): void {
		$before = new DateTime('-1 day');
		$queued = $this->flowRun('queued-1', FlowRun::STATUS_QUEUED);
		$this->runs->expects($this->once())->method('queuedBefore')
			->with($this->identicalTo($before), $this->identicalTo(7))
			->willReturn([$queued]);
		$this->runs->expects($this->once())->method('update')->with($this->identicalTo($queued))->willReturnArgument(0);

		$expired = (new FlowRunQueueExpirer(runs: $this->runs))->expireQueuedBefore(
			expiry: new FlowRunQueueExpiry(before: $before, reason: 'Expired: waited too long.', limit: 7)
		);

		$this->assertSame([$queued], $expired);
		$this->assertSame(FlowRun::STATUS_FAILED, $queued->getStatus());
		$this->assertSame('Expired: waited too long.', $queued->getError());
		$this->assertNotNull($queued->getUpdated(), 'the expiry moment is recorded');
	}

	public function testARunThatMovedOnSinceTheReadIsLeftAlone(): void {
		$running = $this->flowRun('running-1', FlowRun::STATUS_RUNNING);
		$this->runs->method('queuedBefore')->willReturn([$running]);
		$this->runs->expects($this->never())->method('update');

		$expired = (new FlowRunQueueExpirer(runs: $this->runs))->expireQueuedBefore(
			expiry: new FlowRunQueueExpiry(before: new DateTime(), reason: 'stale')
		);

		$this->assertSame([], $expired);
		$this->assertSame(FlowRun::STATUS_RUNNING, $running->getStatus());
		$this->assertNull($running->getError());
	}

	public function testANonPositiveCapReadsNothing(): void {
		$this->runs->expects($this->never())->method('queuedBefore');
		$this->runs->expects($this->never())->method('update');

		$expired = (new FlowRunQueueExpirer(runs: $this->runs))->expireQueuedBefore(
			expiry: new FlowRunQueueExpiry(before: new DateTime(), reason: 'stale', limit: 0)
		);

		$this->assertSame([], $expired);
	}

	public function testTheWorkerServicesBuildTheExpiryOverTheirMapperWhenNoneIsGiven(): void {
		$queued = $this->flowRun('queued-2', FlowRun::STATUS_QUEUED);
		$this->runs->expects($this->once())->method('queuedBefore')->willReturn([$queued]);
		$this->runs->method('update')->willReturnArgument(0);

		$services = new FlowRunWorkerServices(
			$this->runs,
			$this->createMock(FlowRunAdvancerInterface::class),
			$this->createMock(IAppConfig::class),
			new NullLogger()
		);
		$expired = $services->expirer->expireQueuedBefore(expiry: new FlowRunQueueExpiry(before: new DateTime(), reason: 'stale'));

		$this->assertInstanceOf(FlowRunQueueExpirer::class, $services->expirer);
		$this->assertSame([$queued], $expired);
	}

	public function testTheWorkerServicesKeepAnExpiryThatIsGiven(): void {
		$given = $this->createMock(FlowRunQueueExpirerInterface::class);

		$services = new FlowRunWorkerServices(
			$this->runs,
			$this->createMock(FlowRunAdvancerInterface::class),
			$this->createMock(IAppConfig::class),
			new NullLogger(),
			$given
		);

		$this->assertSame($given, $services->expirer);
	}
}

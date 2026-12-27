<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Exception\FlowRunExpired;
use OCA\OpenRegister\Service\Flow\FlowRunRowWriter;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowWalkFailure;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowWalkFailureTest extends TestCase {
	private function failure(LoggerInterface $logger): FlowWalkFailure {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->method('update')->willReturnArgument(0);

		return new FlowWalkFailure(rows: new FlowRunRowWriter(mapper: $mapper), logger: $logger);
	}

	public function testAnEngineErrorFailsTheRunAndLogsAnError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$logger->expects($this->never())->method('warning');

		$run = $this->failure($logger)->failWalk(run: new FlowRun(), error: new RuntimeException('engine broke'));

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('engine broke', $run->getError());
	}

	public function testAnExpiredRunIsLoggedAsAWarningNotACrash(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('runtime ceiling'), $this->anything());

		$run = $this->failure($logger)->failWalk(run: new FlowRun(), error: new FlowRunExpired('out of time'));

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('out of time', $run->getError());
	}

	public function testReleasingAWalkFinalizesItFailed(): void {
		$walk = $this->createMock(FlowStreamWalk::class);
		$walk->expects($this->once())->method('finalize')->with(false, FlowRun::STATUS_FAILED);

		$this->failure($this->createMock(LoggerInterface::class))->releaseWalk(walk: $walk);
	}

	public function testAReleaseThatThrowsIsLoggedAndSwallowed(): void {
		$run = new FlowRun();
		$run->setUuid('r1');
		$walk = $this->createMock(FlowStreamWalk::class);
		$walk->method('finalize')->willThrowException(new RuntimeException('db gone'));
		$walk->method('run')->willReturn($run);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->failure($logger)->releaseWalk(walk: $walk);
	}

	public function testNoWalkIsNothingToRelease(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());

		$this->failure($logger)->releaseWalk(walk: null);
	}
}

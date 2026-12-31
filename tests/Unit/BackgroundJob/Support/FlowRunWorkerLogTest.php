<?php

/**
 * Tests for the FlowRunWorker log lines.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\Support\FlowRunWorkerLog;
use OCA\OpenRegister\Db\FlowRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\Support\FlowRunWorkerLog::class)]
#[CoversClass(FlowRunWorkerLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowRunWorkerLogTest extends TestCase {

	public function testSettledRunsAreLoggedWithTheirCounts(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[FlowRunWorker] Settled parked runs',
			$this->callback(static fn (array $context): bool => $context['released'] === 3 && $context['failed'] === 1)
		);

		(new FlowRunWorkerLog(logger: $logger))->settled(outcome: ['released' => 3, 'failed' => 1]);
	}

	public function testExpiredQueuedRunsAreLoggedWithTheirCountAndTtl(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[FlowRunWorker] Expired queued runs that waited past their TTL',
			$this->callback(static fn (array $context): bool => $context['expired'] === 2 && $context['ttlHours'] === 48)
		);

		(new FlowRunWorkerLog(logger: $logger))->expiredQueued(expired: [new FlowRun(), new FlowRun()], hours: 48);
	}

	public function testNothingExpiredLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new FlowRunWorkerLog(logger: $logger))->expiredQueued(expired: [], hours: 48);
	}

	public function testSweptLocksAreLoggedOnlyWhenThereWereAny(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('[FlowRunWorker] Swept 4 orphaned object lock(s).');

		$log = new FlowRunWorkerLog(logger: $logger);
		$log->sweptLocks(released: 0);
		$log->sweptLocks(released: 4);
	}

	public function testAFailedRunIsLoggedWithItsRunAndFlow(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-9');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[FlowRunWorker] Failed a run abandoned in `running`',
			$this->callback(static fn (array $context): bool => $context['run'] === 'run-1' && $context['flow'] === 'flow-9')
		);

		(new FlowRunWorkerLog(logger: $logger))->failedRun(message: '[FlowRunWorker] Failed a run abandoned in `running`', run: $run);
	}
}//end class

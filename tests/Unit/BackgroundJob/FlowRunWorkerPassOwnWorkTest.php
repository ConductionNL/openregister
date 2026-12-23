<?php

/**
 * A worker pass does not reap the work it has just started.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\OpenRegister\BackgroundJob\FlowRunRecoveryServices;
use OCA\OpenRegister\BackgroundJob\FlowRunWorker;
use OCA\OpenRegister\BackgroundJob\FlowRunWorkerServices;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class FlowRunWorkerPassOwnWorkTest extends TestCase {

	/**
	 * Spec scenario: a pass that starts a queued run does not fail it when that same pass reaps.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md#scenario-a-pass-does-not-reap-its-own-work
	 */
	public function testAPassDoesNotReapTheRunItJustStarted(): void {
		$events = [];
		$queued = new FlowRun();
		$queued->setUuid('fresh-1');
		$queued->setFlowId('f1');
		$queued->setStatus(FlowRun::STATUS_QUEUED);

		$cutoff = null;
		$mapper = $this->createMock(FlowRunMapper::class);
		$mapper->method('findQueued')->willReturn([$queued]);
		$mapper->method('findDue')->willReturn([]);
		$mapper->method('findStale')->willReturnCallback(
			function (DateTime $before, int $limit) use (&$events, &$cutoff): array {
				$events[] = 'reap';
				$cutoff = $before;
				return [];
			}
		);
		// Nothing is failed: the only run in play is the one this pass starts.
		$mapper->expects($this->never())->method('update');

		$advancer = $this->createMock(FlowRunAdvancer::class);
		$advancer->method('advance')->willReturnCallback(
			function (FlowRun $run) use (&$events): FlowRun {
				$events[] = 'advance:'.$run->getUuid();

				return $run;
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'flow_run_retention_days' ? '0' : $default)
		);

		$worker = new FlowRunWorker(
			$this->createMock(ITimeFactory::class),
			new FlowRunWorkerServices($mapper, $advancer, $config, new NullLogger()),
			new FlowRunRecoveryServices()
		);

		$before = new DateTime();
		(new \ReflectionMethod(FlowRunWorker::class, 'run'))->invoke($worker, null);

		$this->assertSame(['reap', 'advance:fresh-1'], $events, 'the reaper runs before the pass starts anything');
		$this->assertLessThan($before->getTimestamp(), $cutoff->getTimestamp(), 'the cutoff lies in the past, so a run started now is never stale');
	}//end testAPassDoesNotReapTheRunItJustStarted()
}//end class

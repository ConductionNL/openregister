<?php

/**
 * How many item writes failed in a run, as its terminal event names them.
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

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRun::failedWrites() and FlowRunTerminalEvent's failed-write count.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-run-failed-writes/specs/flow-runs/spec.md#requirement-a-run-end-names-its-failed-writes
 */
class FlowRunFailedWritesTest extends TestCase {
	/**
	 * A run with the given log.
	 *
	 * @param array<int, array<string, mixed>> $log The log.
	 *
	 * @return FlowRun
	 */
	private function runWith(array $log): FlowRun {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setLog($log);

		return $run;
	}

	/**
	 * A log entry for a write step with these outcome counts.
	 *
	 * @param string             $step   The step id.
	 * @param array<string, int> $counts The outcome counts.
	 *
	 * @return array<string, mixed>
	 */
	private function writeStep(string $step, array $counts): array {
		return ['transition' => $step, 'type' => 'openregister.object-write', 'report' => ['outcomes' => $counts]];
	}

	public function testFailedWritesAreSummedOverEveryWriteStep(): void {
		$run = $this->runWith(
			[
				$this->writeStep('cases', ['created' => 1, 'failed' => 1]),
				['transition' => 'read', 'type' => 'openregister.entity-read', 'report' => []],
				$this->writeStep('relations', ['updated' => 2, 'failed' => 2]),
			]
		);

		$this->assertSame(3, $run->failedWrites());
	}

	public function testARunWithoutWriteReportsHasNoFailedWrites(): void {
		$this->assertSame(0, $this->runWith([['transition' => 'read', 'report' => []]])->failedWrites());
		$this->assertSame(0, (new FlowRun())->failedWrites());
	}

	public function testOnlyFailuresCount(): void {
		$run = $this->runWith([$this->writeStep('cases', ['created' => 4, 'skipped' => 3, 'unchanged' => 2])]);

		$this->assertSame(0, $run->failedWrites());
	}

	public function testTheEventCarriesTheCountOnACopy(): void {
		$event = new FlowRunTerminalEvent(runUuid: 'run-1', status: FlowRun::STATUS_COMPLETED);
		$counted = $event->withFailedWrites(count: 2);

		$this->assertSame(0, $event->getFailedWrites());
		$this->assertSame(2, $counted->getFailedWrites());
		$this->assertSame('run-1', $counted->getRunUuid());
		$this->assertSame(FlowRun::STATUS_COMPLETED, $counted->getStatus());
		$this->assertSame(0, $event->withFailedWrites(count: -1)->getFailedWrites());
	}
}

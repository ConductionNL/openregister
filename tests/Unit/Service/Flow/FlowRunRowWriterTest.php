<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunRowWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunRowWriterTest extends TestCase {
	private function writer(int $updates=1): FlowRunRowWriter {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->exactly($updates))->method('update')->willReturnArgument(0);

		return new FlowRunRowWriter(mapper: $mapper);
	}

	public function testSetRunningSavesTheRunRunningWithAStamp(): void {
		$run = new FlowRun();
		$this->writer()->setRunning(run: $run);

		$this->assertSame(FlowRun::STATUS_RUNNING, $run->getStatus());
		$this->assertNotNull($run->getUpdated());
	}

	public function testRequeueHandsTheRunBackQueued(): void {
		$run = $this->writer()->requeue(run: new FlowRun());

		$this->assertSame(FlowRun::STATUS_QUEUED, $run->getStatus());
		$this->assertNotNull($run->getUpdated());
	}

	public function testFailWithRecordsTheErrorMessage(): void {
		$run = $this->writer()->failWith(run: new FlowRun(), error: new RuntimeException('boom'));

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('boom', $run->getError());
		$this->assertNotNull($run->getUpdated());
	}

	public function testFailMissingNodeNamesTheNode(): void {
		$run = $this->writer()->failMissingNode(run: new FlowRun(), nodeId: 'n7');

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('Node "n7" is not part of the published graph this run is pinned to.', $run->getError());
	}

	public function testFailUnresolvableVersionNamesVersionAndFlowAndLeavesTheStamp(): void {
		$run = new FlowRun();
		$run->setFlowId('flow-1');
		$run->setFlowVersion('3');

		$result = $this->writer()->failUnresolvableVersion(run: $run);

		$this->assertSame($run, $result);
		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertStringContainsString('Version 3 of flow "flow-1" could not be resolved', (string)$run->getError());
		$this->assertStringContainsString('NOT been moved to another version', (string)$run->getError());
		$this->assertNull($run->getUpdated());
	}
}

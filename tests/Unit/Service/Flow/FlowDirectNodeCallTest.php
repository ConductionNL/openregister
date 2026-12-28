<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowDirectNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunStartBuilder;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowDirectNodeCallTest extends TestCase {
	private function call(RegistryStepDispatcher $dispatcher): FlowDirectNodeCall {
		$builder = $this->createMock(FlowRunStartBuilder::class);
		$builder->method('dispatcherFor')->willReturn($dispatcher);

		return new FlowDirectNodeCall(dispatchers: $builder, history: new FlowStepHistory(), logger: $this->createMock(LoggerInterface::class));
	}

	private function aRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('r1');
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setContext(['nodeId' => 'n1']);

		return $run;
	}

	public function testACompletedNodeStoresItsOutputAndLogsTheHop(): void {
		$subject = new stdClass();
		$subject->id = 'u1';
		$dispatcher = $this->createMock(RegistryStepDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatch')
			->with(['type' => 'noop'], [['json' => ['id' => 'u1'], 'binary' => [], 'pairedItem' => null]], ['k' => 'v'])
			->willReturn([['json' => ['done' => true]]]);
		$run = $this->aRun();

		$this->call($dispatcher)->invoke(pinned: new FlowRunPass(run: $run, flow: [], subject: $subject), step: ['type' => 'noop'], guard: $this->createMock(FlowRunGuard::class), context: ['k' => 'v']);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
		$this->assertSame(['done' => true], $run->getItems()[0]['json']);
		$this->assertSame('n1', $run->getLog()[0]['transition']);
		$this->assertSame('noop', $run->getLog()[0]['type']);
	}

	public function testAThrowingNodeFailsTheRunInsteadOfThrowing(): void {
		$dispatcher = $this->createMock(RegistryStepDispatcher::class);
		$dispatcher->method('dispatch')->willThrowException(new RuntimeException('step broke'));
		$run = $this->aRun();

		$this->call($dispatcher)->invoke(pinned: new FlowRunPass(run: $run, flow: [], subject: new stdClass()), step: ['type' => 'noop'], guard: $this->createMock(FlowRunGuard::class), context: []);

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertStringContainsString('step broke', (string)$run->getError());
	}
}

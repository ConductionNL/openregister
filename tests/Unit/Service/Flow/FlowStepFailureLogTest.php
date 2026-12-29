<?php

/**
 * Unit tests for FlowStepFailureLog: the policy of a failed step and the error of a reached walk limit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStepFailureLog;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowStepFailureLog
 */
final class FlowStepFailureLogTest extends TestCase {

	/**
	 * A pass over the given flow.
	 *
	 * @param array<string, mixed> $flow The flow.
	 *
	 * @return FlowWalkPass The pass.
	 */
	private function pass(array $flow): FlowWalkPass {
		return new FlowWalkPass($flow, $this->createMock(Workflow::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
	}//end pass()

	/**
	 * A failed step's known policy is returned and logged with the step and the error.
	 *
	 * @return void
	 */
	public function testRecordReturnsAndLogsTheDeclaredPolicy(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[FlowEngine] Flow step failed',
			$this->callback(static fn (array $context): bool => $context['flow'] === 'f1' && $context['transition'] === 'call'
				&& $context['policy'] === 'continue' && $context['error'] === 'boom')
		);
		$hop = new FlowWalkHop($this->pass(['id' => 'f1']), new FlowHopPlan(new Transition('call', 'p1', 'p2'), ['onError' => 'continue'], []));

		$this->assertSame('continue', (new FlowStepFailureLog($logger))->record($hop, new RuntimeException('boom')));
	}//end testRecordReturnsAndLogsTheDeclaredPolicy()

	/**
	 * An unknown policy reads as stop, while the log keeps what was written.
	 *
	 * @return void
	 */
	public function testAnUnknownPolicyReadsAsStop(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['policy'] === 'retry-forever')
		);
		$hop = new FlowWalkHop($this->pass(['id' => 'f1']), new FlowHopPlan(new Transition('call', 'p1', 'p2'), ['onError' => 'retry-forever'], []));

		$this->assertSame('stop', (new FlowStepFailureLog($logger))->record($hop, new RuntimeException('boom')));
	}//end testAnUnknownPolicyReadsAsStop()

	/**
	 * A flow's own lower limit names limits.maxNodes in the error and the logged ceiling.
	 *
	 * @return void
	 */
	public function testCeilingReachedNamesTheFlowsOwnLimit(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['ceiling'] === 10 && $context['flow'] === 'f1')
		);
		$error = (new FlowStepFailureLog($logger))->ceilingReached($this->pass(['id' => 'f1', 'limits' => ['maxNodes' => 10]]), 1000);

		$this->assertSame('Flow stopped at its limit of 10 node executions (limits.maxNodes).', $error);
	}//end testCeilingReachedNamesTheFlowsOwnLimit()

	/**
	 * Without a lower limit the engine ceiling is logged.
	 *
	 * @return void
	 */
	public function testCeilingReachedFallsBackToTheEngineCeiling(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['ceiling'] === 1000)
		);
		$error = (new FlowStepFailureLog($logger))->ceilingReached($this->pass(['id' => 'f1']), 1000);

		$this->assertStringContainsString('1000', $error);
	}//end testCeilingReachedFallsBackToTheEngineCeiling()
}//end class

<?php

/**
 * Unit tests for FlowHopAttempts: the resume state a retry counts its attempts on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Service\Flow\FlowHopAttempts;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowStepAttempts;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowHopAttempts
 */
final class FlowHopAttemptsTest extends TestCase {

	/**
	 * A hop named "call" on a fresh single-stream pass.
	 *
	 * @param array<string, mixed> $step    The step.
	 * @param array<string, mixed> $context The pass context.
	 *
	 * @return FlowWalkHop The hop.
	 */
	private function hop(array $step, array $context = []): FlowWalkHop {
		$pass = new FlowWalkPass(['id' => 'f1'], $this->createMock(Workflow::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass->context = $context;
		return new FlowWalkHop($pass, new FlowHopPlan(new Transition('call', 'p1', 'p2'), $step, []));
	}//end hop()

	/**
	 * The state already on the context is the one used.
	 *
	 * @return void
	 */
	public function testTheStateOnTheContextIsUsed(): void {
		$state = new FlowResumeState();
		$hop   = $this->hop(['id' => 'call'], [FlowResumeState::CONTEXT_KEY => $state]);

		$this->assertSame($state, (new FlowHopAttempts())->state($hop));
	}//end testTheStateOnTheContextIsUsed()

	/**
	 * A step that declares retry gets a state, kept on the pass context.
	 *
	 * @return void
	 */
	public function testARetryingStepGetsAStateOnItsContext(): void {
		$hop   = $this->hop(['id' => 'call', 'retry' => ['attempts' => 2, 'delaySeconds' => 0, 'backoff' => 'fixed']]);
		$state = (new FlowHopAttempts())->state($hop);

		$this->assertInstanceOf(FlowResumeState::class, $state);
		$this->assertSame($state, $hop->pass->context[FlowResumeState::CONTEXT_KEY]);
	}//end testARetryingStepGetsAStateOnItsContext()

	/**
	 * A step without retry keeps no state and leaves the context as it was.
	 *
	 * @return void
	 */
	public function testAStepWithoutRetryKeepsNoState(): void {
		$hop = $this->hop(['id' => 'call']);

		$this->assertNull((new FlowHopAttempts())->state($hop));
		$this->assertSame([], $hop->pass->context);
	}//end testAStepWithoutRetryKeepsNoState()

	/**
	 * Forgetting clears the completed step's failed attempts.
	 *
	 * @return void
	 */
	public function testForgetClearsTheStepsAttempts(): void {
		$state = new FlowResumeState();
		FlowStepAttempts::record($state, 'call', 2);
		$hop = $this->hop(['id' => 'call'], [FlowResumeState::CONTEXT_KEY => $state]);

		(new FlowHopAttempts())->forget($hop);

		$this->assertSame(0, FlowStepAttempts::failed($state, 'call'));
	}//end testForgetClearsTheStepsAttempts()
}//end class

<?php

/**
 * Direct tests for FlowHopAttempts: which hops keep a resume state, and forgetting a step's failed attempts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowHopAttempts;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepAttempts;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamHop;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHopAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepRetry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeResumeState::class)]
final class FlowHopAttemptsTest extends TestCase {

	/**
	 * A step that retries twice.
	 */
	private const RETRYING = ['id' => 'review', 'retry' => ['attempts' => 2]];

	/**
	 * A walk hop on step `review`, with the given context and step.
	 *
	 * @param array<string, mixed> $context The pass context.
	 * @param array<string, mixed> $step    The step.
	 *
	 * @return FlowWalkHop
	 */
	private function walkHop(array $context, array $step): FlowWalkHop {
		$workflow      = $this->createMock(Workflow::class);
		$pass          = new FlowWalkPass(['id' => 'f-1'], $workflow, new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass->context = $context;
		$plan          = new FlowHopPlan(transition: new Transition('review', 'a', 'b'), step: $step, itemsIn: []);

		return new FlowWalkHop(pass: $pass, plan: $plan);
	}//end walkHop()

	/**
	 * A stream hop on step `review`.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return FlowStreamHop
	 */
	private function streamHop(array $step): FlowStreamHop {
		$store = $this->createMock(MarkingStoreInterface::class);
		$start = new FlowRunStart(['id' => 'f-1'], $store, new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass  = $start->streamPass($this->createMock(Workflow::class), $this->createMock(FlowStreamWalk::class));
		$plan  = new FlowHopPlan(transition: new Transition('review', 'a', 'b'), step: $step, itemsIn: []);

		return new FlowStreamHop($pass, $plan, 's-1', []);
	}//end streamHop()

	/**
	 * A state already in the context is returned as it is.
	 *
	 * @return void
	 */
	public function testAStoredStateIsReturnedAsIs(): void {
		$state = new FlowResumeState();
		$hop   = $this->walkHop([FlowResumeState::CONTEXT_KEY => $state], []);

		$this->assertSame($state, FlowHopAttempts::attemptState(hop: $hop));
	}//end testAStoredStateIsReturnedAsIs()

	/**
	 * A walk pass whose step retries gets a state built from the stored column and kept in its context.
	 *
	 * @return void
	 */
	public function testAWalkStepWithRetryGetsAStateKeptInTheContext(): void {
		$hop   = $this->walkHop([], self::RETRYING);
		$state = FlowHopAttempts::attemptState(hop: $hop);

		$this->assertInstanceOf(FlowResumeState::class, $state);
		$this->assertSame($state, $hop->pass->context[FlowResumeState::CONTEXT_KEY]);
	}//end testAWalkStepWithRetryGetsAStateKeptInTheContext()

	/**
	 * A step without a retry policy keeps no state, so it cannot remember an attempt.
	 *
	 * @return void
	 */
	public function testAStepWithoutRetryGetsNoState(): void {
		$hop = $this->walkHop([], ['id' => 'review']);

		$this->assertNull(FlowHopAttempts::attemptState(hop: $hop));
		$this->assertArrayNotHasKey(FlowResumeState::CONTEXT_KEY, $hop->pass->context);
	}//end testAStepWithoutRetryGetsNoState()

	/**
	 * A stream pass never builds a state, even for a step that retries.
	 *
	 * @return void
	 */
	public function testAStreamPassGetsNoState(): void {
		$this->assertNull(FlowHopAttempts::attemptState(hop: $this->streamHop(self::RETRYING)));
	}//end testAStreamPassGetsNoState()

	/**
	 * Forgetting clears the completed step's failed attempts and leaves other steps alone.
	 *
	 * @return void
	 */
	public function testForgetAttemptsClearsOnlyThisStep(): void {
		$state = new FlowResumeState();
		FlowStepAttempts::recordFailure($state, 'review');
		FlowStepAttempts::recordFailure($state, 'review');
		FlowStepAttempts::recordFailure($state, 'other');
		$hop = $this->walkHop([FlowResumeState::CONTEXT_KEY => $state], self::RETRYING);

		FlowHopAttempts::forgetAttempts(hop: $hop);

		$this->assertSame(0, FlowStepAttempts::failed($state, 'review'));
		$this->assertSame(1, FlowStepAttempts::failed($state, 'other'));
	}//end testForgetAttemptsClearsOnlyThisStep()

	/**
	 * Without a state in the context, forgetting does nothing.
	 *
	 * @return void
	 */
	public function testForgetAttemptsWithoutAStateDoesNothing(): void {
		$hop = $this->walkHop([], self::RETRYING);

		FlowHopAttempts::forgetAttempts(hop: $hop);

		$this->assertSame([], $hop->pass->context);
	}//end testForgetAttemptsWithoutAStateDoesNothing()
}//end class

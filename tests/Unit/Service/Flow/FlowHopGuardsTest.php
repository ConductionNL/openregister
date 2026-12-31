<?php

/**
 * Direct tests for FlowHopGuards: the oversight veto, the failure log and the transition ceiling.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowHopGuards;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowOversightRegistry;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHopGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStop::class)]
final class FlowHopGuardsTest extends TestCase {

	/**
	 * A walk pass on a flow with the given id.
	 *
	 * @param string $flowId The flow's id.
	 *
	 * @return FlowWalkPass
	 */
	private function pass(string $flowId='flow-1'): FlowWalkPass {
		return new FlowWalkPass(
			flow: ['id' => $flowId],
			workflow: $this->createMock(Workflow::class),
			subject: new stdClass(),
			dispatcher: $this->createMock(FlowStepDispatcher::class)
		);
	}//end pass()

	/**
	 * A walk hop on a transition named `review`, whose step has the given declared error policy.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return FlowWalkHop
	 */
	private function hop(array $step=['type' => 'openregister.x']): FlowWalkHop {
		$plan = new FlowHopPlan(transition: new Transition('review', 'a', 'b'), step: $step, itemsIn: []);

		return new FlowWalkHop(pass: $this->pass(), plan: $plan);
	}//end hop()

	/**
	 * Without an oversight registry nothing is refused.
	 *
	 * @return void
	 */
	public function testNoOversightMeansNoVeto(): void {
		$guards = new FlowHopGuards(logger: $this->createMock(LoggerInterface::class), oversight: null);

		$guards->assertOversightAllows(hop: $this->hop());
		$this->addToAssertionCount(1);
	}//end testNoOversightMeansNoVeto()

	/**
	 * A refusal becomes a FlowStop carrying its reason and the check id, and the check is asked with the transition and node type.
	 *
	 * @return void
	 */
	public function testARefusalStopsTheHopWithItsReasonAndCheckId(): void {
		$oversight = $this->createMock(FlowOversightRegistry::class);
		$oversight->expects($this->once())->method('firstRefusal')
			->with($this->callback(static fn (array $c): bool => ($c['transition'] ?? null) === 'review' && ($c['nodeType'] ?? null) === 'openregister.x'))
			->willReturn(['reason' => 'needs a human', 'checkId' => 'human-oversight']);
		$guards = new FlowHopGuards(logger: $this->createMock(LoggerInterface::class), oversight: $oversight);

		try {
			$guards->assertOversightAllows(hop: $this->hop());
			$this->fail('A refused hop must stop.');
		} catch (FlowStop $stop) {
			$this->assertSame('needs a human', $stop->getMessage());
			$this->assertSame('human-oversight', $stop->checkId());
		}
	}//end testARefusalStopsTheHopWithItsReasonAndCheckId()

	/**
	 * An oversight registry that raises no refusal lets the hop through.
	 *
	 * @return void
	 */
	public function testNoRefusalLetsTheHopThrough(): void {
		$oversight = $this->createMock(FlowOversightRegistry::class);
		$oversight->method('firstRefusal')->willReturn(null);
		$guards = new FlowHopGuards(logger: $this->createMock(LoggerInterface::class), oversight: $oversight);

		$guards->assertOversightAllows(hop: $this->hop());
		$this->addToAssertionCount(1);
	}//end testNoRefusalLetsTheHopThrough()

	/**
	 * A failed step is logged as a warning against its flow and transition, and its error policy is returned ('stop' when none is declared).
	 *
	 * @return void
	 */
	public function testAFailedStepIsLoggedAndItsPolicyReturned(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				$this->stringContains('Flow step failed'),
				$this->callback(static fn (array $c): bool => $c['flow'] === 'flow-1' && $c['transition'] === 'review' && $c['error'] === 'boom')
			);
		$guards = new FlowHopGuards(logger: $logger, oversight: null);

		$this->assertSame('stop', $guards->logStepFailure(hop: $this->hop(), error: new Exception('boom')));
	}//end testAFailedStepIsLoggedAndItsPolicyReturned()

	/**
	 * The ceiling message names the limit, and the warning log names it too.
	 *
	 * @return void
	 */
	public function testTheCeilingMessageAndLogNameTheLimit(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				$this->stringContains('transition ceiling'),
				$this->callback(static fn (array $context): bool => $context['ceiling'] === FlowEngine::MAX_TRANSITIONS && $context['flow'] === 'flow-9')
			);
		$guards = new FlowHopGuards(logger: $logger, oversight: null);

		$message = $guards->ceilingReached(pass: $this->pass('flow-9'));

		$this->assertStringContainsString((string)FlowEngine::MAX_TRANSITIONS, $message);
		$this->assertStringContainsString('unbounded loop', $message);
	}//end testTheCeilingMessageAndLogNameTheLimit()
}//end class

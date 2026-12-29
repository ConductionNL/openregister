<?php

/**
 * Unit tests for FlowHopGuard: the attribution frame and the oversight check before a hop.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowHopGuard;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowOversightRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowHopGuard
 */
final class FlowHopGuardTest extends TestCase {

	/**
	 * A hop named "check" of type "set", with two log entries already on its pass.
	 *
	 * @param array<string, mixed> $context The pass context.
	 *
	 * @return FlowWalkHop The hop.
	 */
	private function hop(array $context = []): FlowWalkHop {
		$pass = new FlowWalkPass(['id' => 'f1'], $this->createMock(Workflow::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass->context = $context;
		$pass->log     = [['step' => 'a'], ['step' => 'b']];
		return new FlowWalkHop($pass, new FlowHopPlan(new Transition('check', 'p1', 'p2'), ['id' => 'check', 'type' => 'set'], []));
	}//end hop()

	/**
	 * Entering a hop pushes a frame numbered from the run's base plus the entries logged so far.
	 *
	 * @return void
	 */
	public function testEnterPushesAFrameNumberedFromTheBase(): void {
		$runContext = new FlowRunContext();
		$guard      = new FlowHopGuard(new FlowEngineServices(runContext: $runContext), null);

		$guard->enter($this->hop([FlowRunContext::CONTEXT_RUN => 'run-1', FlowRunContext::CONTEXT_BASE => 10]));

		$this->assertSame(['run' => 'run-1', 'node' => 'check', 'step' => 12], $runContext->current());
	}//end testEnterPushesAFrameNumberedFromTheBase()

	/**
	 * Without oversight nothing objects, so the hop may run.
	 *
	 * @return void
	 */
	public function testNoOversightAllowsTheHop(): void {
		(new FlowHopGuard(new FlowEngineServices(), null))->allow($this->hop());
		$this->addToAssertionCount(1);
	}//end testNoOversightAllowsTheHop()

	/**
	 * A refusing check stops the hop with its reason and id, and sees the hop's transition and type.
	 *
	 * @return void
	 */
	public function testARefusalStopsTheHop(): void {
		$oversight = $this->createMock(FlowOversightRegistry::class);
		$oversight->expects($this->once())->method('firstRefusal')
			->with(['run' => 'x', 'transition' => 'check', 'nodeType' => 'set'])
			->willReturn(['reason' => 'kill switch', 'checkId' => 'kill']);

		try {
			(new FlowHopGuard(new FlowEngineServices(), $oversight))->allow($this->hop(['run' => 'x']));
			$this->fail('The refusal did not stop the hop.');
		} catch (FlowStop $stop) {
			$this->assertSame('kill switch', $stop->getMessage());
			$this->assertSame('kill', $stop->checkId());
		}
	}//end testARefusalStopsTheHop()

	/**
	 * A check that consents lets the hop run.
	 *
	 * @return void
	 */
	public function testConsentAllowsTheHop(): void {
		$oversight = $this->createMock(FlowOversightRegistry::class);
		$oversight->method('firstRefusal')->willReturn(null);

		(new FlowHopGuard(new FlowEngineServices(), $oversight))->allow($this->hop());
		$this->addToAssertionCount(1);
	}//end testConsentAllowsTheHop()
}//end class

<?php

/**
 * Unit tests for FlowTransitionSelector: a matching condition wins, an unconditioned edge is the default.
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
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use OCA\OpenRegister\Service\Flow\FlowTransitionSelector;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowTransitionSelector
 */
final class FlowTransitionSelectorTest extends TestCase {

	/**
	 * A selector whose router knows one condition per node id.
	 *
	 * @param array<string, array|null> $conditions The condition reaching each node.
	 *
	 * @return FlowTransitionSelector The selector.
	 */
	private function selector(array $conditions): FlowTransitionSelector {
		$router = $this->createMock(FlowTokenRouter::class);
		$router->method('conditionReaching')->willReturnCallback(static fn (array $flow, string $nodeId): ?array => ($conditions[$nodeId] ?? null));
		return new FlowTransitionSelector(new FlowEngineServices(router: $router));
	}//end selector()

	/**
	 * A pass whose items wait on place "in" with amount 5.
	 *
	 * @return FlowWalkPass The pass.
	 */
	private function pass(): FlowWalkPass {
		$pass = new FlowWalkPass(['id' => 'f1', 'nodes' => []], $this->createMock(Workflow::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass->placeItems = ['in' => [['json' => ['amount' => 5]]]];
		return $pass;
	}//end pass()

	/**
	 * A conditioned edge whose condition holds beats the default listed before it.
	 *
	 * @return void
	 */
	public function testAMatchingConditionBeatsTheDefault(): void {
		$default = new Transition('else', 'in', 'a');
		$big     = new Transition('big', 'in', 'b');
		$small   = new Transition('small', 'in', 'c');
		$selector = $this->selector(['big' => ['>' => [['var' => 'amount'], 10]], 'small' => ['<' => [['var' => 'amount'], 10]]]);

		$this->assertSame($small, $selector->select([$default, $big, $small], $this->pass()));
	}//end testAMatchingConditionBeatsTheDefault()

	/**
	 * With no condition holding, the first default edge is taken.
	 *
	 * @return void
	 */
	public function testTheDefaultIsTakenWhenNoConditionHolds(): void {
		$default = new Transition('else', 'in', 'a');
		$big     = new Transition('big', 'in', 'b');

		$this->assertSame($default, $this->selector(['big' => ['>' => [['var' => 'amount'], 10]]])->select([$big, $default], $this->pass()));
	}//end testTheDefaultIsTakenWhenNoConditionHolds()

	/**
	 * Every edge conditioned and none holding: nothing is eligible.
	 *
	 * @return void
	 */
	public function testNothingIsEligibleWithoutAMatchOrDefault(): void {
		$big = new Transition('big', 'in', 'b');

		$this->assertNull($this->selector(['big' => ['>' => [['var' => 'amount'], 10]]])->select([$big], $this->pass()));
	}//end testNothingIsEligibleWithoutAMatchOrDefault()
}//end class

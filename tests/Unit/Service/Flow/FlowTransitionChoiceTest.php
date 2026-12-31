<?php

/**
 * Direct tests for FlowTransitionChoice: which enabled transition fires.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowItemPlacement;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use OCA\OpenRegister\Service\Flow\FlowTransitionChoice;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTransitionChoice::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowInclusiveJoin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMergeNodes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
final class FlowTransitionChoiceTest extends TestCase {

	/**
	 * The choice, over a router that answers the given condition per transition name.
	 *
	 * @param array<string, array<string, mixed>|null> $conditions The condition reaching each transition.
	 *
	 * @return FlowTransitionChoice
	 */
	private function choice(array $conditions): FlowTransitionChoice {
		$router = $this->createMock(FlowTokenRouter::class);
		$router->method('conditionReaching')->willReturnCallback(static fn (array $flow, string $nodeId): ?array => ($conditions[$nodeId] ?? null));

		return new FlowTransitionChoice(services: new FlowEngineServices(router: $router, placement: new FlowItemPlacement()));
	}//end choice()

	/**
	 * A walk pass with the given context and place items.
	 *
	 * @param array<string, mixed> $context    The context the conditions read.
	 * @param array<string, mixed> $placeItems Items by place.
	 *
	 * @return FlowWalkPass
	 */
	private function pass(array $context=[], array $placeItems=[]): FlowWalkPass {
		$workflow         = $this->createMock(Workflow::class);
		$pass             = new FlowWalkPass(['id' => 'f-1'], $workflow, new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass->context    = $context;
		$pass->placeItems = $placeItems;

		return $pass;
	}//end pass()

	/**
	 * A matching condition wins over an earlier default edge.
	 *
	 * @return void
	 */
	public function testAMatchingConditionBeatsAnEarlierDefault(): void {
		$default = new Transition('fallback', 'a', 'b');
		$match   = new Transition('approve', 'a', 'c');
		$choice  = $this->choice(['approve' => ['==' => [1, 1]]]);

		$this->assertSame($match, $choice->selectTransition(enabled: [$default, $match], pass: $this->pass()));
	}//end testAMatchingConditionBeatsAnEarlierDefault()

	/**
	 * With no match, the first default edge is taken.
	 *
	 * @return void
	 */
	public function testWithNoMatchTheFirstDefaultEdgeIsTaken(): void {
		$firstDefault  = new Transition('first', 'a', 'b');
		$secondDefault = new Transition('second', 'a', 'c');
		$failing       = new Transition('reject', 'a', 'd');
		$choice        = $this->choice(['reject' => ['==' => [1, 2]]]);

		$this->assertSame($firstDefault, $choice->selectTransition(enabled: [$failing, $firstDefault, $secondDefault], pass: $this->pass()));
	}//end testWithNoMatchTheFirstDefaultEdgeIsTaken()

	/**
	 * With neither a match nor a default, nothing is chosen.
	 *
	 * @return void
	 */
	public function testWithNoMatchAndNoDefaultNothingIsChosen(): void {
		$choice = $this->choice(['reject' => ['==' => [1, 2]]]);

		$this->assertNull($choice->selectTransition(enabled: [new Transition('reject', 'a', 'd')], pass: $this->pass()));
		$this->assertNull($choice->selectTransition(enabled: [], pass: $this->pass()));
	}//end testWithNoMatchAndNoDefaultNothingIsChosen()

	/**
	 * A condition reads the first item on the transition's input places and the run context.
	 *
	 * @return void
	 */
	public function testAConditionReadsTheItemAndTheContext(): void {
		$big    = new Transition('big', 'a', 'b');
		$small  = new Transition('small', 'a', 'c');
		$choice = $this->choice(
			[
				'big'   => ['>' => [['var' => 'json.n'], 10]],
				'small' => ['==' => [['var' => 'json.n'], 3]],
			]
		);
		$pass = $this->pass(placeItems: ['a' => [['json' => ['n' => 3]]]]);

		$this->assertSame($small, $choice->selectTransition(enabled: [$big, $small], pass: $pass));
	}//end testAConditionReadsTheItemAndTheContext()
}//end class

<?php

/**
 * Plans each hop of a walk and moves its token and items once it fired.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * What both walks of FlowEngine do around a step: the same plan, the same advance.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowHopRouting {
	/**
	 * Set up the routing.
	 *
	 * Reads the router, the item placement and the optional mootness hook
	 * through the engine's services bundle instead of copying them.
	 *
	 * @param FlowEngineServices $services The router, the placement and the mootness hook.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowEngineServices $services,
	) {
	}//end __construct()

	/**
	 * What a chosen transition fires: its step and the items on its input places.
	 *
	 * @param object                      $transition The chosen transition.
	 * @param FlowWalkPass|FlowStreamPass $pass       The pass.
	 *
	 * @return FlowHopPlan The plan.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function plan(object $transition, FlowWalkPass|FlowStreamPass $pass): FlowHopPlan {
		return new FlowHopPlan(
			transition: $transition,
			step: $this->services->router->stepFor(flow: $pass->flow, transitionName: $transition->getName()),
			itemsIn: $this->services->placement->itemsForTransition(transition: $transition, placeItems: $pass->placeItems)
		);
	}//end plan()

	/**
	 * Fire a hop on the workflow: both walks move the token and the items this way.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The fired hop; its pass holds the items produced.
	 *
	 * @return FlowHopAdvance The items, the items per place and the exits taken.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function advance(FlowWalkHop|FlowStreamHop $hop): FlowHopAdvance {
		$pass = $hop->pass;
		$transition = $hop->transition;
		$exits = $this->services->router->exitsOf(flow: $pass->flow, transition: $transition);
		$items = $this->services->router->resolveOutputTags(
			exits: $exits,
			items: $this->services->router->keepSucceededOffTheErrorBranch(exits: $exits, items: $pass->items)
		);
		$taken = $this->services->router->takenExits(exits: $exits, output: new FlowStepOutput(items: $items, context: $pass->context));
		$firing = (new ItemFiring(transition: $transition, items: $items, taken: $taken))->withBranches(branches: $this->branchesFrom(hop: $hop));
		$placeItems = $this->services->placement->advance(firing: $firing, placeItems: $pass->placeItems);
		$pass->workflow->apply(subject: $pass->subject, transitionName: $hop->name());
		$this->pruneUntakenExits(hop: $hop, taken: $taken);

		return new FlowHopAdvance(items: $items, placeItems: $placeItems, taken: $taken);
	}//end advance()

	/**
	 * The branch the items of this firing record on each merge they reach.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop.
	 *
	 * @return array<string, string> Target node id => branch.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	private function branchesFrom(FlowWalkHop|FlowStreamHop $hop): array {
		return (new FlowMergeNodes())->branchesInto(flow: $hop->pass->flow, fromNode: $hop->name());
	}//end branchesFrom()

	/**
	 * Withdraw the tokens a choice did not take, and say so.
	 *
	 * The withdrawal itself is the router's. What is added here is the report:
	 * a place cleared by a routing decision may be one a user-task node had
	 * already asked somebody from, and that node will now never fire from it,
	 * so its task is moot and must not stay in an inbox as actionable work.
	 * The Petri net raises no event for this; the engine is the only thing
	 * that sees the moment, so the engine reports it (design D-7).
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop   The hop that just fired.
	 * @param array<string>             $taken The output places the exit claimed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function pruneUntakenExits(FlowWalkHop|FlowStreamHop $hop, array $taken): void {
		$pass = $hop->pass;
		$transition = $hop->transition;
		$tos = array_map(static fn ($t): string => (string)$t, $transition->getTos());
		$pruned = array_values(array_diff($tos, $taken));

		$this->services->router->keepOnlyTakenExits(hop: $hop, taken: $taken);

		if ($pruned === []) {
			return;
		}

		$this->services->mootness?->placesPruned(
			context: $pass->context,
			pruning: new PlacesPruning(places: $pruned, byTransition: $transition->getName())
		);
	}//end pruneUntakenExits()
}//end class

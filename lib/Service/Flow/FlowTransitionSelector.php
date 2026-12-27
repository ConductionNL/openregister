<?php

/**
 * Chooses which enabled transition a walk fires, honouring edge conditions.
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
 * Picks the transition to fire among the enabled ones, for both walks.
 *
 * Moved out of FlowEngine, which both walks share it with, so the engine stays
 * under phpmd's method limit.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowTransitionSelector {
	/**
	 * Set up the selector.
	 *
	 * @param FlowEngineServices $services The engine services; their router knows the edge conditions.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowEngineServices $services,
	) {
	}//end __construct()

	/**
	 * Choose which enabled transition to fire, honouring edge conditions.
	 *
	 * Rules, in order:
	 *  - A conditioned edge whose condition holds wins, first by declaration
	 *    order — so a Switch's cases are tried top to bottom.
	 *  - An edge with no condition is the default/else. It is eligible, but a
	 *    matching conditioned sibling beats it, so it is only taken when no
	 *    condition matched.
	 *  - If nothing is eligible (every enabled transition is gated by a
	 *    condition that did not hold, with no default), null is returned and
	 *    the run ends at this choice point.
	 *
	 * Each candidate's condition is evaluated against the items on ITS input
	 * place — the data the branch would actually carry — not a single global
	 * list. Per-item routing (each item down a different branch) is a larger
	 * feature and is not attempted here; the condition uses the first item as
	 * the branch's representative.
	 *
	 * A join step with a token still upstream is not eligible yet
	 * ({@see FlowInclusiveJoin}).
	 *
	 * @param array<int, object>          $enabled The enabled transitions.
	 * @param FlowWalkPass|FlowStreamPass $pass    The pass.
	 *
	 * @return object|null The transition to fire, or null when none is eligible.
	 *
	 * @spec openspec/specs/flow-logic/spec.md
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function select(array $enabled, FlowWalkPass|FlowStreamPass $pass): ?object {
		$fallback = null;
		$enabled  = (new FlowInclusiveJoin())->ready(enabled: $enabled, flow: $pass->flow, workflow: $pass->workflow, subject: $pass->subject);

		foreach ($enabled as $transition) {
			$condition = $this->services->router->conditionReaching(flow: $pass->flow, nodeId: $transition->getName());

			if (empty($condition) === true) {
				// Remember the first default edge; keep looking for a match.
				$fallback = ($fallback ?? $transition);
				continue;
			}

			if ((new FlowExpression())->isTrue(logic: $condition, data: $this->conditionData(transition: $transition, pass: $pass)) === true) {
				return $transition;
			}
		}

		return $fallback;
	}//end select()

	/**
	 * The data a transition's condition reads: the first item on its input places.
	 *
	 * @param object                      $transition The candidate transition.
	 * @param FlowWalkPass|FlowStreamPass $pass       The pass.
	 *
	 * @return array<string, mixed> The expression data.
	 *
	 * @spec openspec/specs/flow-logic/spec.md
	 */
	private function conditionData(object $transition, FlowWalkPass|FlowStreamPass $pass): array {
		$items = $this->services->placement->itemsForTransition(transition: $transition, placeItems: $pass->placeItems);

		return (new FlowExpression())->documentFor(
			item: ($items[0] ?? []),
			options: new FlowExpressionDataOptions(itemCount: count($items), context: $pass->context)
		);
	}//end conditionData()
}//end class

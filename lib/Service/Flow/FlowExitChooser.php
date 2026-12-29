<?php

/**
 * The exit choice of the token router: which exits a fired step takes, from the
 * conditions its exits declare and the output tags its items carry.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Which exits a fired step takes, for {@see FlowTokenRouter}.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowExitChooser {

	/**
	 * Constructor.
	 *
	 * @param FlowExitPlaces $places Where a node's exits lead.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowExitPlaces $places,
	) {
	}//end __construct()

	/**
	 * The output places a firing reaches by its declared exits, as {@see takenExits()} documents.
	 *
	 * @param FlowNodeExits  $exits  The fired node within its flow, among its output places.
	 * @param FlowStepOutput $output What the step produced and the run-level metadata.
	 *
	 * @return array<string> The output places that receive the token.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function normalExitsTaken(FlowNodeExits $exits, FlowStepOutput $output): array {
		$items = $output->items;
		$data  = (new FlowExpression())->documentFor(
			item: ($items[0] ?? []),
			options: new FlowExpressionDataOptions(itemCount: count($items), context: $output->context)
		);
		return $this->exitsTaken(choice: new FlowExitChoice(exits: $exits, data: $data, tags: $this->routedTags(items: $items)));
	}//end normalExitsTaken()

	/**
	 * The output places a firing node's token reaches, as {@see takenExits()} documents.
	 *
	 * @param FlowExitChoice $choice The firing node, the expression data and the routed outputs.
	 *
	 * @return array<int, string> The output places this firing should mark.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function exitsTaken(FlowExitChoice $choice): array {
		$node = $this->places->stepFor(flow: $choice->exits->flow, transitionName: $choice->exits->nodeId);
		if (empty($node['exits'] ?? []) === true) {
			return $choice->exits->candidates;
		}

		// 🔴 THE STEP'S OWN ROUTING DECISION COUNTS. A routing node (the
		// `openregister.route` step) declares UNCONDITIONED exits and tags its
		// items with the output it matched — that tag IS the decision. Reading
		// only edge conditions here meant every routed firing fell through to
		// the first declared exit: the token took a branch by declaration
		// order while the node's log said it had routed the other way.
		// A conditioned exit that holds still wins (a Switch is unchanged);
		// among unconditioned exits, one an item is tagged for — by exit id or
		// by target place — beats the plain declaration-order else.
		return $this->chooseExit(choice: $choice, exits: $node['exits']);
	}//end exitsTaken()

	/**
	 * Try a node's exits in declaration order and return the places of the one taken.
	 *
	 * @param FlowExitChoice           $choice The firing node, the expression data and the routed outputs.
	 * @param array<int|string, mixed> $exits  The node's declared exits, in declaration order.
	 *
	 * @return array<string> The output places that receive the token.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function chooseExit(FlowExitChoice $choice, array $exits): array {
		foreach ($exits as $exit) {
			$targets = $this->heldTargets(choice: $choice, exit: $exit);
			if ($targets !== null) {
				return $targets;
			}
		}

		return $this->elseExit(unconditioned: $this->unconditionedExits(choice: $choice, exits: $exits), tags: $choice->tags);
	}//end chooseExit()

	/**
	 * The targets of a conditioned exit whose condition holds, or null.
	 *
	 * @param FlowExitChoice $choice The exits, the expression data and the tags.
	 * @param mixed          $exit   One declared exit.
	 *
	 * @return array<int, string>|null The exit's places, or null when it has none, no condition, or a false one.
	 */
	private function heldTargets(FlowExitChoice $choice, mixed $exit): ?array {
		$targets = $this->targetsOfExit(exits: $choice->exits, exit: $exit);
		$condition = null;
		if (empty($targets) === false) {
			$condition = $this->places->guardOf(exit: $exit);
		}

		if ($condition === null || (new FlowExpression())->isTrue(logic: $condition, data: $choice->data) === false) {
			return null;
		}

		return $targets;
	}//end heldTargets()

	/**
	 * The unconditioned exits that lead somewhere, with the keys an item may be tagged for.
	 *
	 * @param FlowExitChoice $choice The exits, the expression data and the tags.
	 * @param array          $exits  The node's declared exits.
	 *
	 * @return array<int, array{keys: array<int, string>, targets: array<int, string>}>
	 */
	private function unconditionedExits(FlowExitChoice $choice, array $exits): array {
		$unconditioned = [];
		foreach ($exits as $exit) {
			$targets = $this->targetsOfExit(exits: $choice->exits, exit: $exit);
			if (empty($targets) === false && $this->places->guardOf(exit: $exit) === null) {
				$unconditioned[] = ['keys' => array_merge([(string)($exit['id'] ?? '')], $targets), 'targets' => $targets];
			}
		}

		return $unconditioned;
	}//end unconditionedExits()

	/**
	 * The places of the exits taken when no condition held.
	 *
	 * Every exit the items are routed to is taken, so items tagged for two
	 * exits reach both; the declaration-order else is taken when no item is
	 * routed to any. A branching node is required to have one, so finding
	 * none here means the document got past the builder's guard and the token
	 * would vanish, so return nothing rather than silently broadcasting to every
	 * branch.
	 *
	 * @param array<int, array<string, array>> $unconditioned The unconditioned exits (`keys`, `targets`), in declaration order.
	 * @param array<string, bool>              $tags          The outputs the items are routed to, as keys.
	 *
	 * @return array<string> The output places that receive the token.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	private function elseExit(array $unconditioned, array $tags): array {
		$tagged = array_filter($unconditioned, fn (array $exit): bool => $this->exitIsTagged(keys: $exit['keys'], tags: $tags));
		if ($tagged === []) {
			return ($unconditioned[0]['targets'] ?? []);
		}

		return array_values(array_unique(array_merge(...array_column($tagged, 'targets'))));
	}//end elseExit()

	/**
	 * The output places one declared exit reaches; none for a malformed exit.
	 *
	 * @param FlowNodeExits $exits The firing node within its flow, among its candidate places.
	 * @param mixed         $exit  One declared exit.
	 *
	 * @return array<string> The places.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function targetsOfExit(FlowNodeExits $exits, mixed $exit): array {
		if (is_array($exit) === false) {
			return [];
		}

		return $this->places->placesForExit(exits: $exits, exitId: (string)($exit['id'] ?? ''));
	}//end targetsOfExit()

	/**
	 * The set of output tags the produced items carry, keyed for lookup.
	 *
	 * @param array<int, mixed> $items What the step produced.
	 *
	 * @return array<string, true> The tags.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function routedTags(array $items): array {
		$tags = [];
		foreach ($items as $item) {
			$tag = FlowItems::outputOf(member: (array)$item);
			if ($tag !== null) {
				$tags[$tag] = true;
			}
		}

		return $tags;
	}//end routedTags()

	/**
	 * Whether any produced item is routed to this exit, by id or by place.
	 *
	 * @param array<int, string>  $keys The exit id and its target places.
	 * @param array<string, bool> $tags The outputs the items are routed to, as keys.
	 *
	 * @return bool True when an item names the exit or one of its places.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 */
	private function exitIsTagged(array $keys, array $tags): bool {
		return array_intersect($keys, array_keys($tags)) !== [];
	}//end exitIsTagged()
}//end class

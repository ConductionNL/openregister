<?php

/**
 * Token routing for the OpenRegister flow engine.
 *
 * Split out of `FlowEngine`, which had grown past the class-length and
 * class-complexity thresholds once action nodes landed. The seam is the one the
 * code already had: every method here answers "where does the token go, and
 * which items go with it", and none of them touches the run lifecycle, the
 * trace, the error policy or any injected service — the group called nothing
 * but itself and `stepFor()`.
 *
 * Keeping it a collaborator rather than a bag of statics leaves it mockable in
 * an engine test and lets a future dialect override routing without reopening
 * the engine.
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
 * Decides which exit a token takes, and which items travel with it.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowTokenRouter {
	/**
	 * Finds a node by id, the exits it declares and the condition guarding the path into it.
	 *
	 * @var FlowNodeLookup
	 */
	private FlowNodeLookup $nodes;

	/**
	 * Constructor.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct() {
		$this->nodes = new FlowNodeLookup(graph: new FlowGraph());

	}//end __construct()

	/**
	 * Find the step configuration attached to a transition.
	 *
	 * A transition IS a node: `FlowDefinitionBuilder` names each transition
	 * after the action node it lowered, so the lookup is a node lookup by id.
	 * It used to search `edges[]`, because an edge was the transition and the
	 * step rode on it — see `or-flow-action-nodes` for why that inverted.
	 *
	 * @param array $flow The flow document.
	 * @param string $transitionName The transition name, which is a node id.
	 *
	 * @return array The step config, or an empty array when no node matches.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function stepFor(array $flow, string $transitionName): array {
		return $this->nodes->stepFor(flow: $flow, transitionName: $transitionName);
	}//end stepFor()

	/**
	 * The output places a firing node's token actually reaches.
	 *
	 * A token is unique and exclusive: a node may declare several exits, but
	 * exactly ONE of them is taken per firing. Exits are tried in declaration
	 * order — the first whose condition holds wins — and the exit that declares
	 * no condition is the else, taken when nothing matched.
	 *
	 * The else is not optional. `FlowDefinitionBuilder` refuses a branching node
	 * without one, because a token with nowhere to go does not error: the run
	 * simply stops, having reported no failure, which is indistinguishable from
	 * a flow that finished.
	 *
	 * Returns every output place unchanged for a node that does not branch,
	 * which is also how a genuine parallel split keeps working: it has no
	 * conditioned exits, so there is nothing to choose between.
	 *
	 * @param FlowNodeExits  $exits  The fired node within its flow, among its output places ({@see exitsOf()}).
	 * @param FlowStepOutput $output What the step produced and the run-level metadata.
	 *
	 * @return array<string> The output places that receive the token.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowErrorPolicy is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function takenExits(FlowNodeExits $exits, FlowStepOutput $output): array {
		if (FlowErrorPolicy::branches(step: $this->stepFor(flow: $exits->flow, transitionName: $exits->nodeId)) === true) {
			return $this->branchingExitsTaken(exits: $exits, output: $output);
		}

		return $this->normalExitsTaken(exits: $exits, output: $output);
	}//end takenExits()

	/**
	 * The places a firing of a step under `onError: "branch"` reaches.
	 *
	 * The `error` output is never a normal exit: it is taken exactly when an
	 * item is tagged for it, which only a failure does, and the normal exits
	 * are chosen from the other items alone. A failure that failed every item
	 * takes only the error output; one that failed some takes both.
	 *
	 * @param FlowNodeExits  $exits  The fired node within its flow, among its output places.
	 * @param FlowStepOutput $output What the step produced and the run-level metadata.
	 *
	 * @return array<string> The output places that receive the token.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function branchingExitsTaken(FlowNodeExits $exits, FlowStepOutput $output): array {
		$errorPlaces = $this->placesForExit(exits: $exits, exitId: FlowErrorPolicy::ERROR_EXIT);
		$rest        = self::itemsNotTaggedFor(items: $output->items, keys: array_merge([FlowErrorPolicy::ERROR_EXIT], $errorPlaces));
		$failed      = count($rest) !== count($output->items);

		$taken = [];
		if ($rest !== [] || $failed === false) {
			$taken = $this->normalExitsTaken(
				exits: self::withoutPlaces(exits: $exits, places: $errorPlaces),
				output: new FlowStepOutput(items: $rest, context: $output->context)
			);
		}

		if ($failed === true) {
			$taken = array_values(array_unique(array_merge($taken, $errorPlaces)));
		}

		return $taken;
	}//end branchingExitsTaken()

	/**
	 * The items not tagged for any of the given outputs, in order.
	 *
	 * @param array<mixed>       $items The step's output items.
	 * @param array<int, string> $keys  The output ids and places to leave out.
	 *
	 * @return list<mixed> The remaining items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function itemsNotTaggedFor(array $items, array $keys): array {
		$rest = [];
		foreach ($items as $item) {
			if (is_array($item) === false || in_array(FlowItems::outputOf(member: $item), $keys, true) === false) {
				$rest[] = $item;
			}
		}

		return $rest;
	}//end itemsNotTaggedFor()

	/**
	 * The same firing node with some of its output places left out.
	 *
	 * @param FlowNodeExits $exits  The fired node within its flow, among its output places.
	 * @param array<string> $places The places to leave out.
	 *
	 * @return FlowNodeExits The node among the remaining places.
	 */
	private static function withoutPlaces(FlowNodeExits $exits, array $places): FlowNodeExits {
		return new FlowNodeExits(
			flow: $exits->flow,
			nodeId: $exits->nodeId,
			candidates: array_values(array_diff($exits->candidates, $places))
		);
	}//end withoutPlaces()

	/**
	 * Under `onError: "branch"`, point the step's untagged items at its one normal place.
	 *
	 * Only after a failure tagged items for the `error` output; a plain
	 * successful firing is left as it is. An untagged item is broadcast to
	 * every place a firing takes. When a
	 * failure sends some items down the `error` output, the succeeded items
	 * would otherwise land on the error branch as well. With exactly one
	 * normal place they are tagged for it; with several (a parallel split)
	 * they are left untagged, as before.
	 *
	 * @param FlowNodeExits $exits The fired node within its flow, among its output places.
	 * @param array<mixed>  $items The step's output items.
	 *
	 * @return array<mixed> The items, the untagged ones pointed at the normal place when there is one.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowErrorPolicy is a stateless helper over its arguments; there is nothing to inject. FlowItems
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function keepSucceededOffTheErrorBranch(FlowNodeExits $exits, array $items): array {
		if (FlowErrorPolicy::branches(step: $this->stepFor(flow: $exits->flow, transitionName: $exits->nodeId)) === false) {
			return $items;
		}

		$tags = array_keys($this->routedTags(items: $items));
		if (in_array(FlowErrorPolicy::ERROR_EXIT, $tags, true) === false) {
			return $items;
		}

		$normal = self::withoutPlaces(
			exits: $exits,
			places: $this->placesForExit(exits: $exits, exitId: FlowErrorPolicy::ERROR_EXIT)
		)->candidates;
		if (count($normal) !== 1) {
			return $items;
		}

		return array_map(static fn (mixed $item): mixed => self::pointedAt(item: $item, place: $normal[0]), $items);
	}//end keepSucceededOffTheErrorBranch()

	/**
	 * An untagged item tagged for the given place; any other item unchanged.
	 *
	 * @param mixed  $item  One output item.
	 * @param string $place The place to point it at.
	 *
	 * @return mixed The item.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function pointedAt(mixed $item, string $place): mixed {
		if (is_array($item) === false || FlowItems::outputOf(member: $item) !== null) {
			return $item;
		}

		$item[FlowItems::OUTPUT] = $place;
		return $item;
	}//end pointedAt()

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
	private function normalExitsTaken(FlowNodeExits $exits, FlowStepOutput $output): array {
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
		$node = $this->stepFor(flow: $choice->exits->flow, transitionName: $choice->exits->nodeId);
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
	 * The firing node of a transition within its flow, among the transition's output places.
	 *
	 * @param array<string, mixed> $flow       The flow document.
	 * @param object               $transition The Symfony transition that fired.
	 *
	 * @return FlowNodeExits The node's exits.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function exitsOf(array $flow, object $transition): FlowNodeExits {
		$candidates = array_map(static fn ($t): string => (string)$t, $transition->getTos());
		return new FlowNodeExits(flow: $flow, nodeId: (string)$transition->getName(), candidates: $candidates);
	}//end exitsOf()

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
		$unconditioned = [];

		foreach ($exits as $exit) {
			$targets = $this->targetsOfExit(exits: $choice->exits, exit: $exit);
			if (empty($targets) === true) {
				continue;
			}

			$condition = $this->nodes->guardOf(exit: $exit);
			if ($condition === null) {
				$unconditioned[] = ['keys' => array_merge([(string)($exit['id'] ?? '')], $targets), 'targets' => $targets];
				continue;
			}

			if ((new FlowExpression())->isTrue(logic: $condition, data: $choice->data) === true) {
				return $targets;
			}
		}//end foreach

		return $this->elseExit(unconditioned: $unconditioned, tags: $choice->tags);
	}//end chooseExit()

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
	 * @spec openspec/changes/flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	private function elseExit(array $unconditioned, array $tags): array {
		$tagged = array_filter($unconditioned, fn (array $exit): bool => $this->exitIsTagged(keys: $exit['keys'], tags: $tags));
		if ($tagged === []) {
			return ($unconditioned[0]['targets'] ?? []);
		}

		return array_values(array_unique(array_merge(...array_column($tagged, 'targets'))));
	}//end elseExit()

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

		return $this->placesForExit(exits: $exits, exitId: (string)($exit['id'] ?? ''));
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
	private function routedTags(array $items): array {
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
	 * Resolve item output tags that name an EXIT into the exit's place.
	 *
	 * The two halves of per-item routing speak different vocabularies unless
	 * this runs: a routing node tags items with the exit id its rule named
	 * (`output: "no"`), while `FlowItemPlacement::itemsForOutput()` matches
	 * tags against PLACE names (`onRejected`). Left unresolved, every routed
	 * item was silently discarded when the token landed — the branch fired
	 * with zero items and the run persisted `items: []`, losing the seed and
	 * everything the earlier steps produced.
	 *
	 * A tag that already names one of the transition's places is left alone.
	 * A tag naming an exit with exactly one place becomes that place; one
	 * naming an exit with several places is removed, because the whole exit
	 * was taken and an untagged item is broadcast to every taken place. A tag
	 * naming neither is left as-is, keeping the existing drop semantics for a
	 * genuinely unroutable tag.
	 *
	 * @param FlowNodeExits     $exits The fired node within its flow, among its output places ({@see exitsOf()}).
	 * @param array<int, mixed> $items What the step produced.
	 *
	 * @return array<int, mixed> The items, exit-id tags resolved to places.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 */
	public function resolveOutputTags(FlowNodeExits $exits, array $items): array {
		return array_map(fn (mixed $item): mixed => $this->resolveItemTag(exits: $exits, item: $item), $items);
	}//end resolveOutputTags()

	/**
	 * Resolve one item's exit-id tag into a place; anything else passes through.
	 *
	 * @param FlowNodeExits $exits The firing node within its flow, among its candidate places.
	 * @param mixed         $item  One item.
	 *
	 * @return mixed The member, its tag resolved when it named an exit.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveItemTag(FlowNodeExits $exits, mixed $item): mixed {
		if (is_array($item) === false) {
			return $item;
		}

		$tag = FlowItems::outputOf(member: $item);
		if ($tag === null || in_array($tag, $exits->candidates, true) === true) {
			return $item;
		}

		return $this->retag(item: $item, places: $this->placesForExit(exits: $exits, exitId: $tag));
	}//end resolveItemTag()

	/**
	 * Point an item at the one place its exit reaches, or untag it for several.
	 *
	 * @param array<string, mixed> $item   The item.
	 * @param array<string>        $places The places its tagged exit reaches.
	 *
	 * @return array<string, mixed> The item.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 */
	private function retag(array $item, array $places): array {
		if (count($places) === 1) {
			$item[FlowItems::OUTPUT] = $places[0];
			return $item;
		}

		if (count($places) > 1) {
			unset($item[FlowItems::OUTPUT]);
		}

		return $item;
	}//end retag()

	/**
	 * The output places reached through one named exit.
	 *
	 * @param FlowNodeExits $exits  The node within its flow, among its candidate places.
	 * @param string        $exitId The exit id.
	 *
	 * @return array<int, string> The places, in edge order, without duplicates.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function placesForExit(FlowNodeExits $exits, string $exitId): array {
		return $this->nodes->placesForExit(exits: $exits, exitId: $exitId);
	}//end placesForExit()

	/**
	 * The condition guarding the path into a node, or null when it is a default.
	 *
	 * Used to pick between several ENABLED transitions. Exit selection itself
	 * happens in {@see self::takenExits()}, at the moment a node fires; this is
	 * the read from the other side, for a node deciding whether it is the one
	 * that should run.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 * @param string $nodeId The candidate node.
	 *
	 * @return array|null The guard, or null when the path is unconditional.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function conditionReaching(array $flow, string $nodeId): ?array {
		return $this->nodes->conditionReaching(flow: $flow, nodeId: $nodeId);
	}//end conditionReaching()

	/**
	 * Withdraw the tokens the taken exit did not claim.
	 *
	 * `Workflow::apply()` marks EVERY output place, which is correct for a
	 * parallel split and wrong for a choice — and the difference is invisible
	 * until the losing branch runs anyway, one iteration later, with no error.
	 * That is what a token being "unique and exclusive" rules out.
	 *
	 * A node with no conditioned exits takes every output, so a genuine split
	 * passes through here untouched.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop   The fired hop: its transition, and its pass's workflow and subject.
	 * @param array<string>             $taken The output places the exit claimed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function keepOnlyTakenExits(FlowWalkHop|FlowStreamHop $hop, array $taken): void {
		$tos = array_map(static fn ($t): string => (string)$t, $hop->transition->getTos());
		if (count($taken) !== count($tos)) {
			$pass = $hop->pass;
			$places = array_values(array_diff($tos, $taken));
			(new FlowTokenWithdrawal(workflow: $pass->workflow, subject: $pass->subject, places: $places))->apply();
		}
	}//end keepOnlyTakenExits()
}//end class

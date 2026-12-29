<?php

/**
 * Where a flow run's items sit, and where they go when a node fires.
 *
 * The second half of the split out of `FlowEngine`. `FlowTokenRouter` answers
 * "which exit does the token take"; this answers "which items are on which
 * place, and which of them travel". Keeping them apart is not only about the
 * complexity threshold: exit selection reads the DOCUMENT (nodes, exits, edge
 * conditions) while placement reads the MARKING, and the two were only ever
 * coupled through the taken-exit list they hand each other.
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
 * @spec openspec/specs/flow-per-item-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Symfony\Component\Workflow\Workflow;

/**
 * Holds the per-place item buffers and moves items as transitions fire.
 *
 * @spec openspec/specs/flow-per-item-routing/spec.md
 */
class FlowItemPlacement {
	/**
	 * Gather the items a transition reads: every input place's items, in the
	 * froms' declared order.
	 *
	 * For a normal step this is just its one input place. For a join it is the
	 * concatenation of every incoming branch's items — which is what a Merge
	 * node receives and then combines.
	 *
	 * @param object $transition The transition.
	 * @param array<string, array> $placeItems Items per place.
	 *
	 * @return array<int, mixed> The gathered input items.
	 *
	 * @spec openspec/specs/flow-logic/spec.md
	 */
	public function itemsForTransition(object $transition, array $placeItems): array {
		$items = [];
		foreach ($transition->getFroms() as $from) {
			foreach (($placeItems[(string)$from] ?? []) as $item) {
				$items[] = $item;
			}
		}

		return $items;
	}//end itemsForTransition()

	/**
	 * Seed the per-place item buffers from the current marking.
	 *
	 * Items belong to the PLACES a token sits on, not to the run globally: a
	 * parallel split hands each branch the items from the split point, and a
	 * join reads the items every incoming branch left on it. A single shared
	 * list cannot express either — the second branch to run would overwrite
	 * the first.
	 *
	 * Seeded from the CURRENT marking, which is what makes resume work: a fresh
	 * run's marking is the initial place, a resumed run's is wherever it
	 * suspended, and either way the stored items land on the place that holds
	 * the token.
	 *
	 * @param ItemSeed $seed The workflow, subject, seed items and stored per-place items.
	 *
	 * @return array<string, array> Items keyed by place.
	 *
	 * @spec openspec/specs/flow-merge/spec.md
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function seed(ItemSeed $seed): array {
		$placeItems = [];
		foreach (array_keys($seed->workflow->getMarking(subject: $seed->subject)->getPlaces()) as $place) {
			// PER-PLACE items persisted by the last commit win: a stream that
			// suspended holding two tokens resumes with each branch carrying
			// the items ITS branch produced. The same-list-to-every-place seed
			// below is kept for a run that predates the column (null), so an
			// in-flight run's behaviour across the upgrade is identical.
			$placeItems[(string)$place] = $seed->items;
			if ($seed->stored !== null && array_key_exists((string)$place, $seed->stored) === true) {
				$placeItems[(string)$place] = (array)$seed->stored[(string)$place];
			}
		}

		if ($placeItems === []) {
			$placeItems = self::initialPlaceItems(seed: $seed);
		}

		return $placeItems;
	}//end seed()

	/**
	 * The seed's items on each of the definition's initial places, for a run with no token marked yet.
	 *
	 * @param ItemSeed $seed The seed.
	 *
	 * @return array<string, array<mixed>> The items per place.
	 */
	private static function initialPlaceItems(ItemSeed $seed): array {
		$placeItems = [];
		foreach ($seed->workflow->getDefinition()->getInitialPlaces() as $place) {
			$placeItems[(string)$place] = $seed->items;
		}

		return $placeItems;
	}//end initialPlaceItems()

	/**
	 * The items per place a run starts with.
	 *
	 * Items belong to the PLACES a token sits on, not to the run globally. With
	 * a stream walk the buffers persisted by the last commit win, so each
	 * branch resumes with the items ITS branch produced.
	 *
	 * @param FlowRunStart $start    What the run starts from.
	 * @param Workflow     $workflow The workflow of the run.
	 *
	 * @return array<string, array> The items per place.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function seedRun(FlowRunStart $start, Workflow $workflow): array {
		return $this->seed(
			seed: new ItemSeed(
				workflow: $workflow,
				subject: $start->subject,
				items: $start->items,
				stored: $start->streams?->run()->getPlaceItems()
			)
		);
	}//end seedRun()

	/**
	 * Move a fired transition's items: onto its output places, off its inputs.
	 *
	 * Per-item routing (n8n's If/Switch) lives here. An item that names an output
	 * ({@see FlowItems::OUTPUT}, set by a routing node) goes only to the output
	 * place with that name; an item that names none is broadcast to every output,
	 * which is the ordinary behaviour and what a parallel split relies on. So a
	 * step whose items carry no output tag distributes exactly as before — this
	 * is additive, not a change to any existing flow. The tag is stripped as the
	 * item lands, so it never lingers to misroute a later step.
	 *
	 * Clearing the consumed inputs matters for a loop that re-enters the
	 * transition — it must read fresh items, not a stale copy left behind.
	 *
	 * A firing that produced NO items only clears its inputs. Writing empty
	 * lists to its outputs would erase items another branch has already placed
	 * on a place they share, which is openregister#2488 and is invisible in a
	 * run log — see the comment in the body.
	 *
	 * Items land on an output place by APPENDING to what is already there, so
	 * several steps converging on one node without a join (an OR-merge) each
	 * deliver their items instead of the last one overwriting the rest.
	 *
	 * @param ItemFiring           $firing     The transition, the items it produced and the exits it took.
	 * @param array<string, array> $placeItems The current per-place buffers.
	 *
	 * @return array<string, array> The updated buffers.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 * @spec openspec/specs/flow-merge/spec.md
	 */
	public function advance(ItemFiring $firing, array $placeItems): array {
		// A FIRING THAT PRODUCED NOTHING PLACES NOTHING AND DESTROYS NOTHING.
		//
		// Every node in a flow fires on every pass, and most of them fire with
		// no items — the familiar `in 0 out 0` heartbeat in a run log. Without
		// this guard each of those heartbeats still ran the loop below and
		// ASSIGNED an empty list to every one of its output places. A node that
		// shares an output place with a branch scheduled later in the same pass
		// therefore had its items erased before the consumer ever ran.
		//
		// Measured in hydra's sequencer (openregister#2488), twice:
		//
		//     built-gate     in 1 out 1   item tagged output: "build-blocked"
		//     verdict-gate   in 0 out 0   heartbeat, in ANOTHER branch
		//     build-blocked  in 0 out 0   nothing arrived
		//
		// The routing was correct in both cases — the emitted item carried the
		// right output tag, visible in the run log's own output envelope. The
		// loss was entirely here. And nothing reported it: the run said
		// `completed`, the routing node said `in 1 out 1`, and the starved
		// consumer said `completed` too, because a node with no items still
		// fires. The only trace anywhere was an `in 0` on a node nobody was
		// watching.
		//
		// The comment below justifies the unconditional write as keeping stale
		// items off a branch the token never reached. That reasoning is about
		// PLACING items, and there are none to place here — so skipping placement
		// cannot seed anything. The input places are still cleared, because
		// consuming them is what the firing did do.
		if ($firing->items !== []) {
			$placeItems = $this->land(firing: $firing, placeItems: $placeItems);
		}

		foreach ($firing->transition->getFroms() as $from) {
			unset($placeItems[(string)$from]);
		}

		return $placeItems;
	}//end advance()

	/**
	 * Land a firing's items on its output places: the taken exits receive
	 * them, every other output is cleared.
	 *
	 * @param ItemFiring           $firing     The firing; its items are not empty.
	 * @param array<string, array> $placeItems The current per-place buffers.
	 *
	 * @return array<string, array> The buffers with the outputs written.
	 *
	 * @spec openspec/specs/flow-merge/spec.md
	 */
	private function land(ItemFiring $firing, array $placeItems): array {
		foreach ($firing->transition->getTos() as $to) {
			// Only the taken exit receives items. Seeding a branch the token
			// never reaches would leave stale items for a later firing to pick
			// up as if they were fresh.
			if (in_array((string)$to, $firing->taken, true) === false) {
				unset($placeItems[(string)$to]);
				continue;
			}

			// APPEND, never assign. Several steps can converge on one node
			// without a declared join (an OR-merge): each firing adds a token to
			// the shared place, so the items must add up as well. Assigning
			// here let every predecessor that fired before the consumer
			// overwrite the previous one's items while the token count still
			// rose: 24 shard pages converged on one node and the consumer read
			// 3 of them, each run reporting `completed`. Items on a place are
			// always backed by an unconsumed token (a firing clears its input
			// places below), so what is already there is pending work, never a
			// stale copy.
			$placeItems[(string)$to] = array_merge(($placeItems[(string)$to] ?? []), $this->landing(firing: $firing, place: (string)$to));
		}

		return $placeItems;
	}//end land()

	/**
	 * The items that belong on one output place: those routed to it, plus the
	 * unrouted ones that go everywhere. The output tag is dropped on the way.
	 *
	 * @param array<int, array> $items The produced items.
	 * @param string $output The output place's name.
	 *
	 * @return array<int, array> The items for that output, tag removed.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function itemsForOutput(array $items, string $output): array {
		// A routing step tags an item with the NODE it is routing to, and a
		// node's input place is named after the node — so the tag and the place
		// name are normally the same string. The one exception is a declared
		// join, whose input places are `<node>#<edge>` so it can require a token
		// on each. Comparing the raw place name there would match nothing and
		// silently drop every routed item into an empty branch, which is the
		// failure mode this engine exists to refuse rather than produce.
		$target = self::nodeOfPlace(place: $output);

		$out = [];
		foreach ($items as $item) {
			$tag = FlowItems::outputOf(member: (array)$item);
			if ($tag !== null && $tag !== $target) {
				// Routed elsewhere: not this output's item.
				continue;
			}

			unset($item[FlowItems::OUTPUT]);
			$out[] = $item;
		}

		return $out;
	}//end itemsForOutput()

	/**
	 * The items a firing lands on one output place, each recording the branch
	 * it arrived over when the place belongs to a merge.
	 *
	 * @param ItemFiring $firing The firing.
	 * @param string     $place  The output place.
	 *
	 * @return array The items.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function landing(ItemFiring $firing, string $place): array {
		$branch = ($firing->branches[self::nodeOfPlace(place: $place)] ?? null);

		return array_map(
			static fn (array $item): array => FlowItems::onBranch(item: $item, branch: $branch),
			$this->itemsForOutput(items: $firing->items, output: $place)
		);
	}//end landing()

	/**
	 * The node a place belongs to: the place itself, or the part before `#` for a join's edge place.
	 *
	 * @param string $place The place name.
	 *
	 * @return string The node.
	 */
	private static function nodeOfPlace(string $place): string {
		$split = strpos($place, '#');
		if ($split !== false) {
			return substr($place, 0, $split);
		}

		return $place;
	}//end nodeOfPlace()

	/**
	 * The pinned output for a step, or null when it is not pinned.
	 *
	 * Pins are a map of step name to an item list. A run carries them in its
	 * `context` under `pins` (a test/authoring run supplies them without
	 * touching the stored flow); a flow may also carry a `pins` map of its own,
	 * used only as the fallback so a run's pins always win. A step whose name is
	 * absent from both is not pinned and runs normally.
	 *
	 * @param FlowWalkPass|FlowStreamPass $pass           The pass.
	 * @param string                      $transitionName The step's transition name.
	 *
	 * @return array<int, mixed>|null The pinned items, or null when not pinned.
	 *
	 * @spec openspec/specs/flow-pins/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function pinnedItems(FlowWalkPass|FlowStreamPass $pass, string $transitionName): ?array {
		$pins = (array)($pass->context['pins'] ?? ($pass->flow['pins'] ?? []));
		if (array_key_exists($transitionName, $pins) === false) {
			return null;
		}

		return FlowItems::normalise(value: $pins[$transitionName]);
	}//end pinnedItems()
}//end class

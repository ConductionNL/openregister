<?php

/**
 * When a node that rejoins branches may fire.
 *
 * A declared AND-join (`join: true`) waits for every incoming edge, which
 * deadlocks as soon as a routing step does not take one of the branches,
 * because the token of that branch is withdrawn.
 *
 * The join step (`openregister.join`) and every other node that two or more
 * edges lead to (a merge, {@see FlowMergeNodes}) sit on an ordinary shared
 * input place, so every arrival adds its items there, and fire only once no
 * token that can still reach them is left upstream: the inclusive (OR) join of
 * BPMN. A branch a routing step did not take holds no token and is not waited
 * for. A merge that declares `merge: "each"` fires once per arrival instead.
 *
 * "Upstream" is read from the Petri net itself: a marked place from which the
 * join's input place is reachable, and which is not itself reachable from the
 * join. The second half keeps a loop that runs back through the join from
 * making it wait on its own downstream tokens.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-sync-nodes-2/spec.md
 * @spec openspec/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\Workflow;

/**
 * Decides whether an enabled join step has to wait for tokens upstream.
 *
 * @spec openspec/specs/flow-sync-nodes-2/spec.md
 */
final class FlowInclusiveJoin {

	/**
	 * The node type that joins inclusively.
	 */
	public const NODE_TYPE = 'openregister.join';

	/**
	 * Reads the marking of one run's workflow.
	 *
	 * @param Workflow $workflow The run's workflow.
	 * @param object   $subject  The subject holding the marking.
	 */
	public function __construct(
		private readonly Workflow $workflow,
		private readonly object $subject
	) {
	}//end __construct()

	/**
	 * The enabled transitions that may fire now: every one except a join step
	 * that still has a token upstream.
	 *
	 * @param array<int, object> $enabled The enabled transitions.
	 * @param array              $flow    The flow document.
	 *
	 * @return array<int, object> The transitions that may fire, in their order.
	 *
	 * @spec openspec/specs/flow-sync-nodes-2/spec.md
	 */
	public function ready(array $enabled, array $flow): array {
		$joins = (new FlowMergeNodes())->waitingNodeIds(flow: $flow);
		if ($joins === []) {
			return $enabled;
		}

		$marked = array_map('strval', array_keys($this->workflow->getMarking(subject: $this->subject)->getPlaces()));
		$ready  = [];
		foreach ($enabled as $transition) {
			$isJoin = in_array((string)$transition->getName(), $joins, true);
			if ($isJoin === false || $this->waits(transition: $transition, marked: $marked) === false) {
				$ready[] = $transition;
			}
		}

		return $ready;
	}//end ready()

	/**
	 * Whether a token on another place can still reach this join.
	 *
	 * @param object             $transition The join's transition.
	 * @param array<int, string> $marked     The marked places.
	 *
	 * @return bool True when the join has to wait.
	 */
	private function waits(object $transition, array $marked): bool {
		$own        = array_map('strval', $transition->getFroms());
		$next       = $this->successors(definition: $this->workflow->getDefinition());
		$downstream = $this->reachable(from: array_map('strval', $transition->getTos()), next: $next);
		foreach ($marked as $place) {
			if (in_array($place, $own, true) === false && isset($downstream[$place]) === false
				&& $this->reachesJoin(place: $place, own: $own, next: $next) === true
			) {
				return true;
			}
		}

		return false;
	}//end waits()

	/**
	 * Whether a token on a place can still reach one of the join's own places.
	 *
	 * @param string                           $place The place holding the token.
	 * @param array<int, string>               $own   The join's own places.
	 * @param array<string, array<int,string>> $next  The successor places of every place.
	 *
	 * @return bool True when one of the join's own places is reachable.
	 */
	private function reachesJoin(string $place, array $own, array $next): bool {
		return array_intersect_key($this->reachable(from: [$place], next: $next), array_flip($own)) !== [];
	}//end reachesJoin()

	/**
	 * Place => the places one firing further, read from the transitions.
	 *
	 * @param Definition $definition The Petri net.
	 *
	 * @return array<string, array<int, string>> The successor places of every place.
	 */
	private function successors(Definition $definition): array {
		$next = [];
		foreach ($definition->getTransitions() as $transition) {
			foreach ($transition->getFroms() as $from) {
				foreach ($transition->getTos() as $to) {
					$next[(string)$from][] = (string)$to;
				}
			}
		}

		return $next;
	}//end successors()

	/**
	 * Every place reachable from the given places, the places themselves included.
	 *
	 * @param array<int, string>                $from The start places.
	 * @param array<string, array<int, string>> $next The successor places of every place.
	 *
	 * @return array<string, true> The reachable places, as a set.
	 */
	private function reachable(array $from, array $next): array {
		$seen  = [];
		$queue = $from;
		while ($queue !== []) {
			$place = (string)array_shift($queue);
			if (isset($seen[$place]) === true) {
				continue;
			}

			$seen[$place] = true;
			foreach (($next[$place] ?? []) as $successor) {
				$queue[] = $successor;
			}
		}

		return $seen;
	}//end reachable()
}//end class

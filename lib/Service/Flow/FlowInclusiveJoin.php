<?php

/**
 * When a join step that rejoins conditional branches may fire.
 *
 * Two edges arriving at one node are an OR-merge: the node fires once per
 * arrival, each time with the items that arrived. That is right for a step
 * that handles items one by one, and wrong for one that needs the whole set:
 * an aggregate, a collect or an anti-join after an OR-merge works on the first
 * branch's items alone. A declared AND-join (`join: true`) waits for every
 * incoming edge, which deadlocks as soon as a routing step does not take one
 * of the branches, because the token of that branch is withdrawn.
 *
 * The join step (`openregister.join`) sits on an ordinary shared input place,
 * so every arrival adds its items there, and fires only once no token that
 * can still reach it is left upstream: the inclusive (OR) join of BPMN. A
 * branch a routing step did not take holds no token and is not waited for.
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
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\Workflow;

/**
 * Decides whether an enabled join step has to wait for tokens upstream.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
final class FlowInclusiveJoin {

	/**
	 * The node type that joins inclusively.
	 */
	public const NODE_TYPE = 'openregister.join';

	/**
	 * The enabled transitions that may fire now: every one except a join step
	 * that still has a token upstream.
	 *
	 * @param array<int, object> $enabled  The enabled transitions.
	 * @param array              $flow     The flow document.
	 * @param Workflow           $workflow The run's workflow.
	 * @param object             $subject  The subject holding the marking.
	 *
	 * @return array<int, object> The transitions that may fire, in their order.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function ready(array $enabled, array $flow, Workflow $workflow, object $subject): array {
		$joins = $this->joinNodeIds(flow: $flow);
		if ($joins === []) {
			return $enabled;
		}

		$marked = array_map('strval', array_keys($workflow->getMarking(subject: $subject)->getPlaces()));
		$ready  = [];
		foreach ($enabled as $transition) {
			$isJoin = in_array((string)$transition->getName(), $joins, true);
			if ($isJoin === false || $this->waits(transition: $transition, definition: $workflow->getDefinition(), marked: $marked) === false) {
				$ready[] = $transition;
			}
		}

		return $ready;
	}//end ready()

	/**
	 * Whether a token on another place can still reach this join.
	 *
	 * @param object             $transition The join's transition.
	 * @param Definition         $definition The Petri net.
	 * @param array<int, string> $marked     The marked places.
	 *
	 * @return bool True when the join has to wait.
	 */
	private function waits(object $transition, Definition $definition, array $marked): bool {
		$own        = array_map('strval', $transition->getFroms());
		$next       = $this->successors(definition: $definition);
		$downstream = $this->reachable(from: array_map('strval', $transition->getTos()), next: $next);
		foreach ($marked as $place) {
			if (in_array($place, $own, true) === true || isset($downstream[$place]) === true) {
				continue;
			}

			if (array_intersect_key($this->reachable(from: [$place], next: $next), array_flip($own)) !== []) {
				return true;
			}
		}

		return false;
	}//end waits()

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

	/**
	 * The ids of the flow's join steps.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, string> The node ids.
	 */
	private function joinNodeIds(array $flow): array {
		$ids = [];
		foreach (($flow['nodes'] ?? []) as $node) {
			if (is_array($node) === true && (string)($node['type'] ?? '') === self::NODE_TYPE) {
				$ids[] = trim((string)($node['id'] ?? ''));
			}
		}

		return $ids;
	}//end joinNodeIds()
}//end class

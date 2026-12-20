<?php

/**
 * Node lookup for the OpenRegister flow engine.
 *
 * Finds a node of a flow document by id, the condition an exit declares, and
 * the condition guarding the path into a node. Split out of FlowTokenRouter:
 * this is the read side of routing, it chooses nothing.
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
 * Reads nodes, exits and path conditions out of a flow document.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowNodeLookup {
	/**
	 * Wire the edge endpoint reader.
	 *
	 * @param FlowGraph $graph Reads edge endpoints the one way the document defines them.
	 *                         ⚠️ FlowTokenRouter once read `to` AS A LIST AND `from` AS A
	 *                         SCALAR, IN THE SAME METHOD: `(string)["a"]` is `"Array"`, so no
	 *                         edge matched its source node and a token that fired had nowhere
	 *                         to go. Every endpoint goes through this one normaliser, so the
	 *                         two ends of an edge cannot drift apart again.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowGraph $graph,
	) {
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
		foreach (($flow['nodes'] ?? []) as $node) {
			if (is_array($node) === false) {
				continue;
			}

			if (trim((string)($node['id'] ?? '')) === $transitionName) {
				return $node;
			}
		}

		return [];
	}//end stepFor()

	/**
	 * The condition an exit declares, or null when it is an unconditioned default.
	 *
	 * @param array<string, mixed> $exit The declared exit.
	 *
	 * @return array|null The guard, or null for a default exit.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function guardOf(array $exit): ?array {
		$condition = ($exit['condition'] ?? null);
		if (is_array($condition) === false || $condition === []) {
			return null;
		}

		return $condition;
	}//end guardOf()

	/**
	 * The condition guarding the path into a node, or null when it is a default.
	 *
	 * Used to pick between several ENABLED transitions. Exit selection itself
	 * happens in {@see FlowTokenRouter::takenExits()}, at the moment a node fires; this is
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
		foreach (($flow['edges'] ?? []) as $edge) {
			if ($this->edgeReaches(edge: $edge, nodeId: $nodeId) === false) {
				continue;
			}

			// An unbranched edge is unconditional: the node it leaves has one
			// way out, so there is nothing to choose between.
			return $this->exitCondition(flow: $flow, edge: $edge);
		}//end foreach

		return null;
	}//end conditionReaching()

	/**
	 * Whether a well-formed edge leads into the given node.
	 *
	 * @param mixed  $edge   The edge.
	 * @param string $nodeId The node.
	 *
	 * @return bool True when the node is among the edge's targets.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function edgeReaches(mixed $edge, string $nodeId): bool {
		if (is_array($edge) === false) {
			return false;
		}

		$targets = $this->graph->normaliseEndpoints(value: ($edge['to'] ?? null));
		return in_array($nodeId, $targets, true);
	}//end edgeReaches()

	/**
	 * The condition an edge's named exit declares, or null when it is a default.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 * @param array<string, mixed> $edge The edge that reaches the node; its `fromExit` names the exit.
	 *
	 * @return array|null The guard, or null when the exit is the default.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function exitCondition(array $flow, array $edge): ?array {
		$exitId = trim((string)($edge['fromExit'] ?? ''));
		if ($exitId === '') {
			return null;
		}

		// The edge may leave several nodes at once, so the one that owns this
		// exit is the one that declares it — not simply "the source". Reading
		// `from` as a scalar named no node at all, which resolved to an empty
		// step, which made every guarded branch look unconditional: the token
		// took a path whose condition was false and the run looked fine.
		foreach ($this->graph->normaliseEndpoints(value: ($edge['from'] ?? null)) as $sourceId) {
			$exit = $this->declaredExit(source: $this->stepFor(flow: $flow, transitionName: $sourceId), exitId: $exitId);
			if ($exit !== null) {
				// An exit that exists but declares no condition is the default
				// branch — reported as unconditional so it becomes the fallback
				// rather than being treated as a failed match.
				return $this->guardOf(exit: $exit);
			}
		}

		// The edge names an exit the node does not declare. Treated as
		// unconditional rather than silently unreachable: a branch that can
		// never be taken is a flow that stops for no visible reason.
		return null;
	}//end exitCondition()

	/**
	 * The exit a node declares under the given id, or null when it has none.
	 *
	 * @param array<string, mixed> $source The node.
	 * @param string               $exitId The exit id.
	 *
	 * @return array<string, mixed>|null The exit.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function declaredExit(array $source, string $exitId): ?array {
		foreach (($source['exits'] ?? []) as $exit) {
			if (is_array($exit) === true && (string)($exit['id'] ?? '') === $exitId) {
				return $exit;
			}
		}

		return null;
	}//end declaredExit()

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
		$places = [];
		foreach (($exits->flow['edges'] ?? []) as $edge) {
			if ($this->edgeLeavesNode(edge: $edge, nodeId: $exits->nodeId) === false || trim((string)($edge['fromExit'] ?? '')) !== $exitId) {
				continue;
			}

			$places = array_merge($places, $this->targetsAmong(edge: $edge, candidates: $exits->candidates));
		}

		return array_values(array_unique($places));
	}//end placesForExit()

	/**
	 * Whether an edge leaves the given node; the caller matches the exit.
	 *
	 * @param mixed  $edge   One edge of the document.
	 * @param string $nodeId The node.
	 *
	 * @return bool True for a well-formed edge leaving that node.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function edgeLeavesNode(mixed $edge, string $nodeId): bool {
		if (is_array($edge) === false) {
			return false;
		}

		$from = $this->graph->normaliseEndpoints(value: ($edge['from'] ?? null));
		return in_array($nodeId, $from, true);
	}//end edgeLeavesNode()

	/**
	 * The edge's targets that are among the candidate places, in edge order.
	 *
	 * @param array<string, mixed> $edge       The edge.
	 * @param array<string>        $candidates The transition's output places.
	 *
	 * @return array<int, string> The targets.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function targetsAmong(array $edge, array $candidates): array {
		$places = [];
		foreach ($this->graph->normaliseEndpoints(value: ($edge['to'] ?? null)) as $target) {
			if (in_array($target, $candidates, true) === true) {
				$places[] = $target;
			}
		}

		return $places;
	}//end targetsAmong()
}//end class

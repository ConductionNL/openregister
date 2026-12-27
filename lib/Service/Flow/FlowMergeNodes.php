<?php

/**
 * The merge points of a flow document and how each one fires.
 *
 * A node that two or more edges lead to is a merge. By default it waits for
 * every branch that can still reach it and fires once with all their items
 * ({@see FlowInclusiveJoin}); `merge: "each"` on the node keeps the older
 * rule of firing once per arriving branch. A declared AND-join (`join: true`)
 * has a place per edge and is not a merge in this sense.
 *
 * Items that land on a merge record the branch they came from: the edge's
 * `branch` label, or the id of the node the edge leaves.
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
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Reads merge points, their firing rule and branch labels off a flow document.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
final class FlowMergeNodes {

	/**
	 * The node key that selects a merge's firing rule.
	 */
	public const MERGE_KEY = 'merge';

	/**
	 * Wait for every branch that can still arrive, then fire once (default).
	 */
	public const MERGE_ALL = 'all';

	/**
	 * Fire once per arriving branch (the rule before `flow-token-semantics`).
	 */
	public const MERGE_EACH = 'each';

	/**
	 * The edge key that names the branch an edge carries into a merge.
	 */
	public const BRANCH_KEY = 'branch';

	/**
	 * Graph helper for endpoint normalisation.
	 *
	 * @var FlowGraph
	 */
	private readonly FlowGraph $graph;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->graph = new FlowGraph();
	}//end __construct()

	/**
	 * The ids of the nodes that wait for every branch before they fire: the
	 * join step, and every merge that does not declare `merge: "each"`.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, string> The node ids.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function waitingNodeIds(array $flow): array {
		$ids = [];
		foreach ($this->nodes(flow: $flow) as $id => $node) {
			$isJoinStep = (string)($node['type'] ?? '') === FlowInclusiveJoin::NODE_TYPE;
			if ($isJoinStep === true || ($this->isMerge(flow: $flow, nodeId: $id) === true && $this->firesPerArrival(node: $node) === false)) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end waitingNodeIds()

	/**
	 * Whether two or more edges lead to this node's shared input place.
	 *
	 * @param array  $flow   The flow document.
	 * @param string $nodeId The node id.
	 *
	 * @return bool True for a merge.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function isMerge(array $flow, string $nodeId): bool {
		$node = ($this->nodes(flow: $flow)[$nodeId] ?? null);
		if ($node === null || $this->graph->isJoin(node: $node) === true) {
			return false;
		}

		return count($this->incomingEdges(flow: $flow, nodeId: $nodeId)) >= 2;
	}//end isMerge()

	/**
	 * The branch label of every edge that leaves `$fromNode` for a merge,
	 * keyed by the target node id.
	 *
	 * @param array  $flow     The flow document.
	 * @param string $fromNode The node the edges leave.
	 *
	 * @return array<string, string> Target node id => branch label.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function branchesInto(array $flow, string $fromNode): array {
		$branches = [];
		foreach ($this->edgesLeaving(flow: $flow, nodeId: $fromNode) as $edge) {
			$label = self::labelOf(edge: $edge, fromNode: $fromNode);
			foreach ($this->graph->normaliseEndpoints(value: ($edge['to'] ?? null)) as $target) {
				if ($this->receivesBranches(flow: $flow, nodeId: $target) === true) {
					$branches[$target] = $label;
				}
			}
		}

		return $branches;
	}//end branchesInto()

	/**
	 * An edge's branch label: its `branch`, or the node it leaves.
	 *
	 * @param array  $edge     The edge.
	 * @param string $fromNode The node it leaves.
	 *
	 * @return string The label.
	 */
	private static function labelOf(array $edge, string $fromNode): string {
		$label = trim((string)($edge[self::BRANCH_KEY] ?? ''));
		if ($label === '') {
			return $fromNode;
		}

		return $label;
	}//end labelOf()

	/**
	 * The edges that leave a node.
	 *
	 * @param array  $flow   The flow document.
	 * @param string $nodeId The node id.
	 *
	 * @return array<int, array> The edges.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function edgesLeaving(array $flow, string $nodeId): array {
		$edges = [];
		foreach (($flow['edges'] ?? []) as $edge) {
			if (is_array($edge) === true && in_array($nodeId, $this->graph->normaliseEndpoints(value: ($edge['from'] ?? null)), true) === true) {
				$edges[] = $edge;
			}
		}

		return $edges;
	}//end edgesLeaving()

	/**
	 * Whether a node records the branch its items came from: a merge, a
	 * declared AND-join, or a join step.
	 *
	 * @param array  $flow   The flow document.
	 * @param string $nodeId The node id.
	 *
	 * @return bool True when it does.
	 */
	private function receivesBranches(array $flow, string $nodeId): bool {
		$node = ($this->nodes(flow: $flow)[$nodeId] ?? null);
		if ($node === null) {
			return false;
		}

		return (string)($node['type'] ?? '') === FlowInclusiveJoin::NODE_TYPE
			|| count($this->incomingEdges(flow: $flow, nodeId: $nodeId)) >= 2;
	}//end receivesBranches()

	/**
	 * Whether a node keeps the per-arrival rule.
	 *
	 * @param array $node The node.
	 *
	 * @return bool True for `merge: "each"`.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function firesPerArrival(array $node): bool {
		return (string)($node[self::MERGE_KEY] ?? self::MERGE_ALL) === self::MERGE_EACH;
	}//end firesPerArrival()

	/**
	 * The edges that lead to a node.
	 *
	 * @param array  $flow   The flow document.
	 * @param string $nodeId The node id.
	 *
	 * @return array<int, array> The edges.
	 */
	private function incomingEdges(array $flow, string $nodeId): array {
		$edges = [];
		foreach (($flow['edges'] ?? []) as $edge) {
			if (is_array($edge) === true && in_array($nodeId, $this->graph->normaliseEndpoints(value: ($edge['to'] ?? null)), true) === true) {
				$edges[] = $edge;
			}
		}

		return $edges;
	}//end incomingEdges()

	/**
	 * The flow's nodes by id.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<string, array> The nodes.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function nodes(array $flow): array {
		$nodes = [];
		foreach (($flow['nodes'] ?? []) as $node) {
			if (is_array($node) === true && trim((string)($node['id'] ?? '')) !== '') {
				$nodes[trim((string)$node['id'])] = $node;
			}
		}

		return $nodes;
	}//end nodes()
}//end class

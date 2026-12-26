<?php

/**
 * Merges that fire once per arriving branch (`merge: "each"`).
 *
 * The older rule, kept per node for flows that rely on it: the preflight
 * warning for a step that reads its whole input after such a merge
 * ({@see FlowMergeNodes}). Stored flows are pinned to it by
 * {@see \OCA\OpenRegister\Repair\PinPerArrivalMerges}.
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
 * Finds and warns about per-arrival merges.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
final class FlowPerArrivalMerges {

	/**
	 * Steps that read their whole input as one set, so a per-arrival merge in
	 * front of them hands them part of it.
	 */
	public const STREAM_CONSUMERS = ['openregister.aggregate', 'openregister.anti-join', 'openregister.collect'];

	/**
	 * The preflight warning: the consuming step, then the merge.
	 */
	private const WARNING = 'Step "%1$s" reads its whole input as one set, but merge "%2$s" before it fires once per arriving branch '
		. '(merge: "each"), so it runs once per branch with that branch\'s items. Remove merge: "each" from "%2$s" to wait for every branch.';


	/**
	 * The merge points of a flow.
	 *
	 * @var FlowMergeNodes
	 */
	private readonly FlowMergeNodes $merges;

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
		$this->merges = new FlowMergeNodes();
		$this->graph  = new FlowGraph();
	}//end __construct()

	/**
	 * The ids of merges that fire per arrival (`merge: "each"`) and have a
	 * stream-consuming step after them, with that step: each pair is a step
	 * that sees one branch's items at a time.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, array{merge: string, consumer: string}> The pairs.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function perArrivalConsumers(array $flow): array {
		$nodes = $this->merges->nodes(flow: $flow);
		$pairs = [];
		foreach ($this->perArrivalMergeIds(flow: $flow) as $id) {
			foreach ($this->downstreamUntilWait(flow: $flow, from: $id) as $reached) {
				if (in_array((string)($nodes[$reached]['type'] ?? ''), self::STREAM_CONSUMERS, true) === true) {
					$pairs[] = ['merge' => $id, 'consumer' => $reached];
				}
			}
		}

		return $pairs;
	}//end perArrivalConsumers()

	/**
	 * One preflight warning per step that reads its whole input as one set
	 * after a merge that fires once per arriving branch.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, array<string, string>> The warnings.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function perArrivalWarnings(array $flow): array {
		return array_map(
			static fn (array $pair): array => [
				'type' => '',
				'app' => '',
				'step' => $pair['consumer'],
				'reason' => FlowNodePreflight::REASON_PER_ARRIVAL_MERGE,
				'detail' => sprintf(self::WARNING, $pair['consumer'], $pair['merge']),
			],
			$this->perArrivalConsumers(flow: $flow)
		);
	}//end perArrivalWarnings()

	/**
	 * The ids of the merges that declare `merge: "each"`.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, string> The node ids.
	 */
	private function perArrivalMergeIds(array $flow): array {
		$ids = [];
		foreach ($this->merges->nodes(flow: $flow) as $id => $node) {
			if ($this->merges->firesPerArrival(node: $node) === true && $this->merges->isMerge(flow: $flow, nodeId: $id) === true) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end perArrivalMergeIds()

	/**
	 * The nodes reachable from a node, its own successors included, not
	 * walking past a node that waits for its branches (which ends the
	 * per-arrival stretch).
	 *
	 * @param array  $flow The flow document.
	 * @param string $from The node id.
	 *
	 * @return array<int, string> The reached node ids.
	 */
	private function downstreamUntilWait(array $flow, string $from): array {
		$next  = $this->successorsBeforeWait(flow: $flow);
		$seen  = [$from => false];
		$queue = ($next[$from] ?? []);
		while ($queue !== []) {
			$id = (string)array_shift($queue);
			if (isset($seen[$id]) === false) {
				$seen[$id] = true;
				$queue     = array_merge($queue, ($next[$id] ?? []));
			}
		}

		return array_keys(array_filter($seen));
	}//end downstreamUntilWait()

	/**
	 * Every node's successors, none for a node that waits for its branches
	 * (which ends a per-arrival stretch).
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<string, array<int, string>> Node id => successor ids.
	 */
	private function successorsBeforeWait(array $flow): array {
		$waiting = array_flip($this->merges->waitingNodeIds(flow: $flow));
		$next    = [];
		foreach (array_keys($this->merges->nodes(flow: $flow)) as $id) {
			if (isset($waiting[$id]) === false) {
				$next[$id] = $this->successors(flow: $flow, nodeId: (string)$id);
			}
		}

		return $next;
	}//end successorsBeforeWait()

	/**
	 * The node ids one edge further.
	 *
	 * @param array  $flow   The flow document.
	 * @param string $nodeId The node id.
	 *
	 * @return array<int, string> The successors.
	 */
	private function successors(array $flow, string $nodeId): array {
		$next = [];
		foreach ($this->merges->edgesLeaving(flow: $flow, nodeId: $nodeId) as $edge) {
			$next = array_merge($next, $this->graph->normaliseEndpoints(value: ($edge['to'] ?? null)));
		}

		return $next;
	}//end successors()
}//end class

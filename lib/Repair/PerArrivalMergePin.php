<?php

/**
 * PerArrivalMergePin: the stored-flow rewrite behind PinPerArrivalMerges.
 *
 * Reads a stored flow's nodes and edges the way the engine does: a node that
 * two or more edges lead to is a merge, unless it declares `join: true` (an
 * AND-join with a place per edge) or is the join step, which always waits.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

/**
 * Writes `merge: "each"` on the merges of one stored flow.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
final class PerArrivalMergePin {

	/**
	 * The join step's type, which always waits for every branch.
	 */
	private const JOIN_STEP = 'openregister.join';

	/**
	 * The flow's nodes with `merge: "each"` written on every merge that does
	 * not say how it fires, or null when there is none.
	 *
	 * @param array $nodes The stored nodes.
	 * @param array $edges The stored edges.
	 *
	 * @return array|null The rewritten nodes, or null when nothing changes.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function pinned(array $nodes, array $edges): ?array {
		$incoming = self::incomingCounts(edges: $edges);
		$changed  = false;
		foreach ($nodes as $index => $node) {
			if (self::unpinnedMerge(node: $node, incoming: $incoming) === true) {
				$nodes[$index]['merge'] = 'each';
				$changed = true;
			}
		}

		if ($changed === false) {
			return null;
		}

		return $nodes;
	}//end pinned()

	/**
	 * Whether a node is a merge that does not say how it fires.
	 *
	 * @param mixed              $node     The node entry.
	 * @param array<string, int> $incoming Node id => edges leading to it.
	 *
	 * @return bool True when it gets pinned.
	 */
	private static function unpinnedMerge(mixed $node, array $incoming): bool {
		if (is_array($node) === false || array_key_exists('merge', $node) === true || ($node['join'] ?? false) === true) {
			return false;
		}

		$id = trim((string)($node['id'] ?? ''));

		return (string)($node['type'] ?? '') !== self::JOIN_STEP && ($incoming[$id] ?? 0) >= 2;
	}//end unpinnedMerge()

	/**
	 * How many edges lead to each node; an edge may name several targets.
	 *
	 * @param array $edges The stored edges.
	 *
	 * @return array<string, int> Node id => edges.
	 */
	private static function incomingCounts(array $edges): array {
		$counts = [];
		foreach ($edges as $edge) {
			if (is_array($edge) === false) {
				continue;
			}

			foreach (array_unique(array_map(static fn (mixed $target): string => trim((string)$target), (array)($edge['to'] ?? []))) as $target) {
				$counts[$target] = (($counts[$target] ?? 0) + 1);
			}
		}

		return $counts;
	}//end incomingCounts()
}//end class

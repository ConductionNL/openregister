<?php

/**
 * Edge-level conditions, which no router reads.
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
 * @spec openspec/specs/flow-preflight/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Finds the edges that carry a `condition` of their own.
 *
 * The router takes a branch from the conditions on a NODE's `exits[]`, which
 * an edge references by `fromExit`; a `condition` written directly on an edge
 * is accepted by the importer and read by nothing, so a wrong-shaped flow
 * saved clean and silently misrouted (a COMPLETE case took the incomplete
 * branch, #3287). A warning, not a refusal: a BPMN import carries sequence-flow
 * conditions on its edges for the round trip, and the author still has to
 * move them onto exits.
 *
 * @spec openspec/specs/flow-preflight/spec.md
 */
final class FlowEdgeConditions {

	/**
	 * The detail of the warning; %1$s is the edge, %2$s its source node.
	 *
	 * @var string
	 */
	public const DETAIL = 'edge "%1$s" carries a condition, which no router reads: the branch is chosen by the '
		. 'conditions on node "%2$s"\'s exits. Move the condition onto an exit of "%2$s" and point the edge at it '
		. 'with fromExit.';

	/**
	 * One warning per edge with a non-empty `condition`.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return array<int, array<string, string>> The warnings.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	public function findings(array $flow): array {
		$findings = [];
		foreach ((array)($flow['edges'] ?? []) as $index => $edge) {
			if (is_array($edge) === false || self::isEmpty(condition: ($edge['condition'] ?? null)) === true) {
				continue;
			}

			$findings[] = self::finding(edge: $edge, index: (string)$index);
		}

		return $findings;
	}//end findings()

	/**
	 * The finding for one edge whose condition is not read.
	 *
	 * @param array<string, mixed> $edge  The edge.
	 * @param string               $index Its position, the id when it has none.
	 *
	 * @return array{type: string, app: string, step: string, reason: string, detail: string} The finding.
	 */
	private static function finding(array $edge, string $index): array {
		$edgeId = trim((string)($edge['id'] ?? ''));
		if ($edgeId === '') {
			$edgeId = $index;
		}

		$from = implode(', ', array_map(static fn (mixed $end): string => trim((string)$end), (array)($edge['from'] ?? [])));
		return [
			'type' => '',
			'app' => '',
			'step' => $edgeId,
			'reason' => FlowNodePreflight::REASON_EDGE_CONDITION_UNREAD,
			'detail' => sprintf(self::DETAIL, $edgeId, $from),
		];
	}//end finding()

	/**
	 * Whether a condition is absent: null, an empty string or an empty array.
	 *
	 * @param mixed $condition The edge's condition.
	 *
	 * @return bool True when there is nothing to warn about.
	 */
	private static function isEmpty(mixed $condition): bool {
		if (is_string($condition) === true) {
			return trim($condition) === '';
		}

		return ($condition === null || $condition === []);
	}//end isEmpty()
}//end class

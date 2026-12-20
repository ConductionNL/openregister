<?php

/**
 * Whether a piece of object data is shaped like a flow document.
 *
 * Split out of FlowNodePreflight, which asks it before inspecting a document.
 * The signature is a graph: a list of nodes carrying ids, and a list of edges
 * carrying endpoints. Anything looser would start judging objects that merely
 * happen to own a `nodes` key.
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
 * Recognises a flow document by its graph shape.
 *
 * @spec openspec/specs/flow-preflight/spec.md
 */
final class FlowDocumentShape {
	/**
	 * Whether the data describes a flow graph: nodes with ids, edges with both endpoints.
	 *
	 * @param array $data The object's data.
	 *
	 * @return boolean True when the data describes a flow graph.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	public function isFlow(array $data): bool {
		$nodes = ($data['nodes'] ?? null);
		$edges = ($data['edges'] ?? null);
		if (is_array($nodes) === false || is_array($edges) === false) {
			return false;
		}

		return ($this->nodesLookRight(nodes: $nodes) === true && $this->edgesLookRight(edges: $edges) === true);
	}//end isFlow()

	/**
	 * Whether a `nodes` list is non-empty and every entry a record carrying an id.
	 *
	 * @param array $nodes The candidate node list.
	 *
	 * @return boolean True when it is.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function nodesLookRight(array $nodes): bool {
		if ($nodes === []) {
			return false;
		}

		foreach ($nodes as $node) {
			if (is_array($node) === false || isset($node['id']) === false) {
				return false;
			}
		}

		return true;
	}//end nodesLookRight()

	/**
	 * Whether an `edges` list is non-empty and every entry carries both endpoints.
	 *
	 * @param array $edges The candidate edge list.
	 *
	 * @return boolean True when it is.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function edgesLookRight(array $edges): bool {
		if ($edges === []) {
			return false;
		}

		foreach ($edges as $edge) {
			if ($this->edgeLooksRight(edge: $edge) === false) {
				return false;
			}
		}

		return true;
	}//end edgesLookRight()

	/**
	 * Whether one `edges` entry is a record carrying both endpoints.
	 *
	 * Either spelling is accepted — `from`/`to` is this engine's, `source`/
	 * `target` is what most graph editors emit.
	 *
	 * @param mixed $edge The candidate edge.
	 *
	 * @return boolean True when it does.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function edgeLooksRight(mixed $edge): bool {
		if (is_array($edge) === false) {
			return false;
		}

		$hasFrom = (isset($edge['from']) === true || isset($edge['source']) === true);
		$hasTo = (isset($edge['to']) === true || isset($edge['target']) === true);

		return ($hasFrom === true && $hasTo === true);
	}//end edgeLooksRight()
}//end class

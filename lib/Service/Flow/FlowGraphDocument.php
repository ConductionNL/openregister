<?php

/**
 * Flow graph document
 *
 * A flow's graph as a document (nodes and edges), whether a document holds a
 * typed step, and the signature that changes exactly when the flow's
 * definition changes. Pure functions over a flow, split out of FlowService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Flow
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * Reads a flow's graph as a document.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowGraphDocument {
	/**
	 * A flow's graph as a document.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{nodes: array, edges: array}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public static function of(Flow $flow): array {
		return ['nodes' => ($flow->getNodes() ?? []), 'edges' => ($flow->getEdges() ?? [])];
	}//end of()

	/**
	 * Whether a document holds any typed step, on its nodes or its edges.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public static function hasSteps(array $document): bool {
		foreach (['nodes', 'edges'] as $list) {
			foreach ((array)($document[$list] ?? []) as $entry) {
				if (is_array($entry) === true && trim((string)($entry['type'] ?? '')) !== '') {
					return true;
				}
			}
		}

		return false;
	}//end hasSteps()

	/**
	 * A value that changes exactly when the flow's definition changes.
	 *
	 * Compared, not stored. Only the four keys that make up the graph are
	 * included — the same four `FlowDefinitionPin` pins — so that metadata
	 * edits do not read as definition edits.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return string The signature.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public static function signature(Flow $flow): string {
		return (string)json_encode([
			'nodes' => ($flow->getNodes() ?? []),
			'edges' => ($flow->getEdges() ?? []),
			'limits' => ($flow->getLimits() ?? []),
			'executionMode' => (string)($flow->getExecutionMode() ?? Flow::MODE_ASYNC),
		]);
	}//end signature()
}//end class

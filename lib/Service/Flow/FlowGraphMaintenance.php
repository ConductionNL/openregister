<?php
/**
 * FlowGraphMaintenance: the flow engine's maintenance port over every stored flow's graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowGraphMaintenanceInterface;

/**
 * Reads stored flows as plain graphs and writes back one flow's nodes, so a repair step never names the flow mapper.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
final class FlowGraphMaintenance implements FlowGraphMaintenanceInterface {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $flows The flow mapper.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
	) {
	}//end __construct()

	/**
	 * One page of stored flows, as their graphs.
	 *
	 * @param int $limit  The flows per page.
	 * @param int $offset The first flow.
	 *
	 * @return array<int, array{uuid: string, nodes: array, edges: array}> The graphs.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	#[\Override]
	public function graphs(int $limit, int $offset): array {
		$flows = $this->flows->findAllFlows(query: new ListQuery(limit: $limit, offset: $offset));

		return array_values(array_map(static fn (Flow $flow): array => self::graph(flow: $flow), $flows));
	}//end graphs()

	/**
	 * Replace the nodes of the stored flow with this uuid.
	 *
	 * @param string $uuid  The flow uuid.
	 * @param array  $nodes The new nodes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	#[\Override]
	public function replaceNodes(string $uuid, array $nodes): void {
		$flow = $this->flows->findByUuid(uuid: $uuid);
		$flow->setNodes($nodes);
		$this->flows->update($flow);
	}//end replaceNodes()

	/**
	 * A flow's graph.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{uuid: string, nodes: array, edges: array} The graph.
	 */
	private static function graph(Flow $flow): array {
		return [
			'uuid'  => (string) $flow->getUuid(),
			'nodes' => ($flow->getNodes() ?? []),
			'edges' => ($flow->getEdges() ?? []),
		];
	}//end graph()
}//end class

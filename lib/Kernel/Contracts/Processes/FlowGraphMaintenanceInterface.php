<?php
/**
 * FlowGraphMaintenanceInterface: maintenance across every stored flow's graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Pages the stored flows of every organisation and replaces one flow's nodes, for a repair step.
 *
 * Not scoped to a caller: an upgrade runs without a session and must see every flow. Only maintenance code (repair
 * steps) may use it; a request uses FlowDefinitionsInterface, which is scoped to the caller's organisation.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
interface FlowGraphMaintenanceInterface {

	/**
	 * One page of stored flows, as their graphs, in storage order.
	 *
	 * @param int $limit  The flows per page.
	 * @param int $offset The first flow.
	 *
	 * @return array<int, array{uuid: string, nodes: array, edges: array}> The graphs.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function graphs(int $limit, int $offset): array;

	/**
	 * Replace the nodes of the stored flow with this uuid.
	 *
	 * @param string $uuid  The flow uuid.
	 * @param array  $nodes The new nodes.
	 *
	 * @return void
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such flow.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function replaceNodes(string $uuid, array $nodes): void;
}//end interface

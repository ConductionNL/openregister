<?php

/**
 * The steps that combine the items a run carries: aggregate, then the joins.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\FlowNodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\FlowNodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateNodeInterface;

/**
 * The steps that combine the items a run carries: aggregate, then the joins.
 *
 * Split out of ItemListFlowNodes (unit interfacing: its constructor took six parameters).
 *
 * Listed in registration order.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class ItemCombineFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param AggregateNodeInterface $aggregate The built-in "Aggregate" node.
	 * @param JoinFlowNodes          $joins     The anti-join and join nodes.
	 */
	public function __construct(
		private AggregateNodeInterface $aggregate,
		private JoinFlowNodes $joins,
	) {
	}//end __construct()

	/**
	 * The nodes, in registration order.
	 *
	 * @return list<IFlowNode>
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function nodes(): array {
		return [$this->aggregate, ...$this->joins->nodes()];
	}//end nodes()
}//end class

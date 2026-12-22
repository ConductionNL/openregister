<?php

/**
 * The steps that split and narrow the list of items a run carries.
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
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CollectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExplodeNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FilterNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNodeInterface;

/**
 * The steps that split and narrow the list of items a run carries.
 *
 * Listed in registration order.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class ItemListFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param ExplodeNodeInterface   $explode   The built-in "Explode" node.
	 * @param FilterNodeInterface    $filter    The built-in "Filter" node.
	 * @param AggregateNodeInterface $aggregate The built-in "Aggregate" node.
	 * @param AntiJoinNodeInterface  $antiJoin  The built-in "Anti-join" node.
	 * @param JoinNodeInterface      $join      The built-in "Join" node.
	 * @param CollectNodeInterface   $collect   The built-in "Collect" node.
	 */
	public function __construct(
		private ExplodeNodeInterface $explode,
		private FilterNodeInterface $filter,
		private AggregateNodeInterface $aggregate,
		private AntiJoinNodeInterface $antiJoin,
		private JoinNodeInterface $join,
		private CollectNodeInterface $collect,
	) {
	}//end __construct()

	/**
	 * The nodes, in the order they register.
	 *
	 * @return list<IFlowNode> The nodes.
	 */
	public function nodes(): array {
		return [
			$this->explode,
			$this->filter,
			$this->aggregate,
			$this->antiJoin,
			$this->join,
			$this->collect,
		];

	}//end nodes()
}//end class

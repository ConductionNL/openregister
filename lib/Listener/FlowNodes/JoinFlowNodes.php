<?php

/**
 * The steps that join the items a run carries with another list.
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
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNodeInterface;

/**
 * The steps that join the items a run carries with another list.
 *
 * Listed in registration order.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class JoinFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param AntiJoinNodeInterface $antiJoin The built-in "Anti-join" node.
	 * @param JoinNodeInterface     $join     The built-in "Join" node.
	 */
	public function __construct(
		private AntiJoinNodeInterface $antiJoin,
		private JoinNodeInterface $join,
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
		return [$this->antiJoin, $this->join];
	}//end nodes()
}//end class

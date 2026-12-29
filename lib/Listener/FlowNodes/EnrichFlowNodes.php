<?php

/**
 * The steps that add more data to a run: extend its references and read an entity's state.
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
use OCA\OpenRegister\Service\Flow\Nodes\EntityReadNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNodeInterface;

/**
 * The steps that add more data to a run: extend its references and read an entity's state.
 *
 * Split out of ObjectLookupFlowNodes (unit interfacing: its constructor took five parameters).
 *
 * Listed in registration order.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class EnrichFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param ExtendInputNodeInterface $extendInput The built-in "Extend references" node.
	 * @param EntityReadNodeInterface  $entityRead  The built-in "Read entity state" node.
	 */
	public function __construct(
		private ExtendInputNodeInterface $extendInput,
		private EntityReadNodeInterface $entityRead,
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
		return [$this->extendInput, $this->entityRead];
	}//end nodes()
}//end class

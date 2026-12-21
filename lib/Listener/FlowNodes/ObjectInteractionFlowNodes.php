<?php

/**
 * The steps that add notes and followers to objects.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\FlowNodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNodeInterface;

/**
 * The steps that add notes and followers to objects.
 *
 * Listed in registration order.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final readonly class ObjectInteractionFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param ObjectNoteNodeInterface   $objectNote   The built-in "Add a note" node.
	 * @param ObjectFollowNodeInterface $objectFollow The built-in "Follow an object" node.
	 */
	public function __construct(
		private ObjectNoteNodeInterface $objectNote,
		private ObjectFollowNodeInterface $objectFollow,
	) {
	}//end __construct()

	/**
	 * The nodes, in the order they register.
	 *
	 * @return list<IFlowNode> The nodes.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function nodes(): array {
		return [
			$this->objectNote,
			$this->objectFollow,
		];
	}//end nodes()
}//end class

<?php

/**
 * TriggerScheduleNodeInterface: the TriggerScheduleNode as the flow node registration listener reaches it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;

/**
 * The TriggerScheduleNode node, typed for callers outside the Service component.
 *
 * The flow node registration listener hands it to {@see \OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::registerNode()},
 * which takes an IFlowNode. {@see \OCA\OpenRegister\Service\Flow\FlowTriggerValidator} also asks it
 * to validate a disabled flow's trigger, where an empty `runAs` is accepted.
 */
interface TriggerScheduleNodeInterface extends IFlowNode {
	/**
	 * Refuse the config of a schedule trigger on a disabled flow.
	 *
	 * As {@see IFlowNode::validateConfig()}, but an empty `runAs` is accepted:
	 * a disabled flow never fires, and enabling it validates in full.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the config is refused.
	 */
	public function validateConfigWhileDisabled(array $config): void;
}//end interface

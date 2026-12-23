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


/**
 * The TriggerScheduleNode node, typed for callers outside the Service component.
 *
 * The flow node registration listener hands it to {@see \OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::registerNode()},
 * which takes an IFlowNode. {@see \OCA\OpenRegister\Service\Flow\FlowTriggerValidator} also asks it
 * to validate a disabled flow's trigger, where an empty `runAs` is accepted.
 */
interface TriggerScheduleNodeInterface extends TriggerWhileDisabledInterface {
}//end interface

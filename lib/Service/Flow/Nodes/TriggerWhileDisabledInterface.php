<?php

/**
 * TriggerWhileDisabledInterface: a trigger whose acting identity may stay empty while its flow is switched off.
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
 * A trigger that a disabled flow may carry without a `runAs`.
 *
 * A flow shipped in a package cannot know a user of the instance it lands on,
 * so it is imported switched off and an administrator names the account when
 * switching it on. {@see \OCA\OpenRegister\Service\Flow\FlowTriggerValidator}
 * asks such a trigger through this method while the flow is disabled; enabling
 * the flow validates in full, so nothing fires without an identity.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
interface TriggerWhileDisabledInterface extends IFlowNode {
	/**
	 * Refuse the config of the trigger on a disabled flow.
	 *
	 * As {@see IFlowNode::validateConfig()}, but an empty `runAs` is accepted:
	 * a disabled flow never fires, and enabling it validates in full.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the config is refused.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function validateConfigWhileDisabled(array $config): void;
}//end interface
